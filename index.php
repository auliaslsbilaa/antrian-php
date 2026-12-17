<?php
// Entry point default: pengunjung yang sudah masuk diarahkan ke beranda, selainnya langsung ke halaman login pengunjung.
require_once __DIR__ . '/includes/session.php';
if (currentCustomer()) {
    header('Location: beranda.php');
    exit;
}
header('Location: login.php');
exit;
