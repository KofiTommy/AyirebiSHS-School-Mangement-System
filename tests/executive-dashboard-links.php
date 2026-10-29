<?php
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
$root = dirname(__DIR__);
$source = file_get_contents($root.'/executive-dashboard.php');
preg_match_all('~<a\b[^>]*href="([^"<>]+)"[^>]*>(.*?)</a>~s', $source, $matches, PREG_SET_ORDER);
$labels = array();
$checked = 0;
foreach ($matches as $match) {
    $href = html_entity_decode($match[1], ENT_QUOTES, 'UTF-8');
    $label = trim(preg_replace('/\s+/', ' ', strip_tags($match[2])));
    $labels[$label][] = $href;
    if (!preg_match('~^([a-zA-Z0-9_/-]+\.php)(?:[?#]|$)~', $href, $path)) { continue; }
    if (!is_file($root.'/'.$path[1])) { throw new RuntimeException('Missing destination: '.$href); }
    $checked++;
}
foreach (array(
    'Classes' => 'class-entry.php',
    'Timetable' => 'lesson-timetable-report.php',
    'Class Registry' => 'class-registry.php',
    'Lesson Timetable Entry' => 'lesson-timetable.php',
    'View payment activity' => 'daily-report.php',
    'Result Access Payments' => 'result-access-payments.php'
) as $label => $href) {
    if (!in_array($href, $labels[$label] ?? array(), true)) {
        throw new RuntimeException('Incorrect link: '.$label);
    }
}
// Compare exact menu labels with the classic admin's shared menu.
$classic = file_get_contents($root.'/menu.php');
preg_match_all('~<a\b[^>]*href="([^"<>]+)"[^>]*>(.*?)</a>~s', $classic, $oldLinks, PREG_SET_ORDER);
$oldLabels = array();
foreach ($oldLinks as $link) {
    $label = trim(preg_replace('/\s+/', ' ', strip_tags($link[2])));
    $oldLabels[$label][] = html_entity_decode($link[1], ENT_QUOTES, 'UTF-8');
}
foreach ($labels as $label => $targets) {
    if ($label === '' || !isset($oldLabels[$label])) { continue; }
    foreach ($targets as $target) {
        if (!in_array($target, $oldLabels[$label], true)) {
            echo 'Review label mapping: '.$label.' -> '.$target.PHP_EOL;
        }
    }
}
echo 'PASS: '.$checked.' static PHP destinations exist; corrected shortcuts and dedicated entry links verified.'.PHP_EOL;
