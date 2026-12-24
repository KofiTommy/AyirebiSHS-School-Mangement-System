<?php
if(PHP_SAPI !== 'cli'){ http_response_code(404); exit; }
// Pure regression tests: no database connection or student records are changed.
require_once __DIR__.'/../assessment-components-utils.php';
require_once __DIR__.'/../cbe-upload-utils.php';
$checks = 0;
function check_assessment($condition, $message){
    global $checks;
    $checks++;
    if(!$condition){ throw new RuntimeException($message); }
}
check_assessment(assessment_scheme_for_period('2026', '2') === 'legacy', 'Historical cutoff');
foreach(array('2027','2028') as $year){
    foreach(array('1','2') as $term){
        foreach(array('batch-a','batch-b') as $batch){
            check_assessment(assessment_scheme_for_scope(null,$batch,$year,$term) === 'cbe', 'All batches use cutoff');
        }
    }
}
check_assessment(assessment_scheme_for_period('', '1') === '', 'Unknown scope must not select CBE');
check_assessment(assessment_scheme_for_period('2027', '') === '', 'Missing semester');
$components = cbe_assessment_components();
check_assessment(array_sum(array_column($components, 'weight')) === 100.0, 'Weights sum to 100');
$raw = array(20,25,7,18,86);
$rows = array(); $index = 0;
foreach($components as $type => $meta){
    $rows[] = array('testtype'=>$type, 'mark'=>cbe_weighted_mark($raw[$index++],$meta['raw_max'],$meta['weight']), 'totalmark'=>$meta['weight']);
}
$result = cbe_result_from_rows($rows);
check_assessment($result['complete'] && $result['total_score'] === 86.9 && $result['grade'] === 'A1', 'Agreed 80-to-60 sample');
check_assessment($result['class_score'] === 52.5 && $result['exam_score'] === 34.4, 'CA and exam contribution');
check_assessment($result['grade_points'] === 4.0, 'Grade points');
$missing = $rows; array_pop($missing);
check_assessment(!cbe_result_from_rows($missing)['complete'] && cbe_result_from_rows($missing)['total_score'] === null, 'Missing exam is incomplete');
$duplicate = $rows; $duplicate[] = $rows[0];
check_assessment(!cbe_result_from_rows($duplicate)['complete'], 'Duplicate marks must not publish');
$old = $rows; $old[1]['totalmark'] = 15;
check_assessment(!cbe_result_from_rows($old)['complete'], 'Wrong historical component weights must not silently convert');
$mixed = $rows; $mixed[] = array('testtype'=>'Class Score','mark'=>20,'totalmark'=>30);
check_assessment(!cbe_result_from_rows($mixed)['complete'], 'Mixed legacy marks must not publish');
$zero = $rows;
foreach($zero as &$row){ $row['mark'] = 0; } unset($row);
check_assessment(cbe_result_from_rows($zero)['complete'] && cbe_result_from_rows($zero)['grade'] === 'F9', 'Recorded zero is a valid result');
foreach(array('', 'absent', -1, 21, INF) as $invalid){
    $thrown = false;
    try{ cbe_weighted_mark($invalid,20,15); }catch(InvalidArgumentException $e){ $thrown = true; }
    check_assessment($thrown, 'Reject invalid score');
}
foreach(array(80=>'A1',70=>'B2',60=>'B3',55=>'C4',50=>'C5',45=>'C6',40=>'D7',35=>'E8',34=>'F9') as $score=>$grade){
    check_assessment(cbe_waec_grade($score)['grade'] === $grade, 'Grade boundary '.$score);
}
$roster = array(
    array('userid'=>'one','cass_refid'=>'REF1','name_perms'=>array('AMA DOE')),
    array('userid'=>'two','cass_refid'=>'REF1','name_perms'=>array('AMA DOE'))
);
$proposals = cbe_propose_matches(array(array('cass_refid'=>'REF1','name'=>'AMA DOE')), $roster, array());
check_assessment($proposals[0]['proposed_userid'] === '', 'Conflicting saved references require review');
$proposals = cbe_propose_matches(array(array('cass_refid'=>'NEW','name'=>'AMA DOE')), $roster, array());
check_assessment($proposals[0]['proposed_userid'] === '', 'Duplicate names require review');
check_assessment(cbe_guess_component('unknown.xlsm', '1') === '', 'Unverified source codes must not choose a category');
$dynamic = array(); $n = 0;
foreach($components as $type=>$meta){
    $maxima = array(30,20,40,30,200);
    $earned = array(24,16,32,24,160);
    $dynamic[] = array('testtype'=>$type,'raw_score'=>$earned[$n],'raw_maximum'=>$maxima[$n],'mark'=>0,'totalmark'=>0);
    $n++;
}
$result = cbe_result_from_rows($dynamic);
check_assessment($result['complete'] && $result['class_score'] === 48.0 && $result['exam_score'] === 32.0 && $result['total_score'] === 80.0, '120 assessment maximum and 200 exam maximum');
check_assessment($result['grade_points'] === 4.0, 'Dynamic total maps to transcript GPA');
$dynamic[0]['raw_score'] = 150; $dynamic[0]['raw_maximum'] = 150;
check_assessment(cbe_result_from_rows($dynamic)['complete'], 'An individual component maximum can exceed 100');
foreach($dynamic as &$row){ $row['raw_score'] = $row['raw_maximum']; } unset($row);
check_assessment(cbe_result_from_rows($dynamic)['class_score'] === 60.0 && cbe_result_from_rows($dynamic)['total_score'] === 100.0, 'Full marks cap CA at 60 and total at 100');
$dynamic[0]['raw_score'] = 151;
check_assessment(!cbe_result_from_rows($dynamic)['complete'], 'Raw score above its maximum is rejected');
$dynamic[0]['raw_score'] = 0; $dynamic[0]['raw_maximum'] = 0;
check_assessment(!cbe_result_from_rows($dynamic)['complete'], 'Zero maximum is invalid');
$unequal = array(); $n = 0;
foreach($components as $type=>$meta){
    $unequal[] = array('testtype'=>$type,'raw_score'=>$n===0 ? 10 : 0,'raw_maximum'=>array(10,90,10,10,100)[$n++]);
}
check_assessment(cbe_result_from_rows($unequal)['class_score'] === 5.0, 'Combine raw totals, not four equally weighted percentages');
array_pop($unequal);
check_assessment(cbe_result_from_rows($unequal)['grade_points'] === null, 'Incomplete results have no GPA');
echo "Passed $checks assessment checks.\n";
