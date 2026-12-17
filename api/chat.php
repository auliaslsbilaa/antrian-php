<?php
// Chat antara customer online dan CS, AKTIF HANYA saat layanan berlangsung (status 'serving') (FR-11)
//   GET  api/chat.php?ticket_id=1&after=0&as=customer|cs
//   POST api/chat.php  (ticket_id, body, as)  + header X-CSRF-Token
require_once __DIR__ . '/../includes/session.php';
require_once __DIR__ . '/../includes/db.php';

$as = ($_REQUEST['as'] ?? '') === 'cs' ? 'cs' : 'customer';
$ticketId = (int)($_REQUEST['ticket_id'] ?? 0);
$t = $ticketId ? getTicketDetail($ticketId) : null;
if (!$t) jsonOut(['error' => 'Tiket tidak ditemukan'], 404);

if ($as === 'customer') {
    $c = currentCustomer();
    if (!$c || (int)$c['id'] !== (int)$t['customer_id']) jsonOut(['error' => 'Tidak berwenang'], 403);
} else {
    $s = currentStaff();
    if (!$s || $s['role'] !== 'cs' || (int)$s['id'] !== (int)$t['cs_id']) jsonOut(['error' => 'Tidak berwenang'], 403);
}
if ($t['channel'] !== 'online') jsonOut(['error' => 'Chat hanya untuk antrian online'], 400);

$open = chatIsOpen($t); // hanya saat CS sudah menekan Mulai Layanan

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verifyCsrf()) jsonOut(['error' => 'Token tidak valid'], 400);
    try {
        chatSend($ticketId, $as, (string)($_POST['body'] ?? '')); // menolak bila layanan belum dimulai / sudah selesai
    } catch (RuntimeException $e) {
        jsonOut(['error' => $e->getMessage()], $open ? 422 : 409);
    }
}

jsonOut(['open' => $open, 'messages' => chatList($ticketId, (int)($_REQUEST['after'] ?? 0))]);
