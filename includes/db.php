<?php
require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/wilayah.php';
require_once __DIR__ . '/customer-profile.php';

/*
 * Semua akses database ada di file ini.
 * Bagian:
 *   1. Validasi & akun customer        (FR-05, FR-06, FR-07)
 *   2. Jenis layanan                   (FR-08, FR-09)
 *   3. Tiket antrian                   (FR-01 .. FR-04)
 *   4. Mesin antrian / dispatcher      (FR-10 .. FR-14, FR-17, aturan bisnis)
 *   5. Aksi CS & dashboard CS          (FR-15 .. FR-18)
 *   6. Chat online                     (FR-11)
 *   (dokumen tiket: bagian 3b)
 *   7. Admin: layanan, CS, laporan     (FR-19 .. FR-21)
 */

// =====================================================================
// 1. VALIDASI & AKUN CUSTOMER
// =====================================================================

// NIK = 16 digit; NPWP = 15 atau 16 digit (tanda baca titik/strip diabaikan)
function normalizeNikNpwp(string $v): string {
    return preg_replace('/\D+/', '', $v);
}

function isValidNikNpwp(string $digits): bool {
    return (bool)preg_match('/^\d{15,16}$/', $digits);
}

function normalizeNpwp(string $raw, string $label = 'NPWP'): string {
    if (preg_match('/[^0-9.\s-]/', $raw)) {
        throw new RuntimeException("Gunakan angka, titik, spasi, atau tanda hubung untuk $label.");
    }
    $digits = normalizeNikNpwp($raw);
    if (!isValidNikNpwp($digits)) throw new RuntimeException("$label harus terdiri dari 15 atau 16 digit.");
    return $digits;
}

function formatNpwp(string $digits): string {
    if (strlen($digits) === 16) return implode(' ', str_split($digits, 4));
    return preg_replace('/^(\d{2})(\d{3})(\d{3})(\d)(\d{3})(\d{3})$/', '$1.$2.$3.$4-$5.$6', $digits);
}

function validateCustomerPassword(string $password): void {
    if (mb_strlen($password) < 8 || !preg_match('/[A-Z]/', $password) || !preg_match('/[a-z]/', $password) || !preg_match('/[0-9]/', $password)) {
        throw new RuntimeException('Gunakan minimal 8 karakter dengan huruf besar, huruf kecil, dan angka.');
    }
    if (strlen($password) > 72 || str_contains($password, "\0")) {
        throw new RuntimeException('Password tidak valid. Gunakan maksimal 72 byte.');
    }
}

function employeeDetails(string $company, string $job, string $phone): array {
    $company = trim($company);
    $job = trim($job);
    if ($company === '') throw new RuntimeException('Isi nama perusahaan atau instansi.');
    if (mb_strlen($company) > 150) throw new RuntimeException('Nama perusahaan maksimal 150 karakter.');
    if (mb_strlen($job) > 100) throw new RuntimeException('Jabatan maksimal 100 karakter.');
    if (!preg_match('/^\+?[0-9 ()-]+$/D', trim($phone)) || !isValidPhone(normalizePhone($phone))) {
        throw new RuntimeException('Masukkan nomor HP yang terdiri dari 8–15 digit.');
    }
    return [$company, $job !== '' ? $job : null];
}

function normalizePhone(string $v): string {
    $v = trim($v);
    $plus = str_starts_with($v, '+') ? '+' : '';
    return $plus . preg_replace('/\D+/', '', $v);
}

function isValidPhone(string $v): bool {
    return (bool)preg_match('/^\+?\d{8,15}$/', $v);
}

function registerCustomer(string $name, string $nikNpwp, string $password, ?string $phone, ?string $email, ?array $employee = null): array {
    $name = trim($name);
    $company = $job = null;
    if ($employee !== null) {
        $nikNpwp = normalizeNpwp($nikNpwp);
        [$company, $job] = employeeDetails($employee['company_name'], $employee['job_title'], (string)$phone);
        if ($password !== $employee['password_confirm']) throw new RuntimeException('Konfirmasi password belum sesuai.');
    } else {
        $nikNpwp = normalizeNikNpwp($nikNpwp);
    }
    $phone = normalizePhone((string)$phone);
    $email = trim((string)$email);

    if ($name === '') throw new RuntimeException('Nama lengkap wajib diisi.');
    if (mb_strlen($name) > 150) throw new RuntimeException('Nama lengkap maksimal 150 karakter.');
    if (!isValidNikNpwp($nikNpwp)) throw new RuntimeException('NIK harus 16 digit atau NPWP 15/16 digit (angka saja).');
    if (!isValidPhone($phone)) throw new RuntimeException('Nomor kontak tidak valid (8-15 digit).');
    if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) throw new RuntimeException('Format email tidak valid.');
    validateCustomerPassword($password);

    $pdo = getConnection();
    // Indeks UNIQUE juga menangani dua pendaftaran serentak untuk nomor yang sama.
    try {
        $pdo->prepare('INSERT INTO customers (name, nik_npwp, password_hash, phone, email, customer_type, company_name, job_title)
                       VALUES (?, ?, ?, ?, ?, ?, ?, ?)')
            ->execute([$name, $nikNpwp, password_hash($password, PASSWORD_DEFAULT), $phone, $email ?: null,
                       $employee !== null ? 'pegawai' : 'perorangan', $company, $job]);
    } catch (PDOException $e) {
        if (($e->errorInfo[1] ?? null) !== 1062) throw $e;
        throw new RuntimeException($employee !== null ? 'NPWP sudah terdaftar. Masuk sesuai jenis akun saat mendaftar.' : 'NIK/NPWP sudah terdaftar. Silakan masuk.');
    }
    return getCustomerById((int)$pdo->lastInsertId());
}

function verifyCustomerCredentials(string $identity, string $password, string $type): ?array {
    $pdo = getConnection();
    $stmt = $pdo->prepare('SELECT * FROM customers WHERE nik_npwp = ? AND customer_type = ?');
    $stmt->execute([$identity, $type]);
    $row = $stmt->fetch();
    $hash = $row['password_hash'] ?? '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2uheWG/igi.';
    if (!password_verify($password, $hash) || !$row || str_contains($password, "\0")
        || ($type === 'pegawai' && strlen($password) > 72)) return null;
    unset($row['password_hash']);
    return $row;
}

function getCustomerById(int $id, bool $lock = false): ?array {
    $pdo = getConnection();
    $stmt = $pdo->prepare('SELECT id, name, nik_npwp, customer_type, company_name, job_title, phone, email, created_at, ' . implode(',', PROFILE_FIELDS) . ' FROM customers WHERE id = ?' . ($lock ? ' FOR UPDATE' : ''));
    $stmt->execute([$id]);
    return $stmt->fetch() ?: null;
}

function updateCustomerProfile(int $id, string $name, ?string $phone, ?string $email, ?string $company, string $job, array $details): void {
    $saved = getCustomerById($id);
    if (!$saved) throw new RuntimeException('Akun tidak ditemukan.');
    $input = ['name'=>$name,'phone'=>$phone,'email'=>$email,'company_name'=>$company,'job_title'=>$job] + $details;
    $result = validateCustomerProfile($input,$saved);
    if (!$result['is_complete']) throw new IncompleteProfile($result);
    $data = $result['data'];
    getConnection()->prepare('UPDATE customers SET name = ?, phone = ?, email = ?, company_name = ?, job_title = ?, ' .
        implode(' = ?, ', PROFILE_FIELDS) . ' = ? WHERE id = ? AND customer_type = ?')
        ->execute([$data['name'], $data['phone'], $data['email'], $data['company_name'] ?? null,
            $data['job_title'] ?? null, ...profileValues($data), $id, $saved['customer_type']]);
}

function changeCustomerPassword(int $id, string $oldPassword, string $newPassword): void {
    validateCustomerPassword($newPassword);
    $pdo = getConnection();
    $stmt = $pdo->prepare('SELECT password_hash FROM customers WHERE id = ?');
    $stmt->execute([$id]);
    $row = $stmt->fetch();
    if (!$row || !password_verify($oldPassword, $row['password_hash'])) {
        throw new RuntimeException('Password lama salah.');
    }
    if (password_verify($newPassword, $row['password_hash'])) throw new RuntimeException('Gunakan password baru yang berbeda dari password lama.');
    $pdo->prepare('UPDATE customers SET password_hash = ? WHERE id = ?')
        ->execute([password_hash($newPassword, PASSWORD_DEFAULT), $id]);
}

// =====================================================================
// 2. JENIS LAYANAN
// =====================================================================

function getServiceCategories(): array {
    return getConnection()->query('SELECT * FROM service_categories ORDER BY sort_order, id')->fetchAll();
}

// Layanan aktif, berurutan per kategori (kategori_name / category_icon ikut dikembalikan)
function getServiceTypes(): array {
    return getConnection()->query('
        SELECT s.*, c.name AS category_name, c.icon AS category_icon
        FROM service_types s
        LEFT JOIN service_categories c ON c.id = s.category_id
        WHERE s.is_active = 1
        ORDER BY (c.id IS NULL), c.sort_order, c.id, s.id
    ')->fetchAll();
}

// Layanan aktif dikelompokkan: [['id'=>, 'name'=>, 'icon'=>, 'services'=>[...]], ...]
function getServiceTypesGrouped(): array {
    $groups = [];
    foreach (getServiceTypes() as $s) {
        $key = (int)($s['category_id'] ?? 0);
        if (!isset($groups[$key])) {
            $groups[$key] = [
                'id'       => $key,
                'name'     => $s['category_name'] ?? 'Lainnya',
                'icon'     => $s['category_icon'] ?? 'folder',
                'services' => [],
            ];
        }
        $groups[$key]['services'][] = $s;
    }
    return array_values($groups);
}

function getServiceType(int $id): ?array {
    $stmt = getConnection()->prepare('
        SELECT s.*, c.name AS category_name, c.icon AS category_icon
        FROM service_types s
        LEFT JOIN service_categories c ON c.id = s.category_id
        WHERE s.id = ? AND s.is_active = 1
    ');
    $stmt->execute([$id]);
    return $stmt->fetch() ?: null;
}

// =====================================================================
// 3b. DOKUMEN TIKET
//     Customer wajib mengunggah minimal 1 dokumen (jumlah maksimal tidak dibatasi)
//     selama tiket 'waiting'. Tiket tanpa dokumen tidak dipasangkan ke CS (lihat runMaintenance).
// =====================================================================

const DOC_MIME_BY_EXT = [
    'pdf' => 'application/pdf', 'jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'png' => 'image/png',
    'doc' => 'application/msword',
    'docx' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
    'xls' => 'application/vnd.ms-excel',
    'xlsx' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
];

function getTicketDocuments(int $ticketId): array {
    $stmt = getConnection()->prepare('SELECT * FROM ticket_documents WHERE ticket_id = ? ORDER BY id');
    $stmt->execute([$ticketId]);
    return $stmt->fetchAll();
}

// Hanya dokumen persyaratan dari customer (syarat agar tiket boleh dipasangkan ke CS); dokumen dari CS tidak dihitung
function countTicketDocuments(int $ticketId): int {
    $stmt = getConnection()->prepare('SELECT COUNT(*) FROM ticket_documents WHERE ticket_id = ? AND uploaded_by = "customer"');
    $stmt->execute([$ticketId]);
    return (int)$stmt->fetchColumn();
}

function formatFileSize(int $bytes): string {
    if ($bytes >= 1048576) return number_format($bytes / 1048576, 1, ',', '.') . ' MB';
    return max(1, (int)round($bytes / 1024)) . ' KB';
}

function uploadErrorMessage(int $code): string {
    return match ($code) {
        UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE => 'melebihi batas ukuran upload server.',
        UPLOAD_ERR_PARTIAL => 'terunggah sebagian, coba lagi.',
        UPLOAD_ERR_NO_FILE => 'tidak ada file.',
        default => 'gagal diunggah.',
    };
}

// Simpan satu file ke tiket. $file = elemen $_FILES yang sudah dipisah per file.
//   $by = 'customer': $uploaderId = id customer pemilik tiket, tiket harus 'waiting'
//   $by = 'cs'      : $uploaderId = id CS yang sedang menangani tiket (connecting/calling/serving)
function addTicketDocument(int $ticketId, int $uploaderId, array $file, string $by = 'customer'): void {
    $name = (string)($file['name'] ?? '');
    if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
        throw new RuntimeException('"' . $name . '" ' . uploadErrorMessage((int)$file['error']));
    }
    $tmp = (string)$file['tmp_name'];
    if (!is_uploaded_file($tmp) && !defined('DOC_TEST_MODE')) throw new RuntimeException('"' . $name . '" tidak valid.');
    $size = (int)$file['size'];
    if ($size <= 0) throw new RuntimeException('"' . $name . '" kosong.');
    if ($size > DOC_MAX_MB * 1048576) throw new RuntimeException('"' . $name . '" lebih dari ' . DOC_MAX_MB . ' MB.');

    $ext = strtolower(pathinfo($name, PATHINFO_EXTENSION));
    if (!in_array($ext, DOC_ALLOWED_EXT, true)) {
        throw new RuntimeException('"' . $name . '" bukan jenis file yang diizinkan (' . implode(', ', DOC_ALLOWED_EXT) . ').');
    }
    // cocokkan isi file dengan ekstensinya (bukan percaya nama file saja)
    if (function_exists('finfo_open')) {
        $fi = finfo_open(FILEINFO_MIME_TYPE);
        $real = (string)finfo_file($fi, $tmp);
        finfo_close($fi);
        $okMime = match ($ext) {
            'pdf' => $real === 'application/pdf',
            'jpg', 'jpeg' => $real === 'image/jpeg',
            'png' => $real === 'image/png',
            default => in_array($real, [DOC_MIME_BY_EXT[$ext], 'application/zip', 'application/x-ole-storage',
                                        'application/CDFV2', 'application/octet-stream', 'application/vnd.ms-office',
                                        'application/x-tika-msoffice', 'application/x-tika-ooxml'], true),
        };
        if (!$okMime) throw new RuntimeException('"' . $name . '" isinya tidak sesuai dengan jenis filenya.');
    }

    $pdo = getConnection();
    if ($by === 'cs') {
        $stmt = $pdo->prepare('SELECT status FROM tickets WHERE id = ? AND cs_id = ?');
        $stmt->execute([$ticketId, $uploaderId]);
        if (!in_array($stmt->fetchColumn(), ['connecting', 'calling', 'serving'], true)) {
            throw new RuntimeException('Anda hanya dapat mengunggah dokumen pada customer yang sedang Anda tangani.');
        }
    } else {
        $by = 'customer';
        $stmt = $pdo->prepare('SELECT status FROM tickets WHERE id = ? AND customer_id = ?');
        $stmt->execute([$ticketId, $uploaderId]);
        if (!in_array($stmt->fetchColumn(), ['waiting', 'connecting', 'calling'], true)) {
            throw new RuntimeException('Dokumen hanya dapat diunggah sebelum layanan dimulai oleh CS.');
        }
    }

    if (!is_dir(DOC_STORAGE_DIR) && !mkdir(DOC_STORAGE_DIR, 0775, true) && !is_dir(DOC_STORAGE_DIR)) {
        throw new RuntimeException('Folder penyimpanan dokumen tidak dapat dibuat.');
    }
    $stored = bin2hex(random_bytes(16)) . '.' . $ext;
    $dest = DOC_STORAGE_DIR . '/' . $stored;
    $moved = defined('DOC_TEST_MODE') ? copy($tmp, $dest) : move_uploaded_file($tmp, $dest);
    if (!$moved) throw new RuntimeException('"' . $name . '" gagal disimpan.');

    $clean = trim(preg_replace('/[\x00-\x1F\x7F\/\\\\]+/u', '_', basename(str_replace('\\', '/', $name))));
    $pdo->prepare('INSERT INTO ticket_documents (ticket_id, uploaded_by, original_name, stored_name, mime_type, file_size) VALUES (?, ?, ?, ?, ?, ?)')
        ->execute([$ticketId, $by, utf8Left($clean, 255), $stored, DOC_MIME_BY_EXT[$ext], $size]);
}

// Proses seluruh $_FILES['dokumen'] (multi-file). Mengembalikan ['ok' => jumlah berhasil, 'err' => [pesan...]]
function processDocumentUploads(?array $f, int $ticketId, int $uploaderId, string $by): array {
    $res = ['ok' => 0, 'err' => []];
    $n = $f && is_array($f['name']) ? count($f['name']) : 0;
    $picked = 0;
    for ($i = 0; $i < $n; $i++) {
        if ($f['error'][$i] === UPLOAD_ERR_NO_FILE) continue;
        $picked++;
        try {
            addTicketDocument($ticketId, $uploaderId, [
                'name' => $f['name'][$i], 'tmp_name' => $f['tmp_name'][$i], 'size' => $f['size'][$i], 'error' => $f['error'][$i],
            ], $by);
            $res['ok']++;
        } catch (RuntimeException $e) {
            $res['err'][] = $e->getMessage();
        } catch (Throwable $e) {
            error_log($e->getMessage());
            $res['err'][] = 'Terjadi kesalahan saat menyimpan file.';
        }
    }
    if (!$picked) $res['err'][] = 'Pilih minimal satu file terlebih dahulu.';
    return $res;
}

// True bila upload melebihi post_max_size (PHP mengosongkan $_POST & $_FILES, token CSRF ikut hilang)
function uploadExceededPostLimit(): bool {
    return $_SERVER['REQUEST_METHOD'] === 'POST' && !$_POST && !$_FILES && (int)($_SERVER['CONTENT_LENGTH'] ?? 0) > 0;
}

function postLimitMessage(): string {
    return 'Total ukuran file melebihi batas server (post_max_size ' . ini_get('post_max_size') . '). Unggah lebih sedikit file sekaligus.';
}

// Hapus dokumen yang diunggah sendiri.
//   customer: hanya dokumennya sebelum layanan dimulai, sisakan satu setelah terhubung/dipanggil
//   cs      : hanya dokumen yang diunggah CS pada tiket yang sedang ia tangani
function deleteTicketDocument(int $docId, int $actorId, string $by = 'customer'): bool {
    $pdo = getConnection();
    if ($by === 'cs') {
        $stmt = $pdo->prepare('
            SELECT d.id, d.stored_name FROM ticket_documents d
            JOIN tickets t ON t.id = d.ticket_id
            WHERE d.id = ? AND d.uploaded_by = "cs" AND t.cs_id = ? AND t.status IN ("connecting","calling","serving")
        ');
    } else {
        $stmt = $pdo->prepare('
            SELECT d.id, d.stored_name FROM ticket_documents d
            JOIN tickets t ON t.id = d.ticket_id
            WHERE d.id = ? AND d.uploaded_by = "customer" AND t.customer_id = ? AND t.status IN ("waiting","connecting","calling")
        ');
    }
    $stmt->execute([$docId, $actorId]);
    $d = $stmt->fetch();
    if (!$d) return false;
    if ($by !== 'cs') {
        // setelah CS terhubung, minimal 1 dokumen harus tetap ada
        $q = $pdo->prepare('SELECT t.status, (SELECT COUNT(*) FROM ticket_documents x WHERE x.ticket_id = t.id AND x.uploaded_by = "customer") AS n FROM ticket_documents d JOIN tickets t ON t.id = d.ticket_id WHERE d.id = ?');
        $q->execute([$docId]);
    }
    if ($by !== 'cs') {
        $r = $q->fetch();
        if ($r && $r['status'] !== 'waiting' && (int)$r['n'] <= 1) return false;
    }
    $pdo->prepare('DELETE FROM ticket_documents WHERE id = ?')->execute([$docId]);
    $path = DOC_STORAGE_DIR . '/' . basename($d['stored_name']);
    if (is_file($path)) @unlink($path);
    return true;
}

// Dokumen + tiketnya, untuk pemeriksaan hak akses saat unduh
function getDocumentWithTicket(int $docId): ?array {
    $stmt = getConnection()->prepare('
        SELECT d.*, t.customer_id, t.cs_id FROM ticket_documents d
        JOIN tickets t ON t.id = d.ticket_id WHERE d.id = ?
    ');
    $stmt->execute([$docId]);
    return $stmt->fetch() ?: null;
}

// Pengganti mb_substr / mb_strlen agar tidak bergantung pada ekstensi mbstring
function utf8Left(string $s, int $n): string {
    return preg_match('/^.{0,' . $n . '}/su', $s, $m) ? $m[0] : substr($s, 0, $n);
}

function utf8Length(string $s): int {
    return (int)preg_match_all('/./su', $s);
}

function formatTicketCode(string $channel, int $number): string {
    return ($channel === 'online' ? 'O' : 'L') . '-' . str_pad((string)$number, 3, '0', STR_PAD_LEFT);
}

// =====================================================================
// 3. TIKET ANTRIAN
// =====================================================================

const ACTIVE_STATUSES = ['waiting', 'connecting', 'calling', 'serving'];

function isWithinOperatingHours(): bool {
    if (!ENFORCE_JAM_OPERASIONAL) return true;
    $now = date('H:i');
    return $now >= JAM_BUKA && $now < JAM_TUTUP;
}

// FR-02: nomor otomatis & unik per hari per channel (aman untuk akses bersamaan - NFR-01/06)
function ambilNomor(int $customerId, string $channel, int $serviceTypeId): array {
    if (!in_array($channel, ['online', 'offline'], true)) {
        throw new RuntimeException('Metode antrian tidak valid.');
    }
    if (!isWithinOperatingHours()) {
        throw new RuntimeException('Di luar jam operasional (' . JAM_BUKA . ' - ' . JAM_TUTUP . ').');
    }
    if (!getServiceType($serviceTypeId)) {
        throw new RuntimeException('Jenis layanan tidak tersedia.');
    }

    $pdo = getConnection();
    $pdo->beginTransaction();
    try {
        // kunci baris customer agar tidak bisa ambil 2 nomor sekaligus (klik ganda)
        $customer = getCustomerById($customerId,true);
        if (!$customer) throw new RuntimeException('Akun tidak ditemukan.');
        $result = validateCustomerProfile($customer);
        if (!$result['is_complete']) throw new IncompleteProfile($result);
        $stmt = $pdo->prepare('SELECT COUNT(*) FROM tickets WHERE customer_id = ? AND status IN ("waiting","connecting","calling","serving")');
        $stmt->execute([$customerId]);
        if ((int)$stmt->fetchColumn() > 0) {
            throw new RuntimeException('Anda masih memiliki antrean aktif.');
        }

        $pdo->prepare('INSERT IGNORE INTO queue_counters (queue_date, channel, next_number) VALUES (CURDATE(), ?, 1)')
            ->execute([$channel]);
        // jaga-jaga bila tiket hari ini sudah ada (mis. setelah migrasi): mulai dari nomor terbesar + 1
        $pdo->prepare('
            UPDATE queue_counters SET next_number = GREATEST(next_number,
                (SELECT COALESCE(MAX(number), 0) + 1 FROM tickets WHERE queue_date = CURDATE() AND channel = ?))
            WHERE queue_date = CURDATE() AND channel = ?
        ')->execute([$channel, $channel]);

        $stmt = $pdo->prepare('SELECT next_number FROM queue_counters WHERE queue_date = CURDATE() AND channel = ? FOR UPDATE');
        $stmt->execute([$channel]);
        $number = (int)$stmt->fetchColumn();
        $pdo->prepare('UPDATE queue_counters SET next_number = next_number + 1 WHERE queue_date = CURDATE() AND channel = ?')
            ->execute([$channel]);

        $pdo->prepare('
            INSERT INTO tickets (queue_date, ticket_code, channel, number, customer_id, service_type_id, status)
            VALUES (CURDATE(), ?, ?, ?, ?, ?, "waiting")
        ')->execute([formatTicketCode($channel, $number), $channel, $number, $customerId, $serviceTypeId]);
        $ticketId = (int)$pdo->lastInsertId();
        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        throw $e;
    }

    runMaintenance(); // langsung coba pasangkan dengan CS yang tersedia (FR-10, FR-13)
    return getTicketDetail($ticketId);
}

// Rata-rata durasi layanan hari ini (menit) untuk estimasi tunggu
function getAverageServiceMinutes(): float {
    $v = getConnection()->query('
        SELECT AVG(TIMESTAMPDIFF(SECOND, started_at, completed_at)) / 60
        FROM tickets WHERE queue_date = CURDATE() AND status = "done" AND started_at IS NOT NULL
    ')->fetchColumn();
    return $v ? max(2.0, (float)$v) : (float)DEFAULT_SERVICE_MINUTES;
}

// Jumlah CS yang sedang bertugas (available/busy) dan menangani channel tertentu
function countActiveCs(string $channel): int {
    $stmt = getConnection()->prepare('
        SELECT COUNT(*) FROM users
        WHERE role = "cs" AND is_active = 1 AND cs_status IN ("available","busy")
          AND (service_mode IN (?, "both")) AND (? = "online" OR loket IS NOT NULL)
    ');
    $stmt->execute([$channel, $channel]);
    return (int)$stmt->fetchColumn();
}

function countAvailableCs(string $channel): int {
    $stmt = getConnection()->prepare('
        SELECT COUNT(*) FROM users
        WHERE role = "cs" AND is_active = 1 AND cs_status = "available"
          AND (service_mode IN (?, "both")) AND (? = "online" OR loket IS NOT NULL)
    ');
    $stmt->execute([$channel, $channel]);
    return (int)$stmt->fetchColumn();
}

// Detail satu tiket (dipakai di halaman Detail Antrian & API status)
function getTicketDetail(int $ticketId): ?array {
    $pdo = getConnection();
    $stmt = $pdo->prepare('
        SELECT t.*, s.name AS service_name, s.session_minutes AS svc_session_minutes,
               sc.name AS category_name, c.name AS customer_name, u.name AS cs_name
        FROM tickets t
        JOIN service_types s ON s.id = t.service_type_id
        LEFT JOIN service_categories sc ON sc.id = s.category_id
        JOIN customers c ON c.id = t.customer_id
        LEFT JOIN users u ON u.id = t.cs_id
        WHERE t.id = ?
    ');
    $stmt->execute([$ticketId]);
    $row = $stmt->fetch();
    if (!$row) return null;

    // batas sesi efektif: salinan saat sesi dimulai > pengaturan layanan; null = belum diatur (tanpa batas)
    $row['session_minutes'] = ($row['session_minutes'] ?? $row['svc_session_minutes']) !== null
        ? (int)($row['session_minutes'] ?? $row['svc_session_minutes']) : null;
    $row['position_ahead'] = 0;
    $row['estimated_minutes'] = 0;
    $row['doc_count'] = countTicketDocuments((int)$row['id']);
    $row['cs_active'] = countActiveCs($row['channel']);
    if ($row['status'] === 'waiting') {
        // tiket waiting di channel yang sama dengan urutan lebih awal
        $stmt2 = $pdo->prepare('
            SELECT COUNT(*) FROM tickets
            WHERE queue_date = ? AND channel = ? AND status = "waiting"
              AND EXISTS (SELECT 1 FROM ticket_documents d WHERE d.ticket_id = tickets.id AND d.uploaded_by = "customer")
              AND (COALESCE(requeued_at, taken_at) < ? OR (COALESCE(requeued_at, taken_at) = ? AND id < ?))
        ');
        $key = $row['requeued_at'] ?? $row['taken_at'];
        $stmt2->execute([$row['queue_date'], $row['channel'], $key, $key, $row['id']]);
        $row['position_ahead'] = (int)$stmt2->fetchColumn();
        $servers = max(1, $row['cs_active']);
        $row['estimated_minutes'] = (int)ceil(($row['position_ahead'] + 1) * getAverageServiceMinutes() / $servers);
    }
    // sisa waktu sesi (detik) - untuk timer
    $row['session_seconds_left'] = null;
    if ($row['status'] === 'serving' && $row['started_at'] && $row['session_minutes'] !== null) {
        $row['session_seconds_left'] = max(0, $row['session_minutes'] * 60 - (time() - strtotime($row['started_at'])));
    }
    return $row;
}

function getActiveTicketSummaryForCustomer(int $customerId): ?array {
    $stmt = getConnection()->prepare('
        SELECT id, status FROM tickets
        WHERE customer_id = ? AND status IN ("waiting","connecting","calling","serving")
        ORDER BY taken_at DESC LIMIT 1
    ');
    $stmt->execute([$customerId]);
    return $stmt->fetch() ?: null;
}

function getActiveTicketForCustomer(int $customerId): ?array {
    $ticket = getActiveTicketSummaryForCustomer($customerId);
    return $ticket ? getTicketDetail((int)$ticket['id']) : null;
}

// Riwayat pelayanan milik customer (tiket selesai)
function getTicketHistory(int $customerId): array {
    $stmt = getConnection()->prepare('
        SELECT t.id, t.ticket_code, t.channel, t.status, t.closed_by, t.completed_at, t.taken_at, t.started_at,
               (SELECT MIN(d.uploaded_at) FROM ticket_documents d
                WHERE d.ticket_id = t.id AND d.uploaded_by = "customer") AS doc_at,
               s.name AS service_name, u.name AS cs_name
        FROM tickets t
        JOIN service_types s ON s.id = t.service_type_id
        LEFT JOIN users u ON u.id = t.cs_id
        WHERE t.customer_id = ? AND t.status = "done"
        ORDER BY t.completed_at DESC
    ');
    $stmt->execute([$customerId]);
    return $stmt->fetchAll();
}

// Customer membatalkan antrean sendiri (data tetap tersimpan sebagai 'cancelled' - NFR-06)
function batalkanTiket(int $ticketId, int $customerId): void {
    $pdo = getConnection();
    $pdo->beginTransaction();
    try {
        $stmt = $pdo->prepare('SELECT cs_id, status FROM tickets WHERE id = ? AND customer_id = ? FOR UPDATE');
        $stmt->execute([$ticketId, $customerId]);
        $t = $stmt->fetch();
        if ($t && in_array($t['status'], ['waiting', 'connecting', 'calling'], true)) {
            $pdo->prepare('UPDATE tickets SET status = "cancelled", closed_by = "customer", completed_at = NOW() WHERE id = ?')
                ->execute([$ticketId]);
            if ($t['cs_id']) freeCs($pdo, (int)$t['cs_id']);
        }
        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        throw $e;
    }
    runMaintenance();
}

// FR-03: status real-time per channel untuk layar & halaman customer
function getBoardState(): array {
    $pdo = getConnection();
    $board = [];
    foreach (['online', 'offline'] as $channel) {
        $stmt = $pdo->prepare('
            SELECT t.ticket_code, t.status, t.loket, t.called_at, u.name AS cs_name
            FROM tickets t LEFT JOIN users u ON u.id = t.cs_id
            WHERE t.queue_date = CURDATE() AND t.channel = ? AND t.status IN ("connecting","calling","serving")
            ORDER BY t.called_at DESC
        ');
        $stmt->execute([$channel]);
        $active = $stmt->fetchAll();

        $stmt = $pdo->prepare('SELECT COUNT(*) FROM tickets WHERE queue_date = CURDATE() AND channel = ? AND status = "waiting"');
        $stmt->execute([$channel]);
        $waiting = (int)$stmt->fetchColumn();

        $stmt = $pdo->prepare('
            SELECT ticket_code FROM tickets
            WHERE queue_date = CURDATE() AND channel = ? AND status = "waiting"
            ORDER BY COALESCE(requeued_at, taken_at), id LIMIT 5
        ');
        $stmt->execute([$channel]);

        $board[$channel] = [
            'channel' => $channel,
            'active' => $active,
            'waiting' => $waiting,
            'next' => array_column($stmt->fetchAll(), 'ticket_code'),
            'cs_available' => countAvailableCs($channel),
            'cs_active' => countActiveCs($channel),
        ];
    }
    return $board;
}

// Riwayat nomor antrian per hari (FR-04)
function getQueueHistoryByDate(string $date, ?string $channel = null): array {
    $sql = '
        SELECT t.ticket_code, t.channel, t.status, t.closed_by, t.skip_count, t.taken_at, t.started_at, t.completed_at,
               s.name AS service_name, c.name AS customer_name, c.nik_npwp, u.name AS cs_name
        FROM tickets t
        JOIN service_types s ON s.id = t.service_type_id
        JOIN customers c ON c.id = t.customer_id
        LEFT JOIN users u ON u.id = t.cs_id
        WHERE t.queue_date = ?';
    $params = [$date];
    if ($channel) { $sql .= ' AND t.channel = ?'; $params[] = $channel; }
    $sql .= ' ORDER BY t.taken_at, t.id';
    $stmt = getConnection()->prepare($sql);
    $stmt->execute($params);
    return $stmt->fetchAll();
}

// =====================================================================
// 4. MESIN ANTRIAN (DISPATCHER)
//    Dipanggil setiap ada aksi & setiap polling. Idempoten dan dilindungi lock.
// =====================================================================

// Bebaskan CS setelah selesai/batal: kembali 'available' (siap menerima customer berikutnya)
function freeCs(PDO $pdo, int $csId): void {
    $pdo->prepare('UPDATE users SET cs_status = "available", status_since = NOW() WHERE id = ? AND cs_status = "busy"')
        ->execute([$csId]);
}

function runMaintenance(): void {
    $pdo = getConnection();
    $got = (int)$pdo->query('SELECT GET_LOCK("pajak_dispatch", 3)')->fetchColumn();
    if (!$got) return;
    try {
        $pdo->beginTransaction();

        // (a) sisa hari kemarin: antrean yang belum terlayani ditutup, sesi berjalan diselesaikan
        $pdo->exec('UPDATE tickets SET status = "cancelled", closed_by = "system", completed_at = NOW()
                    WHERE queue_date < CURDATE() AND status IN ("waiting","connecting","calling")');
        $pdo->exec('UPDATE tickets SET status = "done", closed_by = "auto", completed_at = NOW()
                    WHERE queue_date < CURDATE() AND status = "serving"');

        // (b) FR-17 / aturan bisnis: sesi melewati batas waktu layanannya -> tertutup otomatis
        //     batas = salinan saat sesi dimulai > pengaturan layanan; layanan yang belum diatur tidak ditutup otomatis
        $pdo->exec('UPDATE tickets t JOIN service_types s ON s.id = t.service_type_id
                    SET t.status = "done", t.closed_by = "auto",
                        t.completed_at = DATE_ADD(t.started_at, INTERVAL COALESCE(t.session_minutes, s.session_minutes) MINUTE)
                    WHERE t.status = "serving" AND COALESCE(t.session_minutes, s.session_minutes) IS NOT NULL
                      AND t.started_at <= DATE_SUB(NOW(), INTERVAL COALESCE(t.session_minutes, s.session_minutes) MINUTE)');

        // (c) offline dipanggil tapi tidak hadir -> dilewati, masuk akhir antrian
        $stmt = $pdo->prepare('SELECT id FROM tickets WHERE status = "calling" AND called_at <= DATE_SUB(NOW(), INTERVAL ? SECOND)');
        $stmt->execute([CALL_TIMEOUT_SECONDS]);
        foreach ($stmt->fetchAll(PDO::FETCH_COLUMN) as $id) {
            requeueTicket($pdo, (int)$id, true);
        }

        // (d) online: CS tidak memulai sesi -> customer kembali ke antrian (posisi tetap), CS ditandai offline
        $stmt = $pdo->prepare('SELECT id, cs_id FROM tickets WHERE status = "connecting" AND called_at <= DATE_SUB(NOW(), INTERVAL ? SECOND)');
        $stmt->execute([ONLINE_CONNECT_TIMEOUT_SECONDS]);
        foreach ($stmt->fetchAll() as $t) {
            requeueTicket($pdo, (int)$t['id'], false);
            if ($t['cs_id']) {
                $pdo->prepare('UPDATE users SET cs_status = "offline", status_since = NOW() WHERE id = ? AND cs_status = "busy"')
                    ->execute([$t['cs_id']]);
            }
        }

        // (e) pemulihan: CS 'busy' tanpa tiket aktif -> available (mis. sesi baru saja tertutup otomatis)
        $pdo->exec('UPDATE users u SET cs_status = "available", status_since = NOW()
                    WHERE u.role = "cs" AND u.cs_status = "busy"
                      AND NOT EXISTS (SELECT 1 FROM tickets t WHERE t.cs_id = u.id AND t.status IN ("connecting","calling","serving"))');

        // (f) FR-10 / FR-13: pasangkan CS yang tersedia dengan tiket tertua yang cocok
        $csList = $pdo->query('
            SELECT id, loket, service_mode FROM users
            WHERE role = "cs" AND is_active = 1 AND cs_status = "available"
            ORDER BY status_since ASC, id ASC
        ')->fetchAll();
        foreach ($csList as $cs) {
            $channels = $cs['service_mode'] === 'both' ? ['online', 'offline'] : [$cs['service_mode']];
            if (!$cs['loket']) $channels = array_values(array_diff($channels, ['offline'])); // offline butuh loket
            if (!$channels) continue;

            $in = implode(',', array_fill(0, count($channels), '?'));
            $stmt = $pdo->prepare("
                SELECT id, channel FROM tickets
                WHERE queue_date = CURDATE() AND status = 'waiting' AND channel IN ($in)
                  AND EXISTS (SELECT 1 FROM ticket_documents d WHERE d.ticket_id = tickets.id AND d.uploaded_by = 'customer')
                ORDER BY COALESCE(requeued_at, taken_at), id LIMIT 1 FOR UPDATE
            ");
            $stmt->execute($channels);
            $t = $stmt->fetch();
            if (!$t) continue;

            $isOnline = $t['channel'] === 'online';
            $pdo->prepare('UPDATE tickets SET status = ?, cs_id = ?, loket = ?, called_at = NOW(), started_at = NULL
                           WHERE id = ? AND status = "waiting"')
                ->execute([$isOnline ? 'connecting' : 'calling', $cs['id'], $isOnline ? null : $cs['loket'], $t['id']]);
            $pdo->prepare('UPDATE users SET cs_status = "busy", status_since = NOW() WHERE id = ?')->execute([$cs['id']]);
        }

        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        error_log('runMaintenance gagal: ' . $e->getMessage());
    } finally {
        $pdo->query('SELECT RELEASE_LOCK("pajak_dispatch")');
    }
}

// Kembalikan tiket ke antrian. $toEnd=true -> akhir antrian (aturan bisnis customer offline tidak hadir)
function requeueTicket(PDO $pdo, int $ticketId, bool $toEnd): void {
    if ($toEnd) {
        $pdo->prepare('UPDATE tickets SET status = "waiting", cs_id = NULL, loket = NULL, called_at = NULL, started_at = NULL,
                         requeued_at = NOW(), skip_count = skip_count + 1 WHERE id = ?')->execute([$ticketId]);
    } else {
        $pdo->prepare('UPDATE tickets SET status = "waiting", cs_id = NULL, loket = NULL, called_at = NULL, started_at = NULL
                       WHERE id = ?')->execute([$ticketId]);
    }
}

// =====================================================================
// 5. AKSI CS & DASHBOARD CS
// =====================================================================

function authenticateStaff(string $username, string $password): array {
    $stmt = getConnection()->prepare('SELECT * FROM users WHERE username = ? AND is_active = 1');
    $stmt->execute([trim($username)]);
    $row = $stmt->fetch();
    if (!$row || !password_verify($password, $row['password_hash'])) {
        throw new RuntimeException('Username atau password salah.');
    }
    unset($row['password_hash']);
    return $row;
}

function getStaffById(int $id): ?array {
    $stmt = getConnection()->prepare('SELECT id, role, name, username, cs_status, status_since, service_mode, loket, is_active FROM users WHERE id = ?');
    $stmt->execute([$id]);
    return $stmt->fetch() ?: null;
}

function changeStaffPassword(int $id, string $old, string $new): void {
    if (strlen($new) < 6) throw new RuntimeException('Password baru minimal 6 karakter.');
    $pdo = getConnection();
    $stmt = $pdo->prepare('SELECT password_hash FROM users WHERE id = ?');
    $stmt->execute([$id]);
    $row = $stmt->fetch();
    if (!$row || !password_verify($old, $row['password_hash'])) throw new RuntimeException('Password lama salah.');
    $pdo->prepare('UPDATE users SET password_hash = ? WHERE id = ?')->execute([password_hash($new, PASSWORD_DEFAULT), $id]);
}

// CS mulai bertugas ('available') atau istirahat/pulang ('offline'). Tidak bisa saat sedang melayani.
function setCsStatus(int $csId, string $status): void {
    if (!in_array($status, ['available', 'offline'], true)) return;
    getConnection()->prepare('UPDATE users SET cs_status = ?, status_since = NOW() WHERE id = ? AND role = "cs" AND cs_status <> "busy" AND cs_status <> ?')
        ->execute([$status, $csId, $status]);
    runMaintenance();
}

// Tiket yang sedang ditangani CS (connecting / calling / serving) lengkap dengan data customer (FR-15)
function getCsCurrentTicket(int $csId): ?array {
    $stmt = getConnection()->prepare('
        SELECT t.*, s.name AS service_name, s.session_minutes AS svc_session_minutes,
               c.name AS customer_name, c.nik_npwp, c.phone, c.email, c.customer_type, c.company_name, c.job_title,
               c.gender, c.company_established_date, c.address_detail, c.province_name, c.regency_name, c.district_name, c.village_name
        FROM tickets t
        JOIN service_types s ON s.id = t.service_type_id
        JOIN customers c ON c.id = t.customer_id
        WHERE t.cs_id = ? AND t.status IN ("connecting","calling","serving")
        ORDER BY t.called_at DESC LIMIT 1
    ');
    $stmt->execute([$csId]);
    $row = $stmt->fetch();
    if (!$row) return null;
    $row['session_minutes'] = ($row['session_minutes'] ?? $row['svc_session_minutes']) !== null
        ? (int)($row['session_minutes'] ?? $row['svc_session_minutes']) : null;
    $row['session_seconds_left'] = null;
    $row['call_seconds_left'] = null;
    if ($row['status'] === 'serving' && $row['started_at'] && $row['session_minutes'] !== null) {
        $row['session_seconds_left'] = max(0, $row['session_minutes'] * 60 - (time() - strtotime($row['started_at'])));
    } elseif ($row['called_at']) {
        $limit = $row['channel'] === 'offline' ? CALL_TIMEOUT_SECONDS : ONLINE_CONNECT_TIMEOUT_SECONDS;
        $row['call_seconds_left'] = max(0, $limit - (time() - strtotime($row['called_at'])));
    }
    return $row;
}

// FR-16: CS memulai sesi layanan
function csMulaiLayanan(int $csId, int $ticketId): bool {
    // batas waktu layanan disalin ke tiket saat sesi dimulai, supaya perubahan pengaturan tidak mengubah sesi yang sedang berjalan
    $stmt = getConnection()->prepare('UPDATE tickets t JOIN service_types s ON s.id = t.service_type_id
                                      SET t.status = "serving", t.started_at = NOW(), t.session_minutes = s.session_minutes
                                      WHERE t.id = ? AND t.cs_id = ? AND t.status IN ("connecting","calling")');
    $stmt->execute([$ticketId, $csId]);
    return $stmt->rowCount() > 0;
}

// FR-16: CS menyelesaikan sesi layanan
function csSelesaikanLayanan(int $csId, int $ticketId): bool {
    $pdo = getConnection();
    $stmt = $pdo->prepare('UPDATE tickets SET status = "done", closed_by = "cs", completed_at = NOW()
                           WHERE id = ? AND cs_id = ? AND status = "serving"');
    $stmt->execute([$ticketId, $csId]);
    $ok = $stmt->rowCount() > 0;
    if ($ok) {
        freeCs($pdo, $csId);
        runMaintenance();
    }
    return $ok;
}

// Customer tidak hadir/tidak merespons: dilewati ke akhir antrian (aturan bisnis)
function csTidakHadir(int $csId, int $ticketId): bool {
    $pdo = getConnection();
    $pdo->beginTransaction();
    try {
        $stmt = $pdo->prepare('SELECT id FROM tickets WHERE id = ? AND cs_id = ? AND status IN ("connecting","calling") FOR UPDATE');
        $stmt->execute([$ticketId, $csId]);
        $ok = (bool)$stmt->fetch();
        if ($ok) {
            requeueTicket($pdo, $ticketId, true);
            freeCs($pdo, $csId);
        }
        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        throw $e;
    }
    if ($ok) runMaintenance();
    return $ok;
}

// FR-18: riwayat layanan yang diselesaikan CS pada tanggal tertentu
function getCsHistory(int $csId, string $date): array {
    $stmt = getConnection()->prepare('
        SELECT t.ticket_code, t.channel, t.closed_by, t.started_at, t.completed_at,
               TIMESTAMPDIFF(SECOND, t.started_at, t.completed_at) AS duration_sec,
               s.name AS service_name, c.name AS customer_name, c.nik_npwp
        FROM tickets t
        JOIN service_types s ON s.id = t.service_type_id
        JOIN customers c ON c.id = t.customer_id
        WHERE t.cs_id = ? AND t.status = "done" AND t.queue_date = ?
        ORDER BY t.completed_at DESC
    ');
    $stmt->execute([$csId, $date]);
    return $stmt->fetchAll();
}

function getWaitingCounts(): array {
    $rows = getConnection()->query('
        SELECT channel, COUNT(*) AS c FROM tickets
        WHERE queue_date = CURDATE() AND status = "waiting" GROUP BY channel
    ')->fetchAll();
    $out = ['online' => 0, 'offline' => 0];
    foreach ($rows as $r) $out[$r['channel']] = (int)$r['c'];
    return $out;
}

// =====================================================================
// 6. CHAT ONLINE (penghubung real-time customer <-> CS)
// =====================================================================

// Chat hanya aktif selama layanan berlangsung: tiket online berstatus 'serving' (setelah CS menekan Mulai Layanan).
function chatIsOpen(array $ticket): bool {
    return $ticket['channel'] === 'online' && $ticket['status'] === 'serving';
}

// Pengecekan status ada DI DALAM query INSERT sehingga atomik: pesan tidak bisa masuk walau sesi baru saja
// ditutup (selesai/auto-tutup) di antara pengecekan dan penyimpanan.
function chatSend(int $ticketId, string $sender, string $body): void {
    $body = trim(utf8Left($body, 500));
    if ($body === '') throw new RuntimeException('Pesan kosong.');
    $stmt = getConnection()->prepare('
        INSERT INTO messages (ticket_id, sender, body)
        SELECT id, ?, ? FROM tickets WHERE id = ? AND channel = "online" AND status = "serving"
    ');
    $stmt->execute([$sender, $body, $ticketId]);
    if ($stmt->rowCount() === 0) {
        throw new RuntimeException('Chat baru aktif setelah CS memulai layanan dan berakhir saat layanan selesai.');
    }
}

function chatList(int $ticketId, int $afterId = 0): array {
    $stmt = getConnection()->prepare('SELECT id, sender, body, created_at FROM messages WHERE ticket_id = ? AND id > ? ORDER BY id LIMIT 200');
    $stmt->execute([$ticketId, $afterId]);
    return $stmt->fetchAll();
}

// Pesan terbaru dari LAWAN BICARA (untuk notifikasi lintas halaman). Dikembalikan beserta umur pesan (detik).
function chatIncomingForLive(int $ticketId, string $fromSender, int $afterId): array {
    $stmt = getConnection()->prepare('
        SELECT id, body, TIMESTAMPDIFF(SECOND, created_at, NOW()) AS age
        FROM messages WHERE ticket_id = ? AND sender = ? AND id > ?
        ORDER BY id DESC LIMIT 5
    ');
    $stmt->execute([$ticketId, $fromSender, $afterId]);
    return array_reverse($stmt->fetchAll());
}

function customerChatUnread(int $ticketId, int $readThrough): array {
    $stmt = getConnection()->prepare('
        SELECT COUNT(*) AS unread, MAX(id) AS last_message_id
        FROM messages WHERE ticket_id = ? AND sender = "cs" AND id > ?
    ');
    $stmt->execute([$ticketId, $readThrough]);
    $row = $stmt->fetch();
    return ['unread' => (int)$row['unread'], 'last_message_id' => (int)$row['last_message_id']];
}

// Tiket yang relevan untuk notifikasi: tiket aktif, atau tiket yang baru saja ditutup ($recentSeconds detik terakhir)
function getLiveTicketId(string $role, int $userId, int $recentSeconds = 180): ?int {
    $pdo = getConnection();
    $col = $role === 'cs' ? 'cs_id' : 'customer_id';
    $stmt = $pdo->prepare("SELECT id FROM tickets WHERE $col = ? AND status IN ('waiting','connecting','calling','serving')
                           ORDER BY (status = 'waiting'), called_at DESC, taken_at DESC LIMIT 1");
    $stmt->execute([$userId]);
    $id = $stmt->fetchColumn();
    if ($id) return (int)$id;
    $closed = $role === 'cs' ? "status = 'done'" : "(status = 'done' OR (status = 'cancelled' AND closed_by = 'system'))";
    $stmt = $pdo->prepare("SELECT id FROM tickets WHERE $col = ? AND $closed
                           AND completed_at >= DATE_SUB(NOW(), INTERVAL ? SECOND) ORDER BY completed_at DESC LIMIT 1");
    $stmt->execute([$userId, $recentSeconds]);
    $id = $stmt->fetchColumn();
    return $id ? (int)$id : null;
}

// =====================================================================
// 7. ADMIN: LAYANAN, CS, LAPORAN
// =====================================================================

function adminListServiceTypes(): array {
    return getConnection()->query('
        SELECT s.*, c.name AS category_name,
               (SELECT COUNT(*) FROM tickets t WHERE t.service_type_id = s.id) AS used_count
        FROM service_types s
        LEFT JOIN service_categories c ON c.id = s.category_id
        ORDER BY (c.id IS NULL), c.sort_order, c.id, s.id
    ')->fetchAll();
}

function adminSaveServiceType(?int $id, int $categoryId, string $name, string $description, bool $active): void {
    $name = trim($name);
    if ($name === '') throw new RuntimeException('Nama layanan wajib diisi.');
    if (utf8Length($name) > 100) throw new RuntimeException('Nama layanan maksimal 100 karakter.');
    $pdo = getConnection();
    $chk = $pdo->prepare('SELECT COUNT(*) FROM service_categories WHERE id = ?');
    $chk->execute([$categoryId]);
    if (!(int)$chk->fetchColumn()) throw new RuntimeException('Kategori wajib dipilih.');
    if ($id) {
        $pdo->prepare('UPDATE service_types SET category_id = ?, name = ?, description = ?, is_active = ? WHERE id = ?')
            ->execute([$categoryId, $name, trim($description) ?: null, (int)$active, $id]);
    } else {
        $pdo->prepare('INSERT INTO service_types (category_id, name, description, is_active) VALUES (?, ?, ?, ?)')
            ->execute([$categoryId, $name, trim($description) ?: null, (int)$active]);
    }
}

// Hapus hanya jika belum pernah dipakai tiket; kalau sudah, cukup dinonaktifkan
function adminDeleteServiceType(int $id): void {
    $pdo = getConnection();
    $stmt = $pdo->prepare('SELECT COUNT(*) FROM tickets WHERE service_type_id = ?');
    $stmt->execute([$id]);
    if ((int)$stmt->fetchColumn() > 0) {
        throw new RuntimeException('Layanan sudah pernah dipakai, tidak bisa dihapus. Nonaktifkan saja.');
    }
    $pdo->prepare('DELETE FROM service_types WHERE id = ?')->execute([$id]);
}

function adminListServiceCategories(): array {
    return getConnection()->query('
        SELECT c.*, (SELECT COUNT(*) FROM service_types s WHERE s.category_id = c.id) AS service_count
        FROM service_categories c ORDER BY c.sort_order, c.id
    ')->fetchAll();
}

function adminSaveServiceCategory(?int $id, string $name, int $sortOrder): void {
    $name = trim($name);
    if ($name === '') throw new RuntimeException('Nama kategori wajib diisi.');
    if (utf8Length($name) > 100) throw new RuntimeException('Nama kategori maksimal 100 karakter.');
    $pdo = getConnection();
    $dup = $pdo->prepare('SELECT COUNT(*) FROM service_categories WHERE LOWER(name) = LOWER(?) AND id <> ?');
    $dup->execute([$name, (int)$id]);
    if ((int)$dup->fetchColumn() > 0) throw new RuntimeException('Nama kategori sudah ada.');
    if ($id) {
        $pdo->prepare('UPDATE service_categories SET name = ?, sort_order = ? WHERE id = ?')->execute([$name, $sortOrder, $id]);
    } else {
        $pdo->prepare('INSERT INTO service_categories (name, icon, sort_order) VALUES (?, ?, ?)')->execute([$name, 'folder', $sortOrder]);
    }
}

// Hapus hanya jika tidak ada layanan di dalamnya
function adminDeleteServiceCategory(int $id): void {
    $pdo = getConnection();
    $stmt = $pdo->prepare('SELECT COUNT(*) FROM service_types WHERE category_id = ?');
    $stmt->execute([$id]);
    if ((int)$stmt->fetchColumn() > 0) {
        throw new RuntimeException('Kategori masih memiliki layanan, tidak bisa dihapus. Pindahkan atau hapus layanannya dulu.');
    }
    $pdo->prepare('DELETE FROM service_categories WHERE id = ?')->execute([$id]);
}

// Batas waktu pelayanan (menit) per layanan. Nilai kosong / null = belum diatur (tanpa batas otomatis).
function parseSessionMinutes($raw): ?int {
    $raw = trim((string)$raw);
    if ($raw === '') return null;
    if (!ctype_digit($raw) || (int)$raw < SESSION_MIN_MINUTES || (int)$raw > SESSION_MAX_MINUTES) {
        throw new RuntimeException('Batas waktu harus berupa angka ' . SESSION_MIN_MINUTES . '-' . SESSION_MAX_MINUTES . ' menit (kosongkan jika belum ingin diatur).');
    }
    return (int)$raw;
}

// $values: [id layanan => nilai menit atau '']. Semua valid atau tidak ada yang disimpan.
function adminSaveSessionMinutes(array $values): int {
    $parsed = [];
    foreach ($values as $id => $raw) $parsed[(int)$id] = parseSessionMinutes($raw);
    $pdo = getConnection();
    $pdo->beginTransaction();
    try {
        $stmt = $pdo->prepare('UPDATE service_types SET session_minutes = ? WHERE id = ?');
        foreach ($parsed as $id => $m) $stmt->execute([$m, $id]);
        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        throw $e;
    }
    return count($parsed);
}

// Terapkan satu nilai ke semua layanan dalam kategori ($categoryId = 0 -> semua layanan)
function adminApplySessionMinutes(int $categoryId, $raw): int {
    $m = parseSessionMinutes($raw);
    $pdo = getConnection();
    if ($categoryId > 0) {
        $stmt = $pdo->prepare('UPDATE service_types SET session_minutes = ? WHERE category_id = ?');
        $stmt->execute([$m, $categoryId]);
    } else {
        $stmt = $pdo->prepare('UPDATE service_types SET session_minutes = ?');
        $stmt->execute([$m]);
    }
    return $stmt->rowCount();
}

function adminListCs(): array {
    return getConnection()->query('
        SELECT u.id, u.name, u.username, u.cs_status, u.status_since, u.service_mode, u.loket, u.is_active,
               (SELECT COUNT(*) FROM tickets t WHERE t.cs_id = u.id AND t.status IN ("connecting","calling") AND t.queue_date = CURDATE()) AS mulai_now,
               (SELECT COUNT(*) FROM tickets t WHERE t.cs_id = u.id AND t.status = "serving" AND t.queue_date = CURDATE()) AS serving_now,
               (SELECT COUNT(*) FROM tickets t WHERE t.cs_id = u.id AND t.status = "done" AND t.queue_date = CURDATE()) AS done_today
        FROM users u WHERE u.role = "cs" ORDER BY u.id
    ')->fetchAll();
}

function validateCsFields(string $name, string $mode, ?string $loket): array {
    $name = trim($name);
    $loket = trim((string)$loket);
    if ($name === '') throw new RuntimeException('Nama CS wajib diisi.');
    if (!in_array($mode, ['online', 'offline', 'both'], true)) throw new RuntimeException('Mode layanan tidak valid.');
    if ($mode !== 'online' && $loket === '') throw new RuntimeException('CS offline/both wajib punya nama loket.');
    return [$name, $loket !== '' ? $loket : null];
}

function adminCreateCs(string $name, string $username, string $password, string $mode, ?string $loket): void {
    [$name, $loket] = validateCsFields($name, $mode, $loket);
    $username = trim($username);
    if (!preg_match('/^[a-zA-Z0-9._-]{3,50}$/', $username)) throw new RuntimeException('Username 3-50 karakter (huruf, angka, . _ -).');
    if (strlen($password) < 6) throw new RuntimeException('Password minimal 6 karakter.');
    $pdo = getConnection();
    $stmt = $pdo->prepare('SELECT id FROM users WHERE username = ?');
    $stmt->execute([$username]);
    if ($stmt->fetch()) throw new RuntimeException('Username sudah dipakai.');
    $pdo->prepare('INSERT INTO users (role, name, username, password_hash, service_mode, loket) VALUES ("cs", ?, ?, ?, ?, ?)')
        ->execute([$name, $username, password_hash($password, PASSWORD_DEFAULT), $mode, $loket]);
}

function adminUpdateCs(int $id, string $name, string $mode, ?string $loket, bool $active): void {
    [$name, $loket] = validateCsFields($name, $mode, $loket);
    $pdo = getConnection();
    $stmt = $pdo->prepare('SELECT cs_status FROM users WHERE id = ? AND role = "cs"');
    $stmt->execute([$id]);
    $row = $stmt->fetch();
    if (!$row) throw new RuntimeException('CS tidak ditemukan.');
    if ($row['cs_status'] === 'busy' && (!$active)) {
        throw new RuntimeException('CS sedang melayani customer, tunggu sampai selesai sebelum dinonaktifkan.');
    }
    $pdo->prepare('UPDATE users SET name = ?, service_mode = ?, loket = ?, is_active = ?,
                     cs_status = IF(? = 0, "offline", cs_status) WHERE id = ? AND role = "cs"')
        ->execute([$name, $mode, $loket, (int)$active, (int)$active, $id]);
}

function adminResetCsPassword(int $id, string $newPassword): void {
    if (strlen($newPassword) < 6) throw new RuntimeException('Password minimal 6 karakter.');
    getConnection()->prepare('UPDATE users SET password_hash = ? WHERE id = ? AND role = "cs"')
        ->execute([password_hash($newPassword, PASSWORD_DEFAULT), $id]);
}

// Batalkan semua antrean yang masih menunggu hari ini (aksi darurat admin)
function adminCancelAllWaiting(): int {
    $stmt = getConnection()->prepare('UPDATE tickets SET status = "cancelled", closed_by = "system", completed_at = NOW()
                                      WHERE queue_date = CURDATE() AND status = "waiting"');
    $stmt->execute();
    return $stmt->rowCount();
}

// Ringkasan hari ini untuk dashboard admin
function adminTodaySummary(): array {
    $row = getConnection()->query('
        SELECT COUNT(*) AS taken,
               SUM(status = "done") AS done,
               SUM(status = "cancelled") AS cancelled,
               SUM(status = "waiting") AS waiting,
               SUM(status IN ("connecting","calling","serving")) AS in_service
        FROM tickets WHERE queue_date = CURDATE()
    ')->fetch();
    return array_map('intval', array_map(fn($v) => $v ?? 0, $row));
}

// FR-21: laporan jumlah customer yang dilayani per hari
function getDailyReport(string $from, string $to): array {
    $stmt = getConnection()->prepare('
        SELECT queue_date,
               COUNT(*) AS taken,
               SUM(status = "done") AS served,
               SUM(status = "done" AND channel = "online") AS served_online,
               SUM(status = "done" AND channel = "offline") AS served_offline,
               SUM(status = "cancelled") AS cancelled,
               SUM(status = "done" AND closed_by = "auto") AS auto_closed,
               SUM(skip_count) AS skipped,
               ROUND(AVG(CASE WHEN status = "done" AND started_at IS NOT NULL
                              THEN TIMESTAMPDIFF(SECOND, started_at, completed_at) END) / 60, 1) AS avg_minutes
        FROM tickets
        WHERE queue_date BETWEEN ? AND ?
        GROUP BY queue_date ORDER BY queue_date DESC
    ');
    $stmt->execute([$from, $to]);
    return $stmt->fetchAll();
}

function getReportByService(string $from, string $to): array {
    $stmt = getConnection()->prepare('
        SELECT s.name, COUNT(*) AS served
        FROM tickets t JOIN service_types s ON s.id = t.service_type_id
        WHERE t.status = "done" AND t.queue_date BETWEEN ? AND ?
        GROUP BY s.id, s.name ORDER BY served DESC
    ');
    $stmt->execute([$from, $to]);
    return $stmt->fetchAll();
}

function getReportByCs(string $from, string $to): array {
    $stmt = getConnection()->prepare('
        SELECT u.name, u.loket, COUNT(*) AS served,
               ROUND(AVG(TIMESTAMPDIFF(SECOND, t.started_at, t.completed_at)) / 60, 1) AS avg_minutes
        FROM tickets t JOIN users u ON u.id = t.cs_id
        WHERE t.status = "done" AND t.queue_date BETWEEN ? AND ?
        GROUP BY u.id, u.name, u.loket ORDER BY served DESC
    ');
    $stmt->execute([$from, $to]);
    return $stmt->fetchAll();
}

// =====================================================================
// LOG HISTORY PELAYANAN (usulan #1)
// =====================================================================

// Format tanggal & jam untuk log (null -> "-")
if (!function_exists('logDate')) {
    function logDate(?string $dt): string { return $dt ? date('d/m/Y', strtotime($dt)) : '-'; }
}
if (!function_exists('logClock')) {
    function logClock(?string $dt): string { return $dt ? date('H:i:s', strtotime($dt)) : '-'; }
}

// Log admin: semua tiket pada satu tanggal + 5 waktu (Antrian, Unggah Dokumen, Mulai, Dilayani, Selesai)
function getQueueLogByDate(string $date, ?string $channel = null): array {
    $sql = '
        SELECT t.ticket_code, t.channel, t.status, t.closed_by, t.skip_count,
               t.taken_at,
               (SELECT MIN(d.uploaded_at) FROM ticket_documents d WHERE d.ticket_id = t.id AND d.uploaded_by = "customer") AS doc_at,
               t.called_at, t.started_at, t.completed_at,
               s.name AS service_name, c.name AS customer_name, c.nik_npwp, c.customer_type, c.company_name, u.name AS cs_name
        FROM tickets t
        JOIN service_types s ON s.id = t.service_type_id
        JOIN customers c ON c.id = t.customer_id
        LEFT JOIN users u ON u.id = t.cs_id
        WHERE t.queue_date = ?';
    $params = [$date];
    if ($channel) { $sql .= ' AND t.channel = ?'; $params[] = $channel; }
    $sql .= ' ORDER BY t.taken_at, t.id';
    $stmt = getConnection()->prepare($sql);
    $stmt->execute($params);
    return $stmt->fetchAll();
}

// Log CS: layanan selesai milik satu CS pada satu tanggal + 5 waktu
function getCsLog(int $csId, string $date): array {
    $stmt = getConnection()->prepare('
        SELECT t.ticket_code, t.channel, t.closed_by,
               t.taken_at,
               (SELECT MIN(d.uploaded_at) FROM ticket_documents d WHERE d.ticket_id = t.id AND d.uploaded_by = "customer") AS doc_at,
               t.called_at, t.started_at, t.completed_at,
               TIMESTAMPDIFF(SECOND, t.started_at, t.completed_at) AS duration_sec,
               s.name AS service_name, c.name AS customer_name, c.nik_npwp, c.customer_type, c.company_name
        FROM tickets t
        JOIN service_types s ON s.id = t.service_type_id
        JOIN customers c ON c.id = t.customer_id
        WHERE t.cs_id = ? AND t.status = "done" AND t.queue_date = ?
        ORDER BY t.completed_at DESC
    ');
    $stmt->execute([$csId, $date]);
    return $stmt->fetchAll();
}
// =====================================================================
// AKTIVITAS CS (admin): jam CS mengambil antrian sampai selesai
// =====================================================================

// Semua tiket yang ditangani CS pada satu tanggal, lengkap dengan dokumen yang CS unggah dan chat yang CS kirim.
// Hasil: [cs_id => ['name', 'loket', 'tickets' => [tiket + 'docs' + 'chat_count' + 'chat_first' + 'chat_last']]]
function adminCsActivity(string $date, ?int $csId = null): array {
    $pdo = getConnection();
    $sql = '
        SELECT t.id, t.ticket_code, t.channel, t.status, t.closed_by, t.loket, t.cs_id,
               t.called_at, t.started_at, t.completed_at,
               s.name AS service_name, c.name AS customer_name, u.name AS cs_name, u.loket AS cs_loket
        FROM tickets t
        JOIN service_types s ON s.id = t.service_type_id
        JOIN customers c ON c.id = t.customer_id
        JOIN users u ON u.id = t.cs_id
        WHERE t.queue_date = ? AND t.cs_id IS NOT NULL';
    $params = [$date];
    if ($csId) { $sql .= ' AND t.cs_id = ?'; $params[] = $csId; }
    $sql .= ' ORDER BY u.name, t.cs_id, t.called_at, t.id';
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $tickets = $stmt->fetchAll();
    if (!$tickets) return [];

    $ids = array_map(fn($t) => (int)$t['id'], $tickets);
    $in = implode(',', array_fill(0, count($ids), '?'));

    $docs = [];
    $stmt = $pdo->prepare("SELECT ticket_id, original_name, uploaded_at FROM ticket_documents
                           WHERE uploaded_by = 'cs' AND ticket_id IN ($in) ORDER BY uploaded_at, id");
    $stmt->execute($ids);
    foreach ($stmt->fetchAll() as $d) $docs[(int)$d['ticket_id']][] = $d;

    $chat = [];
    $stmt = $pdo->prepare("SELECT ticket_id, COUNT(*) AS n, MIN(created_at) AS first_at, MAX(created_at) AS last_at
                           FROM messages WHERE sender = 'cs' AND ticket_id IN ($in) GROUP BY ticket_id");
    $stmt->execute($ids);
    foreach ($stmt->fetchAll() as $m) $chat[(int)$m['ticket_id']] = $m;

    $out = [];
    foreach ($tickets as $t) {
        $cid = (int)$t['cs_id'];
        $tid = (int)$t['id'];
        if (!isset($out[$cid])) $out[$cid] = ['name' => $t['cs_name'], 'loket' => $t['cs_loket'], 'tickets' => []];
        $t['docs'] = $docs[$tid] ?? [];
        $t['chat_count'] = (int)($chat[$tid]['n'] ?? 0);
        $t['chat_first'] = $chat[$tid]['first_at'] ?? null;
        $t['chat_last'] = $chat[$tid]['last_at'] ?? null;
        $out[$cid]['tickets'][] = $t;
    }
    return $out;
}

// =====================================================================
// JUMLAH LAYANAN HARI INI (usulan #3): Antrian / Mulai / Dilayani / Selesai
// =====================================================================
function getServiceCountsToday(): array {
    $row = getConnection()->query('
        SELECT SUM(status = "waiting") AS antrian,
               SUM(status IN ("connecting","calling")) AS mulai,
               SUM(status = "serving") AS dilayani,
               SUM(status = "done") AS selesai
        FROM tickets WHERE queue_date = CURDATE()
    ')->fetch();
    return [
        'antrian'  => (int)($row['antrian'] ?? 0),
        'mulai'    => (int)($row['mulai'] ?? 0),
        'dilayani' => (int)($row['dilayani'] ?? 0),
        'selesai'  => (int)($row['selesai'] ?? 0),
    ];
}

// Jumlah layanan hari ini untuk SATU CS (dashboard CS):
//   antrian  = antrean menunggu di channel yang dilayani CS ini (online / offline / keduanya)
//   mulai    = tiket CS ini yang baru terhubung / dipanggil
//   dilayani = tiket CS ini yang sedang dilayani
//   selesai  = tiket CS ini yang sudah selesai
function getCsCountsToday(int $csId): array {
    $pdo = getConnection();
    $stmt = $pdo->prepare('SELECT service_mode, loket FROM users WHERE id = ? AND role = "cs"');
    $stmt->execute([$csId]);
    $u = $stmt->fetch() ?: ['service_mode' => 'online', 'loket' => null];
    $channels = $u['service_mode'] === 'both' ? ['online', 'offline'] : [$u['service_mode']];
    if (!$u['loket']) $channels = array_values(array_diff($channels, ['offline'])); // offline butuh loket
    $waiting = getWaitingCounts();
    $antrian = 0;
    foreach ($channels as $ch) $antrian += $waiting[$ch] ?? 0;

    $stmt = $pdo->prepare('
        SELECT SUM(status IN ("connecting","calling")) AS mulai,
               SUM(status = "serving") AS dilayani,
               SUM(status = "done") AS selesai
        FROM tickets WHERE cs_id = ? AND queue_date = CURDATE()
    ');
    $stmt->execute([$csId]);
    $r = $stmt->fetch();
    return [
        'antrian'  => (int)$antrian,
        'mulai'    => (int)($r['mulai'] ?? 0),
        'dilayani' => (int)($r['dilayani'] ?? 0),
        'selesai'  => (int)($r['selesai'] ?? 0),
    ];
}
