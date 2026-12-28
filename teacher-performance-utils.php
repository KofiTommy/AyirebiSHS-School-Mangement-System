<?php
require_once __DIR__.'/semester-registry-utils.php';
require_once __DIR__.'/assessment-components-utils.php';
require_once __DIR__.'/gradingsystem.php';

const TP_GRADES = ['A1','B2','B3','C4','C5','C6','D7','E8','F9'];

function tp_can_view($id){
    return $id !== '' && ($id === trim((string)($_SESSION['USERID'] ?? ''))
        || (($_SESSION['ACCESSLEVEL'] ?? '') === 'administrator'
            && in_array($_SESSION['SYSTEMTYPE'] ?? '', ['normal_user','super_user'], true))
        || um_is_headmaster_user() || um_is_assistant_head_academics_user());
}

function tp_grade($scheme, $marks){
    if ($scheme === 'cbe') {
        $result = cbe_result_from_rows($marks);
        return $result['complete'] ? $result['grade'] : null;
    }
    if ($scheme !== 'legacy' || count($marks) !== 2) return null;
    $scores = [];
    foreach ($marks as $row) {
        $type = strtolower(trim($row['testtype']));
        if (!is_numeric($row['mark']) || $row['mark'] < 0) return null;
        $scores[$type] = (float)$row['mark'];
    }
    if (!isset($scores['class score'], $scores['exam score'])
        || $scores['class score'] > 30 || $scores['exam score'] > 70) return null;
    $grading = new GradingSystem();
    $grading->setMark(array_sum($scores));
    return $grading->getMark();
}

function tp_assignments($con, $teacher){
    $year = semester_registry_column_exists($con,'tblsubjectassignment','academicyear')
        ? semester_registry_resolved_year_sql('sa') : semester_registry_assignment_year_sql('sa');
    $stmt = $con->prepare("SELECT sa.assignmentid, $year AS schoolyear, sa.termname,
        s.subject, ce.class_name, b.batch
        FROM tblsubjectassignment sa
        JOIN tblsubjectclassification sc ON sc.classificationid=sa.classificationid
        JOIN tblsubject s ON s.subjectid=sc.subjectid
        JOIN tblclassentry ce ON ce.class_entryid=sa.classid
        LEFT JOIN tblbatch b ON b.batchid=sa.batchid
        WHERE sa.userid=? AND sa.status='active'
        ORDER BY schoolyear DESC, sa.termname DESC, s.subject, ce.class_name, b.batch");
    $stmt->bind_param('s', $teacher);
    $stmt->execute();
    $assignments = [];
    foreach ($stmt->get_result() as $row) {
        $assignments[$row['assignmentid']] = $row;
    }
    return $assignments;
}

function tp_results($con, $assignments){
    if (!$assignments) return [];
    $audit = cbe_audit_query_parts($con);
    $ids = array_keys($assignments);
    $placeholders = implode(',', array_fill(0, count($ids), '?'));
    $stmt = $con->prepare("SELECT m.assignmentid,m.userid,m.testtype,m.mark,m.totalmark {$audit['fields']}
        FROM tblmark m {$audit['join']}
        WHERE m.status='active' AND m.assignmentid IN ($placeholders)");
    $stmt->bind_param(str_repeat('s', count($ids)), ...$ids);
    $stmt->execute();
    $marks = [];
    foreach ($stmt->get_result() as $row) {
        $marks[$row['assignmentid']][$row['userid']][] = $row;
    }
    $columns = [];
    foreach ($assignments as $id => $assignment) {
        $scheme = assessment_scheme_for_period($assignment['schoolyear'], $assignment['termname']);
        $counts = array_fill_keys(TP_GRADES, 0);
        $pending = 0;
        foreach ($marks[$id] ?? [] as $studentMarks) {
            $grade = tp_grade($scheme, $studentMarks);
            if (isset($counts[$grade])) $counts[$grade]++;
            else $pending++;
        }
        $total = array_sum($counts);
        $credit = array_sum(array_slice($counts, 0, 6));
        $pass = $total - $counts['F9'];
        $values = $counts + ['Total graded'=>$total, 'Incomplete'=>$pending,
            'A1-C6'=>$credit, 'A1-E8'=>$pass, 'F9 total'=>$counts['F9']];
        foreach (['A1-C6'=>$credit, 'A1-E8'=>$pass, 'F9'=>$counts['F9']] as $label=>$value) {
            $values[$label.' %'] = $total ? number_format(100*$value/$total, 2).'%' : '-';
        }
        $columns[] = $assignment + ['values'=>$values,
            'period'=>$assignment['schoolyear'].' / Semester '.$assignment['termname']];
    }
    return $columns;
}
