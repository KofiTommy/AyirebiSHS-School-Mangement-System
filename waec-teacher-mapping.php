<?php
session_start();
require __DIR__.'/check-login.php';
require_once __DIR__.'/waec-teacher-utils.php';
header('Cache-Control: private, no-store');
if (!wt_manage()) {
    http_response_code(403);
    exit('Only administrators and academic leads can confirm WAEC assignments.');
}
function wm_h($v){return htmlspecialchars((string)$v,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');}
function wm_error($msg){
    http_response_code(400);
    exit(wm_h($msg).' <a href="waec-teacher-mapping.php">Return to mapping</a>');
}
function wm_options($options,$selected){
    foreach ($options as $k=>$label) {
        echo '<option value="'.wm_h($k).'"'.((string)$k===$selected?' selected':'').'>'.wm_h($label).'</option>';
    }
}
function wm_get($key){
    return is_string($_GET[$key] ?? null) ? trim($_GET[$key]) : '';
}
mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
wt_setup($con);
$_SESSION['wt_token'] ??= bin2hex(random_bytes(32));
$token = $_SESSION['wt_token'];
$uploads = wt_uploads($con);
$upload = wm_get('uploadid');
if ($upload==='') $upload = (string)array_key_first($uploads);
if (!$uploads) exit('No active uploads. <a href="waec-analysis.php">Open WAEC analysis</a>');
if (!isset($uploads[$upload])) wm_error('Upload unavailable.');
$labels = $teachers = [];
foreach ($uploads as $id=>$u) {
    $labels[$id] = ($u['exam_year'] ?: 'Unlabelled').' · '.$u['exam_sitting'].' · '.$u['originalname'];
}
foreach ($con->query("SELECT userid,firstname,othernames,surname FROM tblsystemuser WHERE systemtype='Teacher' ORDER BY firstname,surname") as $r) {
    $teachers[$r['userid']] = trim($r['firstname'].' '.$r['othernames'].' '.$r['surname']).' ('.$r['userid'].')';
}
$totals = wt_totals($con,$upload);
$map = wt_teaching($con,$upload);
$assigned = $map[''] ?? [];
$state = hash('sha256',serialize([$upload,$totals,$assigned]));
if ($_SERVER['REQUEST_METHOD']==='POST') {
    if (!is_string($_POST['token'] ?? null) || !hash_equals($token,$_POST['token'])
        || ($_POST['state'] ?? '')!==$state || empty($_POST['complete'])
        || !is_array($_POST['teacher'] ?? null) || count($_POST['teacher'])!==count($totals)) {
        wm_error('Reload the assignments and check your selections.');
    }
    $items = [];
    foreach (array_keys($totals) as $i=>$subject) {
        $tid = $_POST['teacher'][$i] ?? null;
        if (!is_string($tid) || ($tid!=='' && !isset($teachers[$tid]))) wm_error('Invalid teacher selection.');
        if (($assigned[$subject] ?? '')!==$tid) $items[$subject]=$tid;
    }
    $con->begin_transaction();
    try {
        $lock = wt_query($con,"SELECT uploadid FROM tblwaecupload WHERE uploadid=? AND status='active' FOR UPDATE",$upload);
        if (!$lock->num_rows || $state!==hash('sha256',serialize([$upload,wt_totals($con,$upload),wt_teaching($con,$upload)[''] ?? []]))) {
            throw new RuntimeException('Assignment list changed.');
        }
        wt_save_year($con,$upload,$items,$_SESSION['USERID']);
        $con->commit();
    } catch (Throwable $e) {
        $con->rollback();
        error_log('WAEC allocation failed: '.$e->getMessage());
        wm_error('Reload the assignments and try again.');
    }
    $_SESSION['wt_flash'] = count($items).' subject assignments updated.';
    header('Location: waec-teacher-mapping.php?uploadid='.urlencode($upload));
    exit;
}
$hidden = '<input type="hidden" name="token" value="'.$token.'"><input type="hidden" name="state" value="'.$state.'">';
?>
<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>WAEC subject allocation</title>
<style>
*{box-sizing:border-box}body{margin:0;background:#f1f6f9;color:#18344f;font:15px/1.5 system-ui,sans-serif}
main{max-width:1120px;margin:auto;padding:30px 3%}h1,h2{line-height:1.2}h2{font-size:20px}a{color:#07675e;font-weight:650}
section{background:white;border:1px solid #dbe5ec;border-radius:16px;padding:20px;margin:18px 0}
.bar{display:flex;gap:12px;align-items:end;flex-wrap:wrap}label{flex:1 1 180px;font-size:13px;font-weight:650;min-width:0}
select,input[type=search],button{display:block;font:inherit;font-size:14px;padding:11px;border:1px solid #c3d6df;border-radius:8px;min-height:44px;background:white;color:inherit;width:100%}
button{width:auto;cursor:pointer;background:#096b64;color:white;font-weight:650;border:none}
.grid{overflow:auto;margin:16px 0}table{border-spacing:0;width:100%;font-size:14px}th,td{padding:10px;text-align:left;border-bottom:1px solid #deeaef}
th{background:#e9f2f7;position:sticky;top:0}td select{min-width:230px}input[type=checkbox]{width:19px;height:19px;accent-color:#087169}
.stats{background:#143c51;color:white;padding:16px;border-radius:12px;display:flex;gap:26px;flex-wrap:wrap}.stats a{color:#9ef4dc}
.notice{background:#d8f3eb;padding:12px;border-radius:9px}small{display:block;color:#52697d}
@media(max-width:650px){section{padding:12px}.stats{gap:10px}td{min-width:115px}td:first-child{min-width:42px}}
</style><link rel="stylesheet" href="css/school-palette.css?v=20261228-3"></head>
<body class="school-report"><main>
<a href="waec-analysis.php?uploadid=<?=urlencode($upload)?>">&larr; WAEC analysis</a>
<h1>WAEC subject allocation</h1>
<?php if(isset($_SESSION['wt_flash'])): ?><p class="notice" role="status"><?=wm_h($_SESSION['wt_flash'])?></p><?php unset($_SESSION['wt_flash']); endif ?>
<section>
<form class="bar" method="get">
<label>Examination year and results file<select name="uploadid"><?php wm_options($labels,$upload); ?></select></label>
<button>Load subjects</button>
</form></section>
<div class="stats"><strong><?=count(array_intersect_key($assigned,$totals))?> / <?=count($totals)?> subjects allocated</strong>
<span><?=wm_h($uploads[$upload]['exam_year'] ?: 'Unlabelled')?> · All classes</span></div>
<section>
<h2>Assign subject teachers</h2>
<p>Choose one teacher per subject for this examination. Save your selections, then open the printable PDF beside each subject.</p>
<?php if (array_diff_key($map,[''=>true])): ?>
<p class="notice">A whole-school assignment replaces class assignments in reports. Clearing it restores the saved class assignments.</p>
<?php endif ?>
<form method="post">
<?=$hidden?>
<div class="grid"><table>
<thead><tr><th>Subject</th><th>Graded</th><th>Teacher</th><th>Saved results</th></tr></thead>
<tbody>
<?php $i=0; foreach ($totals as $subject=>$grades):
    $tid = $assigned[$subject] ?? '';
    $url = 'teacher-performance.php?'.http_build_query(['teacher'=>$tid,'source'=>'waec','uploadid'=>$upload,'subject'=>$subject]);
?>
<tr><td><?=wm_h($subject)?></td><td><?=array_sum(array_intersect_key($grades,array_flip(TP_GRADES)))?></td>
<td><select name="teacher[<?=$i++?>]" aria-label="<?=wm_h($subject)?>" onchange="this.closest('tr').querySelector('td:last-child').textContent='Save to update'">
<option value="">Unassigned</option><?php wm_options($teachers,$tid); ?></select></td>
<td><?php if ($tid!==''): ?><a href="<?=wm_h($url)?>&amp;print=1" target="_blank" rel="noopener">Print PDF</a>
<small><a href="<?=wm_h($url)?>">View results</a></small><?php else: ?>—<?php endif ?></td></tr>
<?php endforeach ?>
</tbody></table></div>
<input type="hidden" name="complete" value="1">
<button style="position:sticky;bottom:12px">Save assignments</button>
</form>
</section>
</main></body></html>
