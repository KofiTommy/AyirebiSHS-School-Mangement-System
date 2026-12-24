<?php
/**
 * pta-utils.php — Shared library for the PTA Registration & Payment module.
 *
 * Provides:
 *  - ensure_pta_tables($con)            Auto-creates module tables + migrates columns.
 *  - pta_esc($value)                    HTML escaping.
 *  - pta_money($amount)                 Currency formatting using the session symbol.
 *  - pta_new_id($con)                   Unique row IDs in the house style.
 *  - pta_is_admin_user()                Session-based admin/manager check.
 *  - pta_fetch_event($con, $eventid)    Single event row or null.
 *  - pta_open_event($con)               The currently open event row or null.
 *  - pta_event_classes($con, $id)       Distinct classes in a roster with stats.
 *  - pta_class_roster($con, $id, $c)    Roster rows with attendance + receipts joined.
 *  - pta_teacher_classes($con, $id, $t)  Classes assigned to a teacher for an event.
 *  - pta_event_stats($con, $eventid)    Headline counters, distinct parents, revenue.
 *  - pta_save_checkin($con, $data)      Attendance + parent link (no money).
 *  - pta_add_payment($con, $data)       Record an individual receipt.
 *  - pta_void_payment($con, $paymentid) Void a receipt (keeps the audit trail).
 *  - pta_teacher_label($con, $userid)   Display name for a user id.
 *
 * Data model notes:
 *  - tblptaparent holds one row per DISTINCT parent per event, matched by phone
 *    (or name when no phone is given). Attendance rows link to it, so a parent
 *    with several wards is counted once.
 *  - tblptapayment is a receipt journal: multiple active receipts per family are
 *    allowed, each with a sequential receipt number. Corrections void a receipt
 *    (status='adjusted') rather than deleting it.
 */

if(!function_exists('ensure_pta_tables')){
function ensure_pta_tables($con){
    $tables = array(
        "CREATE TABLE IF NOT EXISTS `tblptaevent` (
          `eventid` varchar(40) NOT NULL,
          `eventname` varchar(120) NOT NULL,
          `eventdate` date NOT NULL,
          `feeamount` decimal(10,2) NOT NULL DEFAULT 0.00,
          `status` varchar(20) NOT NULL DEFAULT 'upcoming',
          `branchid` varchar(30) NOT NULL,
          `recordedby` varchar(30) NOT NULL,
          `datetimeentry` datetime NOT NULL,
          PRIMARY KEY (`eventid`),
          KEY `idx_ptaevent_status` (`status`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
        "CREATE TABLE IF NOT EXISTS `tblptaroster` (
          `rosterid` varchar(40) NOT NULL,
          `eventid` varchar(40) NOT NULL,
          `studentid` varchar(30) NOT NULL,
          `studentname` varchar(140) NOT NULL,
          `classid` varchar(40) NOT NULL,
          `classname` varchar(80) NOT NULL,
          `batchid` varchar(30) NOT NULL,
          `status` varchar(20) NOT NULL DEFAULT 'active',
          `datetimeentry` datetime NOT NULL,
          PRIMARY KEY (`rosterid`),
          KEY `idx_ptaroster_event` (`eventid`),
          KEY `idx_ptaroster_event_class` (`eventid`,`classid`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
        "CREATE TABLE IF NOT EXISTS `tblptaassignment` (
          `assignmentid` varchar(40) NOT NULL,
          `eventid` varchar(40) NOT NULL,
          `teacherid` varchar(30) NOT NULL,
          `classid` varchar(40) NOT NULL,
          `recordedby` varchar(30) NOT NULL,
          `status` varchar(20) NOT NULL DEFAULT 'active',
          `datetimeentry` datetime NOT NULL,
          PRIMARY KEY (`assignmentid`),
          KEY `idx_ptaassignment_event` (`eventid`),
          KEY `idx_ptaassignment_teacher` (`teacherid`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
        "CREATE TABLE IF NOT EXISTS `tblptaparent` (
          `parentid` varchar(40) NOT NULL,
          `eventid` varchar(40) NOT NULL,
          `parentname` varchar(140) NOT NULL,
          `parentphone` varchar(30) DEFAULT NULL,
          `created` datetime NOT NULL,
          `recordedby` varchar(30) NOT NULL,
          PRIMARY KEY (`parentid`),
          KEY `idx_ptaparent_event` (`eventid`),
          KEY `idx_ptaparent_event_phone` (`eventid`,`parentphone`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
        "CREATE TABLE IF NOT EXISTS `tblptaattendance` (
          `attendanceid` varchar(40) NOT NULL,
          `eventid` varchar(40) NOT NULL,
          `rosterid` varchar(40) NOT NULL,
          `classid` varchar(40) NOT NULL,
          `teacherid` varchar(30) NOT NULL,
          `parentid` varchar(40) DEFAULT NULL,
          `parentname` varchar(140) DEFAULT NULL,
          `parentphone` varchar(30) DEFAULT NULL,
          `status` varchar(10) NOT NULL DEFAULT 'present',
          `checkintime` datetime DEFAULT NULL,
          `recordedby` varchar(30) NOT NULL,
          `note` varchar(255) DEFAULT NULL,
          `lastmodified` datetime DEFAULT NULL,
          PRIMARY KEY (`attendanceid`),
          UNIQUE KEY `uq_ptaattendance_roster` (`eventid`,`rosterid`),
          KEY `idx_ptaattendance_event_class` (`eventid`,`classid`),
          KEY `idx_ptaattendance_parent` (`parentid`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
        "CREATE TABLE IF NOT EXISTS `tblptapayment` (
          `paymentid` varchar(40) NOT NULL,
          `eventid` varchar(40) NOT NULL,
          `attendanceid` varchar(40) NOT NULL,
          `receiptno` varchar(30) DEFAULT NULL,
          `amount` decimal(10,2) NOT NULL DEFAULT 0.00,
          `paymentmethod` varchar(20) NOT NULL DEFAULT 'cash',
          `reference` varchar(60) DEFAULT NULL,
          `note` varchar(255) DEFAULT NULL,
          `recordedby` varchar(30) NOT NULL,
          `paymenttime` datetime NOT NULL,
          `status` varchar(20) NOT NULL DEFAULT 'active',
          PRIMARY KEY (`paymentid`),
          KEY `idx_ptapayment_event` (`eventid`),
          KEY `idx_ptapayment_attendance` (`attendanceid`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
    );
    foreach($tables as $sql){
        @mysqli_query($con, $sql);
    }
    // Migrations for installs that predate these columns.
    $col = @mysqli_query($con, "SHOW COLUMNS FROM tblptaattendance LIKE 'parentid'");
    if($col && mysqli_num_rows($col) === 0){
        @mysqli_query($con, "ALTER TABLE tblptaattendance ADD COLUMN parentid varchar(40) DEFAULT NULL AFTER teacherid, ADD KEY idx_ptaattendance_parent (parentid)");
    }
    $col = @mysqli_query($con, "SHOW COLUMNS FROM tblptapayment LIKE 'receiptno'");
    if($col && mysqli_num_rows($col) === 0){
        @mysqli_query($con, "ALTER TABLE tblptapayment ADD COLUMN receiptno varchar(30) DEFAULT NULL AFTER attendanceid");
    }
    $col = @mysqli_query($con, "SHOW COLUMNS FROM tblptapayment LIKE 'reference'");
    if($col && mysqli_num_rows($col) === 0){
        @mysqli_query($con, "ALTER TABLE tblptapayment ADD COLUMN reference varchar(60) DEFAULT NULL AFTER paymentmethod");
    }
}
}

/**
 * Reopen an event (from 'closed' back to 'open', or kick 'upcoming' to 'open').
 * All existing records are preserved; closing and reopening never deletes data.
 * Returns array(ok, message).
 */
if(!function_exists('pta_reopen_event')){
function pta_reopen_event($con, $eventid){
    $eventid = trim((string)$eventid);
    if($eventid === ''){
        return array(false, 'Missing event reference.');
    }
    $eventidEsc = mysqli_real_escape_string($con, $eventid);
    $res = mysqli_query($con, "SELECT status FROM tblptaevent WHERE eventid='$eventidEsc' LIMIT 1");
    if(!$res || !($row = mysqli_fetch_array($res, MYSQLI_ASSOC))){
        return array(false, 'Event not found.');
    }
    mysqli_query($con, "UPDATE tblptaevent SET status='open' WHERE eventid='$eventidEsc'");
    return array(true, 'Event is now OPEN. Teachers can check in and record payments again.');
}
}

if(!function_exists('pta_esc')){
function pta_esc($value){
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}
}

if(!function_exists('pta_money')){
function pta_money($amount){
    $symbol = isset($_SESSION['SYMBOL']) && trim((string)$_SESSION['SYMBOL']) !== '' ? trim((string)$_SESSION['SYMBOL']) : 'GHS';
    return $symbol.' '.number_format((float)$amount, 2);
}
}

if(!function_exists('pta_new_id')){
function pta_new_id($con){
    $initials = '';
    $branchId = isset($_SESSION['BRANCHID']) ? (string)$_SESSION['BRANCHID'] : '';
    if($branchId !== ''){
        $branchIdEsc = mysqli_real_escape_string($con, $branchId);
        $res = @mysqli_query($con, "SELECT initials FROM tblbranch WHERE branchid='$branchIdEsc' LIMIT 1");
        if($res && ($row = mysqli_fetch_array($res, MYSQLI_ASSOC))){
            $initials = (string)$row['initials'];
        }
    }
    return $initials.date('YmdHis').'_'.substr(str_shuffle('abcdefghijklmnopqrstuvwxyzABCDEFGHIJKLMNOPQRSTUVWXYZ0123456789'), 0, 10);
}
}

if(!function_exists('pta_is_admin_user')){
function pta_is_admin_user(){
    if(!isset($_SESSION['ACCESSLEVEL'], $_SESSION['SYSTEMTYPE'])){
        return false;
    }
    if($_SESSION['ACCESSLEVEL'] === 'administrator' && in_array($_SESSION['SYSTEMTYPE'], array('normal_user','super_user'), true)){
        return true;
    }
    return in_array($_SESSION['SYSTEMTYPE'], array('Headmaster','AssistantHeadAdministration','Bursar'), true);
}
}

if(!function_exists('pta_fetch_event')){
function pta_fetch_event($con, $eventid){
    $eventid = mysqli_real_escape_string($con, (string)$eventid);
    $res = mysqli_query($con, "SELECT * FROM tblptaevent WHERE eventid='$eventid' LIMIT 1");
    if($res && ($row = mysqli_fetch_array($res, MYSQLI_ASSOC))){
        return $row;
    }
    return null;
}
}

if(!function_exists('pta_open_event')){
function pta_open_event($con){
    $res = mysqli_query($con, "SELECT * FROM tblptaevent WHERE status='open' ORDER BY datetimeentry DESC LIMIT 1");
    if($res && ($row = mysqli_fetch_array($res, MYSQLI_ASSOC))){
        return $row;
    }
    return null;
}
}

if(!function_exists('pta_event_classes')){
function pta_event_classes($con, $eventid){
    $eventid = mysqli_real_escape_string($con, (string)$eventid);
    $sql = "SELECT r.classid, r.classname,
                COUNT(*) AS total_students,
                SUM(CASE WHEN a.status='present' THEN 1 ELSE 0 END) AS attended,
                SUM(CASE WHEN a.status='absent' THEN 1 ELSE 0 END) AS absent,
                COALESCE(SUM(CASE WHEN p.status='active' THEN p.amount ELSE 0 END),0) AS collected
            FROM tblptaroster r
            LEFT JOIN tblptaattendance a ON a.rosterid=r.rosterid
            LEFT JOIN tblptapayment p ON p.attendanceid=a.attendanceid
            WHERE r.eventid='$eventid' AND r.status='active'
            GROUP BY r.classid, r.classname
            ORDER BY r.classname ASC";
    $out = array();
    $res = mysqli_query($con, $sql);
    if($res){
        while($row = mysqli_fetch_array($res, MYSQLI_ASSOC)){
            $out[] = $row;
        }
    }
    return $out;
}
}

if(!function_exists('pta_class_roster')){
function pta_class_roster($con, $eventid, $classid){
    $eventid = mysqli_real_escape_string($con, (string)$eventid);
    $classid = mysqli_real_escape_string($con, (string)$classid);
    $sql = "SELECT r.rosterid, r.studentid, r.studentname, r.classname,
                a.attendanceid, a.status AS attend_status, a.checkintime, a.note, a.teacherid AS recorded_teacherid,
                a.parentid,
                p.parentname, p.parentphone,
                COALESCE(pay.total_paid,0) AS total_paid, COALESCE(pay.receipt_count,0) AS receipt_count,
                COALESCE(rc.receipts,'') AS receipts,
                (SELECT COUNT(*) FROM tblptaattendance pa
                    WHERE pa.parentid = a.parentid AND pa.parentid IS NOT NULL AND pa.status='present') AS parent_ward_count
            FROM tblptaroster r
            LEFT JOIN tblptaattendance a ON a.rosterid=r.rosterid
            LEFT JOIN tblptaparent p ON p.parentid=a.parentid
            LEFT JOIN (SELECT attendanceid, SUM(amount) AS total_paid, COUNT(*) AS receipt_count
                       FROM tblptapayment WHERE status='active' GROUP BY attendanceid) pay ON pay.attendanceid=a.attendanceid
            LEFT JOIN (SELECT attendanceid,
                          GROUP_CONCAT(CONCAT_WS('~', paymentid, COALESCE(receiptno,''), amount, paymentmethod, paymenttime, COALESCE(reference,'')) ORDER BY paymenttime SEPARATOR '|') AS receipts
                       FROM tblptapayment WHERE status='active' GROUP BY attendanceid) rc ON rc.attendanceid=a.attendanceid
            WHERE r.eventid='$eventid' AND r.classid='$classid' AND r.status='active'
            ORDER BY r.studentname ASC";
    $out = array();
    $res = mysqli_query($con, $sql);
    if($res){
        while($row = mysqli_fetch_array($res, MYSQLI_ASSOC)){
            $out[] = $row;
        }
    }
    return $out;
}
}

if(!function_exists('pta_teacher_classes')){
function pta_teacher_classes($con, $eventid, $teacherid){
    $eventid = mysqli_real_escape_string($con, (string)$eventid);
    $teacherid = mysqli_real_escape_string($con, (string)$teacherid);
    $sql = "SELECT a.classid,
                (SELECT classname FROM tblptaroster WHERE eventid='$eventid' AND classid=a.classid LIMIT 1) AS classname
            FROM tblptaassignment a
            WHERE a.eventid='$eventid' AND a.teacherid='$teacherid' AND a.status='active'
            GROUP BY a.classid
            ORDER BY classname ASC";
    $out = array();
    $res = mysqli_query($con, $sql);
    if($res){
        while($row = mysqli_fetch_array($res, MYSQLI_ASSOC)){
            $out[] = $row;
        }
    }
    return $out;
}
}

if(!function_exists('pta_event_stats')){
function pta_event_stats($con, $eventid){
    $eventid = mysqli_real_escape_string($con, (string)$eventid);
    $stats = array(
        'expected' => 0,
        'attended' => 0,
        'parents_distinct' => 0,
        'absent_marked' => 0,
        'unmarked' => 0,
        'collected' => 0.0,
        'receipts' => 0,
        'cash' => 0.0,
        'momo' => 0.0,
        'other' => 0.0,
    );
    $res = mysqli_query($con, "SELECT COUNT(*) AS c FROM tblptaroster WHERE eventid='$eventid' AND status='active'");
    if($res && ($row = mysqli_fetch_array($res, MYSQLI_ASSOC))){
        $stats['expected'] = (int)$row['c'];
    }
    $res = mysqli_query($con, "SELECT
            SUM(CASE WHEN status='present' THEN 1 ELSE 0 END) AS attended,
            SUM(CASE WHEN status='absent' THEN 1 ELSE 0 END) AS absent_marked,
            COUNT(DISTINCT CASE WHEN status='present' AND parentid IS NOT NULL AND parentid<>'' THEN parentid END) AS parents_distinct
        FROM tblptaattendance WHERE eventid='$eventid'");
    if($res && ($row = mysqli_fetch_array($res, MYSQLI_ASSOC))){
        $stats['attended'] = (int)$row['attended'];
        $stats['absent_marked'] = (int)$row['absent_marked'];
        $stats['parents_distinct'] = (int)$row['parents_distinct'];
    }
    $stats['unmarked'] = $stats['expected'] - $stats['attended'] - $stats['absent_marked'];
    if($stats['unmarked'] < 0){ $stats['unmarked'] = 0; }

    $res = mysqli_query($con, "SELECT paymentmethod, COUNT(*) AS receipt_count, SUM(amount) AS total
        FROM tblptapayment WHERE eventid='$eventid' AND status='active' GROUP BY paymentmethod");
    if($res){
        while($row = mysqli_fetch_array($res, MYSQLI_ASSOC)){
            $amount = (float)$row['total'];
            $stats['collected'] += $amount;
            $stats['receipts'] += (int)$row['receipt_count'];
            $method = strtolower((string)$row['paymentmethod']);
            if($method === 'cash'){
                $stats['cash'] += $amount;
            }elseif(in_array($method, array('momo','mobile money','mobile_money','mobilemoney'), true)){
                $stats['momo'] += $amount;
            }else{
                $stats['other'] += $amount;
            }
        }
    }
    return $stats;
}
}

if(!function_exists('pta_teacher_label')){
function pta_teacher_label($con, $userid){
    $userid = mysqli_real_escape_string($con, (string)$userid);
    $res = mysqli_query($con, "SELECT firstname, othernames, surname FROM tblsystemuser WHERE userid='$userid' LIMIT 1");
    if($res && ($row = mysqli_fetch_array($res, MYSQLI_ASSOC))){
        $name = trim($row['firstname'].' '.$row['othernames'].' '.$row['surname']);
        return $name !== '' ? $name : $userid;
    }
    return $userid;
}
}

if(!function_exists('pta_payment_methods')){
function pta_payment_methods(){
    return array('cash' => 'Cash', 'momo' => 'Mobile Money', 'other' => 'Other');
}
}

/**
 * Save (or correct) one ward's check-in. Money is NOT handled here —
 * use pta_add_payment() for receipts.
 * $data keys: eventid, rosterid, classid, status, parentname, parentphone, note
 * Returns array(ok, message).
 */
if(!function_exists('pta_save_checkin')){
function pta_save_checkin($con, $data){
    $eventid = trim((string)($data['eventid'] ?? ''));
    $rosterid = trim((string)($data['rosterid'] ?? ''));
    $classid = trim((string)($data['classid'] ?? ''));
    $status = in_array(($data['status'] ?? ''), array('present','absent'), true) ? $data['status'] : 'present';
    $parentname = trim((string)($data['parentname'] ?? ''));
    $parentphone = trim((string)($data['parentphone'] ?? ''));
    $note = trim((string)($data['note'] ?? ''));
    $userid = isset($_SESSION['USERID']) ? (string)$_SESSION['USERID'] : '';

    if($eventid === '' || $rosterid === ''){
        return array(false, 'Missing event or roster reference.');
    }
    $event = pta_fetch_event($con, $eventid);
    if(!$event){
        return array(false, 'Event not found.');
    }
    if($event['status'] !== 'open'){
        return array(false, 'This event is not open. Records are locked.');
    }

    $eventidEsc = mysqli_real_escape_string($con, $eventid);
    $rosteridEsc = mysqli_real_escape_string($con, $rosterid);

    // --- Resolve the parent: one row per distinct parent per event ---
    // Phone is the reliable key; fall back to an exact (case-insensitive)
    // name match only when no phone was given.
    $parentid = null;
    if($status === 'present' && ($parentname !== '' || $parentphone !== '')){
        if($parentphone !== ''){
            $stmt = mysqli_prepare($con, "SELECT parentid FROM tblptaparent WHERE eventid=? AND parentphone=? LIMIT 1");
            mysqli_stmt_bind_param($stmt, 'ss', $eventid, $parentphone);
        }else{
            $stmt = mysqli_prepare($con, "SELECT parentid FROM tblptaparent WHERE eventid=? AND LOWER(parentname)=LOWER(?) LIMIT 1");
            mysqli_stmt_bind_param($stmt, 'ss', $eventid, $parentname);
        }
        mysqli_stmt_execute($stmt);
        $pres = mysqli_stmt_get_result($stmt);
        if($pres && ($prow = mysqli_fetch_array($pres, MYSQLI_ASSOC))){
            $parentid = (string)$prow['parentid'];
        }
        mysqli_stmt_close($stmt);
        if($parentid === null){
            $parentid = pta_new_id($con);
            $stmt = mysqli_prepare($con, "INSERT INTO tblptaparent(parentid,eventid,parentname,parentphone,created,recordedby) VALUES(?,?,?,?,NOW(),?)");
            mysqli_stmt_bind_param($stmt, 'sssss', $parentid, $eventid, $parentname, $parentphone, $userid);
            if(!mysqli_stmt_execute($stmt)){
                mysqli_stmt_close($stmt);
                return array(false, 'Failed to record parent: '.mysqli_error($con));
            }
            mysqli_stmt_close($stmt);
        }
    }

    // --- Upsert attendance (one per ward per event) ---
    $attendanceid = null;
    $res = mysqli_query($con, "SELECT attendanceid FROM tblptaattendance WHERE eventid='$eventidEsc' AND rosterid='$rosteridEsc' LIMIT 1");
    if($res && ($row = mysqli_fetch_array($res, MYSQLI_ASSOC))){
        $attendanceid = (string)$row['attendanceid'];
    }

    if($attendanceid !== null){
        $stmt = mysqli_prepare($con, "UPDATE tblptaattendance SET status=?, parentname=?, parentphone=?, parentid=?, note=?, teacherid=?, recordedby=?, lastmodified=NOW() WHERE attendanceid=?");
        mysqli_stmt_bind_param($stmt, 'ssssssss', $status, $parentname, $parentphone, $parentid, $note, $userid, $userid, $attendanceid);
        if(!mysqli_stmt_execute($stmt)){
            return array(false, 'Failed to update attendance: '.mysqli_error($con));
        }
        mysqli_stmt_close($stmt);
    }else{
        $attendanceid = pta_new_id($con);
        $stmt = mysqli_prepare($con, "INSERT INTO tblptaattendance(attendanceid,eventid,rosterid,classid,teacherid,parentname,parentphone,parentid,status,checkintime,recordedby,note,lastmodified) VALUES(?,?,?,?,?,?,?,?,?,NOW(),?,?,NOW())");
        mysqli_stmt_bind_param($stmt, 'sssssssssss', $attendanceid, $eventid, $rosterid, $classid, $userid, $parentname, $parentphone, $parentid, $status, $userid, $note);
        if(!mysqli_stmt_execute($stmt)){
            return array(false, 'Failed to save attendance: '.mysqli_error($con));
        }
        mysqli_stmt_close($stmt);
    }

    $extra = '';
    if($parentid !== null){
        $res = mysqli_query($con, "SELECT COUNT(*) AS c FROM tblptaattendance WHERE eventid='$eventidEsc' AND parentid='".mysqli_real_escape_string($con, $parentid)."' AND status='present'");
        if($res && ($row = mysqli_fetch_array($res, MYSQLI_ASSOC)) && (int)$row['c'] > 1){
            $extra = ' This parent is now linked to '.(int)$row['c'].' wards.';
        }
    }

    return array(true, ($status === 'present' ? 'Check-in saved.' : 'Marked as absent.').$extra);
}
}

/**
 * Record an individual payment receipt for a ward's check-in.
 * $data keys: eventid, rosterid, amount, paymentmethod, reference, note
 * Returns array(ok, message).
 */
if(!function_exists('pta_add_payment')){
function pta_add_payment($con, $data){
    $eventid = trim((string)($data['eventid'] ?? ''));
    $rosterid = trim((string)($data['rosterid'] ?? ''));
    $amount = (float)($data['amount'] ?? 0);
    $paymentmethod = in_array(($data['paymentmethod'] ?? ''), array('cash','momo','other'), true) ? $data['paymentmethod'] : 'cash';
    $reference = trim((string)($data['reference'] ?? ''));
    $note = trim((string)($data['note'] ?? ''));
    $userid = isset($_SESSION['USERID']) ? (string)$_SESSION['USERID'] : '';

    if($eventid === '' || $rosterid === ''){
        return array(false, 'Missing event or roster reference.');
    }
    if($amount <= 0){
        return array(false, 'Enter an amount greater than zero.');
    }
    $event = pta_fetch_event($con, $eventid);
    if(!$event){
        return array(false, 'Event not found.');
    }
    if($event['status'] !== 'open'){
        return array(false, 'This event is not open. Records are locked.');
    }

    $eventidEsc = mysqli_real_escape_string($con, $eventid);
    $rosteridEsc = mysqli_real_escape_string($con, $rosterid);
    $res = mysqli_query($con, "SELECT attendanceid FROM tblptaattendance WHERE eventid='$eventidEsc' AND rosterid='$rosteridEsc' LIMIT 1");
    $attendanceid = null;
    if($res && ($row = mysqli_fetch_array($res, MYSQLI_ASSOC))){
        $attendanceid = (string)$row['attendanceid'];
    }
    if($attendanceid === null){
        return array(false, 'Mark the ward present first, then record the payment.');
    }

    // Sequential receipt number per event (counts voided ones too, so numbers never repeat).
    $receiptno = '0001';
    $res = mysqli_query($con, "SELECT COUNT(*) AS c FROM tblptapayment WHERE eventid='$eventidEsc'");
    if($res && ($row = mysqli_fetch_array($res, MYSQLI_ASSOC))){
        $receiptno = sprintf('%04d', (int)$row['c'] + 1);
    }

    $paymentid = pta_new_id($con);
    $stmt = mysqli_prepare($con, "INSERT INTO tblptapayment(paymentid,eventid,attendanceid,receiptno,amount,paymentmethod,reference,note,recordedby,paymenttime,status) VALUES(?,?,?,?,?,?,?,?,?,NOW(),'active')");
    mysqli_stmt_bind_param($stmt, 'ssssdssss', $paymentid, $eventid, $attendanceid, $receiptno, $amount, $paymentmethod, $reference, $note, $userid);
    if(!mysqli_stmt_execute($stmt)){
        return array(false, 'Failed to record payment: '.mysqli_error($con));
    }
    mysqli_stmt_close($stmt);

    $methods = pta_payment_methods();
    $methodLabel = isset($methods[$paymentmethod]) ? $methods[$paymentmethod] : $paymentmethod;
    return array(true, 'Receipt #'.$receiptno.' recorded — '.pta_money($amount).' ('.$methodLabel.').');
}
}

/**
 * Void a receipt (status='adjusted'). The row stays for the audit trail.
 * Only works while the event is open.
 */
if(!function_exists('pta_void_payment')){
function pta_void_payment($con, $paymentid){
    $paymentid = trim((string)$paymentid);
    if($paymentid === ''){
        return array(false, 'Missing receipt reference.');
    }
    $pidEsc = mysqli_real_escape_string($con, $paymentid);
    $res = mysqli_query($con, "SELECT p.eventid, p.receiptno, e.status FROM tblptapayment p INNER JOIN tblptaevent e ON e.eventid=p.eventid WHERE p.paymentid='$pidEsc' LIMIT 1");
    if(!$res || !($row = mysqli_fetch_array($res, MYSQLI_ASSOC))){
        return array(false, 'Receipt not found.');
    }
    if($row['status'] !== 'open'){
        return array(false, 'This event is not open. Records are locked.');
    }
    mysqli_query($con, "UPDATE tblptapayment SET status='adjusted' WHERE paymentid='$pidEsc' AND status='active'");
    $label = $row['receiptno'] !== null && $row['receiptno'] !== '' ? '#'.$row['receiptno'] : '';
    return array(true, 'Receipt '.$label.' voided.');
}
}
?>
