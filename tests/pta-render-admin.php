<?php
/* Renders pta-admin.php / pta-teacher.php with mocked sessions + demo data,
   saves HTML at site root for headless-Chrome screenshots.
   Delete this file, demo data (eventid RENDERDEMO*), and render-*.html after use.
   Run: C:\xampp\php\php.exe tests\pta-render-admin.php */
$con = mysqli_connect("localhost","root","","2026semester1");
mysqli_set_charset($con,"utf8mb4");
mysqli_query($con,"SET SESSION sql_mode=''");
require_once dirname(__DIR__)."/pta-utils.php";
ensure_pta_tables($con);

// ---------- clean previous render demo data ----------
$old = mysqli_query($con,"SELECT eventid FROM tblptaevent WHERE eventid LIKE 'RENDERDEMO%'");
while($old && ($o = mysqli_fetch_assoc($old))){
    $oid = mysqli_real_escape_string($con,$o['eventid']);
    mysqli_query($con,"DELETE FROM tblptapayment WHERE eventid='$oid'");
    mysqli_query($con,"DELETE FROM tblptaattendance WHERE eventid='$oid'");
    mysqli_query($con,"DELETE FROM tblptaparent WHERE eventid='$oid'");
    mysqli_query($con,"DELETE FROM tblptaassignment WHERE eventid='$oid'");
    mysqli_query($con,"DELETE FROM tblptaroster WHERE eventid='$oid'");
    mysqli_query($con,"DELETE FROM tblptaevent WHERE eventid='$oid'");
}

// ---------- demo data ----------
$eventid = "RENDERDEMO".time();
mysqli_query($con,"INSERT INTO tblptaevent(eventid,eventname,eventdate,feeamount,status,branchid,recordedby,datetimeentry) VALUES('$eventid','PTA Meeting - Term 1, 2026','".date("Y-m-d")."',50,'open','201911041056_4792459','RENDERDEV',NOW())");

// Parents: P2 (Comfort Tetteh) represents two wards in different classes.
$parents = array(
    'P1' => array('Akosua Adjei','0244123456'),
    'P2' => array('Comfort Tetteh','0555666777'),
    'P3' => array('Esther Darko','0243111222'),
);
foreach($parents as $pid => $p){
    mysqli_query($con,"INSERT INTO tblptaparent(parentid,eventid,parentname,parentphone,created,recordedby) VALUES('RD$pid$eventid','$eventid','{$p[0]}','{$p[1]}',NOW(),'RENDERDEV')");
}

// class, classname, student, parentkey, status, receipts(array of amount/method/ref) or null
$demo = array(
    array('C1','1 Business','Kwame Adjei Mansah','P1','present', array(array(50,'momo','MOMO998877'))),
    array('C1','1 Business','Ama Serwaa Boateng','',  'present', array(array(50,'cash',''))),
    array('C1','1 Business','Kofi Owusu Ansah','',  'present', null),
    array('C1','1 Business','Efua Nyarkoa Asante','', 'absent',  null),
    array('C2','1 Gen. Arts1','Daniel Kwame Tetteh','P2','present', array(array(40,'cash',''))),
    array('C2','1 Gen. Arts1','Abigail Nhyira Agyemang','P2','present', null),
    array('C3','1 Agric','Prince Kwabena Darko','P3','present', array(array(50,'momo','MOMO445566'))),
    array('C3','1 Agric','Maame Efua Cudjoe','',  '',        null),
);
$i = 0; $receiptNo = 0;
foreach($demo as $d){
    $i++;
    $rid = "RD".$eventid.$i;
    $stmt = mysqli_prepare($con,"INSERT INTO tblptaroster(rosterid,eventid,studentid,studentname,classid,classname,batchid,status,datetimeentry) VALUES(?,?,?,?,?,?,'1142nZJgh','active',NOW())");
    $sid = "RDSTU$i";
    mysqli_stmt_bind_param($stmt,'ssssss',$rid,$eventid,$sid,$d[2],$d[0],$d[1]);
    mysqli_stmt_execute($stmt); mysqli_stmt_close($stmt);

    if($d[4] !== ''){
        $aid = "RDATT".$eventid.$i;
        $parentid = $d[3] !== '' ? "RD{$d[3]}$eventid" : null;
        $pname = $d[3] !== '' ? $parents[$d[3]][0] : '';
        $pphone = $d[3] !== '' ? $parents[$d[3]][1] : '';
        $chk = ($d[4] === 'present') ? date("Y-m-d H:i:s", time()-3600) : NULL;
        $stmt = mysqli_prepare($con,"INSERT INTO tblptaattendance(attendanceid,eventid,rosterid,classid,teacherid,parentid,parentname,parentphone,status,checkintime,recordedby,note,lastmodified) VALUES(?,?,?,?,?,?,?,?,?,?,'RENDERDEV',NULL,NOW())");
        $t = "RDTEACHER";
        mysqli_stmt_bind_param($stmt,'ssssssssss',$aid,$eventid,$rid,$d[0],$t,$parentid,$pname,$pphone,$d[4],$chk);
        mysqli_stmt_execute($stmt); mysqli_stmt_close($stmt);
        if($d[5]){
            foreach($d[5] as $rc){
                $receiptNo++;
                $pid = "RDPAY".$eventid.$i."_".$receiptNo;
                $ref = $rc[2] !== '' ? "'".$rc[2]."'" : "NULL";
                mysqli_query($con,"INSERT INTO tblptapayment(paymentid,eventid,attendanceid,receiptno,amount,paymentmethod,reference,note,recordedby,paymenttime,status) VALUES('$pid','$eventid','$aid','".sprintf('%04d',$receiptNo)."',{$rc[0]},'{$rc[1]}',$ref,NULL,'RENDERDEV',NOW(),'active')");
            }
        }
    }
}
// assignments: one teacher for C1, one covering C2+C3
mysqli_query($con,"INSERT INTO tblptaassignment(assignmentid,eventid,teacherid,classid,recordedby,status,datetimeentry) VALUES('RDA1$eventid','$eventid','RDTEACHER1','C1','RENDERDEV','active',NOW())");
mysqli_query($con,"INSERT INTO tblptaassignment(assignmentid,eventid,teacherid,classid,recordedby,status,datetimeentry) VALUES('RDA2$eventid','$eventid','RDTEACHER2','C2','RENDERDEV','active',NOW())");
mysqli_query($con,"INSERT INTO tblptaassignment(assignmentid,eventid,teacherid,classid,recordedby,status,datetimeentry) VALUES('RDA3$eventid','$eventid','RDTEACHER2','C3','RENDERDEV','active',NOW())");

// ---------- render admin pages ----------
session_start();
$_SESSION['USERID'] = 'RENDERDEV';
$_SESSION['ACCESSLEVEL'] = 'administrator';
$_SESSION['SYSTEMTYPE'] = 'normal_user';
$_SESSION['BRANCHID'] = '201911041056_4792459';
$_SESSION['SYMBOL'] = 'GHS';
$_SESSION['Message'] = '';
$_SERVER['REQUEST_METHOD'] = 'GET';

function pta_render($page, $get, $out){
    $_SERVER['PHP_SELF'] = "/www.2026semester1.com/$page";
    $_GET = $get;
    ob_start();
    include dirname(__DIR__)."/$page";
    $html = ob_get_clean();
    file_put_contents(dirname(__DIR__)."/$out", $html);
    echo "$out: ".strlen($html)." bytes\n";
}

pta_render('pta-admin.php', array(), 'tests/render-admin-list.html');
pta_render('pta-admin.php', array('event'=>$eventid), 'tests/render-admin-overview.html');
pta_render('pta-admin.php', array('event'=>$eventid,'view'=>'class','class'=>'C2'), 'tests/render-admin-class.html');

// teacher view — RDTEACHER2 is assigned to C2 and C3
$_SESSION['ACCESSLEVEL'] = 'user';
$_SESSION['SYSTEMTYPE'] = 'Teacher';
$_SESSION['USERID'] = 'RDTEACHER2';
$_SESSION['FULLNAME'] = 'Ama Serwaa (Demo Teacher)';
pta_render('pta-teacher.php', array('event'=>$eventid,'class'=>'C2'), 'tests/render-teacher.html');

echo "EVENTID=$eventid\n";
