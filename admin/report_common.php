<?php
if (basename($_SERVER['SCRIPT_FILENAME'] ?? '') === 'report_common.php') { http_response_code(404); exit; }
function report_date($s, $fallback) {
    return (is_string($s) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $s)) ? $s : $fallback;
}
function report_range() {
    $from = report_date($_GET['from'] ?? '', date('Y-m-01'));
    $to   = report_date($_GET['to'] ?? '', date('Y-m-d'));
    if ($from > $to) { $t = $from; $from = $to; $to = $t; }
    return [$from, $to];
}
function report_month_label($m) { return date('M Y', strtotime($m . '-01')); }
function report_pdf_start($filename) {
    header('Content-Type: application/pdf');
    header('Content-Disposition: attachment; filename="' . $filename . '"');
    header('Cache-Control: private, max-age=0');
}
