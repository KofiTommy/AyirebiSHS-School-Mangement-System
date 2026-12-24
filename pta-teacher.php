<?php
session_start();
$_SESSION['Message'] = "";
include("check-login.php");
include("dbstring.php");
include_once("pta-utils.php");
ensure_pta_tables($con);

$__UserId = (string)$_SESSION['USERID'];
$__IsTeacher = isset($_SESSION['SYSTEMTYPE']) && $_SESSION['SYSTEMTYPE'] === 'Teacher';
$__IsAdmin = pta_is_admin_user();

if(!$__IsTeacher && !$__IsAdmin){
    header("location:".(function_exists('um_home_link_for_session') ? um_home_link_for_session() : 'index.php'));
    exit();
}

/* POST: record or correct a check-in */
if(isset($_POST['save_pta_checkin'])){
    list($ok, $msg) = pta_save_checkin($con, $_POST);
    $_SESSION['Message'] = "<div style='color:".($ok ? 'green' : 'red').";text-align:center;background-color:white'>".pta_esc($msg)."</div>";
    $__Back = "pta-teacher.php?event=".urlencode((string)$_POST['eventid'])."&amp;class=".urlencode((string)$_POST['classid']);
    $__Back = str_replace('&amp;', '&', $__Back);
    header("location:$__Back");
    exit();
}

/* POST: record an individual payment receipt */
if(isset($_POST['add_pta_payment'])){
    list($ok, $msg) = pta_add_payment($con, $_POST);
    $_SESSION['Message'] = "<div style='color:".($ok ? 'green' : 'red').";text-align:center;background-color:white'>".pta_esc($msg)."</div>";
    $__Back = "pta-teacher.php?event=".urlencode((string)$_POST['eventid'])."&amp;class=".urlencode((string)$_POST['classid']);
    $__Back = str_replace('&amp;', '&', $__Back);
    header("location:$__Back");
    exit();
}

/* GET: void a receipt (keeps the row for the audit trail) */
if(isset($_GET['void_payment'])){
    list($ok, $msg) = pta_void_payment($con, (string)$_GET['void_payment']);
    $_SESSION['Message'] = "<div style='color:".($ok ? 'green' : 'red').";text-align:center;background-color:white'>".pta_esc($msg)."</div>";
    $__Back = "pta-teacher.php?event=".urlencode((string)$_GET['event'])."&amp;class=".urlencode((string)$_GET['class']);
    $__Back = str_replace('&amp;', '&', $__Back);
    header("location:$__Back");
    exit();
}

/* Decide which event to show:
   - explicit ?event= if the teacher has an assignment there (or admin)
   - otherwise the currently open event if the teacher is assigned to it */
$__RequestedEventId = isset($_GET['event']) ? (string)$_GET['event'] : '';
$__Event = null;

function pta_teacher_has_assignment($con, $eventid, $teacherid){
    $eventid = mysqli_real_escape_string($con, (string)$eventid);
    $teacherid = mysqli_real_escape_string($con, (string)$teacherid);
    $res = mysqli_query($con, "SELECT assignmentid FROM tblptaassignment WHERE eventid='$eventid' AND teacherid='$teacherid' AND status='active' LIMIT 1");
    return $res && mysqli_num_rows($res) > 0;
}

if($__RequestedEventId !== ''){
    $candidate = pta_fetch_event($con, $__RequestedEventId);
    // Closed events are finished: they no longer exist for teachers (admins still see them).
    if($candidate && $candidate['status'] !== 'closed' && ($__IsAdmin || pta_teacher_has_assignment($con, $__RequestedEventId, $__UserId))){
        $__Event = $candidate;
    }
}
if(!$__Event){
    $open = pta_open_event($con);
    if($open && ($__IsAdmin || pta_teacher_has_assignment($con, $open['eventid'], $__UserId))){
        $__Event = $open;
    }
}

$__TeacherClasses = $__Event ? pta_teacher_classes($con, $__Event['eventid'], $__IsAdmin ? '' : $__UserId) : array();
if($__IsAdmin && $__Event){
    // Admins looking at the teacher page see every class.
    $__TeacherClasses = array();
    $resC = mysqli_query($con, "SELECT classid, classname FROM tblptaroster WHERE eventid='".mysqli_real_escape_string($con, $__Event['eventid'])."' AND status='active' GROUP BY classid, classname ORDER BY classname ASC");
    while($resC && ($rowC = mysqli_fetch_array($resC, MYSQLI_ASSOC))){
        $__TeacherClasses[] = $rowC;
    }
}

/* Also list events the teacher is assigned to (for the picker) */
$__MyEvents = array();
if(!$__IsAdmin){
    $resE = mysqli_query($con, "SELECT e.eventid, e.eventname, e.eventdate, e.status
        FROM tblptaassignment a
        INNER JOIN tblptaevent e ON e.eventid=a.eventid
        WHERE a.teacherid='".mysqli_real_escape_string($con, $__UserId)."' AND a.status='active' AND e.status IN ('open','upcoming')
        GROUP BY e.eventid, e.eventname, e.eventdate, e.status
        ORDER BY e.datetimeentry DESC");
    while($resE && ($rowE = mysqli_fetch_array($resE, MYSQLI_ASSOC))){
        $__MyEvents[] = $rowE;
    }
}

$__SelectedClassId = isset($_GET['class']) ? (string)$_GET['class'] : '';
if($__SelectedClassId === '' && !empty($__TeacherClasses)){
    $__SelectedClassId = (string)$__TeacherClasses[0]['classid'];
}
$__SelectedClassName = '';
foreach($__TeacherClasses as $tc){
    if((string)$tc['classid'] === $__SelectedClassId){
        $__SelectedClassName = (string)$tc['classname'];
        break;
    }
}
$__Roster = ($__Event && $__SelectedClassId !== '') ? pta_class_roster($con, $__Event['eventid'], $__SelectedClassId) : array();
$__IsOpen = $__Event && $__Event['status'] === 'open';
?>
<html>
<head>
<?php if($__IsOpen){ ?><meta http-equiv="refresh" content="60"><?php } ?>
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
        <span class="cta-kicker">PTA Check-In</span>
        <h1>PTA Day — Teacher Desk</h1>
        <p>Parents report to you. For each ward: confirm the parent, mark present, and record the payment.</p>
    </div>
    <div class="cta-hero-card">
        <i class="fa fa-check-square-o"></i>
        <span><?php echo pta_esc(isset($_SESSION['FULLNAME']) && $_SESSION['FULLNAME'] !== '' ? $_SESSION['FULLNAME'] : 'Teacher Desk'); ?></span>
    </div>
</section>

<?php echo $_SESSION['Message']; $_SESSION['Message'] = ""; ?>

<?php
/* No event assigned to this teacher */
if(!$__Event){
?>
<div class="cta-panel cta-list-panel">
<div class="pta-empty">
    <i class="fa fa-calendar-times-o" style="font-size:34px;"></i>
    <h2 style="color:#12365d;margin-top:10px;">No PTA event for you right now</h2>
    <p>When the admin assigns you to a class for a PTA event and opens it, your class sheets will appear here.</p>
    <?php if(!empty($__MyEvents)){ ?>
    <p>Your upcoming / past assignments:</p>
    <div class="pta-tabs" style="justify-content:center;">
        <?php foreach($__MyEvents as $ev){ ?>
        <a class="pta-tab" href="pta-teacher.php?event=<?php echo urlencode($ev['eventid']); ?>">
            <?php echo pta_esc($ev['eventname']); ?> <span class="pta-tab__count"><?php echo pta_esc($ev['status']); ?></span>
        </a>
        <?php } ?>
    </div>
    <?php } ?>
</div>
</div>

<?php
}else{
    $__EventStats = pta_event_stats($con, $__Event['eventid']);
    $__ClassAttended = 0;
    $__ClassCollected = 0.0;
    foreach($__Roster as $r){
        if($r['attend_status'] === 'present'){ $__ClassAttended++; }
        $__ClassCollected += (float)$r['total_paid'];
    }
?>

<div class="pta-toolbar">
    <div>
        <span class="pta-status pta-status--<?php echo pta_esc($__Event['status']); ?>" style="font-size:13px;"><?php echo pta_esc($__Event['status']); ?></span>
        <strong style="color:#12365d;font-size:18px;margin-left:8px;"><?php echo pta_esc($__Event['eventname']); ?></strong>
        <span style="color:#5a6f87;"> &middot; <?php echo pta_esc($__Event['eventdate']); ?> &middot; Fee <?php echo pta_money($__Event['feeamount']); ?></span>
    </div>
    <?php if(!$__IsOpen){ ?>
    <div class="pta-note" style="margin:0;"><i class="fa fa-lock"></i> This event is not open yet — check-ins are locked until the admin opens it.</div>
    <?php } ?>
</div>

<section class="pta-stats">
    <div class="pta-stat"><i class="fa fa-users"></i><span class="pta-stat__value"><?php echo number_format(count($__Roster)); ?></span><span class="pta-stat__label">Wards in <?php echo pta_esc($__SelectedClassName !== '' ? $__SelectedClassName : 'this class'); ?></span></div>
    <div class="pta-stat"><i class="fa fa-check-circle"></i><span class="pta-stat__value"><?php echo number_format($__ClassAttended); ?></span><span class="pta-stat__label">Checked In</span></div>
    <div class="pta-stat"><i class="fa fa-user-times"></i><span class="pta-stat__value"><?php echo number_format(count($__Roster) - $__ClassAttended); ?></span><span class="pta-stat__label">Remaining</span></div>
    <div class="pta-stat pta-stat--money"><i class="fa fa-money"></i><span class="pta-stat__value"><?php echo pta_money($__ClassCollected); ?></span><span class="pta-stat__label">Collected (this class)</span></div>
</section>

<?php if(count($__TeacherClasses) > 1){ ?>
<div class="pta-tabs">
    <?php foreach($__TeacherClasses as $tc){
        $isActive = ((string)$tc['classid'] === $__SelectedClassId);
        echo "<a class='pta-tab".($isActive ? ' pta-tab--active' : '')."' href='pta-teacher.php?event=".urlencode($__Event['eventid'])."&amp;class=".urlencode($tc['classid'])."'>".pta_esc($tc['classname'])."</a>";
    } ?>
</div>
<?php } ?>

<div class="cta-panel cta-list-panel">
<div class="cta-panel-heading">
    <span class="cta-icon"><i class="fa fa-clipboard"></i></span>
    <div>
        <h2><?php echo pta_esc($__SelectedClassName !== '' ? $__SelectedClassName : 'Class'); ?> — Check-In Sheet</h2>
        <p><?php echo $__IsOpen ? 'Mark each ward as the parent arrives. Save one ward at a time.' : 'Read-only — the event has not been opened yet.'; ?></p>
    </div>
</div>

<?php if(empty($__Roster)){ ?>
<div class="pta-empty">No wards found for this class.</div>
<?php }else{ ?>
<div class="pta-checkin-list">
<?php
foreach($__Roster as $row){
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
                <?php if($row['checkintime']){ ?><br><?php echo pta_esc((string)$row['checkintime']); ?><?php } ?>
            <?php }else{ ?>
                <span class="pta-badge pta-badge--absent">Absent</span>
            <?php } ?>
            <?php if((int)$row['parent_ward_count'] > 1){ ?><br><span class="pta-badge pta-badge--linked"><i class="fa fa-link"></i> parent linked to <?php echo (int)$row['parent_ward_count']; ?> wards</span><?php } ?>
            </small>
        </div>
        <?php if($__IsOpen){ ?>
        <form id="pta-form-<?php echo pta_esc($row['rosterid']); ?>" class="pta-checkin__form" method="post" action="pta-teacher.php">
            <input type="hidden" name="eventid" value="<?php echo pta_esc($__Event['eventid']); ?>">
            <input type="hidden" name="rosterid" value="<?php echo pta_esc($row['rosterid']); ?>">
            <input type="hidden" name="classid" value="<?php echo pta_esc($__SelectedClassId); ?>">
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
                    <?php if($__IsOpen){ ?><a class="pta-receipt__void" onclick="javascript:return confirm('Void receipt #<?php echo pta_esc($rc['receiptno']); ?>? The amount leaves the totals but stays in the audit trail.');" href="pta-teacher.php?void_payment=<?php echo urlencode($rc['paymentid']); ?>&amp;event=<?php echo urlencode($__Event['eventid']); ?>&amp;class=<?php echo urlencode($__SelectedClassId); ?>"><i class="fa fa-ban"></i> void</a><?php } ?>
                </div>
            <?php } ?>
            <?php if($__IsOpen){ ?>
            <form class="pta-receipts__add" method="post" action="pta-teacher.php" id="pta-pay-<?php echo pta_esc($row['rosterid']); ?>">
                <input type="hidden" name="eventid" value="<?php echo pta_esc($__Event['eventid']); ?>">
                <input type="hidden" name="rosterid" value="<?php echo pta_esc($row['rosterid']); ?>">
                <input type="hidden" name="classid" value="<?php echo pta_esc($__SelectedClassId); ?>">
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

<?php } ?>

</div>
</body>
</html>
