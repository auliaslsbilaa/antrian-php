<?php
require_once __DIR__ . '/includes/session.php';
require_once __DIR__ . '/includes/db.php';

// CS yang keluar dan tidak sedang melayani otomatis menjadi offline agar tidak menerima customer baru
$s = currentStaff();
if ($s && $s['role'] === 'cs') setCsStatus($s['id'], 'offline');
staffLogoutSession();
header('Location: staff-login.php');
exit;
