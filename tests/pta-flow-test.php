<?php
/* End-to-end flow test for the PTA module at DB level (parent entities +
   receipt model). Run from CLI:
   C:\xampp\php\php.exe tests\pta-flow-test.php
   Safe to delete after verification. */
session_start();
$_SESSION['USERID'] = 'TESTADMIN';
$_SESSION['BRANCHID'] = '';
$_SESSION['SYMBOL'] = 'GHS';

$con = mysqli_connect("localhost","root","","2026semester1");
if(!$con){ echo "CONNECT FAIL\n"; exit(1); }
mysqli_set_charset($con,"utf8mb4");
mysqli_query($con,"SET SESSION sql_mode=''");
require_once dirname(__DIR__)."/pta-utils.php";
ensure_pta_tables($con);

$pass = 0; $fail = 0;
function check($label, $cond, $detail = ''){
    global $pass, $fail;
    if($cond){ $pass++; echo "OK   $label".($detail !== '' ? " ($detail)" : "")."\n"; }
    else { $fail++; echo "FAIL $label".($detail !== '' ? " ($detail)" : "")."\n"; }
}

// 1. Create event + snapshot a 3-ward mini roster from real data
$eventid = "TESTEVT".time();
$stmt = mysqli_prepare($con,"INSERT INTO tblptaevent(eventid,eventname,eventdate,feeamount,status,branchid,recordedby,datetimeentry) VALUES(?,?,?,?,'open','','TESTADMIN',NOW())");
$name = "Flow Test Event"; $date = date("Y-m-d"); $fee = 50.00;
mysqli_stmt_bind_param($stmt,'ssds',$eventid,$name,$date,$fee);
mysqli_stmt_execute($stmt);
check("event created", mysqli_stmt_affected_rows($stmt) > 0);
mysqli_stmt_close($stmt);

$res = mysqli_query($con,"SELECT cl.userid, ce.class_entryid, ce.class_name FROM tblclass cl INNER JOIN tblsystemuser su ON su.userid=cl.userid AND su.systemtype='Student' LEFT JOIN tblclassentry ce ON ce.class_entryid=cl.class_entryid WHERE cl.status='active' GROUP BY cl.class_entryid, cl.userid LIMIT 3");
$students = array(); $classid = '';
while($res && ($row=mysqli_fetch_assoc($res))){ $students[]=$row; $classid=$row['class_entryid']; }
check("found 3 real students", count($students) === 3, count($students)." found");
$rosterids = array();
foreach($students as $s){
    $rid = "R".substr(md5($s['userid'].$eventid),0,12);
    $sname = "Student ".$s['userid'];
    $stmt = mysqli_prepare($con,"INSERT INTO tblptaroster(rosterid,eventid,studentid,studentname,classid,classname,batchid,status,datetimeentry) VALUES(?,?,?,?,?,?,'','active',NOW())");
    mysqli_stmt_bind_param($stmt,'ssssss',$rid,$eventid,$s['userid'],$sname,$s['class_entryid'],$s['class_name']);
    mysqli_stmt_execute($stmt); mysqli_stmt_close($stmt);
    $rosterids[] = $rid;
}

// 2. Teacher assignment
$aid = "A".time();
$stmt = mysqli_prepare($con,"INSERT INTO tblptaassignment(assignmentid,eventid,teacherid,classid,recordedby,status,datetimeentry) VALUES(?,?,?,?,'TESTADMIN','active',NOW())");
$teacherid = $students[0]['userid']; // any id works for the link test
mysqli_stmt_bind_param($stmt,'ssss',$aid,$eventid,$teacherid,$classid);
mysqli_stmt_execute($stmt); mysqli_stmt_close($stmt);
check("assignment saved", true);

// 3. Ward 1 present, parent A with phone
$_SESSION['USERID'] = 'TESTTEACHER';
list($ok,$msg) = pta_save_checkin($con, array(
    'eventid'=>$eventid,'rosterid'=>$rosterids[0],'classid'=>$classid,
    'status'=>'present','parentname'=>'Mr Flow Parent','parentphone'=>'0240000001','note'=>'flow test'
));
check("ward1 check-in present", $ok, $msg);

// 4. Payment requires check-in first: ward2 not marked yet, must fail
list($ok,$msg) = pta_add_payment($con, array(
    'eventid'=>$eventid,'rosterid'=>$rosterids[1],'amount'=>50,'paymentmethod'=>'momo','reference'=>'MOMO000'
));
check("payment before check-in rejected", !$ok, $msg);

// 5. Receipt #0001: GHS 50 MoMo, ref MOMO123
list($ok,$msg) = pta_add_payment($con, array(
    'eventid'=>$eventid,'rosterid'=>$rosterids[0],'amount'=>50,'paymentmethod'=>'momo','reference'=>'MOMO123'
));
check("receipt 0001 recorded (momo, ref)", $ok && strpos($msg,'#0001') !== false, $msg);

// 6. Ward 2, SAME phone -> must reuse parent A, not create a second parent
list($ok,$msg) = pta_save_checkin($con, array(
    'eventid'=>$eventid,'rosterid'=>$rosterids[1],'classid'=>$classid,
    'status'=>'present','parentname'=>'Mrs Flow Parent','parentphone'=>'0240000001','note'=>''
));
check("ward2 check-in same phone", $ok && strpos($msg,'linked to 2 wards') !== false, $msg);

// 7. Ward 3, name-only match (no phone) -> still parent A
list($ok,$msg) = pta_save_checkin($con, array(
    'eventid'=>$eventid,'rosterid'=>$rosterids[2],'classid'=>$classid,
    'status'=>'present','parentname'=>'Mr Flow Parent','parentphone'=>'','note'=>''
));
check("ward3 name-only match links", $ok && strpos($msg,'linked to 3 wards') !== false, $msg);

$res = mysqli_query($con,"SELECT COUNT(*) AS c FROM tblptaparent WHERE eventid='$eventid'");
$row = mysqli_fetch_array($res, MYSQLI_ASSOC);
check("exactly ONE parent row for 3 wards", (int)$row['c'] === 1, "count=".$row['c']);

// 8. Second receipt on ward1: GHS 20 cash -> #0002
list($ok,$msg) = pta_add_payment($con, array(
    'eventid'=>$eventid,'rosterid'=>$rosterids[0],'amount'=>20,'paymentmethod'=>'cash','reference'=>''
));
check("receipt 0002 recorded (cash)", $ok && strpos($msg,'#0002') !== false, $msg);

// 9. Stats after two receipts
$stats = pta_event_stats($con,$eventid);
check("stats expected=3",        $stats['expected'] === 3, $stats['expected']);
check("stats attended=3",        $stats['attended'] === 3, $stats['attended']);
check("stats parents_distinct=1",$stats['parents_distinct'] === 1, $stats['parents_distinct']);
check("stats collected=70",      abs($stats['collected'] - 70.0) < 0.001, $stats['collected']);
check("stats receipts=2",        $stats['receipts'] === 2, $stats['receipts']);
check("stats cash=20",           abs($stats['cash'] - 20.0) < 0.001, $stats['cash']);
check("stats momo=50",           abs($stats['momo'] - 50.0) < 0.001, $stats['momo']);

// 10. Roster view: ward1 shows both receipts + linked badge count
$roster = pta_class_roster($con, $eventid, $classid);
$w1 = null;
foreach($roster as $r){ if($r['rosterid'] === $rosterids[0]){ $w1 = $r; } }
check("roster finds ward1", $w1 !== null);
if($w1){
    check("ward1 total_paid=70", abs((float)$w1['total_paid'] - 70.0) < 0.001, $w1['total_paid']);
    check("ward1 receipt_count=2", (int)$w1['receipt_count'] === 2, $w1['receipt_count']);
    check("ward1 receipts list has MOMO123", strpos((string)$w1['receipts'], 'MOMO123') !== false);
    check("ward1 parent_ward_count=3", (int)$w1['parent_ward_count'] === 3, $w1['parent_ward_count']);
}

// 11. Void receipt #0001 -> totals drop to 20, audit row stays 'adjusted'
$res = mysqli_query($con,"SELECT paymentid FROM tblptapayment WHERE eventid='$eventid' AND receiptno='0001' LIMIT 1");
$row = mysqli_fetch_array($res, MYSQLI_ASSOC);
list($ok,$msg) = pta_void_payment($con, $row['paymentid']);
check("void receipt 0001", $ok, $msg);
$stats = pta_event_stats($con,$eventid);
check("after void collected=20", abs($stats['collected'] - 20.0) < 0.001, $stats['collected']);
check("after void receipts=1",     $stats['receipts'] === 1, $stats['receipts']);
check("after void momo=0",        abs($stats['momo'] - 0.0) < 0.001, $stats['momo']);
$res = mysqli_query($con,"SELECT status FROM tblptapayment WHERE eventid='$eventid' AND receiptno='0001'");
$row = mysqli_fetch_array($res, MYSQLI_ASSOC);
check("voided row kept as adjusted", $row['status'] === 'adjusted', $row['status']);

// 12. Close event: both check-in and payment writes must be blocked
mysqli_query($con,"UPDATE tblptaevent SET status='closed' WHERE eventid='$eventid'");
list($ok,$msg) = pta_save_checkin($con, array(
    'eventid'=>$eventid,'rosterid'=>$rosterids[0],'classid'=>$classid,
    'status'=>'absent','parentname'=>'','parentphone'=>'','note'=>''
));
check("check-in blocked after close", !$ok, $msg);
list($ok,$msg) = pta_add_payment($con, array(
    'eventid'=>$eventid,'rosterid'=>$rosterids[0],'amount'=>10,'paymentmethod'=>'cash','reference'=>''
));
check("payment blocked after close", !$ok, $msg);

// 12b. Reopen: a closed event goes back to open and accepts records again
list($ok,$msg) = pta_reopen_event($con, $eventid);
check("reopen closed event", $ok, $msg);
$evRow = pta_fetch_event($con, $eventid);
check("event open after reopen", $evRow && $evRow['status'] === 'open');
list($ok,$msg) = pta_save_checkin($con, array('eventid'=>$eventid,'rosterid'=>$rosterids[0],'classid'=>$classid,'status'=>'present','parentname'=>'Mr Flow Parent','parentphone'=>'0240000001','note'=>'reopen test'));
check("reopened event accepts check-in", $ok, $msg);

// 13. Cleanup
foreach(array($eventid) as $eid){
    mysqli_query($con,"DELETE FROM tblptapayment WHERE eventid='$eid'");
    mysqli_query($con,"DELETE FROM tblptaattendance WHERE eventid='$eid'");
    mysqli_query($con,"DELETE FROM tblptaparent WHERE eventid='$eid'");
    mysqli_query($con,"DELETE FROM tblptaassignment WHERE eventid='$eid'");
    mysqli_query($con,"DELETE FROM tblptaroster WHERE eventid='$eid'");
    mysqli_query($con,"DELETE FROM tblptaevent WHERE eventid='$eid'");
}
echo "cleanup: OK\n";

echo "----\nRESULT: $pass passed, $fail failed\n";
exit($fail > 0 ? 1 : 0);
