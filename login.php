<?php
require_once __DIR__ . '/includes/session.php';
require_once __DIR__ . '/includes/db.php';
require_once __DIR__ . '/includes/auth-limit.php';
require_once __DIR__ . '/includes/auth-layout.php';
if (currentCustomer()) { header('Location: beranda.php'); exit; }

$error = null;
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    requireCsrf();
    try {
        $type = customerAuthType();
        $identity = $type === 'pegawai' ? normalizeNpwp(postString('npwp')) : normalizeNpwp(postString('nik_npwp'), 'NIK/NPWP');
        $customer = authAttempt('login', $identity, postString('password'), $type);
        loginSession($customer);
        header('Location: beranda.php');
        exit;
    } catch (PDOException $e) {
        error_log($e->getMessage());
        $error = 'Belum bisa masuk. Coba lagi nanti.';
    } catch (RuntimeException $e) {
        $error = $e->getMessage();
    }
}
renderCustomerAuthSlider('login', $error, null);
