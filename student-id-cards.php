<?php
session_start();
include_once('check-login.php');
include_once('user-management-utils.php');
include_once('company.php');
require_once __DIR__.'/student-id-card-utils.php';

if(!student_id_card_can_access()){
    header('location:'.(function_exists('um_home_link_for_session') ? um_home_link_for_session() : 'index.php'));
    exit();
}

$classId = isset($_GET['class_entryid']) ? trim((string)$_GET['class_entryid']) : '';
$batchId = isset($_GET['batchid']) ? trim((string)$_GET['batchid']) : '';
$focusStudent = isset($_GET['student']) ? trim((string)$_GET['student']) : '';
$showStudents = isset($_GET['load_students']) || $focusStudent !== '';
$issueDate = isset($_GET['issue_date']) ? trim((string)$_GET['issue_date']) : date('Y-m-d');
$validUntil = isset($_GET['valid_until']) ? trim((string)$_GET['valid_until']) : student_id_card_default_valid_until();
$errors = array();
$students = array();
$className = '';
$batchName = '';

if($showStudents){
    if($classId === '' || $batchId === ''){
        $errors[] = 'Select both a class and a batch to generate ID cards.';
    }
    if(student_id_card_normalise_date($issueDate) === ''){
        $errors[] = 'Enter a valid issue date.';
    }
    if(student_id_card_normalise_date($validUntil) === ''){
        $errors[] = 'Enter a valid card expiry date.';
    }elseif($validUntil < $issueDate){
        $errors[] = 'The expiry date must be on or after the issue date.';
    }

    if(count($errors) === 0){
        $students = student_id_card_fetch_students($con, $classId, $batchId);
        if($focusStudent !== ''){
            usort($students, function($left, $right) use ($focusStudent){
                if((string)$left['userid'] === $focusStudent){
                    return -1;
                }
                if((string)$right['userid'] === $focusStudent){
                    return 1;
                }
                return 0;
            });
        }
    }
}

$classOptions = array();
$batchOptions = array();
$branchFilter = student_id_card_branch_filter_sql($con, 'su');
$classSql = 'SELECT class_entryid,class_name FROM tblclassentry ORDER BY class_name';
$batchSql = 'SELECT batchid,batch FROM tblbatch ORDER BY batch ASC';
if(student_id_card_is_read_only_viewer() && $branchFilter !== ''){
    $classSql = "SELECT DISTINCT ce.class_entryid,ce.class_name FROM tblclassentry ce
        INNER JOIN tblclass cl ON cl.class_entryid=ce.class_entryid AND cl.status='active'
        INNER JOIN tblsystemuser su ON su.userid=cl.userid
        WHERE su.systemtype='Student' AND su.status='active' ".$branchFilter.' ORDER BY ce.class_name';
    $batchSql = "SELECT DISTINCT b.batchid,b.batch FROM tblbatch b
        INNER JOIN tblclass cl ON cl.batchid=b.batchid AND cl.status='active'
        INNER JOIN tblsystemuser su ON su.userid=cl.userid
        WHERE su.systemtype='Student' AND su.status='active' ".$branchFilter.' ORDER BY b.batch ASC';
}
$classResult = mysqli_query($con, $classSql);
while($classResult && ($row = mysqli_fetch_array($classResult, MYSQLI_ASSOC))){
    $classOptions[] = $row;
}
$batchResult = mysqli_query($con, $batchSql);
while($batchResult && ($row = mysqli_fetch_array($batchResult, MYSQLI_ASSOC))){
    $batchOptions[] = $row;
}

foreach($classOptions as $option){
    if((string)$option['class_entryid'] === $classId){
        $className = $option['class_name'];
        break;
    }
}
foreach($batchOptions as $option){
    if((string)$option['batchid'] === $batchId){
        $batchName = $option['batch'];
        break;
    }
}

$photoCount = 0;
foreach($students as $student){
    if($student['_photo'] !== ''){
        $photoCount++;
    }
}
$cardsPerPage = 24;
$totalCardPages = max(1, (int)ceil(count($students) / $cardsPerPage));
$currentCardPage = isset($_GET['page']) ? max(1, (int)$_GET['page']) : 1;
$currentCardPage = min($currentCardPage, $totalCardPages);
$visibleStudents = array_slice($students, ($currentCardPage - 1) * $cardsPerPage, $cardsPerPage);
$cardPageBase = array(
    'class_entryid' => $classId,
    'batchid' => $batchId,
    'issue_date' => $issueDate,
    'valid_until' => $validUntil,
    'load_students' => '1',
);
$logo = student_id_card_logo_path();
$schoolName = trim((string)$_CompanyName) !== '' ? $_CompanyName : 'Ayirebi Senior High School';
$schoolAddress = trim((string)$_Address.(($_Address !== '' && $_Location !== '') ? ', ' : '').(string)$_Location);
$schoolPhone = trim((string)$_Telephone1.' '.(string)$_Telephone2);
$directoryUrl = 'viewstudents.php?class_entryid='.rawurlencode($classId).'&batchid='.rawurlencode($batchId).'&showstudent=1';
?>
<!doctype html>
<html lang="en">
<head>
<?php include('links.php'); ?>
<title>Student ID Cards · LiveCampus</title>
<link rel="stylesheet" href="css/student-id-cards.css?v=20261230">
<script src="js/vendor/html-to-image.js" defer></script>
<script src="scripts/student-id-cards.js" defer></script>
</head>
<body class="student-id-card-page">
<div class="header"><?php include('menu.php'); ?></div>
<main class="student-id-card-shell">
    <section class="student-id-card-hero">
        <div class="student-id-card-hero__copy">
            <span class="student-id-card-eyebrow">Student Records</span>
            <h1>Student ID Cards</h1>
            <p>Generate branded front-and-back cards directly from active student records. Download print-ready PDFs or export individual sides as PNG images.</p>
        </div>
        <div class="student-id-card-hero__meta">
            <span><i class="fa fa-id-card-o" aria-hidden="true"></i> CR80 · 85.60 × 53.98 mm</span>
            <a href="<?php echo student_id_card_safe($directoryUrl); ?>"><i class="fa fa-arrow-left" aria-hidden="true"></i> Student directory</a>
        </div>
    </section>

    <section class="student-id-card-panel student-id-card-filter-panel" aria-labelledby="id-card-filter-title">
        <div class="student-id-card-panel__heading">
            <div>
                <span class="student-id-card-eyebrow">Card setup</span>
                <h2 id="id-card-filter-title">Choose students and validity</h2>
            </div>
            <span class="student-id-card-panel__note"><i class="fa fa-shield" aria-hidden="true"></i> Existing permissions apply</span>
        </div>
        <form method="get" action="student-id-cards.php" class="student-id-card-filters">
            <input type="hidden" name="load_students" value="1">
            <label class="student-id-card-field">
                <span>Class</span>
                <select name="class_entryid" id="id_card_class" required>
                    <option value="">Select class</option>
                    <?php foreach($classOptions as $option){ ?>
                    <option value="<?php echo student_id_card_safe($option['class_entryid']); ?>"<?php echo (string)$option['class_entryid'] === $classId ? ' selected' : ''; ?>><?php echo student_id_card_safe($option['class_name']); ?></option>
                    <?php } ?>
                </select>
            </label>
            <label class="student-id-card-field">
                <span>Batch</span>
                <select name="batchid" id="id_card_batch" required>
                    <option value="">Select batch</option>
                    <?php foreach($batchOptions as $option){ ?>
                    <option value="<?php echo student_id_card_safe($option['batchid']); ?>"<?php echo (string)$option['batchid'] === $batchId ? ' selected' : ''; ?>><?php echo student_id_card_safe($option['batch']); ?></option>
                    <?php } ?>
                </select>
            </label>
            <label class="student-id-card-field">
                <span>Issue date</span>
                <input type="date" name="issue_date" value="<?php echo student_id_card_safe($issueDate); ?>" required>
            </label>
            <label class="student-id-card-field">
                <span>Valid until</span>
                <input type="date" name="valid_until" value="<?php echo student_id_card_safe($validUntil); ?>" required>
            </label>
            <button class="student-id-card-button student-id-card-button--primary" type="submit"><i class="fa fa-id-card-o" aria-hidden="true"></i> Load ID cards</button>
        </form>
    </section>

    <?php foreach($errors as $error){ ?>
    <div class="student-id-card-alert" role="alert"><i class="fa fa-exclamation-circle" aria-hidden="true"></i> <?php echo student_id_card_safe($error); ?></div>
    <?php } ?>

    <?php if($showStudents && count($errors) === 0){ ?>
        <section class="student-id-card-stats" aria-label="ID card summary">
            <article><span>Active students</span><strong><?php echo number_format(count($students)); ?></strong></article>
            <article><span>Photos ready</span><strong><?php echo number_format($photoCount); ?></strong></article>
            <article><span>Photo placeholders</span><strong><?php echo number_format(count($students) - $photoCount); ?></strong></article>
            <article><span>Selected this page</span><strong id="student-id-selected-total">0</strong></article>
        </section>

        <?php if(count($students) > 0){ ?>
        <form method="post" action="student-id-card-pdf.php" id="student-id-pdf-form" class="student-id-card-workspace">
            <input type="hidden" name="class_entryid" value="<?php echo student_id_card_safe($classId); ?>">
            <input type="hidden" name="batchid" value="<?php echo student_id_card_safe($batchId); ?>">
            <input type="hidden" name="issue_date" value="<?php echo student_id_card_safe($issueDate); ?>">
            <input type="hidden" name="valid_until" value="<?php echo student_id_card_safe($validUntil); ?>">

            <div class="student-id-card-toolbar">
                <div class="student-id-card-toolbar__group">
                    <span class="student-id-card-toolbar__label">Preview side</span>
                    <div class="student-id-card-segmented" role="group" aria-label="Card preview side">
                        <button type="button" data-show-side="front" aria-pressed="true"><i class="fa fa-id-card-o" aria-hidden="true"></i> Front</button>
                        <button type="button" data-show-side="back" aria-pressed="false"><i class="fa fa-qrcode" aria-hidden="true"></i> Back</button>
                    </div>
                </div>
                <label class="student-id-card-search">
                    <i class="fa fa-search" aria-hidden="true"></i>
                    <input type="search" id="student-id-card-search" placeholder="Search name or student ID" aria-label="Search loaded ID cards">
                </label>
                <div class="student-id-card-toolbar__group student-id-card-toolbar__group--selection">
                    <button class="student-id-card-button student-id-card-button--quiet" type="button" id="student-id-select-all">Select all</button>
                    <button class="student-id-card-button student-id-card-button--quiet" type="button" id="student-id-clear-selection">Clear</button>
                </div>
            </div>

            <div class="student-id-card-export-bar">
                <div>
                    <strong><?php echo student_id_card_safe($className); ?> · <?php echo student_id_card_safe($batchName); ?> Batch</strong>
                    <span>PDFs contain one front page and one back page per student at actual card size.</span>
                </div>
                <div class="student-id-card-export-actions">
                    <button class="student-id-card-button student-id-card-button--quiet" type="button" id="student-id-print-selected"><i class="fa fa-print" aria-hidden="true"></i> Print selected</button>
                    <button class="student-id-card-button student-id-card-button--secondary" type="submit" name="all_students" value="1"><i class="fa fa-files-o" aria-hidden="true"></i> Full class PDF</button>
                    <button class="student-id-card-button student-id-card-button--primary" type="submit" name="generate_pdf" value="selected" id="student-id-download-selected"><i class="fa fa-download" aria-hidden="true"></i> Selected PDF</button>
                </div>
            </div>
            <div class="student-id-card-feedback" id="student-id-card-feedback" role="status" aria-live="polite"></div>

            <div class="student-id-card-grid" id="student-id-card-grid">
                <?php foreach($visibleStudents as $index => $student){
                    $studentId = (string)$student['userid'];
                    $selected = $focusStudent !== '' && $studentId === $focusStudent;
                    $photo = $student['_photo'];
                    $qr = student_id_card_qr_svg(student_id_card_verification_url($studentId, $batchId));
                    $searchText = strtolower($student['_fullname'].' '.$studentId);
                ?>
                <article class="student-id-card-unit<?php echo $selected ? ' is-selected' : ''; ?>" data-student-card data-search="<?php echo student_id_card_safe($searchText); ?>">
                    <div class="student-id-card-unit__header">
                        <label class="student-id-card-check">
                            <input type="checkbox" name="student_ids[]" value="<?php echo student_id_card_safe($studentId); ?>"<?php echo $selected ? ' checked' : ''; ?>>
                            <span><strong><?php echo student_id_card_safe($student['_fullname']); ?></strong><small><?php echo student_id_card_safe($studentId); ?></small></span>
                        </label>
                        <button class="student-id-card-icon-button" type="button" data-download-png data-student-id="<?php echo student_id_card_safe($studentId); ?>" aria-label="Download <?php echo student_id_card_safe($student['_fullname']); ?> card as PNG" title="Download visible side as PNG"><i class="fa fa-download" aria-hidden="true"></i><span>PNG</span></button>
                    </div>

                    <div class="student-id-card-frame">
                        <section class="id-card id-card--front" data-card-side="front" aria-label="Front of ID card for <?php echo student_id_card_safe($student['_fullname']); ?>">
                            <?php if($logo !== ''){ ?><img class="id-card__watermark" src="<?php echo student_id_card_safe($logo); ?>" alt="" aria-hidden="true"><?php } ?>
                            <header class="id-card__header">
                                <?php if($logo !== ''){ ?><img class="id-card__logo" src="<?php echo student_id_card_safe($logo); ?>" alt="School crest"><?php } else { ?><span class="id-card__logo-fallback">SHS</span><?php } ?>
                                <div class="id-card__school"><strong><?php echo student_id_card_safe($schoolName); ?></strong><span>Student identity card</span></div>
                                <span class="id-card__type">STUDENT</span>
                            </header>
                            <div class="id-card__front-body">
                                <div class="id-card__photo">
                                    <?php if($photo !== ''){ ?>
                                    <img src="<?php echo student_id_card_safe($photo); ?>" alt="Passport photograph of <?php echo student_id_card_safe($student['_fullname']); ?>">
                                    <?php } else { ?>
                                    <span><?php echo student_id_card_safe(student_id_card_initials($student) !== '' ? student_id_card_initials($student) : 'ID'); ?></span>
                                    <small>Photo pending</small>
                                    <?php } ?>
                                </div>
                                <div class="id-card__identity">
                                    <span class="id-card__overline">Student name</span>
                                    <h3><?php echo student_id_card_safe($student['_fullname']); ?></h3>
                                    <strong class="id-card__number"><?php echo student_id_card_safe($studentId); ?></strong>
                                    <dl>
                                        <div><dt>Class</dt><dd><?php echo student_id_card_safe($student['class_name']); ?></dd></div>
                                        <div><dt>Batch</dt><dd><?php echo student_id_card_safe($batchName); ?></dd></div>
                                        <div><dt>Residence</dt><dd><?php echo student_id_card_safe($student['_residence']); ?></dd></div>
                                    </dl>
                                </div>
                            </div>
                            <footer class="id-card__footer"><span>ISSUED <?php echo student_id_card_safe(strtoupper(student_id_card_format_date($issueDate))); ?></span><strong>VALID UNTIL <?php echo student_id_card_safe(strtoupper(student_id_card_format_date($validUntil))); ?></strong></footer>
                        </section>

                        <section class="id-card id-card--back" data-card-side="back" aria-label="Back of ID card for <?php echo student_id_card_safe($student['_fullname']); ?>">
                            <header class="id-card__back-header">
                                <strong><?php echo student_id_card_safe($schoolName); ?></strong>
                                <span>CARD INFORMATION</span>
                            </header>
                            <div class="id-card__back-body">
                                <div class="id-card__qr">
                                    <?php if($qr !== ''){ ?><img src="<?php echo student_id_card_safe($qr); ?>" alt="QR code to verify student <?php echo student_id_card_safe($studentId); ?>"><?php } else { ?><span>QR unavailable</span><?php } ?>
                                    <small>Scan to verify</small>
                                </div>
                                <div class="id-card__instructions">
                                    <h3>Student identification</h3>
                                    <p>This card identifies the named student for the batch shown on the front. Confirm the photograph and current record when requested.</p>
                                    <p>If found, please return this card to the school administration.</p>
                                    <span class="id-card__signature">Authorised signature</span>
                                </div>
                            </div>
                            <footer class="id-card__back-footer">
                                <span><?php echo student_id_card_safe($schoolAddress !== '' ? $schoolAddress : 'School Administration'); ?></span>
                                <strong><?php echo student_id_card_safe($schoolPhone !== '' ? $schoolPhone : $studentId); ?></strong>
                            </footer>
                        </section>
                    </div>
                </article>
                <?php } ?>
            </div>
            <div class="student-id-card-search-empty" id="student-id-card-search-empty" hidden>
                <i class="fa fa-search" aria-hidden="true"></i>
                <h3>No matching cards</h3>
                <p>Clear the search to see every student on this page.</p>
            </div>
            <?php if($totalCardPages > 1){ ?>
            <nav class="student-id-card-pagination" aria-label="ID card preview pages">
                <?php if($currentCardPage > 1){ $cardPageBase['page'] = $currentCardPage - 1; ?>
                <a class="student-id-card-button student-id-card-button--quiet" href="student-id-cards.php?<?php echo student_id_card_safe(http_build_query($cardPageBase)); ?>" rel="prev"><i class="fa fa-chevron-left" aria-hidden="true"></i> Previous</a>
                <?php } else { ?><span></span><?php } ?>
                <span>Page <strong><?php echo number_format($currentCardPage); ?></strong> of <?php echo number_format($totalCardPages); ?> · <?php echo number_format(count($visibleStudents)); ?> cards shown</span>
                <?php if($currentCardPage < $totalCardPages){ $cardPageBase['page'] = $currentCardPage + 1; ?>
                <a class="student-id-card-button student-id-card-button--quiet" href="student-id-cards.php?<?php echo student_id_card_safe(http_build_query($cardPageBase)); ?>" rel="next">Next <i class="fa fa-chevron-right" aria-hidden="true"></i></a>
                <?php } else { ?><span></span><?php } ?>
            </nav>
            <?php } ?>
        </form>
        <?php } else { ?>
        <section class="student-id-card-empty">
            <i class="fa fa-id-card-o" aria-hidden="true"></i>
            <h2>No active students found</h2>
            <p>There are no active student registrations for this class and batch. Choose another selection or register the students first.</p>
            <a class="student-id-card-button student-id-card-button--secondary" href="viewstudents.php"><i class="fa fa-users" aria-hidden="true"></i> Open student directory</a>
        </section>
        <?php } ?>
    <?php } elseif(!$showStudents){ ?>
    <section class="student-id-card-empty student-id-card-empty--intro">
        <i class="fa fa-id-card-o" aria-hidden="true"></i>
        <h2>Ready to create student ID cards</h2>
        <p>Select a class and batch above. The generator will use existing student photos, names, ID numbers, classes, and residence details.</p>
        <div class="student-id-card-intro-points"><span><i class="fa fa-check" aria-hidden="true"></i> Front and back</span><span><i class="fa fa-check" aria-hidden="true"></i> PNG and PDF</span><span><i class="fa fa-check" aria-hidden="true"></i> QR verification</span></div>
    </section>
    <?php } ?>
</main>
</body>
</html>
