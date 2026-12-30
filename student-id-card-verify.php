<?php
session_start();
include_once('check-login.php');
include_once('company.php');
require_once __DIR__.'/student-id-card-utils.php';

$studentId = isset($_GET['student']) ? trim((string)$_GET['student']) : '';
$batchId = isset($_GET['batchid']) ? trim((string)$_GET['batchid']) : '';
$isOwnCard = isset($_SESSION['USERID'], $_SESSION['SYSTEMTYPE']) &&
    $_SESSION['SYSTEMTYPE'] === 'Student' &&
    (string)$_SESSION['USERID'] === $studentId;

if(!student_id_card_can_access() && !$isOwnCard){
    http_response_code(403);
    header('location:index.php');
    exit();
}

$student = ($studentId !== '' && $batchId !== '') ? student_id_card_find_student($con, $studentId, $batchId) : null;
$batchName = $batchId;
if($batchId !== ''){
    $batchResult = mysqli_query($con, "SELECT batch FROM tblbatch WHERE batchid='".mysqli_real_escape_string($con, $batchId)."' LIMIT 1");
    if($batchResult && ($batchRow = mysqli_fetch_array($batchResult, MYSQLI_ASSOC))){
        $batchName = $batchRow['batch'];
    }
}
$recordActive = $student && strtolower((string)$student['status']) === 'active' && strtolower((string)$student['class_status']) === 'active';
$schoolName = trim((string)$_CompanyName) !== '' ? $_CompanyName : 'Ayirebi Senior High School';
$logo = student_id_card_logo_path();
$returnUrl = student_id_card_can_access() ? 'student-id-cards.php' : 'student-page.php';
?>
<!doctype html>
<html lang="en">
<head>
<?php include('links.php'); ?>
<title>Verify Student ID · LiveCampus</title>
<style>
body.student-id-verify-page{min-height:100dvh;background:#f3f6f8;color:#142438;font-family:"Segoe UI",system-ui,-apple-system,Arial,sans-serif}.student-id-verify-main{display:grid;min-height:100dvh;place-items:center;padding:24px}.student-id-verify-card{width:min(100%,560px);overflow:hidden;border:1px solid #dce4eb;border-radius:22px;background:#fff;box-shadow:0 22px 55px rgba(16,37,63,.12)}.student-id-verify-head{display:flex;align-items:center;gap:14px;padding:22px 24px;background:#10253f;color:#fff}.student-id-verify-head img{width:54px;height:54px;object-fit:contain}.student-id-verify-head strong{display:block;font-size:1rem;text-transform:uppercase}.student-id-verify-head span{display:block;margin-top:5px;color:#c9d8e5;font-size:.8rem;letter-spacing:.12em;text-transform:uppercase}.student-id-verify-body{padding:28px}.student-id-verify-status{display:inline-flex;align-items:center;gap:8px;padding:8px 12px;border-radius:999px;background:#e9f7f3;color:#0b5c56;font-size:.82rem;font-weight:800}.student-id-verify-status.is-review{background:#fff4e0;color:#8a5500}.student-id-verify-status.is-missing{background:#fff1f1;color:#a61b1b}.student-id-verify-body h1{margin:18px 0 8px;color:#10253f;font-size:1.8rem;line-height:1.2}.student-id-verify-body>p{margin:0 0 22px;color:#526174;font-size:1rem;line-height:1.65}.student-id-verify-details{display:grid;grid-template-columns:1fr 1fr;gap:14px;margin:0}.student-id-verify-details div{padding:13px 14px;border:1px solid #dce4eb;border-radius:10px;background:#f8fafb}.student-id-verify-details dt{color:#526174;font-size:.72rem;font-weight:750;letter-spacing:.08em;text-transform:uppercase}.student-id-verify-details dd{margin:5px 0 0;color:#142438;font-size:.95rem;font-weight:750;overflow-wrap:anywhere}.student-id-verify-note{margin-top:22px!important;margin-bottom:0!important;font-size:.85rem!important}.student-id-verify-action{display:inline-flex;min-height:44px;align-items:center;justify-content:center;gap:8px;margin-top:22px;padding:0 16px;border-radius:10px;background:#0f766e;color:#fff;font-weight:750;text-decoration:none}.student-id-verify-action:hover{background:#0b5c56}.student-id-verify-action:focus-visible{outline:3px solid rgba(15,118,110,.3);outline-offset:2px}@media(max-width:480px){.student-id-verify-main{padding:12px}.student-id-verify-body{padding:22px 18px}.student-id-verify-details{grid-template-columns:1fr}.student-id-verify-head{padding:18px}.student-id-verify-action{width:100%}}
</style>
</head>
<body class="student-id-verify-page">
<main class="student-id-verify-main">
    <section class="student-id-verify-card" aria-labelledby="verify-title">
        <header class="student-id-verify-head">
            <?php if($logo !== ''){ ?><img src="<?php echo student_id_card_safe($logo); ?>" alt="School crest"><?php } ?>
            <div><strong><?php echo student_id_card_safe($schoolName); ?></strong><span>Student ID verification</span></div>
        </header>
        <div class="student-id-verify-body">
            <?php if($student){ ?>
            <span class="student-id-verify-status<?php echo $recordActive ? '' : ' is-review'; ?>"><i class="fa <?php echo $recordActive ? 'fa-check-circle' : 'fa-exclamation-circle'; ?>" aria-hidden="true"></i> <?php echo $recordActive ? 'Active student record found' : 'Record requires review'; ?></span>
            <h1 id="verify-title"><?php echo student_id_card_safe($student['_fullname']); ?></h1>
            <p>The student ID and batch on this card match a record in the school portal. Compare the photograph and printed details with the physical card.</p>
            <dl class="student-id-verify-details">
                <div><dt>Student ID</dt><dd><?php echo student_id_card_safe($student['userid']); ?></dd></div>
                <div><dt>Class</dt><dd><?php echo student_id_card_safe($student['class_name']); ?></dd></div>
                <div><dt>Batch</dt><dd><?php echo student_id_card_safe($batchName); ?></dd></div>
                <div><dt>Record status</dt><dd><?php echo student_id_card_safe(ucfirst((string)$student['status'])); ?></dd></div>
            </dl>
            <p class="student-id-verify-note">Verification confirms the current database record. Also check the card’s printed issue and expiry dates before accepting it.</p>
            <?php } else { ?>
            <span class="student-id-verify-status is-missing"><i class="fa fa-times-circle" aria-hidden="true"></i> No matching record</span>
            <h1 id="verify-title">ID card not verified</h1>
            <p>No student record matches the ID and batch encoded in this card, or the record is outside your permitted branch.</p>
            <?php } ?>
            <a class="student-id-verify-action" href="<?php echo student_id_card_safe($returnUrl); ?>"><i class="fa fa-arrow-left" aria-hidden="true"></i> Return to portal</a>
        </div>
    </section>
</main>
</body>
</html>
