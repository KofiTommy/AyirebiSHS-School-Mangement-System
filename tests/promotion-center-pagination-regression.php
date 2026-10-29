<?php
if (PHP_SAPI !== "cli") {
    http_response_code(404);
    exit;
}

$source = file_get_contents(__DIR__."/../promotion-center.php");
$start = strpos($source, "function promotionInput(");
$end = strpos($source, "function countDryRunRows(", $start);
if ($start === false || $end === false) {
    throw new RuntimeException("Promotion pagination helpers could not be loaded.");
}
eval(substr($source, $start, $end - $start));

function promotion_paging_check($condition, $message) {
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

$_GET = $_POST = array();
$first = promotionPage("promotion_page", 61);
promotion_paging_check($first["size"] === 25 && $first["pages"] === 3 && $first["offset"] === 0, "Default page bounds");

$_GET = array("promotion_page" => "2");
$second = promotionPage("promotion_page", 61);
promotion_paging_check($second["page"] === 2 && $second["offset"] === 25, "Second page offset");

$_GET = array("promotion_page" => "999");
$last = promotionPage("promotion_page", 61);
promotion_paging_check($last["page"] === 3 && $last["offset"] === 50, "Out-of-range page clamping");

$_GET = array("promotion_page" => array("invalid"));
promotion_paging_check(promotionPage("promotion_page", 61)["page"] === 1, "Reject array page input");
promotion_paging_check(promotionPage("promotion_page", 0)["offset"] === 0, "Empty listing offset");

$_GET = array("promotion_page" => "2", "from_batchid" => "batch-A", "to_batchid" => "batch-B");
ob_start();
promotionPageNavigation(promotionPage("promotion_page", 61), "promotion_page", "Promotion history", "batch-A", "batch-B");
$html = ob_get_clean();
promotion_paging_check(strpos($html, "Showing 26–50 of 61") !== false, "Visible item range");
promotion_paging_check(strpos($html, "promotion_page=3") !== false, "Next-page link");
promotion_paging_check(strpos($html, "from_batchid=batch-A") !== false && strpos($html, "to_batchid=batch-B") !== false, "Retain selected batches");

$_GET = array();
ob_start();
promotionPageNavigation(promotionPage( "promotion_page", 10), "promotion_page", "Promotion history", "", "");
$singlePageHtml = ob_get_clean();
promotion_paging_check($singlePageHtml === "", "Hide navigation for a single page");

echo "Promotion pagination regression checks passed.\n";
