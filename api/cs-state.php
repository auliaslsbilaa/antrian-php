<?php
// GET api/cs-state.php -> status real-time untuk dashboard CS (FR-15)
require_once __DIR__ . '/../includes/session.php';
require_once __DIR__ . '/../includes/db.php';

$staff = currentStaff();
if (!$staff || $staff['role'] !== 'cs') jsonOut(['error' => 'Tidak berwenang'], 401);

runMaintenance();
$me = getStaffById($staff['id']);
$cur = getCsCurrentTicket($staff['id']);
$waiting = getWaitingCounts();

jsonOut([
    'cs_status' => $me['cs_status'],
    'ticket' => $cur ? [
        'id' => (int)$cur['id'], 'code' => $cur['ticket_code'], 'status' => $cur['status'],
        'session_seconds_left' => $cur['session_seconds_left'], 'call_seconds_left' => $cur['call_seconds_left'],
    ] : null,
    'waiting' => $waiting,
    // berubah => halaman perlu dimuat ulang (notifikasi customer baru / sesi berakhir)
    'key' => $me['cs_status'] . '|' . ($cur ? $cur['id'] . ':' . $cur['status'] : 'none'),
]);
