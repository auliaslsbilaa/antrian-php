<?php
require_once __DIR__ . '/includes/session.php';
require_once __DIR__ . '/includes/service-templates.php';

$key = $_GET['doc'] ?? null;
$preview = $_GET['preview'] ?? '0';
$file = (currentCustomer() || currentStaff()) && is_string($key)
    && in_array($preview, ['0', '1'], true) ? serviceTemplate($key) : null;
if (empty($file['available'])) {
    http_response_code(404);
    exit('Formulir tidak ditemukan.');
}

session_write_close();
while (ob_get_level() && @ob_end_clean()) {}
$pdf = $file['extension'] === 'pdf';
$mode = $pdf && $preview === '1' ? 'inline' : 'attachment';
header('Content-Type: ' . ($pdf ? 'application/pdf' : 'application/zip'));
header('Content-Disposition: ' . $mode . '; filename="' . $file['filename'] . '"');
header('Content-Length: ' . $file['size']);
header('X-Content-Type-Options: nosniff');
header('Cache-Control: private, max-age=3600');
readfile($file['path']);
