<?php
// Snapshot ringan untuk pemantau notifikasi global (assets/live.js), dipanggil dari SEMUA halaman customer & CS.
//   GET api/live.php?role=customer|cs&after=<id pesan terakhir yang sudah diketahui>
// Mengembalikan tiket yang relevan (aktif / baru selesai) + pesan baru dari lawan bicara.
// Klien-lah yang memutuskan notifikasi apa yang tampil (lihat Live.deriveTicketEvents).
require_once __DIR__ . '/../includes/session.php';
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/ui.php';

$role = ($_GET['role'] ?? '') === 'cs' ? 'cs' : 'customer';
if ($role === 'cs') {
    $u = currentStaff();
    if (!$u || $u['role'] !== 'cs') jsonOut(['error' => 'Tidak berwenang'], 401);
} else {
    $u = currentCustomer();
    if (!$u) jsonOut(['error' => 'Belum login'], 401);
}
session_write_close(); // jangan menahan kunci sesi selama polling

runMaintenance();
$ticketId = getLiveTicketId($role, (int)$u['id']);
$t = $ticketId ? getTicketDetail($ticketId) : null;

$out = ['now' => time(), 'role' => $role, 'ticket' => null, 'messages' => []];
if ($role === 'customer') $out['queue_nav'] = null;
if ($t) {
    $ts = fn($v) => $v ? strtotime($v) : null;
    $callLeft = null;
    if (in_array($t['status'], ['connecting', 'calling'], true) && $t['called_at']) {
        $limit = $t['channel'] === 'offline' ? CALL_TIMEOUT_SECONDS : ONLINE_CONNECT_TIMEOUT_SECONDS;
        $callLeft = max(0, $limit - (time() - strtotime($t['called_at'])));
    }
    $out['ticket'] = [
        'id' => (int)$t['id'], 'code' => $t['ticket_code'], 'channel' => $t['channel'], 'status' => $t['status'],
        'closed_by' => $t['closed_by'], 'service_name' => $t['service_name'], 'cs_name' => $t['cs_name'], 'loket' => $t['loket'],
        'called_at' => $ts($t['called_at']), 'started_at' => $ts($t['started_at']), 'completed_at' => $ts($t['completed_at']),
        'session_seconds_left' => $t['session_seconds_left'], 'session_minutes' => $t['session_minutes'], 'call_seconds_left' => $callLeft,
        // nama customer hanya dikirim ke CS yang menangani tiketnya (NFR-02)
        'customer_name' => $role === 'cs' ? $t['customer_name'] : null,
        'chat_open' => chatIsOpen($t),
    ];
    if ($t['channel'] === 'online' && ($t['status'] === 'serving' || ($role === 'customer' && $t['status'] === 'done'))) {
        $after = max(0, (int)($_GET['after'] ?? 0));
        if ($role === 'customer' && isset($_GET['after_ticket']) && (int)$_GET['after_ticket'] !== $ticketId) $after = 0;
        $out['messages'] = chatIncomingForLive($ticketId, $role === 'cs' ? 'customer' : 'cs', $after);
    }
    if ($role === 'customer' && in_array($t['status'], ACTIVE_STATUSES, true)) {
        $readThrough = (int)($_GET['nav_ticket'] ?? 0) === $ticketId ? max(0, (int)($_GET['nav_read'] ?? 0)) : 0;
        $out['queue_nav'] = [
            'id' => $ticketId, 'status' => $t['status'], 'label' => ticketStatusMeta($t['status'])[0],
        ] + (chatIsOpen($t) ? customerChatUnread($ticketId, $readThrough) : ['unread' => 0, 'last_message_id' => 0]);
    }
}
jsonOut($out);
