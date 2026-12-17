<?php
// GET api/admin-state.php -> angka real-time untuk dashboard admin (tanpa muat ulang halaman)
require_once __DIR__ . '/../includes/session.php';
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/ui.php';

$staff = currentStaff();
if (!$staff || $staff['role'] !== 'admin') jsonOut(['error' => 'Tidak berwenang'], 401);

runMaintenance(); // dulu dijalankan tiap halaman dimuat ulang; sekarang dijalankan di sini
$sum = adminTodaySummary();
$board = getBoardState();

$csStatusMeta = [
    'available' => ['Tersedia', 'success', 'check-circle'],
    'busy'      => ['Melayani', 'warning', 'headset'],
    'offline'   => ['Offline',  'neutral', 'coffee'],
];

$cs = [];
foreach (adminListCs() as $c) {
    if (!$c['is_active']) continue;
    [$lbl, $tone, $ic] = $csStatusMeta[$c['cs_status']] ?? [$c['cs_status'], 'neutral', 'info'];
    $cs[] = [
        'id' => (int)$c['id'],
        'status' => $c['cs_status'],
        'status_html' => '<span class="badge badge-' . $tone . '">' . icon($ic) . h($lbl) . '</span>',
        'mulai' => (int)$c['mulai_now'],
        'serving' => (int)$c['serving_now'],
        'done' => (int)$c['done_today'],
    ];
}

$boardOut = [];
foreach ($board as $ch => $b) {
    $html = '';
    if (!$b['active']) $html .= '<span class="muted">Tidak ada yang dilayani</span>';
    foreach ($b['active'] as $a) {
        $html .= '<span class="pill pill-ok mono">' . h($a['ticket_code']) . ' &rarr; ' . h($a['loket'] ?: $a['cs_name']) . '</span> ';
    }
    $boardOut[$ch] = ['waiting' => (int)$b['waiting'], 'active_html' => $html];
}

jsonOut([
    'taken' => (int)$sum['taken'],
    'counts' => getServiceCountsToday(),
    'cs' => $cs,
    'board' => $boardOut,
]);