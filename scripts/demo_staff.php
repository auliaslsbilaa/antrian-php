<?php
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require_once __DIR__.'/../config.php';

if (!in_array(DB_HOST, ['localhost','127.0.0.1'], true) || DB_NAME !== 'antrian_demo') {
    fwrite(STDERR, "Gunakan hanya database lokal antrian_demo.\n");
    exit(1);
}
$db = getConnection();
if ($db->query('SELECT DATABASE()')->fetchColumn() !== DB_NAME
    || $db->query('SELECT EXISTS(SELECT 1 FROM users) OR EXISTS(SELECT 1 FROM customers)')->fetchColumn()) {
    fwrite(STDERR, "Instalasi sudah berisi akun atau database tidak sesuai. Tidak ada perubahan.\n");
    exit(1);
}
$db->beginTransaction();
try {
    $insert = $db->prepare('INSERT INTO users (role,name,username,password_hash,loket) VALUES (?,?,?,?,?)');
    $accounts = [];
    foreach (['admin'=>'Administrator Demo','cs'=>'Petugas Demo'] as $role=>$name) {
        $login = 'demo.'.$role;
        $password = 'Aa1'.bin2hex(random_bytes(12));
        $insert->execute([$role,$name,$login,password_hash($password,PASSWORD_DEFAULT),$role==='cs'?'Loket 1':null]);
        $accounts[$login] = $password;
    }
    $db->commit();
} catch (Throwable $e) {
    $db->rollBack();
    fwrite(STDERR, "Pembuatan akun demo gagal. Periksa tabel users dan izin INSERT.\n");
    exit(1);
}
echo "Simpan kata sandi ini secara pribadi. Jangan bagikan keluaran terminal.\n";
foreach ($accounts as $login=>$password) echo "$login $password\n";
