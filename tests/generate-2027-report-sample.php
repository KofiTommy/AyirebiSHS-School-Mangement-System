<?php
if(PHP_SAPI !== 'cli'){ http_response_code(404); exit; }
// Reuse connection-local synthetic fixtures; real school records remain untouched.
require __DIR__.'/assessment-2027-db.php';
mysqli_query($con,"UPDATE tblsystemuser SET firstname='Ama',othernames='',surname='Example' WHERE userid='student-a'");
mysqli_query($con,"UPDATE tblsystemuser SET firstname='Kojo',othernames='',surname='Example' WHERE userid='student-b'");
mysqli_query($con,"UPDATE tblclassentry SET class_name='SHS 2 - Sample Class'");
mysqli_query($con,"DELETE FROM tblmark");
mysqli_query($con,"DELETE FROM tblcbeimportaudit");
mysqli_query($con,"DELETE FROM tblsubjectassignment");
mysqli_query($con,"DELETE FROM tblsubjectclassification");
mysqli_query($con,"DELETE FROM tblsubject");
mysqli_query($con,"DELETE FROM tblstudentcourseregistration");
$sample = array(
    'English Language'=>array(34,48,16,32,74),
    'Core Mathematics'=>array(18,26,9,18,82),
    'Integrated Science'=>array(16,22,8,17,68),
    'Social Studies'=>array(19,27,9,18,85),
    'Geography'=>array(27,36,18,27,86),
    'Economics'=>array(15,21,7,16,66),
    'Government'=>array(17,24,8,18,79),
    'History'=>array(16,23,8,17,72)
);
$number=0;
foreach($sample as $name=>$scores){
    $maxima = $name === 'English Language' ? array(40,60,20,40,100) : ($name === 'Geography' ? array(30,40,20,30,100) : array(20,30,10,20,100));
    $id='sample-'.(++$number);
    $name=mysqli_real_escape_string($con,$name);
    mysqli_query($con,"INSERT INTO tblsubject VALUES ('$id','$name')");
    mysqli_query($con,"INSERT INTO tblsubjectclassification VALUES ('$id','$id','class')");
    mysqli_query($con,"INSERT INTO tblsubjectassignment VALUES ('$id','$id','batch','class','1','2027-01-01')");
    foreach(array('student-a','student-b') as $uid){
        mysqli_query($con,"INSERT INTO tblstudentcourseregistration VALUES ('$uid','$id','batch','class','2027','1','active')");
        $index=0;
        foreach(cbe_assessment_components() as $type=>$meta){
            $raw=$scores[$index]; $maximum=$maxima[$index++];
            if($uid==='student-b' && $number===1 && $type==='End-of-Term Examination'){ continue; }
            $mark=0;
            $type=mysqli_real_escape_string($con,$type); $weight=$meta['weight'];
            mysqli_query($con,"INSERT INTO tblmark VALUES ('$uid-$id-$index','$id','$uid','$type',$mark,$weight,'active')");
            mysqli_query($con,"INSERT INTO tblcbeimportaudit VALUES ('$uid-$id-$index',$raw,$maximum,0)");
        }
        cbe_sync_weighted_marks($con,$id,$uid);
    }
}
cbe_cohort_positions($con,'batch','2027','1','',true);
cbe_cohort_positions($con,'batch','2027','1','class',true);
$options['scope_meta']['academic_year_label']='2027';
$options['company_meta']['company_name']='AYIREBI SENIOR HIGH SCHOOL';
$options['company_meta']['address']='FICTIONAL STUDENT DATA - SAMPLE REPORT';
$options['company_meta']['location']='';
$pdf=new FPDF();
tr_terminal_report_render_student_page($pdf,$con,'student-a','batch','2027','1','class',$options);
tr_terminal_report_render_student_page($pdf,$con,'student-b','batch','2027','1','class',$options);
if(!is_dir(__DIR__.'/../samples')){ mkdir(__DIR__.'/../samples',0775,true); }
$pdf->Output('F',__DIR__.'/../samples/2027-semester-1-report.pdf');
echo "Created samples/2027-semester-1-report.pdf with complete and incomplete sample reports.\n";
