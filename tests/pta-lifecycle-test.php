<?php
/* Verifies the PTA module disappears from a teacher's view once the
   admin closes the event. Run: C:\xampp\php\php.exe tests\pta-lifecycle-test.php */
$con = mysqli_connect("localhost","root","","2026semester1");
mysqli_set_charset($con,"utf8mb4");
mysqli_query($con,"SET SESSION sql_mode=''");

$eventid = "LIFE".time();
mysqli_query($con,"INSERT INTO tblptaevent(eventid,eventname,eventdate,feeamount,status,branchid,recordedby,datetimeentry) VALUES('$eventid','Lifecycle Test','2026-11-20',50,'open','201911041056_4792459','TEST',NOW())");
mysqli_query($con,"INSERT INTO tblptaassignment(assignmentid,eventid,teacherid,classid,recordedby,status,datetimeentry) VALUES('LIFEA$eventid','$eventid','RDTEACHER2','C1','TEST','active',NOW())");

function pta_teacher_has_assignment($con, $eventid, $teacherid){
    $eventid = mysqli_real_escape_string($con, (string)$eventid);
    $teacherid = mysqli_real_escape_string($con, (string)$teacherid);
    $res = mysqli_query($con, "SELECT assignmentid FROM tblptaassignment WHERE eventid='$eventid' AND teacherid='$teacherid' AND status='active' LIMIT 1");
    return $res && mysqli_num_rows($res) > 0;
}

// --- OPEN state: teacher sees the event (mirrors pta-teacher.php selection) ---
$_GET = array('event' => $eventid);
$status = 'open';
$candidate_visible = ($status !== 'closed') && pta_teacher_has_assignment($con, $eventid, 'RDTEACHER2');
$menuRes = mysqli_query($con, "SELECT a.assignmentid FROM tblptaassignment a INNER JOIN tblptaevent e ON e.eventid=a.eventid WHERE a.teacherid='RDTEACHER2' AND a.status='active' AND e.status IN ('open','upcoming') LIMIT 1");
$menuVisible = $menuRes && mysqli_num_rows($menuRes) > 0;
echo "OPEN:  teacher page event visible = ".($candidate_visible ? "YES" : "NO")." | sidebar link = ".($menuVisible ? "YES" : "NO")."\n";

// --- CLOSE the event (admin action) ---
mysqli_query($con,"UPDATE tblptaevent SET status='closed' WHERE eventid='$eventid'");

// --- CLOSED state: mirrors the new logic ---
$status = 'closed';
$candidate_visible = ($status !== 'closed') && pta_teacher_has_assignment($con, $eventid, 'RDTEACHER2');
$menuRes = mysqli_query($con, "SELECT a.assignmentid FROM tblptaassignment a INNER JOIN tblptaevent e ON e.eventid=a.eventid WHERE a.teacherid='RDTEACHER2' AND a.status='active' AND e.status IN ('open','upcoming') LIMIT 1");
$menuVisible = $menuRes && mysqli_num_rows($menuRes) > 0;
echo "CLOSED: teacher page event visible = ".($candidate_visible ? "YES" : "NO")." | sidebar link = ".($menuVisible ? "YES" : "NO")."\n";

mysqli_query($con,"DELETE FROM tblptaassignment WHERE assignmentid='LIFEA$eventid'");
mysqli_query($con,"DELETE FROM tblptaevent WHERE eventid='$eventid'");
echo "cleaned\n";
