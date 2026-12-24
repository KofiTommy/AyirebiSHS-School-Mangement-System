<?php
session_start();
require_once 'check-login.php';
require_once 'house-master-utils.php';
require_once 'password-utils.php';
require_once 'simplexlsx.class.php';

header('Content-Type: application/json; charset=utf-8');
function registrationReply($data) {
    echo json_encode($data, JSON_INVALID_UTF8_SUBSTITUTE);
    exit;
}
if (!house_master_can_manage_module($con, 'student_teacher_registration') ||
    empty($_SESSION['register_token']) || !hash_equals($_SESSION['register_token'], (string)($_POST['token'] ?? ''))) {
    registrationReply(['error'=>'Please reopen the registration page and sign in again.']);
}

function normalizeExcelBirthday($value) {
    $value = trim((string)$value);
    if ($value === '') {
        return '';
    }

    // Excel serial date (e.g. 45231) -> YYYY-MM-DD
    if (is_numeric($value)) {
        $serial = (int)$value;
        if ($serial > 0) {
            $unix = ($serial - 25569) * 86400;
            if ($unix > 0) {
                return gmdate('Y-m-d', $unix);
            }
        }
    }

    // Try common date formats from sheet text cells
    $formats = array(
        'Y-m-d', 'd-m-Y', 'd/m/Y', 'm/d/Y', 'm-d-Y',
        'd.m.Y', 'Y/m/d', 'd M Y', 'd F Y'
    );
    foreach ($formats as $format) {
        $dt = DateTime::createFromFormat($format, $value);
        if ($dt && $dt->format($format) === $value) {
            return $dt->format('Y-m-d');
        }
    }

    // Last fallback using strtotime
    $ts = strtotime($value);
    if ($ts !== false) {
        return date('Y-m-d', $ts);
    }

    return '';
}

function normalizeGender($value) {
    $g = strtoupper(trim((string)$value));
    if (in_array($g, array('M', 'MALE', 'BOY', 'B'))) {
        return 'male';
    }
    if (in_array($g, array('F', 'FEMALE', 'GIRL', 'G'))) {
        return 'female';
    }
    return trim((string)$value);
}

function normalizeResidenceType($value) {
    $r = strtoupper(trim((string)$value));
    if ($r === 'D' || $r === 'DAY') {
        return 'Day';
    }
    if ($r === 'B' || $r === 'BOARDING' || $r === 'BOARDER') {
        return 'Boarding';
    }
    return trim((string)$value);
}

function canonicalHeader($header) {
    $h = strtolower(trim((string)$header));
    $h = preg_replace('/[^a-z0-9]+/', '', $h);
    return $h;
}

function buildHeaderMap($row) {
    $map = array();
    foreach ($row as $i => $cell) {
        $key = canonicalHeader($cell);
        if ($key !== '') {
            $map[$key] = $i;
        }
    }
    return $map;
}

function valueByMap($row, $map, $headerKeys, $defaultIndex) {
    if (is_array($map) && !empty($map)) {
        foreach ($headerKeys as $key) {
            if (isset($map[$key]) && array_key_exists($map[$key], $row)) {
                return trim((string)$row[$map[$key]]);
            }
        }
        return '';
    }
    return isset($row[$defaultIndex]) ? trim((string)$row[$defaultIndex]) : '';
}

$file = $_FILES['file1'] ?? [];
if (($file['error'] ?? -1) !== UPLOAD_ERR_OK || !is_uploaded_file($file['tmp_name']) ||
    strtolower(pathinfo($file['name'], PATHINFO_EXTENSION)) !== 'xlsx') {
    registrationReply(['error'=>'Choose a completed .xlsx workbook and try again.']);
}
$offset = max(0, (int)($_POST['offset'] ?? 0));
$xlsx = new SimpleXLSX($file['tmp_name']);
if (!$xlsx->success()) { registrationReply(['error'=>'Unable to read this workbook. Save it as .xlsx and retry.']); }
$rows = $xlsx->rows();
if (!$rows) { registrationReply(['error'=>'The workbook is empty.']); }
$headerMap = buildHeaderMap($rows[0]);
$start = isset($headerMap['userid']) && (isset($headerMap['firstname']) || isset($headerMap['surname'])) ? 1 : 0;
if (!$start) { $headerMap = []; }
$total = count($rows)-$start;
if (!$total || $offset >= $total) { registrationReply(['error'=>'No more registration rows found. Check your workbook.']); }
$end = min($offset+20, $total);
$summary = ['total'=>$total,'next'=>$end,'added'=>0,'existing'=>0,'failed'=>0,'blank'=>0,'issues'=>[]];
$branch = (string)($_SESSION['BRANCHID'] ?? '');
mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
try {
    $check = $con->prepare('SELECT 1 FROM tblsystemuser WHERE userid=? LIMIT 1');
    $insert = $con->prepare("INSERT INTO tblsystemuser
        (userid,firstname,surname,othernames,gender,residencetype,birthday,age,
        postaladdress,homeaddress,hometown,religion,relationship,BECEIndexNumber,
        nextofkin_fullname,nextofkin_contact,email,mobile,username,password,accesslevel,
        systemtype,staffstatus,branchid,verificationcode,registereddatetime,status,
        filename,signature,uploadeddatetime,smsalert,action)
        VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,NOW(),'active','','',NOW(),0,'')");
    for ($i=$offset+$start; $i<$end+$start; $i++) {
        $field = $rows[$i];
        if (!is_array($field) || !array_filter($field, static fn($v)=>trim((string)$v)!=='')) {
            $summary['blank']++;
            continue;
        }
        try {
            $_UserId = valueByMap($field, $headerMap, array('userid', 'useridno', 'studentid'), 0);
            $_Firstname = valueByMap($field, $headerMap, array('firstname', 'fname'), 1);
            $_Surname = valueByMap($field, $headerMap, array('surname', 'lastname', 'lname'), 2);
            $_Othernames = valueByMap($field, $headerMap, array('othernames', 'middlename'), 3);
            $_Gender = normalizeGender(valueByMap($field, $headerMap, array('gender', 'sex'), 4));
            $_ResidenceType = normalizeResidenceType(valueByMap($field, $headerMap, array('residencetype', 'residence', 'boardingstatus'), 5));
            $_Birthday = normalizeExcelBirthday(valueByMap($field, $headerMap, array('birthday', 'dateofbirth', 'dob'), 6));
            $_Age = valueByMap($field, $headerMap, array('age'), 7);
            $_PostalAddress = valueByMap($field, $headerMap, array('postaladdress', 'postal'), 8);
            $_HomeAddress = valueByMap($field, $headerMap, array('homeaddress', 'address'), 9);
            $_HomeTown = valueByMap($field, $headerMap, array('hometown', 'town'), 10);
            $_Religion = valueByMap($field, $headerMap, array('religion'), 11);
            $_Relationship = valueByMap($field, $headerMap, array('relationship'), 12);
            $_BECEIndexNumber = valueByMap($field, $headerMap, array('beceindexnumber', 'beceindexno', 'beceindex'), 13);
            $_Nextofkin_fullname = valueByMap($field, $headerMap, array('nextofkinfullname', 'nextofkin', 'nextkinfullname'), 14);
            $_Nextofkin_contact = valueByMap($field, $headerMap, array('nextofkincontact', 'nextkincontact'), 15);
            $_Email = valueByMap($field, $headerMap, array('email', 'emailaddress'), 16);
            $_Mobile = valueByMap($field, $headerMap, array('mobile', 'mobileno', 'phone', 'contact'), 17);
            $_Username = valueByMap($field, $headerMap, array('username', 'username'), 18);
            $_Password = valueByMap($field, $headerMap, array('password', 'passcode'), 19);
            $_AccessLevel = "user";
            $_SystemType = valueByMap($field, $headerMap, array('systemtype', 'usertype'), 20);
            $_Recipient = valueByMap($field, $headerMap, array('staffstatus', 'recipient'), 21);

            if ($_UserId === '') { throw new DomainException('Missing user ID'); }
            $check->bind_param('s', $_UserId);
            $check->execute();
            $check->store_result();
            $exists = $check->num_rows > 0;
            $check->free_result();
            if ($exists) { $summary['existing']++; continue; }
            if (!in_array(strtolower($_SystemType), ['student','teacher'], true)) {
                throw new DomainException('Expected Student or Teacher in systemtype');
            }
            if ($_Username === '' || $_Password === '' || $_Firstname === '' || $_Surname === '') {
                throw new DomainException('Missing name, username or password');
            }
            $birth = DateTimeImmutable::createFromFormat('!Y-m-d', $_Birthday);
            $today = new DateTimeImmutable('today');
            if (!$birth || $birth > $today || $birth->format('Y-m-d') !== $_Birthday) {
                throw new DomainException('Invalid date of birth');
            }
            $_Age = $birth->diff($today)->y;
            $verification = strtoupper(bin2hex(random_bytes(4)));
            $hash = portal_password_hash($_Password);
            $insert->bind_param(str_repeat('s',25),
                $_UserId, $_Firstname, $_Surname, $_Othernames, $_Gender, $_ResidenceType, $_Birthday, $_Age,
                $_PostalAddress, $_HomeAddress, $_HomeTown, $_Religion, $_Relationship, $_BECEIndexNumber,
                $_Nextofkin_fullname, $_Nextofkin_contact, $_Email, $_Mobile, $_Username, $hash,
                $_AccessLevel, $_SystemType, $_Recipient, $branch, $verification);
            $insert->execute();
            $summary['added']++;
        } catch (DomainException | mysqli_sql_exception $error) {
            if ($error instanceof mysqli_sql_exception) {
                $reasons = [1062=>'Another account uses a unique value',1406=>'Value too long',
                    1364=>'Missing required database field',1366=>'Invalid field format',
                    1292=>'Invalid date or number',1265=>'Unsupported field value',1048=>'Required value missing'];
                if (!isset($reasons[$error->getCode()])) { throw $error; }
                $reason = $reasons[$error->getCode()].' (MySQL '.$error->getCode().')';
                if (preg_match("/(?:column|field|key) '([a-zA-Z0-9_.]+)'/i", $error->getMessage(), $match)) {
                    $reason .= ' - '.$match[1];
                }
            } else { $reason = $error->getMessage(); }
            $summary['failed']++;
            $summary['issues'][] = 'Excel row '.($i+1).' - '.$reason;
        }
    }
} catch (mysqli_sql_exception $error) {
    registrationReply(['error'=>'Import interrupted (MySQL '.$error->getCode().'). Retry the same file. Saved accounts will be skipped.']);
}
registrationReply($summary);
