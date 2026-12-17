<?php
// GET api/ticket-status.php?id=123  -> status real-time satu tiket milik customer yang login (FR-03, FR-12)
require_once __DIR__ . '/../includes/session.php';
require_once __DIR__ . '/../includes/db.php';

$customer = currentCustomer();
if (!$customer) jsonOut(['error' => 'Belum login'], 401);

runMaintenance();
$t = getTicketDetail((int)($_GET['id'] ?? 0));
if (!$t || (int)$t['customer_id'] !== (int)$customer['id']) jsonOut(['error' => 'Tiket tidak ditemukan'], 404);

jsonOut([
    'id' => (int)$t['id'],
    'ticket_code' => $t['ticket_code'],
    'channel' => $t['channel'],
    'status' => $t['status'],
    'cs_name' => $t['cs_name'],
    'loket' => $t['loket'],
    'position_ahead' => $t['position_ahead'],
    'estimated_minutes' => $t['estimated_minutes'],
    'cs_active' => $t['cs_active'],
    'session_seconds_left' => $t['session_seconds_left'],
    'closed_by' => $t['closed_by'],
    // berubah => halaman perlu dimuat ulang
    'key' => $t['status'] . '|' . ($t['cs_id'] ?? '0') . '|' . ($t['closed_by'] ?? ''),
]);
