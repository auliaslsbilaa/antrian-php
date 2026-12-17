<?php
if (session_status() === PHP_SESSION_NONE) {
    ini_set('session.use_strict_mode', '1');
    session_set_cookie_params(['httponly' => true, 'samesite' => 'Lax',
        'secure' => !empty($_SERVER['HTTPS']) && strtolower($_SERVER['HTTPS']) !== 'off']);
    session_start();
}

if (!headers_sent()) {
    header('X-Content-Type-Options: nosniff');
    header('X-Frame-Options: SAMEORIGIN');
    header('Referrer-Policy: strict-origin-when-cross-origin');
}

// ---------- Helper umum ----------
function h($v): string {
    return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
}

function postString(string $key): string {
    return is_string($_POST[$key] ?? null) ? $_POST[$key] : '';
}

// Nilai PHP -> literal JavaScript yang aman di dalam <script> (mencegah </script> / injeksi dari data DB)
function jsq($v): string {
    return json_encode($v, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE);
}

// Samarkan NIK/NPWP untuk tampilan yang tidak butuh nomor lengkap (NFR-02)
function maskNik(?string $nik): string {
    $nik = (string)$nik;
    if (strlen($nik) <= 6) return $nik;
    return substr($nik, 0, 4) . str_repeat('*', strlen($nik) - 7) . substr($nik, -3);
}

// ---------- CSRF ----------
function csrfToken(): string {
    if (empty($_SESSION['csrf'])) {
        $_SESSION['csrf'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf'];
}

function csrfField(): string {
    return '<input type="hidden" name="csrf" value="' . h(csrfToken()) . '">';
}

function verifyCsrf(): bool {
    $sent = $_POST['csrf'] ?? ($_SERVER['HTTP_X_CSRF_TOKEN'] ?? '');
    return is_string($sent) && $sent !== '' && hash_equals($_SESSION['csrf'] ?? '', $sent);
}

// Hentikan request POST yang tidak membawa token CSRF yang benar
function requireCsrf(): void {
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && !verifyCsrf()) {
        http_response_code(400);
        exit('Sesi formulir tidak valid. Muat ulang halaman lalu coba lagi.');
    }
}

// ---------- Sesi customer ----------
function currentCustomer(): ?array {
    return $_SESSION['customer'] ?? null;
}

function requireLogin(): array {
    $c = currentCustomer();
    if (!$c) {
        header('Location: login.php');
        exit;
    }
    return $c;
}

function loginSession(array $customer): void {
    session_regenerate_id(true);
    unset($customer['password_hash']);
    $customer['npwp'] = $customer['customer_type'] === 'pegawai' ? $customer['nik_npwp'] : null;
    $_SESSION['customer'] = $customer;
}

function logoutSession(): void {
    unset($_SESSION['customer'], $_SESSION['profile_reminder_dismissed']);
    session_regenerate_id(true);
}

// ---------- Sesi staf (CS & Admin) ----------
function currentStaff(): ?array {
    return $_SESSION['staff'] ?? null;
}

// $role: 'cs' | 'admin'. $base: prefix path ke root aplikasi (mis. '../' dari subfolder)
// Belum login -> ke login. Sudah login tapi salah peran -> halaman 403 (BUKAN redirect, supaya tidak looping).
function normRole(string $r): string {
    $r = strtolower(trim($r));
    // alias umum untuk peran CS
    if (in_array($r, ['cs', 'customer_service', 'customer service', 'customerservice', 'staff'], true)) return 'cs';
    return $r;
}

function requireStaff(string $role, string $base = ''): array {
    $s = currentStaff();
    if (!$s) {
        header('Location: ' . $base . 'staff-login.php');
        exit;
    }
    if (normRole((string)$s['role']) !== normRole($role)) {
        http_response_code(403);
        $home = normRole((string)$s['role']) === 'admin' ? $base . 'admin/index.php' : $base . 'cs/index.php';
        echo '<!doctype html><meta charset="utf-8"><title>Akses ditolak</title>'
           . '<p>Akun <strong>' . h($s['username']) . '</strong> (peran tersimpan: <code>' . h($s['role']) . '</code>) '
           . 'tidak cocok dengan peran yang diminta halaman ini: <code>' . h($role) . '</code>.</p>'
           . '<p><a href="' . h($home) . '">Ke dashboard saya</a> &middot; <a href="' . h($base) . 'staff-logout.php">Keluar</a></p>';
        exit;
    }
    return $s;
}

function staffLoginSession(array $staff): void {
    session_regenerate_id(true);
    $_SESSION['staff'] = [
        'id'       => (int)$staff['id'],
        'role'     => strtolower(trim((string)$staff['role'])),   // samakan huruf & buang spasi
        'name'     => $staff['name'],
        'username' => $staff['username'],
    ];
}

function staffLogoutSession(): void {
    unset($_SESSION['staff']);
    session_regenerate_id(true);
}

// ---------- Helper API JSON ----------
function jsonOut(array $data, int $code = 200): void {
    http_response_code($code);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    echo json_encode($data, JSON_UNESCAPED_UNICODE);
    exit;
}
