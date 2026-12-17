<?php
// Unduh/lihat dokumen tiket. Folder storage/ tidak bisa diakses langsung; semua lewat file ini.
// Hak akses: customer pemilik tiket, CS yang ditugaskan pada tiket, atau admin (NFR-02).
require_once __DIR__ . '/includes/session.php';
require_once __DIR__ . '/includes/db.php';

$doc = getDocumentWithTicket((int)($_GET['id'] ?? 0));
$customer = currentCustomer();
$staff = currentStaff();

$allowed = false;
if ($doc) {
    if ($customer && (int)$doc['customer_id'] === (int)$customer['id']) $allowed = true;
    elseif ($staff && $staff['role'] === 'admin') $allowed = true;
    elseif ($staff && $staff['role'] === 'cs' && (int)$doc['cs_id'] === (int)$staff['id']) $allowed = true;
}
$path = $doc ? DOC_STORAGE_DIR . '/' . basename($doc['stored_name']) : '';
if (!$allowed || !is_file($path)) {
    http_response_code(404);
    exit('Dokumen tidak ditemukan.');
}

$inline = in_array($doc['mime_type'], ['application/pdf', 'image/jpeg', 'image/png'], true) && !isset($_GET['dl']);
$fname = str_replace(['"', "\r", "\n"], '', $doc['original_name']);
header('Content-Type: ' . $doc['mime_type']);
header('Content-Length: ' . filesize($path));
header('Content-Disposition: ' . ($inline ? 'inline' : 'attachment') . '; filename="' . $fname . '"; filename*=UTF-8\'\'' . rawurlencode($doc['original_name']));
header('X-Content-Type-Options: nosniff');
header("Content-Security-Policy: default-src 'none'; sandbox");
header('Cache-Control: private, no-store');
readfile($path);
