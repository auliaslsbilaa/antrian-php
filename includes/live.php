<?php
require_once __DIR__ . '/ui.php';
// Menyisipkan pemantau notifikasi global dari portal-layout.php dan staff-layout.php,
// sehingga notifikasi tetap berjalan di setiap halaman, bukan hanya di detail-antrian.php / cs/index.php.
function liveScripts(string $role, string $base = '', ?int $customerId = null): string {
    static $printed = false;           // cegah dimuat dua kali bila sebuah halaman meng-include dua kali
    if ($printed) return '';
    $printed = true;
    $api = $base . 'api/live.php';
    return '<script src="' . h(assetUrl('assets/notify.js', $base)) . '"></script>' . "\n"
         . '<script src="' . h(assetUrl('assets/live.js', $base)) . '"></script>' . "\n"
         . '<script>Live.start(' . jsq(['role' => $role, 'api' => $api, 'swUrl' => $base . 'sw.js', 'base' => $base, 'customerId' => $customerId]) . ');</script>' . "\n";
}
