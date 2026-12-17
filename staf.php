<?php
// Jalur masuk petugas: jika sudah login arahkan ke dashboard peran masing-masing, selainnya langsung ke login petugas.
require_once __DIR__ . '/includes/session.php';
$s = currentStaff();
if ($s) {
    header('Location: ' . ($s['role'] === 'admin' ? 'admin/index.php' : 'cs/index.php'));
    exit;
}
header('Location: staff-login.php');
exit;
