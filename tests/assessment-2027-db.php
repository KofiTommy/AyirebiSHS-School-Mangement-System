<?php
if(PHP_SAPI !== 'cli'){ http_response_code(404); exit; }
// Fixtures shadow real tables on this connection only. No persistent data or schema changes.
chdir(dirname(__DIR__));
require 'dbstring.php';
mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
require 'semester-registry-utils.php';
require 'assessment-components-utils.php';
require 'cbe-upload-utils.php';
$schemas = array(
 'tblmark'=>'markid VARCHAR(100),assignmentid VARCHAR(100),userid VARCHAR(100),testtype VARCHAR(100),mark DOUBLE,totalmark DOUBLE,status VARCHAR(20)',
 'tblcbeimportaudit'=>'markid VARCHAR(100) PRIMARY KEY,raw_score DECIMAL(10,4),raw_maximum DECIMAL(10,4),component_weight DECIMAL(10,4)',
 'tblsubjectassignment'=>'assignmentid VARCHAR(100),classificationid VARCHAR(100),batchid VARCHAR(100),classid VARCHAR(100),termname VARCHAR(10),datetimeentry DATETIME',
 'tblsubjectclassification'=>'classificationid VARCHAR(100),subjectid VARCHAR(100),classid VARCHAR(100)',
 'tblsubject'=>'subjectid VARCHAR(100),subject VARCHAR(100)',
 'tblstudentcourseregistration'=>'userid VARCHAR(100),subjectid VARCHAR(100),batchid VARCHAR(100),classid VARCHAR(100),academicyear VARCHAR(10),termname VARCHAR(10),status VARCHAR(20)',
 'tbltermregistry'=>'userid VARCHAR(100),class_entryid VARCHAR(100),batchid VARCHAR(100),academicyear VARCHAR(10),termname VARCHAR(10),datetimeentry DATETIME',
 'tblsystemuser'=>'userid VARCHAR(100),cass_refid VARCHAR(40),firstname VARCHAR(100),othernames VARCHAR(100),surname VARCHAR(100)',
 'tblclassentry'=>'class_entryid VARCHAR(100),class_name VARCHAR(100)',
 'tblbatch'=>'batchid VARCHAR(100),batch VARCHAR(100)'
);
foreach($schemas as $table=>$schema){ mysqli_query($con,"CREATE TEMPORARY TABLE $table ($schema) ENGINE=InnoDB"); }
mysqli_query($con,"INSERT INTO tblsubject VALUES ('subject','Sample Subject')");
mysqli_query($con,"INSERT INTO tblsubjectclassification VALUES ('classification','subject','class')");
mysqli_query($con,"INSERT INTO tblclassentry VALUES ('class','Sample Class')");
mysqli_query($con,"INSERT INTO tblbatch VALUES ('batch','Sample Batch')");
mysqli_query($con,"INSERT INTO tblsubjectassignment VALUES ('assignment','classification','batch','class','1','2027-01-01')");
foreach(array('student-a','student-b') as $uid){
    mysqli_query($con,"INSERT INTO tblsystemuser VALUES ('$uid','','Sample','','Student')");
    mysqli_query($con,"INSERT INTO tbltermregistry VALUES ('$uid','class','batch','2027','1','2027-01-01')");
    mysqli_query($con,"INSERT INTO tblstudentcourseregistration VALUES ('$uid','subject','batch','class','2027','1','active')");
}
$checks = 0;
function verify_cbe_db($condition, $message){ global $checks; $checks++; if(!$condition){ throw new RuntimeException($message); } }
$subjects = cbe_student_scope_results($con,'student-a','batch','2027','1','class');
verify_cbe_db(count($subjects) === 1 && !$subjects[0]['result']['complete'], 'Unmarked registered subjects must appear as incomplete');
$i = 0;
foreach(cbe_assessment_components() as $type=>$meta){
    $type = mysqli_real_escape_string($con,$type); $weight = $meta['weight'];
    foreach(array('student-a','student-b') as $uid){
        $mark = $uid === 'student-a' ? $weight : $weight * .5;
        mysqli_query($con,"INSERT INTO tblmark VALUES ('mark".(++$i)."','assignment','$uid','$type',$mark,$weight,'active')");
    }
}
$subjects = cbe_student_scope_results($con,'student-a','batch','2027','1','class');
verify_cbe_db($subjects[0]['result']['total_score'] === 100.0, 'Complete result is 100');
$ranks = cbe_cohort_positions($con,'batch','2027','1','class');
verify_cbe_db($ranks['student-a']['position'] === 1 && $ranks['student-b']['position'] === 2 && $ranks['student-a']['count'] === 2, 'Complete cohort positions and denominator');
verify_cbe_db(cbe_student_scope_results($con,'student-a','batch','2026','1','class') === array(), 'CBE does not touch legacy scopes');
mysqli_begin_transaction($con);
cbe_store_cass_mapping($con,'student-a','REF-A');
$conflict = false;
try{ cbe_store_cass_mapping($con,'student-b','REF-A'); }catch(RuntimeException $e){ $conflict = true; }
verify_cbe_db($conflict, 'A source reference cannot be mapped to another student');
mysqli_rollback($con);
$ref = mysqli_fetch_assoc(mysqli_query($con,"SELECT cass_refid FROM tblsystemuser WHERE userid='student-a'"));
verify_cbe_db($ref['cass_refid'] === '', 'Identity mapping rolls back');

// Render the actual PDF with synthetic records; stub external workflow metadata
// to avoid its automatic schema migrations during this test.
function drw_scope_approval_proof($con,$b,$y,$t,$c){ return array(); }
function tr_terminal_report_fetch_terminal_summary_row($con,$u,$b,$t){ return null; }
require 'terminal-report-pdf-utils.php';
require 'fpdf181/fpdf.php';
require 'gradingsystem.php';
$pdf = new FPDF();
$pdf->SetCompression(false);
$options = array('preview'=>true,'scope_meta'=>array('batch_label'=>'Sample Batch','semester_label'=>'1','academic_year_label'=>'2027','next_term_begins'=>'','school_closes'=>''),
 'approval_meta'=>array(), 'position_obj'=>new stdClass(), 'class_position_obj'=>new stdClass(), 'grade_obj'=>new GradingSystem(),
 'company_meta'=>array('company_name'=>'SAMPLE SCHOOL','address'=>'Sample Address','location'=>'Ghana','telephone1'=>'','telephone2'=>'','logo'=>''));
tr_terminal_report_render_student_page($pdf,$con,'student-a','batch','2027','1','class',$options);
$bytes = $pdf->Output('S');
verify_cbe_db(strpos($bytes,'CA/60') !== false && strpos($bytes,'GPA/4') !== false, 'PDF uses combined CA and subject GPA');
verify_cbe_db(strpos($bytes,'Sample  Student') !== false, 'PDF keeps student name');
verify_cbe_db(strpos($bytes,'A1') !== false && $pdf->PageNo() === 1, 'Complete report fits a page');
mysqli_query($con,"DELETE FROM tblmark WHERE userid='student-b' AND testtype='End-of-Term Examination'");
verify_cbe_db(cbe_cohort_positions($con,'batch','2027','1','',true) === array(), 'Incomplete cohort has no final positions');
cbe_cohort_positions($con,'batch','2027','1','class',true);
$pdf = new FPDF(); $pdf->SetCompression(false);
tr_terminal_report_render_student_page($pdf,$con,'student-b','batch','2027','1','class',$options);
verify_cbe_db(strpos($pdf->Output('S'),'Incomplete') !== false, 'Incomplete PDF does not print a final grade');
// Legacy calculation and column layout remain unchanged even with CBE records present.
mysqli_query($con,"INSERT INTO tblsubjectassignment VALUES ('legacy','classification','batch','class','1','2026-01-01')");
mysqli_query($con,"INSERT INTO tblmark VALUES ('old-class','legacy','student-a','Class Score',20,30,'active'),('old-exam','legacy','student-a','Exam Score',40,70,'active')");
class CbeTestLegacyPosition {
    function setPosition(...$args){}
    function getPosition(){ return '1st'; }
    function setClassPosition(...$args){}
    function getClassPosition(){ return '1st'; }
    function getClassCount(){ return 1; }
}
$options['position_obj'] = new CbeTestLegacyPosition();
$options['class_position_obj'] = new CbeTestLegacyPosition();
$options['scope_meta']['academic_year_label'] = '2026';
$pdf = new FPDF(); $pdf->SetCompression(false);
tr_terminal_report_render_student_page($pdf,$con,'student-a','batch','2026','1','class',$options);
$bytes = $pdf->Output('S');
verify_cbe_db(strpos($bytes,'CLASS SCORE') !== false && strpos($bytes,'MID/22.5') === false, 'Legacy PDF keeps old columns');
verify_cbe_db(strpos($bytes,'(C4)') !== false && strpos($bytes,'(60)') !== false, 'Legacy 60 stays C4, not the new B3');
mysqli_query($con,"DELETE FROM tblmark WHERE assignmentid='assignment'");
$n=0;
foreach(cbe_assessment_components() as $type=>$meta){
    $max = array(30,20,40,30,200)[$n]; $raw = $max * .8; $n++;
    $type = mysqli_real_escape_string($con,$type);
    foreach(array('student-a','student-b') as $uid){
        $id = 'dynamic-'.$uid.'-'.$n;
        mysqli_query($con,"INSERT INTO tblmark VALUES ('$id','assignment','$uid','$type',0,0,'active')");
        mysqli_query($con,"INSERT INTO tblcbeimportaudit VALUES ('$id',$raw,$max,0)");
    }
}
mysqli_begin_transaction($con);
cbe_sync_weighted_marks($con,'assignment','student-a');
cbe_sync_weighted_marks($con,'assignment','student-b');
mysqli_commit($con);
$dynamic = cbe_fetch_assignment_result($con,'assignment','student-a');
verify_cbe_db($dynamic['class_score'] === 48.0 && $dynamic['total_score'] === 80.0, 'Raw audit maxima drive results');
$saved = mysqli_fetch_assoc(mysqli_query($con,"SELECT SUM(mark) total FROM tblmark WHERE assignmentid='assignment' AND userid='student-a'"));
verify_cbe_db(abs((float)$saved['total'] - 80) < .00001, 'Stored weighted marks remain consistent');
$ranks=cbe_cohort_positions($con,'batch','2027','1','class',true);
verify_cbe_db($ranks['student-a']['position'] === 1 && $ranks['student-b']['position'] === 1, 'Dynamic ranking uses validated raw scores');
$options['scope_meta']['academic_year_label']='2027';
$pdf=new FPDF(); $pdf->SetCompression(false);
tr_terminal_report_render_student_page($pdf,$con,'student-a','batch','2027','1','class',$options);
$bytes=$pdf->Output('S');
verify_cbe_db(strpos($bytes,'(24/30)') !== false && strpos($bytes,'(48)') !== false && strpos($bytes,'(4.0)') !== false, 'PDF displays actual raw maximum, combined CA and GPA');
mysqli_begin_transaction($con);
mysqli_query($con,"DELETE FROM tblmark WHERE markid='dynamic-student-a-4'");
cbe_sync_weighted_marks($con,'assignment','student-a');
$partial=cbe_fetch_assignment_result($con,'assignment','student-a');
verify_cbe_db(!$partial['complete'] && $partial['class_score'] === null && $partial['grade_points'] === null, 'Partial imports cannot publish CA or GPA');
$pending=mysqli_fetch_assoc(mysqli_query($con,"SELECT SUM(mark) total FROM tblmark WHERE assignmentid='assignment' AND userid='student-a' AND testtype!='End-of-Term Examination'"));
verify_cbe_db((float)$pending['total'] === 0.0, 'Partial CA contributions are unpublished');
mysqli_rollback($con);
verify_cbe_db(cbe_fetch_assignment_result($con,'assignment','student-a')['total_score'] === 80.0, 'Rollback preserves complete result');
mysqli_begin_transaction($con);
mysqli_query($con,"DELETE FROM tblcbeimportaudit WHERE markid='dynamic-student-a-5'");
$blocked=false;
try{ cbe_sync_weighted_marks($con,'assignment','student-a'); }catch(DomainException $e){ $blocked=true; }
verify_cbe_db($blocked, 'Cannot combine new maxima with an unaudited older component');
mysqli_rollback($con);
echo "Passed $checks temporary-database and PDF checks. No persistent records changed.\n";
