<?php
/* Four assessments: sum(raw scores) / sum(raw maxima) x 60.
   Examination: raw score / raw maximum x 40. Raw inputs in the import audit
   are authoritative. The fixed maxima/weights below ONLY decode older CBE
   rows that were saved before raw audit storage, and are not upload limits. */

if(!function_exists('cbe_assessment_components')){
    function cbe_assessment_components(){
        return array(
            'Individual Class Assessment' => array(
                'abbr' => 'ICA',
                'raw_max' => 20,
                'weight' => 15,
                'description' => 'Standard homework, class tasks, and quick quizzes.',
            ),
            'Mid-Semester Assessment' => array(
                'abbr' => 'MID',
                'raw_max' => 30,
                'weight' => 22.5,
                'description' => 'The supervised mid-semester class test.',
            ),
            'Individual Practical/Portfolio' => array(
                'abbr' => 'PRAC',
                'raw_max' => 10,
                'weight' => 7.5,
                'description' => 'Lab work, workshop projects, or compiled portfolios.',
            ),
            'Group Projects' => array(
                'abbr' => 'GRP',
                'raw_max' => 20,
                'weight' => 15,
                'description' => 'Field assignments, cooperative research, or case studies.',
            ),
            'End-of-Term Examination' => array(
                'abbr' => 'EXAM',
                'raw_max' => 100,
                'weight' => 40,
                'description' => 'The formal, invigilated end-of-semester school test.',
            ),
        );
    }
}

if(!function_exists('cbe_component_weight')){
    function cbe_component_weight($componentType){
        $components = cbe_assessment_components();
        return isset($components[$componentType]) ? (float)$components[$componentType]['weight'] : 0;
    }
}

if(!function_exists('cbe_weighted_mark')){
    /* Scales a raw export mark to its component weight, preserving 2dp.
       17/30 on a 10-weight component becomes 5.67/10. */
    function cbe_weighted_mark($mark, $overall, $weight){
        if(!is_numeric($mark) || !is_numeric($overall) || !is_numeric($weight)){
            throw new InvalidArgumentException('A numeric assessment score and maximum are required.');
        }
        $mark = (float)$mark;
        $overall = (float)$overall;
        $weight = (float)$weight;
        if(!is_finite($mark) || !is_finite($overall) || !is_finite($weight) || $overall <= 0 || $weight <= 0 || $mark < 0 || $mark > $overall){
            throw new InvalidArgumentException('Invalid assessment score or maximum.');
        }
        return round($mark / $overall * $weight, 2);
    }
}

if(!function_exists('cbe_waec_grade')){
    /* School's agreed new transcript scale for a percentage (0-100). */
    function cbe_waec_grade($percentage){
        $percentage = (float)$percentage;
        if($percentage >= 80){ return array('grade' => 'A1', 'remark' => 'EXCELLENT'); }
        if($percentage >= 70){ return array('grade' => 'B2', 'remark' => 'VERY GOOD'); }
        if($percentage >= 60){ return array('grade' => 'B3', 'remark' => 'GOOD'); }
        if($percentage >= 55){ return array('grade' => 'C4', 'remark' => 'CREDIT'); }
        if($percentage >= 50){ return array('grade' => 'C5', 'remark' => 'CREDIT'); }
        if($percentage >= 45){ return array('grade' => 'C6', 'remark' => 'CREDIT'); }
        if($percentage >= 40){ return array('grade' => 'D7', 'remark' => 'PASS'); }
        if($percentage >= 35){ return array('grade' => 'E8', 'remark' => 'PASS'); }
        return array('grade' => 'F9', 'remark' => 'FAIL');
    }
}

/* ------------------------------------------------------------------ */
/* The academic-period cutoff selects legacy 30/70 or CBE 60/40.     */
/* The existing school-data column is retained for compatibility,     */
/* but its value cannot override the cutoff on historical reprints.  */
/* ------------------------------------------------------------------ */

if(!function_exists('assessment_scheme_ensure_column')){
    function assessment_scheme_ensure_column($con){
        if(!function_exists('semester_registry_column_exists')){
            return;
        }
        if(!semester_registry_column_exists($con, 'tblschoolinfo', 'assessment_scheme')){
            @mysqli_query($con, "ALTER TABLE tblschoolinfo ADD COLUMN assessment_scheme VARCHAR(20) NOT NULL DEFAULT 'legacy' AFTER schoolresumes");
        }
    }
}

if(!function_exists('assessment_scheme_for_scope')){
    /* Returns 'cbe', 'legacy', or '' for an invalid academic period. */
    function assessment_scheme_for_scope($con, $batchId, $academicYear, $termId){
        // A fixed academic-period boundary, not today's date, batch or saved toggle.
        // Missing/invalid scope must never opt an old report into the new scheme.
        return assessment_scheme_for_period($academicYear, $termId);
    }
}

if(!function_exists('assessment_scheme_label')){
    function assessment_scheme_label($scheme){
        $scheme = strtolower(trim((string)$scheme));
        if($scheme === 'cbe'){
            return 'CBE 60/40 (combined assessments scaled to 60; exam to 40)';
        }
        if($scheme === 'legacy'){
            return 'Legacy 30/70 (class score + exam score)';
        }
        return 'Academic year and semester required';
    }
}
function assessment_scheme_for_period($year, $term){
    $year = trim((string)$year);
    $term = trim((string)$term);
    if(!preg_match('/^(20\d{2}|2100)$/D', $year) || !in_array($term, array('1','2','3'), true)){
        return '';
    }
    return (int)$year >= 2027 ? 'cbe' : 'legacy';
}

// Validate saved rows before publishing. Missing, duplicate, mixed or old-weight
// components are never silently converted to zero or reweighted on a reprint.
function cbe_result_from_rows($rows){
    $components = cbe_assessment_components();
    $marks = array(); $issues = array(); $raw = array(); $maxima = array(); $seen = array();
    $ca = null; $exam = null; $rawTotal = 0.0; $rawMaximum = 0.0; $caCount = 0;
    foreach($rows as $row){
        $type = trim((string)($row['testtype'] ?? ''));
        if(!isset($components[$type])){ $issues[] = 'Unexpected score type'; continue; }
        if(isset($seen[$type])){ $issues[] = 'Duplicate component'; continue; }
        $seen[$type] = true;
        $mark = $row['mark'] ?? null;
        $max = $row['totalmark'] ?? null;
        $weight = $components[$type]['weight'];
        if(isset($row['raw_score']) || isset($row['raw_maximum'])){
            $mark = $row['raw_score'] ?? null;
            $max = $row['raw_maximum'] ?? null;
        }else{
            // Compatibility for already-saved fixed-weight results without an import audit.
            // Never guess a new maximum from a weighted number.
            if(!is_numeric($mark) || !is_numeric($max) || !is_finite((float)$max) || abs((float)$max-$weight) > 0.00001){
                $issues[] = 'Invalid component or weighting'; continue;
            }
            $mark = (float)$mark / $weight * $components[$type]['raw_max'];
            $max = $components[$type]['raw_max'];
        }
        if(!is_numeric($mark) || !is_numeric($max) || !is_finite((float)$mark) || !is_finite((float)$max) || (float)$max <= 0 || (float)$mark < 0 || (float)$mark > (float)$max){
            $issues[] = 'Invalid raw score or maximum'; continue;
        }
        $raw[$type] = (float)$mark;
        $maxima[$type] = (float)$max;
    }
    foreach($components as $type => $component){
        if(!array_key_exists($type, $raw)){ $issues[] = 'Missing '.$type; }
        elseif($type === 'End-of-Term Examination'){
            $exam = cbe_weighted_mark($raw[$type], $maxima[$type], 40);
            $marks[$type] = $exam;
        }else{ $rawTotal += $raw[$type]; $rawMaximum += $maxima[$type]; $caCount++; }
    }
    if($caCount === 4){
        $ca = cbe_weighted_mark($rawTotal, $rawMaximum, 60);
        foreach($raw as $type=>$value){
            if($type !== 'End-of-Term Examination'){ $marks[$type] = round($value / $rawMaximum * 60, 2); }
        }
    }
    $complete = count($issues) === 0;
    $total = $complete ? round($ca + $exam, 2) : null;
    $grade = $complete ? cbe_waec_grade($total)['grade'] : 'Incomplete';
    $points = array('A1'=>4.0,'B2'=>3.5,'B3'=>3.0,'C4'=>2.5,'C5'=>2.0,'C6'=>1.5,'D7'=>1.0,'E8'=>0.5,'F9'=>0.0);
    return array('complete'=>$complete, 'marks'=>$marks, 'issues'=>$issues,
        'raw_scores'=>$raw, 'raw_maxima'=>$maxima, 'class_raw_total'=>$rawTotal, 'class_raw_maximum'=>$rawMaximum,
        'class_score'=>$ca,
        'exam_score'=>$exam, 'total_score'=>$total, 'grade'=>$grade,
        'grade_points'=>$complete ? $points[$grade] : null);
}

function cbe_fetch_assignment_result($con, $assignmentId, $userId){
    $aid = mysqli_real_escape_string($con, (string)$assignmentId);
    $uid = mysqli_real_escape_string($con, (string)$userId);
    $audit = cbe_audit_query_parts($con);
    $res = mysqli_query($con, "SELECT m.markid,m.testtype,m.mark,m.totalmark".$audit['fields']." FROM tblmark m ".$audit['join']." WHERE m.assignmentid='$aid' AND m.userid='$uid' AND m.status='active'");
    $rows = array();
    while($row = mysqli_fetch_assoc($res)){ $rows[] = $row; }
    return cbe_result_from_rows($rows);
}

function cbe_audit_query_parts($con){
    $found = false;
    try{ $found = @mysqli_query($con, 'SELECT markid,raw_score,raw_maximum FROM tblcbeimportaudit LIMIT 0'); }
    catch(mysqli_sql_exception $error){ if($error->getCode() !== 1146){ throw $error; } }
    if(!$found){
        if(mysqli_errno($con) !== 1146){ throw new RuntimeException('Assessment source records could not be checked.'); }
        return array('fields'=>'', 'join'=>'');
    }
    mysqli_free_result($found);
    return array('fields'=>', a.raw_score,a.raw_maximum', 'join'=>' LEFT JOIN tblcbeimportaudit a ON a.markid=m.markid ');
}

// Keep legacy SUM(mark) consumers in sync after an import. CA stays unpublished
// until all four raw components exist. This runs inside the upload transaction.
function cbe_sync_weighted_marks($con, $assignmentId, $userId){
    $result = cbe_fetch_assignment_result($con, $assignmentId, $userId);
    foreach($result['issues'] as $issue){
        if(strpos($issue, 'Missing ') !== 0){ throw new RuntimeException('Conflicting assessment records require review.'); }
    }
    $aid = mysqli_real_escape_string($con, (string)$assignmentId);
    $uid = mysqli_real_escape_string($con, (string)$userId);
    $unaudited = mysqli_query($con, "SELECT 1 FROM tblmark m LEFT JOIN tblcbeimportaudit a ON a.markid=m.markid
        WHERE m.assignmentid='$aid' AND m.userid='$uid' AND m.status='active' AND a.markid IS NULL LIMIT 1");
    if(mysqli_num_rows($unaudited)){
        throw new DomainException('Original raw scores are missing for an earlier component. Remove and reimport that component from its original workbook before combining new maxima. No marks from this upload were saved.');
    }
    $lastCa = null; $running = 0.0;
    foreach($result['raw_scores'] as $type=>$raw){
        if($type === 'End-of-Term Examination'){ $mark = $result['exam_score']; $weight = 40; }
        elseif($result['class_score'] === null){ $mark = 0; $weight = 0; }
        else{
            $mark = $result['marks'][$type];
            $weight = $result['raw_maxima'][$type] / $result['class_raw_maximum'] * 60;
            if($lastCa === null || $mark > $result['marks'][$lastCa]){ $lastCa = $type; }
            $running += $mark;
        }
        $typeSafe = mysqli_real_escape_string($con, $type);
        // Only audited rows can be reweighted: unaudited old rows keep their
        // original values so subsequent reads retain their original meaning.
        mysqli_query($con, "UPDATE tblmark m INNER JOIN tblcbeimportaudit a ON a.markid=m.markid
            SET m.mark=".(float)$mark.",m.totalmark=".(float)$weight.",a.component_weight=".(float)$weight."
            WHERE m.assignmentid='$aid' AND m.userid='$uid' AND m.testtype='$typeSafe' AND m.status='active'");
    }
    if($lastCa !== null){
        // Allocate any one-cent rounding remainder so stored CA sums equal its rounded total.
        $remainder = round($result['class_score'] - $running, 2);
        if($remainder != 0){
            $typeSafe = mysqli_real_escape_string($con, $lastCa);
            mysqli_query($con, "UPDATE tblmark m INNER JOIN tblcbeimportaudit a ON a.markid=m.markid
                SET m.mark=m.mark+".(float)$remainder." WHERE m.assignmentid='$aid' AND m.userid='$uid' AND m.testtype='$typeSafe' AND m.status='active'");
        }
    }
}

function assessment_require_legacy_write($con, $assignmentId = '', $markId = ''){
    $aid = mysqli_real_escape_string($con, (string)$assignmentId);
    $mid = mysqli_real_escape_string($con, (string)$markId);
    $where = $mid !== ''
        ? "sa.assignmentid IN (SELECT assignmentid FROM tblmark WHERE markid='$mid')"
        : "sa.assignmentid='$aid'";
    $res = mysqli_query($con, "SELECT YEAR(sa.datetimeentry) AS year,sa.termname FROM tblsubjectassignment sa WHERE $where LIMIT 1");
    $scope = mysqli_fetch_assoc($res);
    if(!$scope || assessment_scheme_for_period($scope['year'], $scope['termname']) !== 'legacy'){
        http_response_code(400);
        exit('This score belongs to the 2027-onward assessment system. Use the CBE upload; corrections require reopening the assessment, removing the incorrect component and uploading the corrected workbook.');
    }
}

// Include registered subjects even when none of their five marks has arrived.
// Existing marks remain visible so registration edits cannot conceal a result.
function cbe_student_scope_results($con, $userId, $batchId, $year, $term, $classId){
    if(assessment_scheme_for_period($year, $term) !== 'cbe'){ return array(); }
    $uid = mysqli_real_escape_string($con, (string)$userId);
    $batch = mysqli_real_escape_string($con, (string)$batchId);
    $year = mysqli_real_escape_string($con, (string)$year);
    $term = mysqli_real_escape_string($con, (string)$term);
    $class = mysqli_real_escape_string($con, (string)$classId);
    $membership = "EXISTS (SELECT 1 FROM tblmark m WHERE m.assignmentid=sa.assignmentid AND m.userid='$uid' AND m.status='active')";
    $table = mysqli_query($con, "SHOW TABLES LIKE 'tblstudentcourseregistration'");
    if($table && mysqli_num_rows($table)){
        $membership .= " OR EXISTS (SELECT 1 FROM tblstudentcourseregistration cr
            WHERE cr.userid='$uid' AND cr.status='active' AND cr.batchid=sa.batchid
            AND cr.classid=sa.classid AND cr.academicyear='$year' AND cr.termname=sa.termname
            AND cr.subjectid=sc.subjectid)";
    }
    $sql = "SELECT sa.assignmentid, sub.subjectid, sub.subject
        FROM tblsubjectassignment sa
        INNER JOIN tblsubjectclassification sc ON sc.classificationid=sa.classificationid
        INNER JOIN tblsubject sub ON sub.subjectid=sc.subjectid
        WHERE sa.batchid='$batch' AND sa.termname='$term'
        AND ".semester_registry_assignment_year_sql('sa')."='$year'"
        .($class !== '' ? " AND sa.classid='$class'" : '') . " AND ($membership)
        ORDER BY sub.subject, sa.assignmentid";
    $res = mysqli_query($con, $sql);
    $subjects = array();
    while($row = mysqli_fetch_assoc($res)){
        $key = (string)$row['subjectid'];
        $result = cbe_fetch_assignment_result($con, $row['assignmentid'], $userId);
        if(isset($subjects[$key])){
            $subjects[$key]['result'] = cbe_result_from_rows(array());
            $subjects[$key]['result']['issues'][] = 'Multiple assignments for this subject; review required';
        }else{
            $row['result'] = $result;
            $subjects[$key] = $row;
        }
    }
    return array_values($subjects);
}

// Rank complete cohorts by the existing total-score policy. Never rank a
// partially uploaded cohort, or treat an unrecorded component as zero.
function cbe_cohort_positions($con, $batchId, $year, $term, $classId = '', $refresh = false){
    static $cache = array();
    $cacheKey = implode('|', array(spl_object_id($con),$batchId,$year,$term,$classId));
    if(!$refresh && isset($cache[$cacheKey])){ return $cache[$cacheKey]; }
    $batch = mysqli_real_escape_string($con, (string)$batchId);
    $year = mysqli_real_escape_string($con, (string)$year);
    $term = mysqli_real_escape_string($con, (string)$term);
    $class = mysqli_real_escape_string($con, (string)$classId);
    $rosterSql = "SELECT DISTINCT tr.userid,tr.class_entryid FROM tbltermregistry tr
        WHERE tr.batchid='$batch' AND tr.termname='$term'
        AND ".semester_registry_resolved_year_sql('tr')."='$year'"
        .($class !== '' ? " AND tr.class_entryid='$class'" : '');
    $res = mysqli_query($con, $rosterSql);
    $students = array();
    while($row = mysqli_fetch_assoc($res)){ $students[$row['userid']] = array(); }
    if(!$students){ return $cache[$cacheKey] = array(); }
    $membership = "EXISTS (SELECT 1 FROM tblmark known WHERE known.assignmentid=sa.assignmentid AND known.userid=roster.userid AND known.status='active')";
    $table = mysqli_query($con, "SHOW TABLES LIKE 'tblstudentcourseregistration'");
    if($table && mysqli_num_rows($table)){
        $membership .= " OR EXISTS (SELECT 1 FROM tblstudentcourseregistration cr
            WHERE cr.userid=roster.userid AND cr.status='active' AND cr.batchid=sa.batchid
            AND cr.classid=sa.classid AND cr.academicyear='$year' AND cr.termname=sa.termname AND cr.subjectid=sc.subjectid)";
    }
    $audit = cbe_audit_query_parts($con);
    $res = mysqli_query($con, "SELECT roster.userid,sa.assignmentid,sc.subjectid,m.testtype,m.mark,m.totalmark".$audit['fields']."
        FROM ($rosterSql) roster
        INNER JOIN tblsubjectassignment sa ON sa.classid=roster.class_entryid AND sa.batchid='$batch'
            AND sa.termname='$term' AND ".semester_registry_assignment_year_sql('sa')."='$year'
        INNER JOIN tblsubjectclassification sc ON sc.classificationid=sa.classificationid
        LEFT JOIN tblmark m ON m.assignmentid=sa.assignmentid AND m.userid=roster.userid AND m.status='active'
        ".$audit['join']." WHERE ($membership)");
    while($row = mysqli_fetch_assoc($res)){
        $students[$row['userid']][$row['subjectid']][$row['assignmentid']][] = $row;
    }
    $totals = array();
    foreach($students as $uid => $subjects){
        if(!$subjects){ return $cache[$cacheKey] = array(); }
        $totals[$uid] = 0;
        foreach($subjects as $assignments){
            if(count($assignments) !== 1){ return $cache[$cacheKey] = array(); }
            $result = cbe_result_from_rows(reset($assignments));
            if(!$result['complete']){ return $cache[$cacheKey] = array(); }
            $totals[$uid] += $result['total_score'];
        }
        $totals[$uid] = round($totals[$uid], 2);
    }
    arsort($totals, SORT_NUMERIC);
    $positions = array(); $previous = null; $rank = 0; $index = 0;
    foreach($totals as $uid => $total){
        $index++;
        if($previous === null || $total !== $previous){ $rank = $index; }
        $positions[$uid] = array('position'=>$rank,'count'=>count($totals));
        $previous = $total;
    }
    return $cache[$cacheKey] = $positions;
}
?>
