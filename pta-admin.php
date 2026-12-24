<?php
session_start();
$_SESSION['Message'] = "";
include("check-login.php");
include("dbstring.php");
include_once("pta-utils.php");
ensure_pta_tables($con);

if(!pta_is_admin_user()){
    header("location:".(function_exists('um_home_link_for_session') ? um_home_link_for_session() : 'index.php'));
    exit();
}

$__UserId = (string)$_SESSION['USERID'];

/* =========================================================
   CSV EXPORTS (must run before any HTML output)
   ========================================================= */
if(isset($_GET['export'], $_GET['event'])){
    $__EventId = mysqli_real_escape_string($con, (string)$_GET['event']);
    $__Event = pta_fetch_event($con, $__EventId);
    if(!$__Event){ exit('Event not found'); }
    $kind = (string)$_GET['export'];

    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="pta-'.$kind.'-'.$__EventId.'.csv"');
    $out = fopen('php://output', 'w');

    if($kind === 'attended'){
        fputcsv($out, array('Class','Ward','Parent Name','Parent Phone','Check-in Time','Total Paid','Receipts','Receipt Detail'));
        $res = mysqli_query($con, "SELECT r.classname, r.studentname, a.parentname, a.parentphone, a.checkintime,
                COALESCE(pay.total_paid,0) AS total_paid, COALESCE(pay.receipt_count,0) AS receipt_count,
                COALESCE(rc.detail,'') AS detail
            FROM tblptaroster r
            INNER JOIN tblptaattendance a ON a.rosterid=r.rosterid AND a.status='present'
            LEFT JOIN (SELECT attendanceid, SUM(amount) AS total_paid, COUNT(*) AS receipt_count FROM tblptapayment WHERE status='active' GROUP BY attendanceid) pay ON pay.attendanceid=a.attendanceid
            LEFT JOIN (SELECT attendanceid, GROUP_CONCAT(CONCAT(COALESCE(receiptno,''),':',amount,'(',paymentmethod,')',IF(COALESCE(reference,'')<>'',' ref ',''),COALESCE(reference,'')) ORDER BY paymenttime SEPARATOR '; ') AS detail FROM tblptapayment WHERE status='active' GROUP BY attendanceid) rc ON rc.attendanceid=a.attendanceid
            WHERE r.eventid='$__EventId'
            ORDER BY r.classname ASC, r.studentname ASC");
        while($res && ($row = mysqli_fetch_array($res, MYSQLI_ASSOC))){
            fputcsv($out, array($row['classname'], $row['studentname'], $row['parentname'], $row['parentphone'], $row['checkintime'], $row['total_paid'], $row['receipt_count'], $row['detail']));
        }
    }elseif($kind === 'absent'){
        fputcsv($out, array('Class','Ward','Status'));
        $res = mysqli_query($con, "SELECT r.classname, r.studentname,
                CASE WHEN a.status='absent' THEN 'Marked absent' ELSE 'No show (unmarked)' END AS st
            FROM tblptaroster r
            LEFT JOIN tblptaattendance a ON a.rosterid=r.rosterid
            WHERE r.eventid='$__EventId' AND (a.attendanceid IS NULL OR a.status<>'present')
            ORDER BY r.classname ASC, r.studentname ASC");
        while($res && ($row = mysqli_fetch_array($res, MYSQLI_ASSOC))){
            fputcsv($out, array($row['classname'], $row['studentname'], $row['st']));
        }
    }elseif($kind === 'payments'){
        fputcsv($out, array('Receipt No','Class','Ward','Parent Name','Amount','Method','Reference','Time','Recorded By'));
        $res = mysqli_query($con, "SELECT p.receiptno, r.classname, r.studentname, a.parentname, p.amount, p.paymentmethod, p.reference, p.paymenttime, p.recordedby
            FROM tblptapayment p
            INNER JOIN tblptaattendance a ON a.attendanceid=p.attendanceid
            INNER JOIN tblptaroster r ON r.rosterid=a.rosterid
            WHERE p.eventid='$__EventId' AND p.status='active'
            ORDER BY p.paymenttime ASC");
        while($res && ($row = mysqli_fetch_array($res, MYSQLI_ASSOC))){
            fputcsv($out, array($row['receiptno'], $row['classname'], $row['studentname'], $row['parentname'], $row['amount'], $row['paymentmethod'], $row['reference'], $row['paymenttime'], $row['recordedby']));
        }
    }
    fclose($out);
    exit();
}

/* =========================================================
   POST: create a new PTA event (+ roster snapshot)
   ========================================================= */
if(isset($_POST['create_pta_event'])){
    $__Name = trim((string)$_POST['eventname']);
    $__Date = trim((string)$_POST['eventdate']);
    $__Fee = (float)$_POST['feeamount'];
    $__BatchIds = isset($_POST['batchids']) && is_array($_POST['batchids']) ? $_POST['batchids'] : array();
    $__BatchIds = array_values(array_filter(array_map(function($b){ return trim((string)$b); }, $__BatchIds)));

    if($__Name === '' || $__Date === '' || empty($__BatchIds)){
        $_SESSION['Message'] = "<div style='color:red;text-align:center;background-color:white'>Please provide the event name, date, and at least one batch (academic year).</div>";
    }else{
        // Snapshot: every active student in the chosen batches, with their class name.
        // One event can cover several batches (e.g. Form 1, 2 and 3 cohorts) at once.
        $rosterRows = array();
        $seenStudents = array();
        foreach($__BatchIds as $__BatchId){
            $__BatchIdEsc = mysqli_real_escape_string($con, $__BatchId);
            $rosterSql = "SELECT cl.userid, cl.class_entryid, cl.batchid,
                    TRIM(CONCAT(su.firstname,' ',COALESCE(su.othernames,''),' ',su.surname)) AS studentname,
                    ce.class_name
                FROM tblclass cl
                INNER JOIN tblsystemuser su ON su.userid=cl.userid AND su.systemtype='Student'
                LEFT JOIN tblclassentry ce ON ce.class_entryid=cl.class_entryid
                WHERE cl.batchid='$__BatchIdEsc' AND cl.status='active'
                ORDER BY ce.class_name ASC, su.firstname ASC";
            $rosterRes = mysqli_query($con, $rosterSql);
            if($rosterRes){
                while($row = mysqli_fetch_array($rosterRes, MYSQLI_ASSOC)){
                    if(isset($seenStudents[$row['userid']])){
                        continue; // skip duplicates across overlapping batches
                    }
                    $seenStudents[$row['userid']] = true;
                    $rosterRows[] = $row;
                }
            }
        }
        if(empty($rosterRows)){
            $_SESSION['Message'] = "<div style='color:red;text-align:center;background-color:white'>No active students were found for that batch. Check the batch selection and try again.</div>";
        }else{
            $__EventId = pta_new_id($con);
            $stmt = mysqli_prepare($con, "INSERT INTO tblptaevent(eventid,eventname,eventdate,feeamount,status,branchid,recordedby,datetimeentry) VALUES(?,?,?,?,'upcoming',?,?,NOW())");
            $__BranchId = isset($_SESSION['BRANCHID']) ? (string)$_SESSION['BRANCHID'] : '';
            mysqli_stmt_bind_param($stmt, 'sssdss', $__EventId, $__Name, $__Date, $__Fee, $__BranchId, $__UserId);
            if(!mysqli_stmt_execute($stmt)){
                $_SESSION['Message'] = "<div style='color:red;text-align:center;background-color:white'>Failed to create event: ".mysqli_error($con)."</div>";
            }else{
                mysqli_stmt_close($stmt);
                $inserted = 0;
                $stmtR = mysqli_prepare($con, "INSERT INTO tblptaroster(rosterid,eventid,studentid,studentname,classid,classname,batchid,status,datetimeentry) VALUES(?,?,?,?,?,?,?,'active',NOW())");
                foreach($rosterRows as $row){
                    $__RosterId = pta_new_id($con);
                    $studentname = trim(preg_replace('/\s+/', ' ', (string)$row['studentname']));
                    mysqli_stmt_bind_param($stmtR, 'sssssss', $__RosterId, $__EventId, $row['userid'], $studentname, $row['class_entryid'], $row['class_name'], $row['batchid']);
                    if(mysqli_stmt_execute($stmtR)){ $inserted++; }
                }
                mysqli_stmt_close($stmtR);
                $_SESSION['Message'] = "<div style='color:green;text-align:center;background-color:white'>PTA event created with ".number_format($inserted)." wards from ".count($__BatchIds)." batch(es). Now assign teachers to classes.</div>";
                header("location:pta-admin.php?event=".urlencode($__EventId));
                exit();
            }
        }
    }
}

/* =========================================================
   POST: assign a teacher to a class for an event
   ========================================================= */
if(isset($_POST['assign_pta_teacher'])){
    $__EventId = trim((string)$_POST['eventid']);
    $__TeacherId = trim((string)$_POST['teacherid']);
    $__ClassId = trim((string)$_POST['classid']);

    if($__EventId === '' || $__TeacherId === '' || $__ClassId === ''){
        $_SESSION['Message'] = "<div style='color:red;text-align:center;background-color:white'>Please select a teacher and a class.</div>";
    }else{
        $__EventIdEsc = mysqli_real_escape_string($con, $__EventId);
        $__TeacherIdEsc = mysqli_real_escape_string($con, $__TeacherId);
        $__ClassIdEsc = mysqli_real_escape_string($con, $__ClassId);
        $dup = mysqli_query($con, "SELECT assignmentid FROM tblptaassignment WHERE eventid='$__EventIdEsc' AND teacherid='$__TeacherIdEsc' AND classid='$__ClassIdEsc' AND status='active' LIMIT 1");
        if($dup && mysqli_num_rows($dup) > 0){
            $_SESSION['Message'] = "<div style='color:red;text-align:center;background-color:white'>That teacher is already assigned to this class for this event.</div>";
        }else{
            $__AssignmentId = pta_new_id($con);
            $stmt = mysqli_prepare($con, "INSERT INTO tblptaassignment(assignmentid,eventid,teacherid,classid,recordedby,status,datetimeentry) VALUES(?,?,?,?,?,'active',NOW())");
            mysqli_stmt_bind_param($stmt, 'sssss', $__AssignmentId, $__EventId, $__TeacherId, $__ClassId, $__UserId);
            if(mysqli_stmt_execute($stmt)){
                $_SESSION['Message'] = "<div style='color:green;text-align:center;background-color:white'>Teacher assigned successfully.</div>";
            }else{
                $_SESSION['Message'] = "<div style='color:red;text-align:center;background-color:white'>Failed to assign teacher: ".mysqli_error($con)."</div>";
            }
            mysqli_stmt_close($stmt);
        }
    }
    header("location:pta-admin.php?event=".urlencode($__EventId));
    exit();
}

/* =========================================================
   POST: admin override — record/correct a check-in from the
   master class sheet (same handler teachers use)
   ========================================================= */
if(isset($_POST['save_pta_checkin'])){
    list($ok, $msg) = pta_save_checkin($con, $_POST);
    $_SESSION['Message'] = "<div style='color:".($ok ? 'green' : 'red').";text-align:center;background-color:white'>".pta_esc($msg)."</div>";
    $__Back = "pta-admin.php?event=".urlencode((string)$_POST['eventid'])."&view=class&class=".urlencode((string)$_POST['classid']);
    header("location:$__Back");
    exit();
}

/* POST: record an individual payment receipt */
if(isset($_POST['add_pta_payment'])){
    list($ok, $msg) = pta_add_payment($con, $_POST);
    $_SESSION['Message'] = "<div style='color:".($ok ? 'green' : 'red').";text-align:center;background-color:white'>".pta_esc($msg)."</div>";
    $__Back = "pta-admin.php?event=".urlencode((string)$_POST['eventid'])."&view=class&class=".urlencode((string)$_POST['classid']);
    header("location:$__Back");
    exit();
}

/* GET: void a receipt (keeps the row for the audit trail) */
if(isset($_GET['void_payment'])){
    list($ok, $msg) = pta_void_payment($con, (string)$_GET['void_payment']);
    $_SESSION['Message'] = "<div style='color:".($ok ? 'green' : 'red').";text-align:center;background-color:white'>".pta_esc($msg)."</div>";
    $__Back = "pta-admin.php?event=".urlencode((string)$_GET['event'])."&view=class&class=".urlencode((string)$_GET['class']);
    header("location:$__Back");
    exit();
}

/* =========================================================
   GET: open / close / delete event, remove assignment
   ========================================================= */
if(isset($_GET['open_event'])){
    $__EventId = (string)$_GET['open_event'];
    list($__ReopenOk, $__ReopenMsg) = pta_reopen_event($con, $__EventId);
    $_SESSION['Message'] = "<div style='color:".($__ReopenOk ? 'green' : 'red').";text-align:center;background-color:white'>".pta_esc($__ReopenMsg)."</div>";
    header("location:pta-admin.php?event=".urlencode($__EventId));
    exit();
}
if(isset($_GET['close_event'])){
    $__EventId = mysqli_real_escape_string($con, (string)$_GET['close_event']);
    mysqli_query($con, "UPDATE tblptaevent SET status='closed' WHERE eventid='$__EventId'");
    $_SESSION['Message'] = "<div style='color:green;text-align:center;background-color:white'>Event CLOSED. All records are now locked and the summary is final.</div>";
    header("location:pta-admin.php?event=".urlencode((string)$_GET['close_event']));
    exit();
}
if(isset($_GET['delete_assignment'])){
    $__AssignmentId = mysqli_real_escape_string($con, (string)$_GET['delete_assignment']);
    $__EventId = mysqli_real_escape_string($con, (string)$_GET['event']);
    mysqli_query($con, "UPDATE tblptaassignment SET status='removed' WHERE assignmentid='$__AssignmentId'");
    $_SESSION['Message'] = "<div style='color:green;text-align:center;background-color:white'>Assignment removed.</div>";
    header("location:pta-admin.php?event=".urlencode($__EventId));
    exit();
}
if(isset($_GET['delete_event'])){
    $__EventId = mysqli_real_escape_string($con, (string)$_GET['delete_event']);
    $hasRecords = false;
    $res = mysqli_query($con, "SELECT COUNT(*) AS c FROM tblptaattendance WHERE eventid='$__EventId'");
    if($res && ($row = mysqli_fetch_array($res, MYSQLI_ASSOC)) && (int)$row['c'] > 0){ $hasRecords = true; }
    if($hasRecords){
        $_SESSION['Message'] = "<div style='color:red;text-align:center;background-color:white'>This event already has attendance records and cannot be deleted. Close it instead.</div>";
    }else{
        mysqli_query($con, "DELETE FROM tblptapayment WHERE eventid='$__EventId'");
        mysqli_query($con, "DELETE FROM tblptaattendance WHERE eventid='$__EventId'");
        mysqli_query($con, "DELETE FROM tblptaassignment WHERE eventid='$__EventId'");
        mysqli_query($con, "DELETE FROM tblptaroster WHERE eventid='$__EventId'");
        mysqli_query($con, "DELETE FROM tblptaevent WHERE eventid='$__EventId'");
        $_SESSION['Message'] = "<div style='color:green;text-align:center;background-color:white'>Event deleted.</div>";
    }
    header("location:pta-admin.php");
    exit();
}

/* =========================================================
   RENDER
   ========================================================= */
$__ViewEventId = isset($_GET['event']) ? (string)$_GET['event'] : '';
$__View = isset($_GET['view']) ? (string)$_GET['view'] : 'overview';
$__ViewClassId = isset($_GET['class']) ? (string)$_GET['class'] : '';
$__Event = $__ViewEventId !== '' ? pta_fetch_event($con, $__ViewEventId) : null;

$ptaAutorefresh = ($__Event && $__Event['status'] === 'open');
?>
<html>
<head>
<?php if($ptaAutorefresh){ ?><meta http-equiv="refresh" content="30"><?php } ?>
<?php include("links.php"); ?>
<link rel="stylesheet" href="css/pta.css">
</head>
<body>
<div class="header">
<?php include("menu.php"); ?>
</div>
<div class="main-platform cta-page">

<section class="cta-hero">
    <div>
        <span class="cta-kicker">PTA Management</span>
        <h1>PTA Registration &amp; Payments</h1>
        <p>Create PTA events, assign teachers to classes, watch attendance and revenue live, and compile the master summary.</p>
    </div>
    <div class="cta-hero-card">
        <i class="fa fa-users"></i>
        <span>PTA Control Center</span>
    </div>
</section>

<?php echo $_SESSION['Message']; $_SESSION['Message'] = ""; ?>

<?php
/* ---------------------------------------------------------
   MODE A: no event selected -> create form + event list
   --------------------------------------------------------- */
if(!$__Event){
?>
<div class="cta-layout">
<aside class="cta-panel cta-form-panel">
<div class="cta-panel-heading">
    <span class="cta-icon"><i class="fa fa-plus"></i></span>
    <div>
        <h2>Create PTA Event</h2>
        <p>The current student list for the chosen batch is copied in as the roster.</p>
    </div>
</div>
<form method="post" action="pta-admin.php">
<label>Event Name</label>
<input type="text" name="eventname" placeholder="e.g. PTA Meeting - Term 1, 2026" required style="width:100%;min-height:44px;padding:10px 12px;border:1px solid #d7e1ed;border-radius:12px;">

<label>Event Date</label>
<input type="date" name="eventdate" required style="width:100%;min-height:44px;padding:10px 12px;border:1px solid #d7e1ed;border-radius:12px;">

<label>Fee per Parent (<?php echo pta_esc(isset($_SESSION['SYMBOL']) ? $_SESSION['SYMBOL'] : 'GHS'); ?>)</label>
<input type="number" name="feeamount" min="0" step="0.01" value="0" required style="width:100%;min-height:44px;padding:10px 12px;border:1px solid #d7e1ed;border-radius:12px;">

<label>Batches (Academic Years) — tick all that apply, e.g. Form 1, 2 and 3 cohorts</label>
<div style="display:grid;gap:8px;padding:10px 12px;border:1px solid #d7e1ed;border-radius:12px;background:#ffffff;max-height:180px;overflow-y:auto;">
<?php
$res = mysqli_query($con, "SELECT batchid, batch FROM tblbatch ORDER BY batch DESC");
while($res && ($row = mysqli_fetch_array($res, MYSQLI_ASSOC))){
    echo "<label style='display:flex;align-items:center;gap:8px;font-weight:400;font-size:13px;cursor:pointer;'>";
    echo "<input type='checkbox' name='batchids[]' value='".pta_esc($row['batchid'])."' style='width:16px;height:16px;'>";
    echo pta_esc($row['batch']);
    echo "</label>";
}
?>
</div>
<div class="cta-actions"><button class="button-save cta-btn cta-btn-primary" name="create_pta_event"><i class="fa fa-save"></i> Create Event</button></div>
</form>
</aside>

<main class="cta-panel cta-list-panel">
<div class="cta-panel-heading">
    <span class="cta-icon"><i class="fa fa-list"></i></span>
    <div>
        <h2>PTA Events</h2>
        <p>Select an event to manage teachers, watch live numbers, or view the final summary.</p>
    </div>
</div>
<div class="cta-table-wrap">
<table class="cta-table">
<thead><th>Task</th><th>Event</th><th>Date</th><th>Fee</th><th>Status</th><th>Created</th></thead>
<tbody>
<?php
$res = mysqli_query($con, "SELECT * FROM tblptaevent ORDER BY datetimeentry DESC");
$found = false;
while($res && ($row = mysqli_fetch_array($res, MYSQLI_ASSOC))){
    $found = true;
    $statusClass = 'pta-status--'.pta_esc($row['status']);
    echo "<tr>";
    echo "<td align='center' class='print-hide'>";
    echo "<a class='cta-btn cta-btn-primary' style='min-height:36px;padding:6px 14px;' title='Open event dashboard — assign teachers, watch live numbers, export reports' href='pta-admin.php?event=".urlencode($row['eventid'])."'><i class='fa fa-dashboard'></i> Manage Event</a> ";
    echo "<a class='cta-row-action cta-action-danger' title='Delete event' onclick=\"javascript:return confirm('Delete this event and its roster? Only possible before any check-ins.');\" href='pta-admin.php?delete_event=".urlencode($row['eventid'])."'><i class='fa fa-trash'></i></a>";
    echo "</td>";
    echo "<td>".pta_esc($row['eventname'])."</td>";
    echo "<td align='center'>".pta_esc($row['eventdate'])."</td>";
    echo "<td align='center' class='pta-mono'>".pta_money($row['feeamount'])."</td>";
    echo "<td align='center'><span class='pta-status $statusClass'>".pta_esc($row['status'])."</span></td>";
    echo "<td align='center'>".pta_esc($row['datetimeentry'])."</td>";
    echo "</tr>";
}
if(!$found){
    echo "<tr><td colspan='6'><div class='pta-empty'><i class='fa fa-calendar' style='font-size:28px'></i><br><br>No PTA events yet. Create your first one on the left.</div></td></tr>";
}
?>
</tbody>
</table>
</div>
</main>
</div>

<?php
/* ---------------------------------------------------------
   MODE B: class sheet view
   --------------------------------------------------------- */
}elseif($__View === 'class' && $__ViewClassId !== ''){
    $roster = pta_class_roster($con, $__ViewEventId, $__ViewClassId);
    $classname = !empty($roster) ? $roster[0]['classname'] : '';
    $isOpen = $__Event['status'] === 'open';
    ?>
<p style="margin:0 0 14px;"><a class="cta-btn cta-btn-cancel" href="pta-admin.php?event=<?php echo urlencode($__ViewEventId); ?>"><i class="fa fa-arrow-left"></i> Back to <?php echo pta_esc($__Event['eventname']); ?></a></p>

<div class="cta-panel cta-list-panel">
<div class="cta-panel-heading">
    <span class="cta-icon"><i class="fa fa-clipboard"></i></span>
    <div>
        <h2><?php echo pta_esc($classname); ?> — Master Sheet</h2>
        <p><?php echo pta_esc($__Event['eventname']); ?> &middot; Fee: <?php echo pta_money($__Event['feeamount']); ?> &middot; <?php echo $isOpen ? '<span class="pta-status pta-status--open">Open — edits allowed</span>' : '<span class="pta-status pta-status--closed">Locked</span>'; ?></p>
    </div>
</div>

<div class="pta-toolbar">
    <div class="cta-print-row"><button class="button-save cta-btn cta-btn-print" type="button" onclick="window.print()"><i class="fa fa-print"></i> Print Sheet</button></div>
</div>

<?php if(empty($roster)){ ?>
<div class="pta-empty">No wards found for this class in this event's roster.</div>
<?php }else{ ?>
<div class="pta-checkin-list">
<?php
foreach($roster as $row){
    $attendStatus = $row['attend_status'] !== null ? $row['attend_status'] : '';
    $rowClass = $attendStatus === 'present' ? 'pta-checkin--present' : ($attendStatus === 'absent' ? 'pta-checkin--absent' : '');
    $totalPaid = (float)$row['total_paid'];
    $receiptCount = (int)$row['receipt_count'];
    $receiptRows = array();
    if(trim((string)$row['receipts']) !== ''){
        foreach(explode('|', (string)$row['receipts']) as $receiptLine){
            $parts = explode('~', $receiptLine);
            if(count($parts) >= 6){
                $receiptRows[] = array(
                    'paymentid' => $parts[0],
                    'receiptno' => $parts[1],
                    'amount' => (float)$parts[2],
                    'method' => $parts[3],
                    'time' => $parts[4],
                    'reference' => $parts[5],
                );
            }
        }
    }
    ?>
    <div class="pta-checkin <?php echo $rowClass; ?>">
        <div class="pta-checkin__student">
            <strong><?php echo pta_esc($row['studentname']); ?></strong>
            <small>
            <?php if($attendStatus === ''){ ?>
                <span class="pta-badge pta-badge--none">Not marked</span>
            <?php }elseif($attendStatus === 'present'){ ?>
                <span class="pta-badge pta-badge--present">Present</span>
                <?php if($totalPaid > 0){ ?> <span class="pta-badge pta-badge--paid"><?php echo pta_money($totalPaid); ?> &middot; <?php echo $receiptCount; ?> receipt<?php echo $receiptCount === 1 ? '' : 's'; ?></span><?php } ?>
            <?php }else{ ?>
                <span class="pta-badge pta-badge--absent">Absent</span>
            <?php } ?>
            <?php if($row['checkintime']){ ?><br><?php echo pta_esc((string)$row['checkintime']); ?><?php } ?>
            <?php if((int)$row['parent_ward_count'] > 1){ ?><br><span class="pta-badge pta-badge--linked"><i class="fa fa-link"></i> parent linked to <?php echo (int)$row['parent_ward_count']; ?> wards</span><?php } ?>
            </small>
        </div>
        <?php if($isOpen){ ?>
        <form id="pta-form-<?php echo pta_esc($row['rosterid']); ?>" class="pta-checkin__form" method="post" action="pta-admin.php">
            <input type="hidden" name="eventid" value="<?php echo pta_esc($__ViewEventId); ?>">
            <input type="hidden" name="rosterid" value="<?php echo pta_esc($row['rosterid']); ?>">
            <input type="hidden" name="classid" value="<?php echo pta_esc($__ViewClassId); ?>">
            <label>Status
                <select name="status">
                    <option value="present"<?php echo $attendStatus !== 'absent' ? ' selected' : ''; ?>>Present</option>
                    <option value="absent"<?php echo $attendStatus === 'absent' ? ' selected' : ''; ?>>Absent</option>
                </select>
            </label>
            <label>Parent Name
                <input type="text" name="parentname" value="<?php echo pta_esc((string)$row['parentname']); ?>" placeholder="Parent / guardian name">
            </label>
            <label>Parent Phone
                <input type="tel" name="parentphone" value="<?php echo pta_esc((string)$row['parentphone']); ?>" placeholder="Phone (links siblings)">
            </label>
        </form>
        <div class="pta-checkin__actions">
            <button type="submit" form="pta-form-<?php echo pta_esc($row['rosterid']); ?>" class="cta-btn cta-btn-primary button-save"><i class="fa fa-save"></i> Save</button>
        </div>
        <?php } ?>
        <?php if($attendStatus === 'present'){ ?>
        <div class="pta-receipts">
            <span class="pta-receipts__label"><i class="fa fa-money"></i> Payments — fee is <?php echo pta_money($__Event['feeamount']); ?>; record one receipt per payment</span>
            <?php foreach($receiptRows as $rc){ ?>
                <div class="pta-receipt">
                    <span class="pta-receipt__no">#<?php echo pta_esc($rc['receiptno'] !== '' ? $rc['receiptno'] : '—'); ?></span>
                    <span class="pta-receipt__amount pta-mono"><?php echo pta_money($rc['amount']); ?></span>
                    <span class="pta-receipt__method"><?php echo pta_esc(ucfirst($rc['method'])); ?></span>
                    <?php if($rc['reference'] !== ''){ ?><span class="pta-receipt__ref" title="Reference"><?php echo pta_esc($rc['reference']); ?></span><?php } ?>
                    <span class="pta-receipt__time"><?php echo pta_esc($rc['time']); ?></span>
                    <?php if($isOpen){ ?><a class="pta-receipt__void" onclick="javascript:return confirm('Void receipt #<?php echo pta_esc($rc['receiptno']); ?>? The amount leaves the totals but stays in the audit trail.');" href="pta-admin.php?void_payment=<?php echo urlencode($rc['paymentid']); ?>&amp;event=<?php echo urlencode($__ViewEventId); ?>&amp;class=<?php echo urlencode($__ViewClassId); ?>"><i class="fa fa-ban"></i> void</a><?php } ?>
                </div>
            <?php } ?>
            <?php if($isOpen){ ?>
            <form class="pta-receipts__add" method="post" action="pta-admin.php" id="pta-pay-<?php echo pta_esc($row['rosterid']); ?>">
                <input type="hidden" name="eventid" value="<?php echo pta_esc($__ViewEventId); ?>">
                <input type="hidden" name="rosterid" value="<?php echo pta_esc($row['rosterid']); ?>">
                <input type="hidden" name="classid" value="<?php echo pta_esc($__ViewClassId); ?>">
                <input type="number" name="amount" min="0.01" step="0.01" placeholder="<?php echo pta_esc(number_format((float)$__Event['feeamount'], 2, '.', '')); ?>" required style="min-width:110px;">
                <select name="paymentmethod">
                    <?php foreach(pta_payment_methods() as $key => $label){ ?>
                    <option value="<?php echo $key; ?>"><?php echo $label; ?></option>
                    <?php } ?>
                </select>
                <input type="text" name="reference" placeholder="MoMo ref (optional)" style="min-width:140px;">
                <button type="submit" class="cta-btn cta-btn-print" name="add_pta_payment"><i class="fa fa-plus"></i> Add Receipt</button>
            </form>
            <?php } ?>
        </div>
        <?php } ?>
    </div>
<?php } ?>
</div>
<?php } ?>
</div>

<?php
/* ---------------------------------------------------------
   MODE C: event overview (stats, classes, assignments)
   --------------------------------------------------------- */
}else{
    $stats = pta_event_stats($con, $__ViewEventId);
    $classes = pta_event_classes($con, $__ViewEventId);
    $attendanceRate = $stats['expected'] > 0 ? round(($stats['attended'] / $stats['expected']) * 100) : 0;
    ?>

<div class="pta-toolbar">
    <div>
        <span class="pta-status pta-status--<?php echo pta_esc($__Event['status']); ?>" style="font-size:13px;"><?php echo pta_esc($__Event['status']); ?></span>
        <strong style="color:#12365d;font-size:18px;margin-left:8px;"><?php echo pta_esc($__Event['eventname']); ?></strong>
        <span style="color:#5a6f87;"> &middot; <?php echo pta_esc($__Event['eventdate']); ?> &middot; Fee <?php echo pta_money($__Event['feeamount']); ?></span>
        <?php
        // Roster coverage by batch, so multi-batch events are easy to verify.
        $batchBreakdown = array();
        $resB = mysqli_query($con, "SELECT bh.batch, COUNT(*) AS c
            FROM tblptaroster r LEFT JOIN tblbatch bh ON bh.batchid=r.batchid
            WHERE r.eventid='".mysqli_real_escape_string($con, $__ViewEventId)."' AND r.status='active'
            GROUP BY bh.batch ORDER BY bh.batch DESC");
        while($resB && ($rowB = mysqli_fetch_array($resB, MYSQLI_ASSOC))){
            $batchBreakdown[] = pta_esc((string)$rowB['batch']).' ('.number_format((int)$rowB['c']).')';
        }
        if(!empty($batchBreakdown)){
            echo "<div style='width:100%;color:#5a6f87;font-size:12px;margin-top:4px;'><i class='fa fa-folder-open'></i> Roster batches: ".implode(' &middot; ', $batchBreakdown)."</div>";
        }
        ?>
    </div>
    <div class="cta-print-row">
        <?php if($__Event['status'] === 'upcoming'){ ?>
        <a class="cta-btn cta-btn-primary" onclick="javascript:return confirm('Open this event? Teachers will be able to start checking in parents.');" href="pta-admin.php?open_event=<?php echo urlencode($__ViewEventId); ?>"><i class="fa fa-unlock"></i> Open Event</a>
        <?php } ?>
        <?php if($__Event['status'] === 'open'){ ?>
        <a class="cta-btn" style="background:#b45309;color:#fff;" onclick="javascript:return confirm('Close this event?<?php $statsForClose = pta_event_stats($con, $__ViewEventId); if($statsForClose['unmarked'] > 0){ echo ' WARNING: '.(int)$statsForClose['unmarked'].' wards are still unmarked.'; } ?> All records will lock and the summary becomes final.');" href="pta-admin.php?close_event=<?php echo urlencode($__ViewEventId); ?>"><i class="fa fa-lock"></i> Close Event</a>
        <?php } ?>
        <?php if($__Event['status'] === 'closed'){ ?>
        <a class="cta-btn cta-btn-primary" onclick="javascript:return confirm('Reopen this event? Teachers will be able to check in parents and record payments again.');" href="pta-admin.php?open_event=<?php echo urlencode($__ViewEventId); ?>"><i class="fa fa-refresh"></i> Reopen Event</a>
        <?php } ?>
        <a class="cta-btn" style="background:#374151;color:#fff;" href="pta-admin.php?export=attended&amp;event=<?php echo urlencode($__ViewEventId); ?>"><i class="fa fa-download"></i> Attended (CSV)</a>
        <a class="cta-btn" style="background:#374151;color:#fff;" href="pta-admin.php?export=absent&amp;event=<?php echo urlencode($__ViewEventId); ?>"><i class="fa fa-download"></i> Absent (CSV)</a>
        <a class="cta-btn" style="background:#374151;color:#fff;" href="pta-admin.php?export=payments&amp;event=<?php echo urlencode($__ViewEventId); ?>"><i class="fa fa-download"></i> Payments (CSV)</a>
    </div>
</div>

<section class="pta-stats">
    <div class="pta-stat"><i class="fa fa-users"></i><span class="pta-stat__value"><?php echo number_format($stats['expected']); ?></span><span class="pta-stat__label">Wards Expected</span></div>
    <div class="pta-stat"><i class="fa fa-check-circle"></i><span class="pta-stat__value"><?php echo number_format($stats['attended']); ?></span><span class="pta-stat__label">Wards Represented</span></div>
    <div class="pta-stat"><i class="fa fa-user"></i><span class="pta-stat__value"><?php echo number_format($stats['parents_distinct']); ?></span><span class="pta-stat__label">Distinct Parents</span></div>
    <div class="pta-stat"><i class="fa fa-user-times"></i><span class="pta-stat__value"><?php echo number_format($stats['unmarked'] + $stats['absent_marked']); ?></span><span class="pta-stat__label">No Show</span></div>
    <div class="pta-stat"><i class="fa fa-percent"></i><span class="pta-stat__value"><?php echo $attendanceRate; ?>%</span><span class="pta-stat__label">Attendance Rate</span>
        <div class="pta-progress"><div class="pta-progress__bar" style="width:<?php echo $attendanceRate; ?>%"></div></div>
    </div>
    <div class="pta-stat pta-stat--money"><i class="fa fa-money"></i><span class="pta-stat__value"><?php echo pta_money($stats['collected']); ?></span><span class="pta-stat__label">Total Collected</span></div>
    <div class="pta-stat"><i class="fa fa-file-text-o"></i><span class="pta-stat__value"><?php echo number_format($stats['receipts']); ?></span><span class="pta-stat__label">Receipts Issued</span></div>
    <div class="pta-stat"><i class="fa fa-money"></i><span class="pta-stat__value"><?php echo pta_money($stats['cash']); ?></span><span class="pta-stat__label">Cash</span></div>
    <div class="pta-stat"><i class="fa fa-mobile"></i><span class="pta-stat__value"><?php echo pta_money($stats['momo']); ?></span><span class="pta-stat__label">Mobile Money</span></div>
</section>

<?php if($__Event['status'] === 'open'){ ?>
<div class="pta-note"><i class="fa fa-refresh"></i> This page refreshes every 30 seconds while the event is open, so the numbers you see are live.</div>
<?php } ?>

<div class="cta-layout">
<aside class="cta-panel cta-form-panel">
<div class="cta-panel-heading">
    <span class="cta-icon"><i class="fa fa-user-plus"></i></span>
    <div>
        <h2>Assign Teachers</h2>
        <p>A teacher may be given several classes. Their screen will show one class tab at a time.</p>
    </div>
</div>
<form method="post" action="pta-admin.php">
<input type="hidden" name="eventid" value="<?php echo pta_esc($__ViewEventId); ?>">
<label>Teacher</label>
<select name="teacherid" required>
<option value="">Select Teacher</option>
<?php
$res = mysqli_query($con, "SELECT userid, firstname, othernames, surname FROM tblsystemuser WHERE systemtype='Teacher' AND status='active' ORDER BY firstname ASC, surname ASC");
while($res && ($row = mysqli_fetch_array($res, MYSQLI_ASSOC))){
    $tname = trim(preg_replace('/\s+/', ' ', $row['firstname'].' '.$row['othernames'].' '.$row['surname']));
    echo "<option value='".pta_esc($row['userid'])."'>".pta_esc($tname)."</option>";
}
?>
</select>
<label>Class</label>
<select name="classid" required>
<option value="">Select Class</option>
<?php
$res = mysqli_query($con, "SELECT classid, classname FROM tblptaroster WHERE eventid='".mysqli_real_escape_string($con, $__ViewEventId)."' AND status='active' GROUP BY classid, classname ORDER BY classname ASC");
while($res && ($row = mysqli_fetch_array($res, MYSQLI_ASSOC))){
    echo "<option value='".pta_esc($row['classid'])."'>".pta_esc($row['classname'])."</option>";
}
?>
</select>
<div class="cta-actions"><button class="button-save cta-btn cta-btn-primary" name="assign_pta_teacher"><i class="fa fa-save"></i> Assign</button></div>
</form>
</aside>

<main class="cta-panel cta-list-panel">
<div class="cta-panel-heading">
    <span class="cta-icon"><i class="fa fa-table"></i></span>
    <div>
        <h2>Master Sheet by Class</h2>
        <p>Click a class to open its full sheet and record or correct check-ins (while open).</p>
    </div>
</div>
<div class="cta-table-wrap">
<table class="cta-table">
<thead><th>Class</th><th>Teacher(s)</th><th>Expected</th><th>Attended</th><th>No Show</th><th>Collected</th><th>Sheet</th></thead>
<tbody>
<?php
foreach($classes as $cls){
    $__ClassIdEsc = mysqli_real_escape_string($con, $cls['classid']);
    $teacherNames = array();
    $resT = mysqli_query($con, "SELECT DISTINCT teacherid FROM tblptaassignment WHERE eventid='".mysqli_real_escape_string($con, $__ViewEventId)."' AND classid='$__ClassIdEsc' AND status='active'");
    while($resT && ($rowT = mysqli_fetch_array($resT, MYSQLI_ASSOC))){
        $teacherNames[] = pta_teacher_label($con, $rowT['teacherid']);
    }
    $noShow = (int)$cls['total_students'] - (int)$cls['attended'];
    echo "<tr>";
    echo "<td>".pta_esc($cls['classname'])."</td>";
    echo "<td>".(empty($teacherNames) ? "<em style='color:#b45309'>Unassigned</em>" : pta_esc(implode(', ', $teacherNames)))."</td>";
    echo "<td align='center'>".number_format((int)$cls['total_students'])."</td>";
    echo "<td align='center'>".number_format((int)$cls['attended'])."</td>";
    echo "<td align='center'>".number_format($noShow)."</td>";
    echo "<td align='center' class='pta-mono'>".pta_money($cls['collected'])."</td>";
    echo "<td align='center'><a class='cta-btn cta-btn-cancel' style='min-height:34px;padding:6px 12px;' href='pta-admin.php?event=".urlencode($__ViewEventId)."&amp;view=class&amp;class=".urlencode($cls['classid'])."'><i class='fa fa-clipboard'></i> Open</a></td>";
    echo "</tr>";
}
?>
</tbody>
</table>
</div>

<div class="cta-panel-heading" style="margin-top:22px;">
    <span class="cta-icon"><i class="fa fa-list"></i></span>
    <div>
        <h2>Teacher Assignments</h2>
        <p>Remove an assignment if a teacher cannot make it, then reassign the class.</p>
    </div>
</div>
<div class="cta-table-wrap">
<table class="cta-table">
<thead><th>Task</th><th>Teacher</th><th>Class</th><th>Assigned On</th></thead>
<tbody>
<?php
$res = mysqli_query($con, "SELECT * FROM tblptaassignment WHERE eventid='".mysqli_real_escape_string($con, $__ViewEventId)."' AND status='active' ORDER BY datetimeentry DESC");
$foundA = false;
while($res && ($row = mysqli_fetch_array($res, MYSQLI_ASSOC))){
    $foundA = true;
    $clsName = '';
    $resC = mysqli_query($con, "SELECT classname FROM tblptaroster WHERE eventid='".mysqli_real_escape_string($con, $__ViewEventId)."' AND classid='".mysqli_real_escape_string($con, $row['classid'])."' LIMIT 1");
    if($resC && ($rowC = mysqli_fetch_array($resC, MYSQLI_ASSOC))){ $clsName = $rowC['classname']; }
    echo "<tr>";
    echo "<td align='center'><a class='cta-row-action cta-action-warning' title='Remove assignment' onclick=\"javascript:return confirm('Remove this assignment?');\" href='pta-admin.php?delete_assignment=".urlencode($row['assignmentid'])."&amp;event=".urlencode($__ViewEventId)."'><i class='fa fa-ban'></i></a></td>";
    echo "<td>".pta_esc(pta_teacher_label($con, $row['teacherid']))."</td>";
    echo "<td>".pta_esc($clsName)."</td>";
    echo "<td align='center'>".pta_esc($row['datetimeentry'])."</td>";
    echo "</tr>";
}
if(!$foundA){
    echo "<tr><td colspan='4'><div class='pta-empty'>No teachers assigned yet. Assign at least one teacher per class before the event day.</div></td></tr>";
}
?>
</tbody>
</table>
</div>
</main>
</div>
<?php } ?>

</div>
</body>
</html>
