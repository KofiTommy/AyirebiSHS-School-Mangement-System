<?php
/* One-off DB verification for the PTA module. Run from CLI:
   C:\xampp\php\php.exe tests\pta-db-test.php
   Safe to delete after verification. */
$con = mysqli_connect("localhost","root","","2026semester1");
if(!$con){ echo "CONNECT FAIL: ".mysqli_connect_error()."\n"; exit(1); }
mysqli_set_charset($con,"utf8mb4");
mysqli_query($con,"SET SESSION sql_mode=''");

require_once dirname(__DIR__)."/pta-utils.php";
ensure_pta_tables($con);
echo "ensure_pta_tables: OK\n";

$tables = array("tblptaevent","tblptaroster","tblptaassignment","tblptaattendance","tblptapayment");
foreach($tables as $t){
    $r = mysqli_query($con,"SHOW TABLES LIKE '$t'");
    echo $t.": ".(mysqli_num_rows($r)>0 ? "created" : "MISSING")."\n";
}

$r = mysqli_query($con,"SELECT COUNT(*) c FROM tblsystemuser WHERE systemtype='Teacher' AND status='active'");
$row = mysqli_fetch_assoc($r);
echo "Active teachers: ".(int)$row['c']."\n";

$r = mysqli_query($con,"SELECT batchid,batch FROM tblbatch ORDER BY batch DESC LIMIT 3");
while($row=mysqli_fetch_assoc($r)){ echo "Batch: ".$row['batch']." (".$row['batchid'].")\n"; }

$r = mysqli_query($con,"SELECT cl.batchid, bh.batch, COUNT(*) c FROM tblclass cl INNER JOIN tblsystemuser su ON su.userid=cl.userid AND su.systemtype='Student' LEFT JOIN tblbatch bh ON bh.batchid=cl.batchid WHERE cl.status='active' GROUP BY cl.batchid, bh.batch ORDER BY c DESC LIMIT 3");
while($row=mysqli_fetch_assoc($r)){ echo "Roster source: batch ".$row['batch']." -> ".$row['c']." active students\n"; }

// Exercise the snapshot query exactly as pta-admin.php uses it
$batch = null;
$r = mysqli_query($con,"SELECT batchid FROM tblclass WHERE status='active' GROUP BY batchid ORDER BY COUNT(*) DESC LIMIT 1");
if($r && ($row=mysqli_fetch_assoc($r))){ $batch = $row['batchid']; }
if($batch){
    $b = mysqli_real_escape_string($con,$batch);
    $res = mysqli_query($con,"SELECT cl.userid, cl.class_entryid, ce.class_name FROM tblclass cl INNER JOIN tblsystemuser su ON su.userid=cl.userid AND su.systemtype='Student' LEFT JOIN tblclassentry ce ON ce.class_entryid=cl.class_entryid WHERE cl.batchid='$b' AND cl.status='active' LIMIT 5");
    $n = 0;
    while($res && mysqli_fetch_assoc($res)){ $n++; }
    echo "Snapshot query on $batch: returned rows (sample cap 5) = $n\n";
    $res = mysqli_query($con,"SELECT COUNT(*) c FROM tblclass cl INNER JOIN tblsystemuser su ON su.userid=cl.userid AND su.systemtype='Student' WHERE cl.batchid='$b' AND cl.status='active'");
    $row = mysqli_fetch_assoc($res);
    echo "Snapshot query on $batch: total = ".$row['c']."\n";
}
echo "DONE\n";
