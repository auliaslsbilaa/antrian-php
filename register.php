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
        authAttempt('register');
        if (($_POST['website'] ?? '') !== '') throw new RuntimeException('Formulir tidak valid. Muat ulang halaman.');
        $employee = customerAuthType() === 'pegawai' ? [
            'company_name' => postString('company_name'),
            'job_title' => postString('job_title'),
            'password_confirm' => postString('password_confirm'),
        ] : null;
        $identity = $employee ? normalizeNpwp(postString('npwp')) : normalizeNpwp(postString('nik_npwp'), 'NIK/NPWP');
        if (!preg_match('/^\+?[0-9 ()-]+$/D', trim(postString('phone')))) throw new RuntimeException('Masukkan nomor HP yang valid.');
        validateCustomerPassword(postString('password'));
        if (postString('password') !== postString('password_confirm')) throw new RuntimeException('Konfirmasi password belum sesuai.');
        $customer = registerCustomer(postString('name'), $identity, postString('password'), postString('phone'), null, $employee);
        unset($_SESSION['csrf']);
        csrfToken();
        $_SESSION['registered'] = ['type' => $customer['customer_type'], 'identity' => $identity];
        header('Location: login.php' . ($employee ? '?type=pegawai' : ''), true, 303);
        exit;
    } catch (PDOException | ValueError $e) {
        error_log($e->getMessage());
        $error = 'Pendaftaran gagal. Coba lagi.';
    } catch (RuntimeException $e) {
        $error = $e->getMessage();
    }
}
renderCustomerAuthSlider('register', null, $error);
