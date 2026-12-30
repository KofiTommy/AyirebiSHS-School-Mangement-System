<?php
session_start();
include_once('check-login.php');
include_once('company.php');
require_once __DIR__.'/student-id-card-utils.php';

if(!student_id_card_can_access()){
    http_response_code(403);
    exit('You do not have access to generate student ID cards.');
}
if($_SERVER['REQUEST_METHOD'] !== 'POST'){
    http_response_code(405);
    header('Allow: POST');
    exit('Use the student ID card generator to create a PDF.');
}
if(!is_file(__DIR__.'/fpdf181/fpdf.php')){
    http_response_code(500);
    exit('PDF generation is not configured on this server.');
}
require_once __DIR__.'/fpdf181/fpdf.php';

$classId = isset($_POST['class_entryid']) ? trim((string)$_POST['class_entryid']) : '';
$batchId = isset($_POST['batchid']) ? trim((string)$_POST['batchid']) : '';
$issueDate = isset($_POST['issue_date']) ? student_id_card_normalise_date($_POST['issue_date']) : '';
$validUntil = isset($_POST['valid_until']) ? student_id_card_normalise_date($_POST['valid_until']) : '';
$allStudents = isset($_POST['all_students']) && (string)$_POST['all_students'] === '1';
$studentIds = isset($_POST['student_ids']) ? (array)$_POST['student_ids'] : array();

if($classId === '' || $batchId === '' || $issueDate === '' || $validUntil === ''){
    http_response_code(400);
    exit('Missing class, batch, issue date, or expiry date.');
}
if($validUntil < $issueDate){
    http_response_code(400);
    exit('The expiry date must be on or after the issue date.');
}
if(!$allStudents && count($studentIds) === 0){
    http_response_code(400);
    exit('Select at least one student or choose the full class option.');
}
if(count($studentIds) > 250){
    http_response_code(400);
    exit('A selected PDF is limited to 250 students. Generate smaller groups instead.');
}

$students = student_id_card_fetch_students($con, $classId, $batchId, $allStudents ? array() : $studentIds);
if(count($students) === 0){
    http_response_code(404);
    exit('No active students matched this ID card request.');
}

$schoolName = trim((string)$_CompanyName) !== '' ? $_CompanyName : 'Ayirebi Senior High School';
$schoolAddress = trim((string)$_Address.(($_Address !== '' && $_Location !== '') ? ', ' : '').(string)$_Location);
$schoolPhone = trim((string)$_Telephone1.' '.(string)$_Telephone2);
$logo = student_id_card_logo_path(true);
$className = $students[0]['class_name'];
$batchName = $batchId;
$batchResult = mysqli_query($con, "SELECT batch FROM tblbatch WHERE batchid='".mysqli_real_escape_string($con, $batchId)."' LIMIT 1");
if($batchResult && ($batchRow = mysqli_fetch_array($batchResult, MYSQLI_ASSOC))){
    $batchName = $batchRow['batch'];
}

function student_id_card_render_front($pdf, $student, $schoolName, $logo, $batchName, $issueDate, $validUntil){
    $pdf->AddPage('L', array(85.6, 53.98));
    $pdf->SetFillColor(248, 250, 251);
    $pdf->Rect(0, 0, 85.6, 53.98, 'F');
    $pdf->SetFillColor(16, 37, 63);
    $pdf->Rect(0, 0, 85.6, 13, 'F');

    student_id_card_pdf_image_contain($pdf, $logo, 3, 1.8, 10, 9.2);
    $pdf->SetTextColor(255, 255, 255);
    student_id_card_pdf_fit_line($pdf, strtoupper($schoolName), 15, 2.3, 50, 4.2, 8, 5, 'B');
    $pdf->SetTextColor(201, 216, 229);
    student_id_card_pdf_fit_line($pdf, 'STUDENT IDENTITY CARD', 15, 7.1, 48, 3, 4.5, 4, 'B');
    $pdf->SetTextColor(255, 255, 255);
    student_id_card_pdf_fit_line($pdf, 'STUDENT', 66, 3.6, 16, 3.5, 5, 4, 'B', 'R');

    $pdf->SetDrawColor(188, 203, 213);
    $pdf->SetFillColor(223, 232, 238);
    $pdf->Rect(3.5, 16, 21.5, 28, 'DF');
    if(!student_id_card_pdf_image_contain($pdf, $student['_photo_absolute'], 4.1, 16.6, 20.3, 26.8)){
        $pdf->SetTextColor(73, 97, 118);
        student_id_card_pdf_fit_line($pdf, student_id_card_initials($student), 4, 24, 20.5, 7, 15, 10, 'B', 'C');
        student_id_card_pdf_fit_line($pdf, 'PHOTO PENDING', 4, 33, 20.5, 3, 4, 3.5, 'B', 'C');
    }

    $pdf->SetTextColor(82, 103, 123);
    student_id_card_pdf_fit_line($pdf, 'STUDENT NAME', 29, 15.4, 50, 2.6, 4, 3.5, 'B');
    $pdf->SetTextColor(16, 37, 63);
    student_id_card_pdf_fit_line($pdf, strtoupper($student['_fullname']), 29, 18, 52.5, 4.5, 8.5, 5, 'B');
    $pdf->SetTextColor(11, 92, 86);
    student_id_card_pdf_fit_line($pdf, $student['userid'], 29, 23, 52.5, 4, 7, 5, 'B');

    $pdf->SetTextColor(82, 103, 123);
    student_id_card_pdf_fit_line($pdf, 'CLASS', 29, 29.2, 25, 2.5, 3.8, 3.4, 'B');
    student_id_card_pdf_fit_line($pdf, 'BATCH', 55, 29.2, 13, 2.5, 3.8, 3.4, 'B');
    student_id_card_pdf_fit_line($pdf, 'RESIDENCE', 69, 29.2, 13, 2.5, 3.8, 3.2, 'B');
    $pdf->SetTextColor(20, 36, 56);
    student_id_card_pdf_fit_line($pdf, $student['class_name'], 29, 32.2, 25, 3.5, 5.2, 3.8, 'B');
    student_id_card_pdf_fit_line($pdf, $batchName, 55, 32.2, 13, 3.5, 5.2, 3.8, 'B');
    student_id_card_pdf_fit_line($pdf, $student['_residence'], 69, 32.2, 13, 3.5, 5.2, 3.5, 'B');

    $pdf->SetFillColor(215, 167, 47);
    $pdf->Rect(0, 46.5, 85.6, 0.45, 'F');
    $pdf->SetFillColor(237, 242, 245);
    $pdf->Rect(0, 46.95, 85.6, 7.03, 'F');
    $pdf->SetTextColor(64, 85, 106);
    student_id_card_pdf_fit_line($pdf, 'ISSUED '.strtoupper(student_id_card_format_date($issueDate)), 3.5, 48.6, 35, 3, 4, 3.4, 'B');
    $pdf->SetTextColor(16, 37, 63);
    student_id_card_pdf_fit_line($pdf, 'VALID UNTIL '.strtoupper(student_id_card_format_date($validUntil)), 42, 48.6, 40, 3, 4, 3.4, 'B', 'R');
}

function student_id_card_render_back($pdf, $student, $schoolName, $schoolAddress, $schoolPhone, $batchId){
    $pdf->AddPage('L', array(85.6, 53.98));
    $pdf->SetFillColor(248, 250, 251);
    $pdf->Rect(0, 0, 85.6, 53.98, 'F');
    $pdf->SetFillColor(16, 37, 63);
    $pdf->Rect(0, 0, 85.6, 10.8, 'F');
    $pdf->SetTextColor(255, 255, 255);
    student_id_card_pdf_fit_line($pdf, strtoupper($schoolName), 3.5, 3, 57, 4, 6.5, 4.5, 'B');
    $pdf->SetTextColor(201, 216, 229);
    student_id_card_pdf_fit_line($pdf, 'CARD INFORMATION', 61, 3.3, 21, 3.5, 4, 3.2, 'B', 'R');

    student_id_card_pdf_draw_qr($pdf, student_id_card_verification_url($student['userid'], $batchId), 3.8, 14.5, 24.5);
    $pdf->SetTextColor(64, 85, 106);
    student_id_card_pdf_fit_line($pdf, 'SCAN TO VERIFY', 3.8, 40, 24.5, 2.8, 4, 3.4, 'B', 'C');

    $pdf->SetTextColor(16, 37, 63);
    student_id_card_pdf_fit_line($pdf, 'Student identification', 32, 14.5, 49, 4.2, 7, 5, 'B');
    $pdf->SetFont('Arial', '', 5.1);
    $pdf->SetTextColor(51, 70, 91);
    $pdf->SetXY(32, 20);
    $pdf->MultiCell(49, 3.2, student_id_card_pdf_text('This card identifies the named student for the batch shown on the front. Confirm the photograph and current record when requested.'), 0, 'L');
    $pdf->SetX(32);
    $pdf->MultiCell(49, 3.2, student_id_card_pdf_text('If found, please return this card to the school administration.'), 0, 'L');

    $pdf->SetDrawColor(130, 147, 163);
    $pdf->Line(36, 41, 78, 41);
    $pdf->SetTextColor(82, 103, 123);
    student_id_card_pdf_fit_line($pdf, 'Authorised signature', 36, 41.4, 42, 2.7, 3.8, 3.4, '', 'C');

    $pdf->SetFillColor(215, 167, 47);
    $pdf->Rect(0, 46.5, 85.6, 0.45, 'F');
    $pdf->SetFillColor(237, 242, 245);
    $pdf->Rect(0, 46.95, 85.6, 7.03, 'F');
    $pdf->SetTextColor(64, 85, 106);
    student_id_card_pdf_fit_line($pdf, $schoolAddress !== '' ? $schoolAddress : 'School Administration', 3.5, 48, 78.6, 2.8, 4, 3.2, '', 'C');
    student_id_card_pdf_fit_line($pdf, $schoolPhone !== '' ? $schoolPhone : $student['userid'], 3.5, 50.8, 78.6, 2.5, 3.8, 3.2, 'B', 'C');
}

@set_time_limit(120);
$pdf = new FPDF('L', 'mm', array(85.6, 53.98));
$pdf->SetMargins(0, 0, 0);
$pdf->SetAutoPageBreak(false);
$pdf->SetTitle(student_id_card_pdf_text($className.' Student ID Cards'));
$pdf->SetAuthor(student_id_card_pdf_text($schoolName));
$pdf->SetCreator('LiveCampus Student ID Card Generator');

foreach($students as $student){
    student_id_card_render_front($pdf, $student, $schoolName, $logo, $batchName, $issueDate, $validUntil);
    student_id_card_render_back($pdf, $student, $schoolName, $schoolAddress, $schoolPhone, $batchId);
}

$filename = preg_replace('/[^a-z0-9-]+/i', '-', strtolower($className.'-'.$batchName)).'-student-id-cards.pdf';
if(ob_get_length()){
    ob_end_clean();
}
header('Content-Type: application/pdf');
header('Content-Disposition: attachment; filename="'.$filename.'"');
header('X-Content-Type-Options: nosniff');
$pdf->Output('D', $filename);
exit();
