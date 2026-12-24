<?php
/* Verify the three CSV export queries used by pta-admin.php. */
$con = mysqli_connect("localhost","root","","2026semester1");
mysqli_set_charset($con,"utf8mb4");
mysqli_query($con,"SET SESSION sql_mode=''");
require_once dirname(__DIR__)."/pta-utils.php";
ensure_pta_tables($con);

$eventid = "TESTEXP".time();
mysqli_query($con,"INSERT INTO tblptaevent(eventid,eventname,eventdate,feeamount,status,branchid,recordedby,datetimeentry) VALUES('$eventid','Export Test','".date("Y-m-d")."',50,'closed','','TEST',NOW())");
$roster1 = "RE1".time(); $roster2 = "RE2".time();
mysqli_query($con,"INSERT INTO tblptaroster(rosterid,eventid,studentid,studentname,classid,classname,batchid,status,datetimeentry) VALUES('$roster1','$eventid','S1','Ward One','C1','1 Test Class','','active',NOW())");
mysqli_query($con,"INSERT INTO tblptaroster(rosterid,eventid,studentid,studentname,classid,classname,batchid,status,datetimeentry) VALUES('$roster2','$eventid','S2','Ward Two','C1','1 Test Class','','active',NOW())");
$att1 = "AT1".time();
mysqli_query($con,"INSERT INTO tblptaattendance(attendanceid,eventid,rosterid,classid,teacherid,parentname,parentphone,status,checkintime,recordedby,note,lastmodified) VALUES('$att1','$eventid','$roster1','C1','T1','Parent One','0244',  'present',NOW(),'T1',NULL,NOW())");
mysqli_query($con,"INSERT INTO tblptapayment(paymentid,eventid,attendanceid,amount,paymentmethod,note,recordedby,paymenttime,status) VALUES('PY1".time()."','$eventid','$att1',50,'momo',NULL,'T1',NOW(),'active')");

// attended export
$res = mysqli_query($con,"SELECT r.classname, r.studentname, a.parentname, a.parentphone, a.checkintime, COALESCE(p.amount,0) AS amount, COALESCE(p.paymentmethod,'') AS method
    FROM tblptaroster r
    INNER JOIN tblptaattendance a ON a.rosterid=r.rosterid AND a.status='present'
    LEFT JOIN tblptapayment p ON p.attendanceid=a.attendanceid AND p.status='active'
    WHERE r.eventid='$eventid' ORDER BY r.classname ASC, r.studentname ASC");
echo "attended rows: ".mysqli_num_rows($res)."\n";
while($r=mysqli_fetch_assoc($res)){ echo "  ".$r['studentname']." | ".$r['parentname']." | ".$r['amount']." | ".$r['method']."\n"; }

// absent export
$res = mysqli_query($con,"SELECT r.classname, r.studentname,
        CASE WHEN a.status='absent' THEN 'Marked absent' ELSE 'No show (unmarked)' END AS st
    FROM tblptaroster r
    LEFT JOIN tblptaattendance a ON a.rosterid=r.rosterid
    WHERE r.eventid='$eventid' AND (a.attendanceid IS NULL OR a.status<>'present')
    ORDER BY r.classname ASC, r.studentname ASC");
echo "absent rows: ".mysqli_num_rows($res)."\n";
while($r=mysqli_fetch_assoc($res)){ echo "  ".$r['studentname']." | ".$r['st']."\n"; }

// payments export
$res = mysqli_query($con,"SELECT r.classname, r.studentname, a.parentname, p.amount, p.paymentmethod, p.paymenttime, p.recordedby
    FROM tblptapayment p
    INNER JOIN tblptaattendance a ON a.attendanceid=p.attendanceid
    INNER JOIN tblptaroster r ON r.rosterid=a.rosterid
    WHERE p.eventid='$eventid' AND p.status='active' ORDER BY p.paymenttime ASC");
echo "payments rows: ".mysqli_num_rows($res)."\n";
while($r=mysqli_fetch_assoc($res)){ echo "  ".$r['studentname']." | ".$r['amount']." | ".$r['paymentmethod']."\n"; }

mysqli_query($con,"DELETE FROM tblptapayment WHERE eventid='$eventid'");
mysqli_query($con,"DELETE FROM tblptaattendance WHERE eventid='$eventid'");
mysqli_query($con,"DELETE FROM tblptaroster WHERE eventid='$eventid'");
mysqli_query($con,"DELETE FROM tblptaevent WHERE eventid='$eventid'");
echo "cleanup OK\n";
