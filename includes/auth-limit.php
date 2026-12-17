<?php
// Satu kunci per IP untuk daftar, per IP dan nomor untuk masuk.
// Kunci baris sampai verifikasi selesai agar permintaan bersamaan tidak melewati batas.
function authAttempt(string $scope, string $identity = '', string $password = '', string $type = ''): ?array {
    $login = $scope === 'login';
    $window = $login ? 900 : 3600;
    $limit = $login ? 5 : 10;
    $key = [$scope, hash('sha256', $identity), $_SERVER['REMOTE_ADDR'] ?? ''];
    $pdo = getConnection();
    $pdo->prepare('DELETE FROM auth_rate_limits WHERE expires_at <= ? LIMIT 50')->execute([time()]);
    $pdo->beginTransaction();
    try {
        $pdo->prepare("INSERT INTO auth_rate_limits VALUES (?, ?, ?, '[]', 0)
                       ON DUPLICATE KEY UPDATE expires_at = expires_at")->execute($key);
        $where = ' WHERE scope = ? AND identifier_hash = ? AND ip_address = ?';
        $stmt = $pdo->prepare('SELECT attempts, expires_at FROM auth_rate_limits' . $where . ' FOR UPDATE');
        $stmt->execute($key);
        $row = $stmt->fetch();
        $now = time();
        $times = json_decode($row['attempts'], true, 8, JSON_THROW_ON_ERROR);
        if (count($times) >= $limit && $row['expires_at'] > $now) {
            $seconds = $row['expires_at'] - $now;
            http_response_code(429);
            header('Retry-After: ' . $seconds);
            throw new RuntimeException('Terlalu banyak percobaan. Coba lagi dalam ' . ceil($seconds / 60) . ' menit.');
        }
        $times = array_values(array_filter($times, fn($t) => $t > $now - $window));
        $customer = $login ? verifyCustomerCredentials($identity, $password, $type) : null;
        if ($customer) {
            $pdo->prepare('DELETE FROM auth_rate_limits' . $where)->execute($key);
        } else {
            $times[] = $now;
            $until = (!$login && count($times) === $limit ? $times[0] : $now) + $window;
            $pdo->prepare('UPDATE auth_rate_limits SET attempts = ?, expires_at = ?' . $where)
                ->execute([json_encode($times), $until, ...$key]);
        }
        $pdo->commit();
    } catch (Throwable $e) {
        $pdo->rollBack();
        throw $e;
    }
    if ($login && !$customer) {
        if (count($times) === $limit) {
            http_response_code(429);
            header('Retry-After: 900');
            throw new RuntimeException('Terlalu banyak percobaan. Coba lagi dalam 15 menit.');
        }
        throw new RuntimeException('Identitas atau password salah. Periksa juga jenis akun yang dipilih.');
    }
    return $customer;
}
