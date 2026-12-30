<?php

if(!function_exists('student_id_card_safe')){
function student_id_card_safe($value){
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}
}

if(!function_exists('student_id_card_can_access')){
function student_id_card_can_access(){
    if(!isset($_SESSION['ACCESSLEVEL'], $_SESSION['SYSTEMTYPE'])){
        return false;
    }

    if($_SESSION['ACCESSLEVEL'] === 'administrator' && in_array($_SESSION['SYSTEMTYPE'], array('normal_user', 'super_user'), true)){
        return true;
    }

    return $_SESSION['ACCESSLEVEL'] === 'user' && in_array(
        $_SESSION['SYSTEMTYPE'],
        array('User', 'Headmaster', 'AssistantHeadAdministration'),
        true
    );
}
}

if(!function_exists('student_id_card_is_read_only_viewer')){
function student_id_card_is_read_only_viewer(){
    return isset($_SESSION['ACCESSLEVEL'], $_SESSION['SYSTEMTYPE']) &&
        $_SESSION['ACCESSLEVEL'] === 'user' &&
        in_array($_SESSION['SYSTEMTYPE'], array('Headmaster', 'AssistantHeadAdministration'), true);
}
}

if(!function_exists('student_id_card_branch_filter_sql')){
function student_id_card_branch_filter_sql($con, $alias = 'su'){
    if(!student_id_card_is_read_only_viewer()){
        return '';
    }

    $branchId = isset($_SESSION['BRANCHID']) ? trim((string)$_SESSION['BRANCHID']) : '';
    if($branchId === ''){
        return '';
    }

    $alias = preg_replace('/[^a-zA-Z0-9_]/', '', (string)$alias);
    if($alias === ''){
        $alias = 'su';
    }

    return " AND ".$alias.".branchid='".mysqli_real_escape_string($con, $branchId)."'";
}
}

if(!function_exists('student_id_card_full_name')){
function student_id_card_full_name($row){
    $parts = array();
    foreach(array('firstname', 'othernames', 'surname') as $field){
        if(isset($row[$field]) && trim((string)$row[$field]) !== ''){
            $parts[] = trim((string)$row[$field]);
        }
    }
    return trim(implode(' ', $parts));
}
}

if(!function_exists('student_id_card_initials')){
function student_id_card_initials($row){
    $initials = '';
    foreach(array('firstname', 'surname') as $field){
        $value = isset($row[$field]) ? trim((string)$row[$field]) : '';
        if($value !== ''){
            $initials .= function_exists('mb_substr') ? mb_substr($value, 0, 1) : substr($value, 0, 1);
        }
    }
    return function_exists('mb_strtoupper') ? mb_strtoupper($initials) : strtoupper($initials);
}
}

if(!function_exists('student_id_card_residence')){
function student_id_card_residence($value){
    $residence = strtoupper(trim((string)$value));
    if(in_array($residence, array('DAY', 'D'), true)){
        return 'Day';
    }
    if(in_array($residence, array('BOARDING', 'BOARDER', 'B'), true)){
        return 'Boarding';
    }
    return trim((string)$value) !== '' ? trim((string)$value) : 'Not recorded';
}
}

if(!function_exists('student_id_card_normalise_date')){
function student_id_card_normalise_date($value){
    $value = trim((string)$value);
    $date = DateTime::createFromFormat('Y-m-d', $value);
    $errors = DateTime::getLastErrors();
    if(!$date || ($errors !== false && ($errors['warning_count'] > 0 || $errors['error_count'] > 0)) || $date->format('Y-m-d') !== $value){
        return '';
    }
    return $value;
}
}

if(!function_exists('student_id_card_default_valid_until')){
function student_id_card_default_valid_until(){
    $year = (int)date('Y');
    if((int)date('n') >= 8){
        $year++;
    }
    return $year.'-07-31';
}
}

if(!function_exists('student_id_card_format_date')){
function student_id_card_format_date($value){
    $normalised = student_id_card_normalise_date($value);
    if($normalised === ''){
        return 'Not set';
    }
    return date('d M Y', strtotime($normalised));
}
}

if(!function_exists('student_id_card_photo_path')){
function student_id_card_photo_path($row, $absolute = false){
    $filename = isset($row['filename']) ? basename(trim((string)$row['filename'])) : '';
    if($filename === ''){
        return '';
    }

    $path = __DIR__.DIRECTORY_SEPARATOR.'uploads'.DIRECTORY_SEPARATOR.$filename;
    if(!is_file($path)){
        return '';
    }

    return $absolute ? $path : 'uploads/'.rawurlencode($filename);
}
}

if(!function_exists('student_id_card_logo_path')){
function student_id_card_logo_path($absolute = false){
    $configured = isset($GLOBALS['_Logo']) ? basename(trim((string)$GLOBALS['_Logo'])) : '';
    $candidates = array();
    if($configured !== ''){
        $candidates[] = 'images/logo/'.$configured;
        $candidates[] = 'logo/'.$configured;
    }
    $candidates[] = 'logo/logo-transparent.png';
    $candidates[] = 'logo/logo.png';
    $candidates[] = 'logo/logo.jpeg';

    foreach($candidates as $candidate){
        $path = __DIR__.DIRECTORY_SEPARATOR.str_replace('/', DIRECTORY_SEPARATOR, $candidate);
        if(is_file($path)){
            return $absolute ? $path : $candidate;
        }
    }
    return '';
}
}

if(!function_exists('student_id_card_verification_url')){
function student_id_card_verification_url($userId, $batchId){
    $https = isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== '' && strtolower((string)$_SERVER['HTTPS']) !== 'off';
    $forwardedProto = isset($_SERVER['HTTP_X_FORWARDED_PROTO']) ? strtolower(trim((string)$_SERVER['HTTP_X_FORWARDED_PROTO'])) : '';
    $scheme = ($https || $forwardedProto === 'https') ? 'https' : 'http';
    $host = isset($_SERVER['HTTP_HOST']) ? trim((string)$_SERVER['HTTP_HOST']) : 'localhost';
    if(!preg_match('/^[a-z0-9.\-:\[\]]+$/i', $host)){
        $host = 'localhost';
    }
    $basePath = rtrim(str_replace('\\', '/', dirname(isset($_SERVER['PHP_SELF']) ? $_SERVER['PHP_SELF'] : '/')), '/');

    return $scheme.'://'.$host.$basePath.'/student-id-card-verify.php?student='.rawurlencode((string)$userId).'&batchid='.rawurlencode((string)$batchId);
}
}

if(!function_exists('student_id_card_require_qr_library')){
function student_id_card_require_qr_library(){
    $autoload = __DIR__.'/vendor/autoload.php';
    if(is_file($autoload)){
        require_once $autoload;
    }
}
}

if(!function_exists('student_id_card_qr_svg')){
function student_id_card_qr_svg($data){
    student_id_card_require_qr_library();
    if(!class_exists('chillerlan\\QRCode\\QRCode')){
        return '';
    }

    try{
        $options = new chillerlan\QRCode\QROptions(array(
            'outputType' => chillerlan\QRCode\Output\QROutputInterface::MARKUP_SVG,
            'eccLevel' => chillerlan\QRCode\Common\EccLevel::M,
            'addQuietzone' => true,
            'quietzoneSize' => 2,
            'svgUseFillAttributes' => true,
        ));
        return (new chillerlan\QRCode\QRCode($options))->render((string)$data);
    }catch(Throwable $error){
        error_log('Student ID card QR render failed: '.$error->getMessage());
        return '';
    }
}
}

if(!function_exists('student_id_card_qr_matrix')){
function student_id_card_qr_matrix($data){
    student_id_card_require_qr_library();
    if(!class_exists('chillerlan\\QRCode\\QRCode')){
        return array();
    }

    try{
        $options = new chillerlan\QRCode\QROptions(array(
            'eccLevel' => chillerlan\QRCode\Common\EccLevel::M,
            'addQuietzone' => true,
            'quietzoneSize' => 2,
        ));
        $qr = new chillerlan\QRCode\QRCode($options);
        $qr->addSegment(new chillerlan\QRCode\Data\Byte((string)$data));
        return $qr->getQRMatrix()->getMatrix(true);
    }catch(Throwable $error){
        error_log('Student ID card QR matrix failed: '.$error->getMessage());
        return array();
    }
}
}

if(!function_exists('student_id_card_fetch_students')){
function student_id_card_fetch_students($con, $classId, $batchId, $studentIds = array()){
    $classId = trim((string)$classId);
    $batchId = trim((string)$batchId);
    if($classId === '' || $batchId === ''){
        return array();
    }

    $sql = "SELECT su.userid,su.firstname,su.surname,su.othernames,su.residencetype,su.filename,su.status,su.branchid,
        ce.class_name,cl.batchid
        FROM tblsystemuser su
        INNER JOIN tblclass cl ON cl.userid=su.userid AND cl.status='active'
        INNER JOIN tblclassentry ce ON ce.class_entryid=cl.class_entryid
        WHERE su.systemtype='Student'
          AND su.status='active'
          AND cl.class_entryid='".mysqli_real_escape_string($con, $classId)."'
          AND cl.batchid='".mysqli_real_escape_string($con, $batchId)."'";
    $sql .= student_id_card_branch_filter_sql($con, 'su');

    $studentIds = array_values(array_unique(array_filter(array_map('strval', (array)$studentIds), function($value){
        return trim($value) !== '';
    })));
    if(count($studentIds) > 0){
        $escapedIds = array();
        foreach($studentIds as $studentId){
            $escapedIds[] = "'".mysqli_real_escape_string($con, trim($studentId))."'";
        }
        $sql .= ' AND su.userid IN ('.implode(',', $escapedIds).')';
    }
    $sql .= ' ORDER BY su.surname ASC,su.firstname ASC,su.othernames ASC,su.userid ASC,cl.classid ASC';

    $result = mysqli_query($con, $sql);
    $students = array();
    $seen = array();
    while($result && ($row = mysqli_fetch_array($result, MYSQLI_ASSOC))){
        if(isset($seen[$row['userid']])){
            continue;
        }
        $seen[$row['userid']] = true;
        $row['_fullname'] = student_id_card_full_name($row);
        $row['_residence'] = student_id_card_residence(isset($row['residencetype']) ? $row['residencetype'] : '');
        $row['_photo'] = student_id_card_photo_path($row);
        $row['_photo_absolute'] = student_id_card_photo_path($row, true);
        $students[] = $row;
    }
    return $students;
}
}

if(!function_exists('student_id_card_find_student')){
function student_id_card_find_student($con, $studentId, $batchId){
    $sql = "SELECT su.userid,su.firstname,su.surname,su.othernames,su.residencetype,su.filename,su.status,su.branchid,
        ce.class_name,cl.batchid,cl.status AS class_status
        FROM tblsystemuser su
        INNER JOIN tblclass cl ON cl.userid=su.userid
        INNER JOIN tblclassentry ce ON ce.class_entryid=cl.class_entryid
        WHERE su.systemtype='Student'
          AND su.userid='".mysqli_real_escape_string($con, trim((string)$studentId))."'
          AND cl.batchid='".mysqli_real_escape_string($con, trim((string)$batchId))."'";
    $sql .= student_id_card_branch_filter_sql($con, 'su');
    $sql .= " ORDER BY (cl.status='active') DESC,cl.classid ASC LIMIT 1";

    $result = mysqli_query($con, $sql);
    $row = $result ? mysqli_fetch_array($result, MYSQLI_ASSOC) : null;
    if($row){
        $row['_fullname'] = student_id_card_full_name($row);
        $row['_residence'] = student_id_card_residence(isset($row['residencetype']) ? $row['residencetype'] : '');
        $row['_photo'] = student_id_card_photo_path($row);
    }
    return $row ? $row : null;
}
}

if(!function_exists('student_id_card_pdf_text')){
function student_id_card_pdf_text($value){
    $value = (string)$value;
    $converted = function_exists('iconv') ? @iconv('UTF-8', 'windows-1252//TRANSLIT', $value) : $value;
    return $converted !== false ? $converted : preg_replace('/[^\x20-\x7E]/', '?', $value);
}
}

if(!function_exists('student_id_card_pdf_fit_line')){
function student_id_card_pdf_fit_line($pdf, $text, $x, $y, $width, $height, $maxSize, $minSize = 4.5, $style = '', $align = 'L'){
    $text = student_id_card_pdf_text($text);
    $size = $maxSize;
    $pdf->SetFont('Arial', $style, $size);
    while($size > $minSize && $pdf->GetStringWidth($text) > $width){
        $size -= 0.25;
        $pdf->SetFont('Arial', $style, $size);
    }
    while($pdf->GetStringWidth($text) > $width && strlen($text) > 4){
        $text = substr($text, 0, -4).'...';
    }
    $pdf->SetXY($x, $y);
    $pdf->Cell($width, $height, $text, 0, 0, $align);
}
}

if(!function_exists('student_id_card_pdf_image_contain')){
function student_id_card_pdf_image_contain($pdf, $path, $x, $y, $width, $height){
    if(!$path || !is_file($path)){
        return false;
    }
    $info = @getimagesize($path);
    if(!$info || empty($info[0]) || empty($info[1])){
        return false;
    }
    if(!in_array($info[2], array(IMAGETYPE_JPEG, IMAGETYPE_PNG, IMAGETYPE_GIF), true)){
        return false;
    }

    $scale = min($width / $info[0], $height / $info[1]);
    $imageWidth = $info[0] * $scale;
    $imageHeight = $info[1] * $scale;
    $pdf->Image($path, $x + (($width - $imageWidth) / 2), $y + (($height - $imageHeight) / 2), $imageWidth, $imageHeight);
    return true;
}
}

if(!function_exists('student_id_card_pdf_draw_qr')){
function student_id_card_pdf_draw_qr($pdf, $data, $x, $y, $size){
    $matrix = student_id_card_qr_matrix($data);
    $count = count($matrix);
    if($count === 0){
        $pdf->SetFont('Arial', '', 5);
        $pdf->SetXY($x, $y + ($size / 2));
        $pdf->Cell($size, 3, 'QR unavailable', 0, 0, 'C');
        return;
    }

    $module = $size / $count;
    $pdf->SetFillColor(15, 39, 66);
    foreach($matrix as $rowIndex => $row){
        foreach($row as $columnIndex => $dark){
            if($dark){
                $pdf->Rect($x + ($columnIndex * $module), $y + ($rowIndex * $module), $module + 0.01, $module + 0.01, 'F');
            }
        }
    }
}
}
