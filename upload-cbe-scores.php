<?php
session_start();
register_shutdown_function(function () {
    $lastError = error_get_last();
    if (!$lastError) {
        return;
    }
    $fatalTypes = array(E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR, E_USER_ERROR);
    if (!in_array($lastError['type'], $fatalTypes, true)) {
        return;
    }
    $message = "CBE upload fatal: ".$lastError['message']." in ".basename($lastError['file']).":".$lastError['line'];
    @file_put_contents(__DIR__.DIRECTORY_SEPARATOR."score-upload-fatal.log", "[".date('Y-m-d H:i:s')."] ".$message.PHP_EOL, FILE_APPEND);
    if (!headers_sent()) {
        @http_response_code(500);
        @header('Content-Type: text/plain; charset=utf-8');
    }
    echo 'The upload could not be completed. Please try again or contact the school administrator.';
});

include("dbstring.php");
include("check-login.php");
include("audit_notifications.php");
include("class-teacher-utils.php");
include("score-entry-utils.php");
include_once("semester-registry-utils.php");
require_once("simplexlsx.class.php");
include_once("cbe-upload-utils.php");
include_once("assessment-components-utils.php");
semester_registry_ensure_academic_year_column($con);
cbe_ensure_cass_column($con);

if(!(class_teacher_is_teacher() || class_teacher_is_admin())){
    header("location:".class_teacher_landing_page());
    exit();
}

$pageFile = "upload-cbe-scores.php";
$pageTitle = "Upload CBE National Scores";
/* The 60/40 distribution: four assessments (combined raw ratio scaled to 60) plus the
   end-of-term examination (40%). Each upload is one assessment. */
$assessmentTypes = cbe_assessment_components();
if(empty($_SESSION['cbe_csrf'])){ $_SESSION['cbe_csrf'] = bin2hex(random_bytes(32)); }
if($_SERVER['REQUEST_METHOD'] === 'POST' &&
    (!is_string($_POST['csrf'] ?? null) || !hash_equals($_SESSION['cbe_csrf'], $_POST['csrf']))){
    http_response_code(403);
    exit('Session verification failed. Reload the upload page and try again.');
}

$teacherId = isset($_SESSION['USERID']) ? trim((string)$_SESSION['USERID']) : "";
$teacherIdSafe = mysqli_real_escape_string($con, $teacherId);

$selectedClassId = trim((string)(isset($_REQUEST['class_ID']) ? $_REQUEST['class_ID'] : ''));
$selectedTermId = trim((string)(isset($_REQUEST['term_ID']) ? $_REQUEST['term_ID'] : ''));
$selectedBatchId = trim((string)(isset($_REQUEST['batch_ID']) ? $_REQUEST['batch_ID'] : ''));
$selectedSubjectId = trim((string)(isset($_REQUEST['subject_ID']) ? $_REQUEST['subject_ID'] : ''));
$selectedYearId = semester_registry_normalize_year(isset($_REQUEST['year_ID']) ? $_REQUEST['year_ID'] : '');

function cbe_finish($messages, $classId = "", $termId = "", $batchId = "", $subjectId = "", $yearId = ""){
    $_SESSION['Message'] = implode("", $messages);
    header("location:".score_entry_build_url($GLOBALS['pageFile'], $classId, $termId, $batchId, $subjectId, "", $yearId));
    exit();
}

/* ------------------------------------------------------------------ */
/* Load assignments for the signed-in teacher (same scope as manual    */
/* score entry).                                                       */
/* ------------------------------------------------------------------ */
$assignments = array();
$selectedAssignment = null;

$assignmentSql = "SELECT
        sa.assignmentid,
        sa.classid AS class_entryid,
        sa.batchid,
        sa.termname,
        sa.datetimeentry AS assignment_datetimeentry,
        ".semester_registry_assignment_year_sql("sa")." AS assignment_year,
        sc.subjectid,
        sub.subject,
        ce.class_name,
        COALESCE(bh.batch, '') AS batch,
        MAX(bh.datetimeentry) AS batch_sort
    FROM tblsubjectassignment sa
    INNER JOIN tblsubjectclassification sc ON sa.classificationid=sc.classificationid
    INNER JOIN tblsubject sub ON sc.subjectid=sub.subjectid
    INNER JOIN tblclassentry ce ON sc.classid=ce.class_entryid
    LEFT JOIN tblbatch bh ON bh.batchid=sa.batchid
    WHERE sa.userid='$teacherIdSafe' AND sa.status='active'
    GROUP BY sa.assignmentid, sa.classid, sa.batchid, sa.termname, sc.subjectid, sub.subject, ce.class_name, bh.batch
    ORDER BY batch_sort DESC, sa.termname DESC, ce.class_name ASC, sub.subject ASC";
$assignmentRes = mysqli_query($con, $assignmentSql);
if($assignmentRes){
    while($row = mysqli_fetch_array($assignmentRes, MYSQLI_ASSOC)){
        if(assessment_scheme_for_period($row['assignment_year'], $row['termname']) !== 'cbe'){ continue; }
        $row['session_label'] = score_entry_session_label($row['assignment_datetimeentry'], $row['batch'], $row['termname'], $row['assignment_year']);
        $row['search_label'] = strtolower(trim($row['class_name']." ".$row['subject']." ".$row['session_label']." ".$row['batch']." semester ".$row['termname']));
        $row['approval_meta'] = score_entry_assignment_approval_meta($con, $row);
        $assignments[] = $row;
        if(
            $selectedClassId !== "" && $selectedBatchId !== "" && $selectedTermId !== "" &&
            $selectedSubjectId !== "" && $selectedYearId !== "" &&
            $selectedClassId === (string)$row['class_entryid'] &&
            $selectedBatchId === (string)$row['batchid'] &&
            $selectedTermId === (string)$row['termname'] &&
            $selectedSubjectId === (string)$row['subjectid'] &&
            $selectedYearId === (string)$row['assignment_year']
        ){
            $selectedAssignment = $row;
        }
    }
}

/* ------------------------------------------------------------------ */
/* POST: parse + preview                                               */
/* ------------------------------------------------------------------ */
if($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'parse'){
    $messages = array();
    $scoreType = trim((string)(isset($_POST['testtype']) ? $_POST['testtype'] : ''));
    if($teacherId === ""){
        $messages[] = score_entry_alert("error", "Your teacher session could not be confirmed. Please log in again.");
        cbe_finish($messages);
    }
    if(!$selectedAssignment){
        $messages[] = score_entry_alert("error", "Choose a class and subject sheet before uploading a CBE export.");
        cbe_finish($messages);
    }
    if(!isset($assessmentTypes[$scoreType])){
        $messages[] = score_entry_alert("error", "Choose which of the five assessments this CBE file represents.");
        cbe_finish($messages, $selectedClassId, $selectedTermId, $selectedBatchId, $selectedSubjectId, $selectedYearId);
    }
    $componentWeight = $scoreType === 'End-of-Term Examination' ? 40.0 : 0.0;

    if(assessment_scheme_for_period($selectedAssignment['assignment_year'], $selectedAssignment['termname']) !== 'cbe'){
        cbe_finish(array(score_entry_alert('error', 'CBE uploads are available only from academic year 2027, Semester 1. Earlier periods use the existing score-entry system.')));
    }

    $approvalMeta = $selectedAssignment['approval_meta'];
    if($approvalMeta && !empty($approvalMeta['score_edit_locked'])){
        $messages[] = score_entry_scope_lock_alert($approvalMeta);
        cbe_finish($messages, $selectedClassId, $selectedTermId, $selectedBatchId, $selectedSubjectId, $selectedYearId);
    }

    if(!isset($_FILES['cbe_file']) || !is_uploaded_file($_FILES['cbe_file']['tmp_name'])){
        $messages[] = score_entry_alert("error", "Choose the CBE Excel export (.xlsx) before uploading.");
        cbe_finish($messages, $selectedClassId, $selectedTermId, $selectedBatchId, $selectedSubjectId, $selectedYearId);
    }
    $fileError = cbe_workbook_file_error($_FILES['cbe_file']['tmp_name']);
    if($_FILES['cbe_file']['error'] !== UPLOAD_ERR_OK || $fileError !== ''){
        cbe_finish(array(score_entry_alert('error', $fileError !== '' ? $fileError : 'The file upload did not complete. Please upload the workbook again.')));
    }

    $studentContext = score_entry_assignment_student_context(
        $con,
        $selectedAssignment['assignmentid'],
        $selectedAssignment['class_entryid'],
        $selectedAssignment['batchid'],
        $selectedAssignment['assignment_year'],
        $selectedAssignment['termname']
    );
    $rosterUserIds = $studentContext['userids'];
    if(count($rosterUserIds) === 0){
        $messages[] = score_entry_alert("warning", "No students are registered for this sheet yet, so a CBE export cannot be matched.");
        cbe_finish($messages, $selectedClassId, $selectedTermId, $selectedBatchId, $selectedSubjectId, $selectedYearId);
    }
    $roster = cbe_load_roster($con, $rosterUserIds);

    $parseError = "";
    $parsed = cbe_parse_workbook($_FILES['cbe_file']['tmp_name'], $parseError);
    if(count($parsed) === 0){
        $messages[] = score_entry_alert("error", $parseError !== "" ? $parseError : "The workbook could not be read.");
        cbe_finish($messages, $selectedClassId, $selectedTermId, $selectedBatchId, $selectedSubjectId, $selectedYearId);
    }

    /* The whole file must belong to one subject and one overall mark. The
       official AssRefID export does not carry a subject name — only a subject
       code (SID) — so the name check only runs when the file states one. */
    $subjectNorm = preg_replace('/[^a-z0-9]/', '', strtolower((string)$selectedAssignment['subject']));
    $fileSubjectNorm = preg_replace('/[^a-z0-9]/', '', strtolower((string)$parsed[0]['subject']));
    if($fileSubjectNorm !== '' && $fileSubjectNorm !== $subjectNorm){
        $messages[] = score_entry_alert("error", "This export is for '".trim((string)$parsed[0]['subject'])."' but the selected sheet is '".trim((string)$selectedAssignment['subject'])."'. Open the correct subject sheet and try again.");
        cbe_finish($messages, $selectedClassId, $selectedTermId, $selectedBatchId, $selectedSubjectId, $selectedYearId);
    }
    $subjectVerified = ($fileSubjectNorm !== '');
    /* Exports mixing more than one SID (subject code) are rejected. */
    $sidValues = array();
    foreach($parsed as $row){
        $rowSubject = preg_replace('/[^a-z0-9]/', '', strtolower((string)$row['subject']));
        if($rowSubject !== '' && $rowSubject !== $subjectNorm){
            cbe_finish(array(score_entry_alert('error', 'The workbook includes another subject. Upload one subject at a time.')));
        }
        if(trim((string)$row['sid']) !== ''){
            $sidValues[trim((string)$row['sid'])] = true;
        }
    }
    if(count($sidValues) > 1){
        $messages[] = score_entry_alert("error", "This export mixes more than one subject code (".implode(', ', array_keys($sidValues))."). Upload one subject's export at a time.");
        cbe_finish($messages, $selectedClassId, $selectedTermId, $selectedBatchId, $selectedSubjectId, $selectedYearId);
    }
    foreach(array('cid','tid','mid') as $sourceField){
        $codes = array_unique(array_filter(array_column($parsed, $sourceField), function($value){ return trim((string)$value) !== ''; }));
        if(count($codes) > 1){
            cbe_finish(array(score_entry_alert('error', 'The workbook mixes source '.strtoupper($sourceField).' codes. Upload a single class and assessment export.')));
        }
    }
    $overallValues = array();
    foreach($parsed as $row){
        if($row['overall'] !== ''){
            $overallValues[$row['overall']] = true;
        }
    }
    if(count($overallValues) !== 1){
        $messages[] = score_entry_alert("error", "The export mixes different 'OverallScore' values. Upload one assessment at a time.");
        cbe_finish($messages, $selectedClassId, $selectedTermId, $selectedBatchId, $selectedSubjectId, $selectedYearId);
    }
    $overallValue = (float)array_key_first($overallValues);
    if(!is_numeric(array_key_first($overallValues)) || !is_finite($overallValue) || $overallValue > 999999.9999 || abs($overallValue-round($overallValue,4)) > 0.0000001){
        cbe_finish(array(score_entry_alert('error', 'Enter a finite assessment maximum up to 999999.9999, with no more than four decimal places.')));
    }
    if($overallValue <= 0){
        $messages[] = score_entry_alert("error", "The export does not state a valid 'OverallScore'. Upload the unmodified CBE export.");
        cbe_finish($messages, $selectedClassId, $selectedTermId, $selectedBatchId, $selectedSubjectId, $selectedYearId);
    }

    /* Score validation per row. */
    $validRows = array();
    $seenReferences = array();
    foreach($parsed as $row){
        if($row['cass_refid'] === '' || isset($seenReferences[$row['cass_refid']])){
            cbe_finish(array(score_entry_alert('error', 'The workbook contains a missing or repeated assessment reference. Correct the file before importing.')));
        }
        $seenReferences[$row['cass_refid']] = true;
        $scoreRaw = trim((string)$row['score']);
        if($scoreRaw === ''){
            continue;
        }
        if(!is_numeric($scoreRaw)){
            $row['bad_score'] = true;
            $validRows[] = $row;
            continue;
        }
        $scoreValue = (float)$scoreRaw;
        if(!is_finite($scoreValue) || $scoreValue < 0 || $scoreValue > $overallValue || abs($scoreValue-round($scoreValue,4)) > 0.0000001 || !is_numeric($row['overall']) || (float)$row['overall'] !== $overallValue){
            $row['bad_score'] = true;
            $validRows[] = $row;
            continue;
        }
        $row['score_value'] = rtrim(rtrim(number_format($scoreValue, 4, '.', ''), '0'), '.');
        if($row['score_value'] === ''){
            $row['score_value'] = '0';
        }
        /* The examination can be scaled immediately; CA awaits all four maxima. */
        $row['weighted_value'] = $componentWeight > 0 ? (string)cbe_weighted_mark($scoreValue, $overallValue, $componentWeight) : 'Pending all four assessments';
        if($row['weighted_value'] === ''){
            $row['weighted_value'] = '0';
        }
        $validRows[] = $row;
    }
    if(count($validRows) === 0){
        $messages[] = score_entry_alert("warning", "No score rows were found in the export.");
        cbe_finish($messages, $selectedClassId, $selectedTermId, $selectedBatchId, $selectedSubjectId, $selectedYearId);
    }

    /* Existing marks so already-scored students are flagged, not duplicated. */
    $assignmentIdSafe = mysqli_real_escape_string($con, (string)$selectedAssignment['assignmentid']);
    $scoreTypeSafe = mysqli_real_escape_string($con, $scoreType);
    $existingUserIds = array();
    $existingRes = mysqli_query($con, "SELECT userid FROM tblmark WHERE assignmentid='$assignmentIdSafe' AND testtype='$scoreTypeSafe' AND status='active'");
    if($existingRes){
        while($er = mysqli_fetch_array($existingRes, MYSQLI_ASSOC)){
            $existingUserIds[(string)$er['userid']] = true;
        }
    }

    $matched = cbe_propose_matches($validRows, $roster, $existingUserIds);

    $_SESSION['cbe_upload_preview'] = array(
        'version' => '2027-dynamic-60-v2',
        'teacher_id' => $teacherId,
        'created_at' => time(),
        'source_file' => basename((string)$_FILES['cbe_file']['name']),
        'source_sha256' => hash_file('sha256', $_FILES['cbe_file']['tmp_name']),
        'assignmentid' => (string)$selectedAssignment['assignmentid'],
        'class_id' => $selectedClassId,
        'term_id' => $selectedTermId,
        'batch_id' => $selectedBatchId,
        'subject_id' => $selectedSubjectId,
        'year_id' => $selectedYearId,
        'testtype' => $scoreType,
        'weight' => rtrim(rtrim(number_format($componentWeight, 2), '0'), '.'),
        'overall' => rtrim(rtrim(number_format($overallValue, 4, '.', ''), '0'), '.'),
        'subject' => (string)$selectedAssignment['subject'],
        'subject_verified' => $subjectVerified,
        'sid' => count($sidValues) === 1 ? (string)array_key_first($sidValues) : '',
        'class_name' => (string)$selectedAssignment['class_name'],
        'session_label' => (string)$selectedAssignment['session_label'],
        'rows' => $matched,
    );
    header("location:".score_entry_build_url($pageFile, $selectedClassId, $selectedTermId, $selectedBatchId, $selectedSubjectId, "", $selectedYearId)."&step=preview");
    exit();
}

/* ------------------------------------------------------------------ */
/* POST: confirm and save                                              */
/* ------------------------------------------------------------------ */
if($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'confirm'){
    $messages = array();
    $preview = isset($_SESSION['cbe_upload_preview']) && is_array($_SESSION['cbe_upload_preview']) ? $_SESSION['cbe_upload_preview'] : null;
    unset($_SESSION['cbe_upload_preview']);

    if($teacherId === ""){
        $messages[] = score_entry_alert("error", "Your teacher session could not be confirmed. Please log in again.");
        cbe_finish($messages);
    }
    if(!$preview){
        $messages[] = score_entry_alert("warning", "The preview expired. Upload the CBE export again.");
        cbe_finish($messages);
    }
    if(($preview['version'] ?? '') !== '2027-dynamic-60-v2' || ($preview['teacher_id'] ?? '') !== $teacherId || time() - ($preview['created_at'] ?? 0) > 3600){
        cbe_finish(array(score_entry_alert('error', 'The preview is outdated. Upload the workbook again.')));
    }
    if(($_POST['confirm_scope'] ?? '') !== '1'){
        cbe_finish(array(score_entry_alert('error', 'Confirm the subject, assessment category and semester before saving. Upload again to review.')));
    }

    $assignmentId = (string)$preview['assignmentid'];
    $scoreType = (string)$preview['testtype'];
    $overall = (string)$preview['overall'];
    $include = isset($_POST['include']) && is_array($_POST['include']) ? $_POST['include'] : array();
    $matchChoice = isset($_POST['match']) && is_array($_POST['match']) ? $_POST['match'] : array();

    if(!isset($assessmentTypes[$scoreType])){
        $messages[] = score_entry_alert("error", "Invalid assessment type in preview. Upload again.");
        cbe_finish($messages);
    }
    $componentWeight = $scoreType === 'End-of-Term Examination' ? 40.0 : 0.0;

    $assignmentIdSafe = mysqli_real_escape_string($con, $assignmentId);
    $authRes = mysqli_query($con, "SELECT sa.assignmentid, sa.classid, sa.batchid, sa.termname,
        ".semester_registry_assignment_year_sql("sa")." AS assignment_year
        FROM tblsubjectassignment sa
        WHERE sa.assignmentid='$assignmentIdSafe' AND sa.userid='$teacherIdSafe' LIMIT 1");
    $authRow = $authRes ? mysqli_fetch_array($authRes, MYSQLI_ASSOC) : false;
    if(!$authRow){
        $messages[] = score_entry_alert("error", "That sheet no longer belongs to your account.");
        cbe_finish($messages);
    }
    if(assessment_scheme_for_period($authRow['assignment_year'], $authRow['termname']) !== 'cbe'){
        cbe_finish(array(score_entry_alert('error', 'This assignment is not in the new 2027-onward assessment period.')));
    }
    $approvalMeta = score_entry_assignment_approval_meta($con, $authRow);
    if($approvalMeta && !empty($approvalMeta['score_edit_locked'])){
        $messages[] = score_entry_scope_lock_alert($approvalMeta);
        cbe_finish($messages, (string)$preview['class_id'], (string)$preview['term_id'], (string)$preview['batch_id'], (string)$preview['subject_id'], (string)$preview['year_id']);
    }

    $studentContext = score_entry_assignment_student_context(
        $con, $assignmentId, $authRow['classid'], $authRow['batchid'], $authRow['assignment_year'], $authRow['termname']
    );
    $allowedStudentIds = array_flip($studentContext['userids']);

    $savedCount = 0;
    $duplicateCount = 0;
    $invalidCount = 0;
    $unmatchedCount = 0;

    // Reject duplicate manual selections before writing anything.
    $selectedStudents = array();
    foreach($preview['rows'] as $index => $row){
        if(($include[$index] ?? '') !== '1'){ continue; }
        $chosen = trim((string)($matchChoice[$index] ?? ''));
        if($chosen !== '' && isset($selectedStudents[$chosen])){
            cbe_finish(array(score_entry_alert('error', 'Two source rows were matched to the same student. Upload again and correct the selections.')));
        }
        if($chosen !== ''){ $selectedStudents[$chosen] = true; }
    }
    $importLocked = false;
    try{
        mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
        cbe_ensure_import_audit($con);
        $engineRes = mysqli_query($con, "SELECT TABLE_NAME,ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME IN ('tblmark','tblsystemuser','tblcbeimportaudit')");
        $engineCount = 0;
        while($engine = mysqli_fetch_assoc($engineRes)){
            $engineCount++;
            if(strtoupper($engine['ENGINE']) !== 'INNODB'){ throw new RuntimeException('CBE imports require InnoDB tables for atomic saving.'); }
        }
        if($engineCount !== 3){ throw new RuntimeException('Required import tables are missing.'); }
        // Serialize imports across assignments while saving shared student references.
        $lockRes = mysqli_query($con, "SELECT GET_LOCK('cbe_score_import', 5) AS acquired");
        $importLocked = (int)mysqli_fetch_assoc($lockRes)['acquired'] === 1;
        if(!$importLocked){ throw new RuntimeException('Another upload is being saved. Please try again shortly.'); }
        mysqli_begin_transaction($con);

    foreach($preview['rows'] as $index => $row){
        if(!isset($include[$index]) || (string)$include[$index] !== '1'){
            continue;
        }
        if(!empty($row['bad_score'])){
            $invalidCount++;
            continue;
        }
        $chosenUserId = isset($matchChoice[$index]) ? trim((string)$matchChoice[$index]) : '';
        if($chosenUserId === '' || !isset($allowedStudentIds[$chosenUserId])){
            $unmatchedCount++;
            continue;
        }
        /* Save raw scores in the audit, then refresh all audited contributions
           for this subject/student inside the same transaction. */
        $scoreValue = $componentWeight > 0 ? (string)cbe_weighted_mark($row['score_value'], $overall, $componentWeight) : '0';
        if($scoreValue === '' || !is_numeric($scoreValue) || (float)$scoreValue < 0 || (float)$scoreValue > $componentWeight){
            $invalidCount++;
            continue;
        }

        $userIdSafe = mysqli_real_escape_string($con, $chosenUserId);
        $dupRes = mysqli_query($con, "SELECT 1 FROM tblmark WHERE assignmentid='$assignmentIdSafe' AND userid='$userIdSafe' AND status='active' AND testtype='".mysqli_real_escape_string($con, $scoreType)."' LIMIT 1");
        if($dupRes && mysqli_num_rows($dupRes) > 0){
            $duplicateCount++;
            continue;
        }

        $markIdSafe = mysqli_real_escape_string($con, cbe_new_mark_id());
        $markSafe = mysqli_real_escape_string($con, $scoreValue);
        $weightSafe = mysqli_real_escape_string($con, rtrim(rtrim(number_format($componentWeight, 2), '0'), '.'));
        $scoreTypeSafe = mysqli_real_escape_string($con, $scoreType);
        $recordedBySafe = mysqli_real_escape_string($con, $teacherId);
        cbe_store_cass_mapping($con, $chosenUserId, isset($row['cass_refid']) ? $row['cass_refid'] : '');
        $insertRes = mysqli_query($con, "INSERT INTO tblmark(markid,assignmentid,userid,testtype,mark,totalmark,datetimeentry,status,recordedby)
            VALUES('$markIdSafe','$assignmentIdSafe','$userIdSafe','$scoreTypeSafe','$markSafe','$weightSafe',NOW(),'active','$recordedBySafe')");
        if($insertRes){
            $savedCount++;
            $audit = mysqli_prepare($con, 'INSERT INTO tblcbeimportaudit (markid,source_file,source_sha256,source_reference,raw_score,raw_maximum,component_weight,recordedby,recorded_at) VALUES (?,?,?,?,?,?,?,?,NOW())');
            $rawScore = (float)$row['score_value'];
            $rawMaximum = (float)$overall;
            mysqli_stmt_bind_param($audit, 'ssssddds', $markIdSafe, $preview['source_file'], $preview['source_sha256'], $row['cass_refid'], $rawScore, $rawMaximum, $componentWeight, $teacherId);
            if(!mysqli_stmt_execute($audit)){ throw new RuntimeException('The import audit could not be saved.'); }
            mysqli_stmt_close($audit);
            cbe_sync_weighted_marks($con, $assignmentId, $chosenUserId);
        }else{
            throw new RuntimeException('The marks could not be saved.');
        }
    }
        mysqli_commit($con);
    }catch(Throwable $error){
        mysqli_rollback($con);
        error_log('CBE import failed: '.$error->getMessage());
        if($importLocked){ mysqli_query($con, "SELECT RELEASE_LOCK('cbe_score_import')"); }
        $failureMessage = $error instanceof DomainException ? htmlspecialchars($error->getMessage(), ENT_QUOTES, 'UTF-8') : 'The upload could not be completed. No marks from this upload were saved. Check student reference mappings and database permissions, then upload again.';
        cbe_finish(array(score_entry_alert('error', $failureMessage)));
    }
    if($importLocked){ mysqli_query($con, "SELECT RELEASE_LOCK('cbe_score_import')"); }

    if($savedCount > 0){
        $messages[] = score_entry_alert("success", "Saved ".$scoreType." for ".$savedCount." student(s). The four assessments are combined and scaled to 60 when complete; the examination is scaled to 40.");
    }
    if($duplicateCount > 0){
        $messages[] = score_entry_alert("warning", $duplicateCount." row(s) skipped because those students already have a saved ".$scoreType." in this sheet.");
    }
    if($unmatchedCount > 0){
        $messages[] = score_entry_alert("warning", $unmatchedCount." row(s) skipped because no valid student was matched.");
    }
    if($invalidCount > 0){
        $messages[] = score_entry_alert("error", $invalidCount." row(s) had invalid scores and were skipped.");
    }
    if($savedCount === 0){
        $messages[] = score_entry_alert("info", "No scores were saved from this preview.");
    }

    if($savedCount > 0 && isset($_SESSION['SYSTEMTYPE']) && $_SESSION['SYSTEMTYPE'] === "Teacher"){
        logSystemChange(
            $con,
            "SCORE_UPLOAD_CBE",
            "Teacher uploaded CBE national export. Saved: ".$savedCount.", Duplicates: ".$duplicateCount.", Component: ".$scoreType.", Scaling: combined CA /60 and exam /40, Raw overall: ".$overall.", Assignment: ".$assignmentId
        );
    }

    cbe_finish($messages, (string)$preview['class_id'], (string)$preview['term_id'], (string)$preview['batch_id'], (string)$preview['subject_id'], (string)$preview['year_id']);
}

/* ------------------------------------------------------------------ */
/* GET: render                                                         */
/* ------------------------------------------------------------------ */
$flashMessage = isset($_SESSION['Message']) ? (string)$_SESSION['Message'] : "";
$_SESSION['Message'] = "";

$step = isset($_GET['step']) ? (string)$_GET['step'] : "";
$preview = ($step === 'preview' && isset($_SESSION['cbe_upload_preview']) && is_array($_SESSION['cbe_upload_preview']))
    ? $_SESSION['cbe_upload_preview']
    : null;

$rosterOptions = array();
if($preview){
    $studentContext = score_entry_assignment_student_context(
        $con,
        (string)$preview['assignmentid'],
        (string)$preview['class_id'],
        (string)$preview['batch_id'],
        (string)$preview['year_id'],
        (string)$preview['term_id']
    );
    $rosterOptions = cbe_load_roster($con, $studentContext['userids']);
}

$rosterNameById = array();
foreach($rosterOptions as $r){
    $rosterNameById[$r['userid']] = $r['full_name'];
}

$statusMeta = array(
    'id' => array('label' => 'National ID match', 'class' => 'cbe-badge--ok'),
    'name' => array('label' => 'Exact name match', 'class' => 'cbe-badge--ok'),
    'fuzzy' => array('label' => 'Close name match — verify', 'class' => 'cbe-badge--warn'),
    'unmatched' => array('label' => 'No match found', 'class' => 'cbe-badge--bad'),
);

$countId = 0; $countName = 0; $countFuzzy = 0; $countUnmatched = 0; $countExisting = 0; $countBad = 0;
if($preview){
    foreach($preview['rows'] as $row){
        if(!empty($row['bad_score'])){ $countBad++; continue; }
        if($row['status'] === 'id'){ $countId++; }
        elseif($row['status'] === 'name'){ $countName++; }
        elseif($row['status'] === 'fuzzy'){ $countFuzzy++; }
        else{ $countUnmatched++; }
        if(!empty($row['existing'])){ $countExisting++; }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<?php include("links.php"); ?>
<link rel="stylesheet" type="text/css" href="css/teacher-score-entry.css">
<link rel="stylesheet" type="text/css" href="css/teacher-score-upload.css">
<script type="text/javascript" src="scripts/teacher-score-entry.js" defer></script>
<script type="text/javascript" src="scripts/teacher-score-upload.js" defer></script>
<style>
.cbe-badge{display:inline-block;padding:4px 10px;border-radius:999px;font-size:12px;font-weight:700;white-space:nowrap}
.cbe-badge--ok{background:#e7f6ec;color:#087443}
.cbe-badge--warn{background:#fff7ed;color:#c2410c;border:1px solid rgba(194,65,12,.25)}
.cbe-badge--bad{background:#fdecec;color:#b91c1c}
.cbe-preview-table{width:100%;border-collapse:collapse;font-size:14px}
.cbe-preview-table th,.cbe-preview-table td{padding:10px 12px;border-bottom:1px solid #e8e8e8;text-align:left;vertical-align:middle}
.cbe-preview-table th{font-size:12px;text-transform:uppercase;letter-spacing:.04em;color:#6b7280;background:#fafafa}
.cbe-preview-table select{width:100%;max-width:260px;padding:8px 10px;border:1px solid #d1d5db;border-radius:8px;background:#fff;font-size:13px}
.cbe-preview-table tr.cbe-row--bad{background:#fef2f2}
.cbe-preview-table tr.cbe-row--existing{opacity:.75}
.cbe-score-cell{font-weight:700;font-variant-numeric:tabular-nums}
.cbe-muted{color:#6b7280;font-size:12px}
.cbe-stat-row{display:flex;flex-wrap:wrap;gap:10px;margin:14px 0}
.cbe-stat{padding:8px 14px;border-radius:10px;background:#f3f4f6;font-size:13px}
.cbe-stat strong{font-size:16px;display:block}
.cbe-hint{margin:10px 0 0;font-size:13px;color:#6b7280}
.cbe-file-meta{display:flex;flex-wrap:wrap;gap:10px;margin:0 0 14px}
.cbe-file-meta span{background:#eef2ff;color:#3730a3;padding:6px 12px;border-radius:999px;font-size:12px;font-weight:600}
</style>
</head>
<body class="score-entry-page score-entry-page--class">
<div class="header"><?php include("menu.php"); ?></div>
<main class="score-entry-shell score-upload-shell">
    <section class="score-entry-hero">
        <div class="score-entry-hero__copy">
            <span class="score-entry-kicker">Teacher Score Upload</span>
            <h1><?php echo score_entry_esc($pageTitle); ?></h1>
            <p>Upload the national CBE platform export (the sheet with School Code, Name, CassRefID, Score and OverallScore). Students are matched by national ID first, then by name — and nothing is saved until you confirm the matches.</p>
            <div class="score-entry-hero__stats">
                <article class="score-entry-stat-card"><span>Your Sheets</span><strong><?php echo count($assignments); ?></strong></article>
                <article class="score-entry-stat-card"><span>Upload Step</span><strong><?php echo $preview ? '2 of 2' : '1 of 2'; ?></strong></article>
            </div>
        </div>
        <aside class="score-entry-hero__aside">
            <div class="score-entry-tip-card">
                <span class="score-entry-tip-card__eyebrow">CBE Upload Guide</span>
                <h2>How matching works</h2>
                <ul>
                    <li>Students matched before save instantly by their national CassRefID.</li>
                    <li>New students are matched by name; close matches are flagged for you to verify.</li>
                    <li>Rows with no match are never force-fitted — pick the right student from the list or leave them out.</li>
                    <li>Students who already have this score are shown greyed out and skipped.</li>
                </ul>
            </div>
        </aside>
    </section>

    <?php if($flashMessage !== ""){ ?>
    <div class="score-entry-flash"><?php echo $flashMessage; ?></div>
    <?php } ?>

    <div class="score-entry-layout score-upload-layout">
        <section class="score-entry-panel">
            <div class="score-entry-panel__header">
                <div>
                    <span class="score-entry-panel__eyebrow">Assignments</span>
                    <h2>Pick a class and subject</h2>
                </div>
            </div>
            <div class="score-entry-assignment-search">
                <input type="search" id="assignmentSearch" class="score-entry-search" placeholder="Search by class, subject, or session" autocomplete="off">
            </div>
            <?php if(count($assignments) > 0){ ?>
            <div class="score-entry-assignment-grid" id="assignmentGrid">
                <?php foreach($assignments as $assignment){ ?>
                    <?php
                    $isActive = $selectedAssignment && $selectedAssignment['assignmentid'] === $assignment['assignmentid'];
                    $cardUrl = score_entry_build_url($pageFile, (string)$assignment['class_entryid'], (string)$assignment['termname'], (string)$assignment['batchid'], (string)$assignment['subjectid'], "", (string)$assignment['assignment_year']);
                    ?>
                    <a href="<?php echo score_entry_esc($cardUrl); ?>" class="score-entry-assignment-card<?php echo $isActive ? " score-entry-assignment-card--active" : ""; ?>" data-assignment-label="<?php echo score_entry_esc($assignment['search_label']); ?>">
                        <div class="score-entry-assignment-card__top">
                            <div>
                                <h3><?php echo score_entry_esc($assignment['class_name']); ?></h3>
                                <p><?php echo score_entry_esc($assignment['subject']); ?></p>
                            </div>
                        </div>
                        <div class="score-entry-chip-row">
                            <span class="score-entry-chip score-entry-chip--accent"><?php echo score_entry_esc($assignment['session_label']); ?></span>
                            <?php if(!empty($assignment['approval_meta']['score_edit_locked'])){ ?>
                            <span class="score-entry-chip score-entry-chip--warning">Locked</span>
                            <?php } ?>
                        </div>
                    </a>
                <?php } ?>
            </div>
            <?php } else { ?>
            <div class="score-entry-empty-state">
                <h3>No subject assignments found</h3>
                <p>Your assigned sheets will appear here once subjects are linked to your account.</p>
            </div>
            <?php } ?>
        </section>

        <section class="score-entry-panel">
            <div class="score-entry-panel__header">
                <div>
                    <span class="score-entry-panel__eyebrow"><?php echo $preview ? 'Preview and Confirm' : 'CBE Export Upload'; ?></span>
                    <h2><?php echo $preview ? score_entry_esc((string)$preview['subject']).' — match review' : score_entry_esc($pageTitle); ?></h2>
                </div>
            </div>

            <?php if(!$selectedAssignment && !$preview){ ?>
            <div class="score-entry-empty-state">
                <h3>Choose an assignment to begin</h3>
                <p>Select the class and subject sheet that matches the CBE export you want to upload.</p>
            </div>

            <?php } elseif($preview){ ?>
                <div class="score-entry-sheet-summary">
                    <div class="score-entry-summary-grid">
                        <article class="score-entry-summary-card"><span>Class</span><strong><?php echo score_entry_esc((string)$preview['class_name']); ?></strong></article>
                        <article class="score-entry-summary-card"><span>Subject</span><strong><?php echo score_entry_esc((string)$preview['subject']); ?></strong></article>
                        <article class="score-entry-summary-card"><span>Session</span><strong><?php echo score_entry_esc((string)$preview['session_label']); ?></strong></article>
                        <article class="score-entry-summary-card"><span>Assessment</span><strong><?php echo score_entry_esc((string)$preview['testtype']); ?></strong></article>
                        <article class="score-entry-summary-card"><span>Export Marked Out Of</span><strong><?php echo score_entry_esc((string)$preview['overall']); ?></strong></article>
                        <article class="score-entry-summary-card"><span>Final Contribution</span><strong><?php echo $preview['testtype'] === 'End-of-Term Examination' ? 'Exam /40' : 'Combined CA /60'; ?></strong></article>
                    </div>
                    <?php if(empty($preview['subject_verified'])){ ?>
                    <div class="score-entry-warning-card" style="margin-top:12px">
                        <strong>Subject not named in this export.</strong>
                        <p>The AssRefID export only carries a subject code<?php echo trim((string)$preview['sid']) !== '' ? ' (SID '.score_entry_esc((string)$preview['sid']).')' : ''; ?>, not a subject name, so the system could not cross-check it against the selected sheet. Confirm that <em><?php echo score_entry_esc((string)$preview['subject']); ?></em> is the right subject for this file before saving.</p>
                    </div>
                    <?php } ?>
                </div>

                <div class="cbe-stat-row">
                    <span class="cbe-stat"><strong><?php echo $countId; ?></strong>National ID match</span>
                    <span class="cbe-stat"><strong><?php echo $countName; ?></strong>Exact name</span>
                    <span class="cbe-stat"><strong><?php echo $countFuzzy; ?></strong>Close — verify</span>
                    <span class="cbe-stat"><strong><?php echo $countUnmatched; ?></strong>No match</span>
                    <span class="cbe-stat"><strong><?php echo $countExisting; ?></strong>Already saved</span>
                    <?php if($countBad > 0){ ?><span class="cbe-stat"><strong><?php echo $countBad; ?></strong>Invalid score</span><?php } ?>
                </div>

                <form method="post" action="<?php echo score_entry_esc(score_entry_build_url($pageFile, (string)$preview['class_id'], (string)$preview['term_id'], (string)$preview['batch_id'], (string)$preview['subject_id'], "", (string)$preview['year_id'])); ?>" data-confirm-message="Only the ticked rows will be saved using the student selected on each row. Continue?">
                    <input type="hidden" name="action" value="confirm">
                    <input type="hidden" name="csrf" value="<?php echo score_entry_esc($_SESSION['cbe_csrf']); ?>">
                    <p><label><input type="checkbox" name="confirm_scope" value="1" required> I confirm this file belongs to the selected subject, class, academic year, semester and assessment category. Source SID/TID codes are not assumed to identify these automatically.</label></p>
                    <p>Source period codes (TID): <?php echo score_entry_esc(implode(', ', array_unique(array_column($preview['rows'], 'tid')))); ?>. Verify the period in the source portal, especially when different assessment files have different codes.</p>
                    <div style="overflow-x:auto">
                    <table class="cbe-preview-table">
                        <thead>
                            <tr>
                                <th>Save</th>
                                <th>#</th>
                                <th>Name on CBE export</th>
                                <th>CassRefID</th>
                                <th>Score</th>
                                <th>Match</th>
                                <th>Matched student (change if wrong)</th>
                            </tr>
                        </thead>
                        <tbody>
                        <?php foreach($preview['rows'] as $index => $row){ ?>
                            <?php
                            $isBad = !empty($row['bad_score']);
                            $rowClass = $isBad ? 'cbe-row--bad' : (!empty($row['existing']) ? 'cbe-row--existing' : '');
                            $status = $isBad ? array('label' => 'Invalid score', 'class' => 'cbe-badge--bad') : $statusMeta[$row['status']];
                            $defaultChecked = !$isBad && in_array($row['status'], array('id','name'), true) && empty($row['existing']);
                            $chosen = $row['proposed_userid'] !== '' ? $row['proposed_userid'] : '';
                            ?>
                            <tr class="<?php echo $rowClass; ?>">
                                <td>
                                    <?php if(!$isBad){ ?>
                                    <input type="checkbox" name="include[<?php echo $index; ?>]" value="1" <?php echo $defaultChecked ? 'checked' : ''; ?>>
                                    <?php } else { ?>
                                    <span class="cbe-muted">—</span>
                                    <?php } ?>
                                </td>
                                <td class="cbe-muted"><?php echo (int)$index + 1; ?></td>
                                <td>
                                    <strong><?php echo score_entry_esc((string)$row['name']); ?></strong>
                                    <?php if(trim((string)$row['learning_area']) !== ''){ ?>
                                    <div class="cbe-muted"><?php echo score_entry_esc((string)$row['learning_area']); ?><?php echo trim((string)$row['year_of_entry']) !== '' ? ' · Entry '.score_entry_esc((string)$row['year_of_entry']) : ''; ?></div>
                                    <?php } ?>
                                </td>
                                <td class="cbe-muted"><?php echo $row['cass_refid'] !== '' ? score_entry_esc((string)$row['cass_refid']) : '—'; ?></td>
                                <td class="cbe-score-cell"><?php echo $isBad ? score_entry_esc((string)$row['score']).' <span class="cbe-badge cbe-badge--bad">invalid score</span>' : score_entry_esc((string)$row['score_value']).' <span class="cbe-muted">/ '.score_entry_esc((string)$preview['overall']).'</span>'; ?></td>
                                <td>
                                    <span class="cbe-badge <?php echo $status['class']; ?>"><?php echo $status['label']; ?></span>
                                    <?php if(!empty($row['existing'])){ ?><div class="cbe-muted">Score already saved</div><?php } ?>
                                </td>
                                <td>
                                    <?php if(!$isBad){ ?>
                                    <select name="match[<?php echo $index; ?>]">
                                        <option value="">— no match —</option>
                                        <?php foreach($rosterOptions as $student){ ?>
                                        <option value="<?php echo score_entry_esc($student['userid']); ?>" <?php echo $chosen === $student['userid'] ? 'selected' : ''; ?>><?php echo score_entry_esc($student['full_name']); ?> (<?php echo score_entry_esc($student['userid']); ?>)</option>
                                        <?php } ?>
                                    </select>
                                    <?php } else { ?>
                                    <span class="cbe-muted">Skipped</span>
                                    <?php } ?>
                                </td>
                            </tr>
                        <?php } ?>
                        </tbody>
                    </table>
                    </div>
                    <p class="cbe-hint">Uncheck any row you do not want to save. Use the dropdown to correct a wrong match or assign a student to an unmatched row. Confirmed CassRefIDs are remembered, so the next upload matches those students instantly.</p>

                    <div class="score-entry-warning-card score-entry-warning-card--upload">
                        <strong>Confirm before saving.</strong>
                        <p>Ticked rows will be saved with their original scores and maxima. Continuous assessment = combined marks ÷ combined maxima × 60, after all four assessments arrive. Examination = mark ÷ maximum × 40. Approved results remain locked until corrections are reopened.</p>
                    </div>

                    <div class="score-upload-actions">
                        <a class="score-entry-link-button" href="<?php echo score_entry_esc(score_entry_build_url($pageFile, (string)$preview['class_id'], (string)$preview['term_id'], (string)$preview['batch_id'], (string)$preview['subject_id'], "", (string)$preview['year_id'])); ?>"><i class="fa fa-arrow-left"></i> Back to Upload</a>
                        <button type="submit" class="score-entry-button"><i class="fa fa-save"></i> Save Confirmed Scores</button>
                    </div>
                </form>

            <?php } else { ?>
                <?php $approvalMeta = $selectedAssignment['approval_meta']; ?>
                <div class="score-entry-sheet-summary">
                    <div class="score-entry-summary-grid">
                        <article class="score-entry-summary-card"><span>Class</span><strong><?php echo score_entry_esc($selectedAssignment['class_name']); ?></strong></article>
                        <article class="score-entry-summary-card"><span>Subject</span><strong><?php echo score_entry_esc($selectedAssignment['subject']); ?></strong></article>
                        <article class="score-entry-summary-card"><span>Session</span><strong><?php echo score_entry_esc($selectedAssignment['session_label']); ?></strong></article>
                        <article class="score-entry-summary-card"><span>Score Entry</span><strong><?php echo score_entry_esc($approvalMeta ? $approvalMeta['score_edit_status_label'] : 'Open for Score Entry'); ?></strong></article>
                    </div>
                </div>

                <?php if($approvalMeta && !empty($approvalMeta['score_edit_locked'])){ ?>
                <div class="score-entry-empty-state">
                    <h3>Upload is locked for this sheet</h3>
                    <p>The result for this class and semester has already been approved, so uploads are paused until the administrator reopens corrections.</p>
                </div>
                <?php } else { ?>
                <div class="score-upload-grid">
                    <section class="score-upload-card">
                        <span class="score-entry-section__eyebrow">National CBE Export</span>
                        <h3>Upload the CBE Platform Sheet</h3>
                        <p class="score-upload-lead">Two export layouts are accepted: the AssRefID export (columns AssRefID, Name, Gender, Score, OverAllScore — the subject is whatever sheet you selected here) and the named-subject export (School Code, Name, CassRefID, SUBJECT, Score, OverallScore). In both cases the file's own OverallScore is used as the marked-out-of value, and you confirm every match before saving.</p>

                        <form method="post" action="<?php echo score_entry_esc(score_entry_build_url($pageFile, $selectedAssignment['class_entryid'], $selectedAssignment['termname'], $selectedAssignment['batchid'], $selectedAssignment['subjectid'], "", $selectedAssignment['assignment_year'])); ?>" enctype="multipart/form-data" class="score-upload-form">
                            <input type="hidden" name="action" value="parse">
                            <input type="hidden" name="csrf" value="<?php echo score_entry_esc($_SESSION['cbe_csrf']); ?>">
                            <div class="cbe-file-meta">
                                <span>Subject: <?php echo score_entry_esc($selectedAssignment['subject']); ?></span>
                                <span>Sheet: <?php echo score_entry_esc($selectedAssignment['class_name']); ?></span>
                            </div>
                            <div class="score-upload-field-grid">
                                <div class="score-upload-field">
                                    <label for="testtype">This CBE File Is</label>
                                    <select id="testtype" name="testtype" class="score-upload-input" required>
                                        <?php foreach($assessmentTypes as $typeKey => $typeMeta){ ?>
                                        <option value="<?php echo score_entry_esc($typeKey); ?>"><?php echo score_entry_esc($typeKey); ?></option>
                                        <?php } ?>
                                    </select>
                                    <small>Select the assessment category. Its maximum comes from the workbook; the four internal assessments together contribute 60%.</small>
                                </div>
                                <div class="score-upload-field">
                                    <label for="cbe_file">CBE Export (.xlsx / .xlsm)</label>
                                    <label class="score-upload-file-picker" for="cbe_file">
                                        <input type="file" id="cbe_file" name="cbe_file" accept=".xlsx,.xlsm" data-upload-file-input required>
                                        <span class="score-upload-file-picker__icon"><i class="fa fa-file-excel-o"></i></span>
                                        <span class="score-upload-file-picker__copy">
                                            <strong data-upload-file-name>Select the CBE export</strong>
                                            <small>Upload the unmodified export so the AssRefID / CassRefID column stays intact.</small>
                                        </span>
                                    </label>
                                </div>
                            </div>

                            <div class="score-upload-callout">
                                <span class="score-entry-section__eyebrow">Before You Upload</span>
                                <ul>
                                    <li>From 2027 Semester 1: the four assessments' combined marks are divided by their combined maxima and scaled to 60. The exam is scaled to 40.</li>
                                    <li>OverallScore may differ between assessment categories. Missing components remain incomplete, never zero.</li>
                                    <li>The AssRefID export does not name its subject — it is tied to whichever subject sheet you selected, so pick the sheet carefully first.</li>
                                    <li>After upload you will review every match before anything is saved.</li>
                                </ul>
                            </div>

                            <div class="score-upload-actions">
                                <button type="submit" class="score-entry-button"><i class="fa fa-upload"></i> Upload and Review Matches</button>
                            </div>
                        </form>
                        <script>
                        /* Pre-select the assessment component from the export's filename
                           (e.g. "..._PRACTICAL OR PORTFORLIO_..."). Teachers can still
                           change the dropdown before submitting. */
                        (function () {
                            var fileInput = document.getElementById('cbe_file');
                            var typeSelect = document.getElementById('testtype');
                            if (!fileInput || !typeSelect) { return; }
                            fileInput.addEventListener('change', function () {
                                var file = this.files && this.files[0];
                                if (!file) { return; }
                                var name = file.name.toLowerCase();
                                var guess = '';
                                if (name.indexOf('end of term') !== -1 || name.indexOf('examination') !== -1) { guess = 'End-of-Term Examination'; }
                                else if (name.indexOf('individual') !== -1 && name.indexOf('project') === -1) { guess = 'Individual Class Assessment'; }
                                else if (name.indexOf('practical') !== -1 || name.indexOf('portforlio') !== -1 || name.indexOf('portfolio') !== -1) { guess = 'Individual Practical/Portfolio'; }
                                else if (name.indexOf('group') !== -1) { guess = 'Group Projects'; }
                                else if (name.indexOf('mid') !== -1 || name.indexOf('semester') !== -1) { guess = 'Mid-Semester Assessment'; }
                                if (guess === '') { return; }
                                for (var i = 0; i < typeSelect.options.length; i++) {
                                    if (typeSelect.options[i].value === guess) { typeSelect.value = guess; break; }
                                }
                            });
                        })();
                        </script>
                    </section>
                </div>
                <?php } ?>
            <?php } ?>
        </section>
    </div>
</main>
</body>
</html>
