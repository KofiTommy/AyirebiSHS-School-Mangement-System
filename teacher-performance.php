<?php
ob_start();
session_start();
require __DIR__.'/check-login.php';
require_once __DIR__.'/waec-teacher-utils.php';
header('Cache-Control: private, no-store');
function tp_html($text){
    return htmlspecialchars((string)$text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}
$teacher = $_GET['teacher'] ?? $_SESSION['USERID'];
if (!is_string($teacher) || !tp_can_view($teacher)) {
    http_response_code(403);
    exit('You do not have access to this report.');
}
$stmt = $con->prepare("SELECT firstname,othernames,surname FROM tblsystemuser WHERE userid=? AND systemtype='Teacher' LIMIT 1");
$stmt->bind_param('s',$teacher);
$stmt->execute();
$person = $stmt->get_result()->fetch_assoc();
if (!$person) {
    http_response_code(404);
    exit('Teacher profile unavailable.');
}
$name = implode(' ',array_filter($person)).' ('.$teacher.')';
$waec = ($_GET['source'] ?? '') === 'waec';
$all = $waec ? wt_report($con,$teacher) : tp_assignments($con,$teacher);
$selected = $all;
$filters = ['schoolyear'=>'Year','termname'=>'Semester','subject'=>'Course','class_name'=>'Class'];
$params = ['teacher'=>$teacher];
if ($waec) {
    unset($filters['termname'],$filters['class_name']);
    $params['source']='waec';
    if (isset($_GET['uploadid'])) {
        $params['uploadid'] = $_GET['uploadid'];
        $selected = array_filter($all,static function($row) use ($params){
            return $row['uploadid'] === $params['uploadid'];
        });
        if (!$selected) {
            http_response_code(404);
            exit('This allocation is no longer available.');
        }
    }
}
$options = [];
foreach ($filters as $key=>$label) {
    $options[$key] = array_unique(array_map('strval',array_column($all,$key)));
    $value = $_GET[$key] ?? '';
    if ($value === '') continue;
    if (!in_array($value,$options[$key],true)) {
        http_response_code(400);
        exit('Invalid report filter.');
    }
    $params[$key] = $value;
    $selected = array_filter($selected,static function($row) use ($key,$value){
        return (string)$row[$key] === $value;
    });
}
$columns = $waec ? array_values($selected) : tp_results($con,$selected);
$print = ($_GET['print'] ?? '') === '1';
if (($print || ($_GET['download'] ?? '') === 'pdf') && $columns) {
    require_once __DIR__.'/teacher-performance-pdf.php';
    $pdf = tp_pdf(tr_terminal_report_fetch_company_meta($con),$name,$columns,$waec);
    ob_end_clean();
    $pdf->Output($print?'I':'D',($waec?'WAEC-':'').'Teacher-performance-'.preg_replace('/[^a-zA-Z0-9_-]/','-',$teacher).'.pdf');
    exit;
}
?>
<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Teacher performance | <?=tp_html($name)?></title>
<style>
*{box-sizing:border-box}
body{margin:0;background:#f2f6fa;color:#183651;font:15px/1.5 system-ui,sans-serif}
main{max-width:1200px;margin:auto;padding:32px 4%}
a{color:#086760;font-weight:650}
header,form{display:flex;flex-wrap:wrap;align-items:center;gap:16px}
header{justify-content:space-between;margin:24px 0}
h1,p{margin:0}h1{font-size:clamp(21px,4vw,30px);overflow-wrap:anywhere}
small{font-weight:750;color:#086760;letter-spacing:1px}
section,form{background:white;border:1px solid #dbe6ed;border-radius:16px;padding:20px}
form{align-items:flex-end;margin-bottom:16px}
label{flex:1 1 135px;min-width:0;font-size:13px;font-weight:650}
select,button,.download{font:inherit;border-radius:9px;padding:10px 12px;border:1px solid #ccdbe4;height:44px}
select{width:100%;display:block;margin-top:5px;background:white;color:inherit}
button,.download{cursor:pointer;background:#076c64;color:white;font-weight:650;text-decoration:none;border:0}
form a{line-height:44px}
.grid{overflow:auto}
table{border-spacing:0;width:100%;font-size:14px}
th,td{padding:8px 12px;text-align:center;border-bottom:1px solid #e2ebf0;min-width:156px}
th{background:#eaf2f7}
th:first-child{position:sticky;left:0;min-width:106px;text-align:left}
thead tr:first-child th, .summary>*{background:#d9f3ee;color:#075751}
thead span{display:block;font-weight:400}
p{margin-top:14px;color:#48627a;font-size:14px}
@media(max-width:600px){section,form{padding:12px}main{padding:18px 3%}label{flex-basis:42%}}
</style>
<link rel="stylesheet" href="css/school-palette.css?v=20261228-3"></head>
<body class="school-report">
<main>
<a href="user-profile.php?view_user=<?=urlencode($teacher)?>">&larr; Teacher profile</a>
<header>
<div><small><?=$waec?'WAEC':'SEMESTER'?> PERFORMANCE</small><h1><?=tp_html($name)?></h1></div>
<?php if ($columns): ?>
<a class="download" target="_blank" rel="noopener" href="?<?=tp_html(http_build_query($params+['print'=>'1']))?>">Print PDF</a>
<a class="download" href="?<?=tp_html(http_build_query($params+['download'=>'pdf']))?>">Download PDF</a>
<?php endif ?>
</header>
<nav style="display:flex;flex-wrap:wrap;gap:20px;margin-bottom:20px">
<a href="?teacher=<?=urlencode($teacher)?>">Internal semesters</a>
<a href="?teacher=<?=urlencode($teacher)?>&amp;source=waec">WAEC performance</a>
<?php if (wt_manage()): ?><a href="waec-teacher-mapping.php">Manage WAEC assignments</a><?php endif ?>
</nav>
<?php if ($all): ?>
<form method="get">
<input type="hidden" name="teacher" value="<?=tp_html($teacher)?>">
<?php if ($waec): ?><input type="hidden" name="source" value="waec"><?php endif ?>
<?php foreach ($filters as $key=>$label): ?>
<label><?=$label?>
<select name="<?=$key?>">
<option value="">All</option>
<?php foreach ($options[$key] as $option): ?>
<option value="<?=tp_html($option)?>" <?=($params[$key] ?? '') === $option ? 'selected':''?>><?=tp_html($option)?></option>
<?php endforeach ?>
</select></label>
<?php endforeach ?>
<button>Apply filters</button>
<a href="?teacher=<?=urlencode($teacher)?><?=$waec?'&amp;source=waec':''?>">Reset</a>
</form>
<?php endif ?>
<section>
<?php if (!$columns): ?>
<?= $all ? 'No assignments match these filters.' : ($waec ? 'No WAEC subjects allocated yet. An administrator or academic lead can assign a subject for the examination year.' : 'No active course assignments were found for this teacher.') ?>
<?php else: ?>
<div class="grid" tabindex="0" aria-label="Performance by course and class">
<table>
<thead>
<tr><th>Period</th>
<?php foreach (array_count_values(array_column($columns,'period')) as $period=>$count): ?>
<th colspan="<?=$count?>"><?=tp_html($period)?></th>
<?php endforeach ?>
</tr>
<tr><th>Grade</th>
<?php foreach ($columns as $col): ?>
<th scope="col"><?=tp_html($col['subject'])?><span><?=tp_html($col['class_name'])?></span><span><?=tp_html($col['batch'])?></span></th>
<?php endforeach ?>
</tr>
</thead>
<tbody>
<?php foreach (array_keys($columns[0]['values']) as $label): ?>
<tr class="<?=in_array($label,['Total graded','A1-C6 %'],true)?'summary':''?>">
<th scope="row"><?=$label?></th>
<?php foreach ($columns as $col): ?><td><?=$col['values'][$label]?></td><?php endforeach ?>
</tr>
<?php endforeach ?>
</tbody></table>
</div>
<?php if ($waec): ?>
<p>All classes includes every entry for the subject in that examination file. Rates use graded entries only. Change compares the credit rate with the previous year for the same teacher, subject and group, in percentage points.</p>
<?php else: ?>
<p>Each column covers one teaching assignment. Percentages use complete internal semester results only. Incomplete or conflicting entries are listed separately. Students without any recorded marks are excluded.</p>
<?php endif ?>
<?php endif ?>
</section>
</main>
</body>
</html>
