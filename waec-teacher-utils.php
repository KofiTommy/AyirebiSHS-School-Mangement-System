<?php
require_once __DIR__.'/teacher-performance-utils.php';

function wt_manage(){
    return (($_SESSION['ACCESSLEVEL'] ?? '') === 'administrator'
        && in_array($_SESSION['SYSTEMTYPE'] ?? '', ['normal_user','super_user'], true))
        || um_is_academic_lead_user();
}

function wt_setup($con){
    foreach (['candidate','teacher'] as $kind) {
        $key = $kind === 'candidate' ? 'candidate_no VARCHAR(120) NOT NULL, student_name VARCHAR(255) NOT NULL,'
            : 'subject_name VARCHAR(120) NOT NULL, teacherid VARCHAR(60) NOT NULL,';
        $pk = $kind === 'candidate' ? 'candidate_no' : 'classid,subject_name';
        $con->query("CREATE TABLE IF NOT EXISTS tblwaecmap_$kind (
            uploadid VARCHAR(80) NOT NULL, classid VARCHAR(60) NOT NULL, $key
            confirmedby VARCHAR(60) NOT NULL, confirmedat DATETIME NOT NULL,
            PRIMARY KEY(uploadid,$pk)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_bin");
    }
}

function wt_query($con,$sql,...$params){
    $stmt = $con->prepare($sql);
    if ($params) $stmt->bind_param(str_repeat('s',count($params)), ...$params);
    $stmt->execute();
    return $stmt->get_result();
}

function wt_uploads($con){
    $out = [];
    foreach ($con->query("SELECT uploadid,exam_year,exam_sitting,batch_label,originalname
        FROM tblwaecupload WHERE status='active' ORDER BY exam_year DESC,datetimeentry DESC") as $r) {
        $out[$r['uploadid']] = $r;
    }
    return $out;
}

// Empty class ID means the full examination upload, overriding saved class allocations.
function wt_totals($con,$upload){
    $totals = [];
    foreach (wt_query($con,"SELECT subject_name,grade,COUNT(*) AS n FROM (
        SELECT subject_name,grade FROM tblwaecresult WHERE uploadid=?
        UNION ALL SELECT subject_name,grade FROM tblwaecwithheld WHERE uploadid=?
        ) AS results GROUP BY subject_name,grade ORDER BY subject_name",$upload,$upload) as $r) {
        $totals[$r['subject_name']][$r['grade']] = (int)$r['n'];
    }
    return $totals;
}

// A candidate number is meaningful only within the selected upload.
function wt_roster($con,$upload){
    $roster = [];
    foreach (wt_query($con,"SELECT candidate_no,student_name,subject_name,grade FROM tblwaecresult WHERE uploadid=?
        UNION ALL SELECT candidate_no,student_name,subject_name,grade FROM tblwaecwithheld WHERE uploadid=?
        ORDER BY candidate_no,subject_name",$upload,$upload) as $r) {
        $no = trim((string)$r['candidate_no']);
        $name = trim((string)$r['student_name']);
        $subject = trim($r['subject_name']);
        if (!isset($roster[$no])) $roster[$no] = ['name'=>$name,'class'=>'','grades'=>[],'invalid'=>$no===''];
        $c = &$roster[$no];
        if ($name !== $c['name'] || $subject === '' || isset($c['grades'][$subject])) $c['invalid'] = true;
        $c['grades'][$subject] = $r['grade'];
        unset($c);
    }
    foreach (wt_query($con,'SELECT * FROM tblwaecmap_candidate WHERE uploadid=?',$upload) as $r) {
        $no = $r['candidate_no'];
        if (isset($roster[$no]) && !$roster[$no]['invalid'] && $roster[$no]['name'] === $r['student_name']) {
            $roster[$no]['class'] = $r['classid'];
        }
    }
    return $roster;
}

function wt_teaching($con,$upload){
    $map = [];
    foreach (wt_query($con,'SELECT * FROM tblwaecmap_teacher WHERE uploadid=?',$upload) as $r) {
        $map[$r['classid']][$r['subject_name']] = $r['teacherid'];
    }
    return $map;
}

function wt_save_year($con,$upload,$items,$actor){
    $class = '';
    foreach ($items as $key=>$value) {
        if ($value === '') {
            wt_query($con,'DELETE FROM tblwaecmap_teacher WHERE uploadid=? AND classid=? AND subject_name=?',$upload,$class,$key);
        } else {
            wt_query($con,'INSERT INTO tblwaecmap_teacher
                (uploadid,classid,subject_name,teacherid,confirmedby,confirmedat) VALUES (?,?,?,?,?,NOW())
                ON DUPLICATE KEY UPDATE teacherid=VALUES(teacherid),confirmedby=VALUES(confirmedby),confirmedat=NOW()',
                $upload,$class,$key,$value,$actor);
        }
    }
}

function wt_rate($n,$total){
    return $total ? number_format(100*$n/$total,2).'%' : '-';
}

function wt_report($con,$teacher){
    if (!$con->query("SHOW TABLES LIKE 'tblwaecmap_teacher'")->num_rows) return [];
    $assigned = [];
    foreach (wt_query($con,"SELECT t.*,ce.class_name FROM tblwaecmap_teacher t
        LEFT JOIN tblclassentry ce ON ce.class_entryid=t.classid
        WHERE t.teacherid=? AND (t.classid='' OR (ce.class_entryid IS NOT NULL AND NOT EXISTS (
            SELECT 1 FROM tblwaecmap_teacher y WHERE y.uploadid=t.uploadid
            AND y.subject_name=t.subject_name AND y.classid='')))",$teacher) as $r) {
        $assigned[$r['uploadid']][$r['classid']][$r['subject_name']] = $r['classid']==='' ? 'All classes' : $r['class_name'];
    }
    $out = [];
    foreach (wt_uploads($con) as $id=>$upload) {
        if (empty($assigned[$id])) continue;
        $school = wt_totals($con,$id);
        $groups = [];
        foreach ($assigned[$id][''] ?? [] as $subject=>$label) {
            if (isset($school[$subject])) $groups[''][$subject] = $school[$subject];
        }
        if (array_diff_key($assigned[$id],[''=>true])) {
            foreach (wt_roster($con,$id) as $candidate) {
                $class = $candidate['class'];
                if ($candidate['invalid'] || $class==='') continue;
                foreach ($candidate['grades'] as $subject=>$grade) {
                    if (isset($assigned[$id][$class][$subject])) {
                        $groups[$class][$subject][$grade] = ($groups[$class][$subject][$grade] ?? 0)+1;
                    }
                }
            }
        }
        foreach ($groups as $class=>$subjects) {
            foreach ($subjects as $subject=>$counts) {
                $schoolGrades = array_replace(array_fill_keys(TP_GRADES,0),array_intersect_key($school[$subject] ?? [],array_flip(TP_GRADES)));
                $v = array_replace(array_fill_keys(TP_GRADES,0),array_intersect_key($counts,array_flip(TP_GRADES)));
                $n = array_sum($v);
                $credit = array_sum(array_slice($v,0,6));
                $pass = $n-$v['F9'];
                $v += ['Total graded'=>$n,'Absent (X)'=>$counts['X'] ?? 0,'Withheld (W)'=>$counts['W'] ?? 0,
                    'Other (* / P)'=>($counts['*'] ?? 0)+($counts['P'] ?? 0),
                    'A1-C6'=>$credit,'A1-E8'=>$pass,'F9 total'=>$v['F9'],
                    'A1-C6 %'=>wt_rate($credit,$n),'A1-E8 %'=>wt_rate($pass,$n),'F9 %'=>wt_rate($v['F9'],$n),
                    'School A1-C6'=>wt_rate(array_sum(array_slice($schoolGrades,0,6)),array_sum($schoolGrades))];
                $out[] = ['schoolyear'=>(string)($upload['exam_year'] ?: 'Unlabelled'),'period'=>($upload['exam_year'] ?: 'N/A').' WASSCE',
                    'uploadid'=>$id,'subject'=>$subject,'class_name'=>$assigned[$id][$class][$subject],
                    'batch'=>trim($upload['exam_sitting'].' '.$upload['batch_label']) ?: $upload['originalname'],
                    'values'=>$v];
            }
        }
    }
    foreach ($out as &$current) {
        $v = &$current['values'];
        $v['Change (pp)'] = '-';
        $previous = array_filter($out,static function($row) use ($current){
            return (int)$row['schoolyear'] === (int)$current['schoolyear']-1
                && $row['class_name'] === $current['class_name'] && $row['subject'] === $current['subject'];
        });
        if (count($previous)===1 && $v['Total graded']) {
            $prev = reset($previous)['values'];
            if ($prev['Total graded']) $v['Change (pp)'] = sprintf('%+.2f',100*($v['A1-C6']/$v['Total graded']-$prev['A1-C6']/$prev['Total graded']));
        }
        unset($v);
    }
    unset($current);
    return $out;
}
