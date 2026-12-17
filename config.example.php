<?php
// ================= KONFIGURASI =================
// Ubah sesuai kredensial database Anda
define('DB_HOST', 'localhost');
define('DB_NAME', 'pelayanan_pajak');
define('DB_USER', 'antrian_app');
define('DB_PASS', '');

date_default_timezone_set('Asia/Jakarta');
define('DB_TIMEZONE', '+07:00');            // harus sama dengan zona waktu PHP di atas

// ---- Aturan bisnis (lihat SRS bagian "Aturan bisnis") ----
// FR-17: lama sesi layanan TIDAK punya nilai bawaan; admin mengaturnya per layanan di Referensi > Batas Waktu Pelayanan.
// Layanan yang belum diatur = tanpa penutupan otomatis.
define('SESSION_MIN_MINUTES', 1);           // batas bawah yang boleh diatur admin
define('SESSION_MAX_MINUTES', 180);         // batas atas yang boleh diatur admin
define('CALL_TIMEOUT_SECONDS', 120);        // customer offline tidak hadir dalam 2 menit -> dilewati ke akhir antrian
define('ONLINE_CONNECT_TIMEOUT_SECONDS', 180); // CS tidak memulai sesi online dalam 3 menit -> customer kembali ke antrian
define('DEFAULT_SERVICE_MINUTES', 7);       // estimasi layanan per customer bila belum ada data hari ini

// ---- Dokumen persyaratan (upload customer) ----
// Jumlah file per tiket TIDAK dibatasi; yang dibatasi hanya ukuran per file & jenis file.
define('DOC_STORAGE_DIR', __DIR__ . '/storage/documents');
define('DOC_MAX_MB', 10);                   // ukuran maksimal per file (server PHP juga punya batas: upload_max_filesize / post_max_size)
define('DOC_ALLOWED_EXT', ['pdf', 'jpg', 'jpeg', 'png', 'doc', 'docx', 'xls', 'xlsx']);

// ---- Jam operasional (NFR-04) ----
define('JAM_BUKA', '08:00');
define('JAM_TUTUP', '16:00');
define('ENFORCE_JAM_OPERASIONAL', false);   // ubah ke true agar pengambilan nomor hanya di jam operasional

function getConnection(): PDO {
    static $pdo = null;
    if ($pdo === null) {
        $dsn = 'mysql:host=' . DB_HOST . ';dbname=' . DB_NAME . ';charset=utf8mb4';
        $pdo = new PDO($dsn, DB_USER, DB_PASS, [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
            PDO::MYSQL_ATTR_INIT_COMMAND => "SET time_zone = '" . DB_TIMEZONE . "'",
        ]);
    }
    return $pdo;
}
