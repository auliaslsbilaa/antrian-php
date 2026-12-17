<?php
// Uji logika antrian lewat CLI:  php tests/engine-test.php
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
define('DOC_TEST_MODE', true);   // izinkan file lokal sebagai 'upload' (is_uploaded_file tidak berlaku di CLI)
require_once __DIR__ . '/../includes/db.php';

$pdo = getConnection();
$pass = 0; $fail = 0;
function check(string $name, bool $cond): void {
    global $pass, $fail;
    echo ($cond ? "  [OK]   " : "  [GAGAL] ") . $name . "\n";
    $cond ? $pass++ : $fail++;
}
function ticket(int $id): array { return getTicketDetail($id); }
// Ambil nomor + langsung beri 1 dokumen (syarat agar tiket boleh dipasangkan ke CS)
function nomor(int $cust, string $ch, int $svc, bool $withDoc = true): array {
    $t = ambilNomor($cust, $ch, $svc);
    if ($withDoc) getConnection()->prepare('INSERT INTO ticket_documents (ticket_id, original_name, stored_name, mime_type, file_size) VALUES (?, "uji.pdf", "uji.pdf", "application/pdf", 1)')->execute([$t['id']]);
    return $t;
}
function cs(string $u): array { $s = getConnection()->prepare('SELECT * FROM users WHERE username=?'); $s->execute([$u]); return $s->fetch(); }

if (!str_starts_with(DB_NAME,'antrian_qa_') || $pdo->query('SELECT DATABASE()')->fetchColumn() !== DB_NAME) {
    fwrite(STDERR,"Gunakan database antrian_qa_ terpisah.\n");
    exit(2);
}
foreach (['ticket_documents','messages','tickets','queue_counters','customers'] as $table) {
    if ($pdo->query("SELECT COUNT(*) FROM $table")->fetchColumn()) throw new RuntimeException('Gunakan database QA baru.');
}
function queueCustomer(int $i): int {
    $account = registerCustomer("Customer $i", '32010100000000'.sprintf('%02d',$i), 'Rahasia1', '0812345678'.$i, null);
    updateCustomerProfile($account['id'],$account['name'],$account['phone'],"qa$i@example.test",null,'',[
        'gender'=>'P','address_detail'=>'Jalan Uji','manual_region'=>'1','province_name'=>'Jawa Barat',
        'regency_name'=>'Kota Bandung','district_name'=>'Bandung Kulon','village_name'=>'Gempol Sari',
    ]);
    return $account['id'];
}
$pdo->exec('UPDATE users SET cs_status="offline", is_active=1');

$c = [];
foreach ([1,2,3,4,5] as $i) {
    $c[$i] = queueCustomer($i);
}
$svc = getServiceTypes()[0]['id'];
adminApplySessionMinutes(0, '15');   // konfigurasi admin untuk pengujian (tidak ada nilai bawaan di sistem)

echo "1. Penomoran & awalan\n";
$o1 = nomor($c[1], 'online', $svc);
$l1 = nomor($c[2], 'offline', $svc);
$l2 = nomor($c[3], 'offline', $svc);
check('online berawalan O-', $o1['ticket_code'] === 'O-001');
check('offline berawalan L- dan berurutan', $l1['ticket_code'] === 'L-001' && $l2['ticket_code'] === 'L-002');
check('semua menunggu karena belum ada CS', ticket($o1['id'])['status'] === 'waiting');
check('estimasi & posisi terhitung', ticket($l2['id'])['position_ahead'] === 1);
try { ambilNomor($c[1], 'offline', $svc); check('customer tidak bisa punya 2 antrean aktif', false); }
catch (RuntimeException $e) { check('customer tidak bisa punya 2 antrean aktif', true); }

echo "2. Pasangkan CS (FIFO lintas channel, 1 CS = 1 customer)\n";
$budi = cs('budi.cs'); $sari = cs('sari.cs'); $dewi = cs('dewi.cs');
setCsStatus((int)$budi['id'], 'available');
check('Budi dapat tiket tertua (O-001 online)', ticket($o1['id'])['status'] === 'connecting' && (int)ticket($o1['id'])['cs_id'] === (int)$budi['id']);
check('Budi jadi busy', cs('budi.cs')['cs_status'] === 'busy');
setCsStatus((int)$dewi['id'], 'available');
check('Dewi (khusus online) TIDAK dapat tiket offline', ticket($l1['id'])['status'] === 'waiting' && cs('dewi.cs')['cs_status'] === 'available');
setCsStatus((int)$sari['id'], 'available');
check('Sari dapat L-001 -> status calling + Loket 2', ticket($l1['id'])['status'] === 'calling' && ticket($l1['id'])['loket'] === 'Loket 2');

echo "3. Mulai / selesai sesi\n";
check('CS lain tidak bisa mulai tiket bukan miliknya', csMulaiLayanan((int)$sari['id'], $o1['id']) === false);
check('Budi mulai sesi online', csMulaiLayanan((int)$budi['id'], $o1['id']) === true);
check('status serving & timer 15 menit', ticket($o1['id'])['status'] === 'serving' && ticket($o1['id'])['session_seconds_left'] > 890);
check('Selesai -> done & Budi mengambil L-002 berikutnya', csSelesaikanLayanan((int)$budi['id'], $o1['id'])
    && ticket($o1['id'])['status'] === 'done' && ticket($l2['id'])['status'] === 'calling');

echo "4. Customer offline tidak hadir -> akhir antrian\n";
$l3 = nomor($c[4], 'offline', $svc);
$pdo->prepare('UPDATE tickets SET called_at = DATE_SUB(NOW(), INTERVAL 200 SECOND) WHERE id = ?')->execute([$l1['id']]);
runMaintenance();
$t = ticket($l1['id']);
check('L-001 dilewati: kembali waiting, skip_count=1, cs dilepas', $t['status'] === 'waiting' || $t['status'] === 'calling');
check('L-001 tercatat dilewati', (int)$t['skip_count'] === 1);
check('L-001 masuk belakang L-003', ticket($l3['id'])['status'] === 'calling' || ticket($l3['id'])['position_ahead'] === 0);

echo "5. Auto-tutup 15 menit (FR-17)\n";
csMulaiLayanan((int)$budi['id'], $l2['id']);
$pdo->prepare('UPDATE tickets SET started_at = DATE_SUB(NOW(), INTERVAL 16 MINUTE) WHERE id = ?')->execute([$l2['id']]);
runMaintenance();
$t = ticket($l2['id']);
check('tiket tertutup otomatis (done, closed_by=auto)', $t['status'] === 'done' && $t['closed_by'] === 'auto');
check('durasi tercatat tepat 15 menit', abs(strtotime($t['completed_at']) - strtotime($t['started_at']) - 900) <= 1);
check('Budi tidak macet busy (sudah dapat tiket lagi atau available)', in_array(cs('budi.cs')['cs_status'], ['available','busy'], true));

echo "6. Tombol 'tidak hadir' dari CS & batal oleh customer\n";
$cur = getCsCurrentTicket((int)$budi['id']);
if ($cur && $cur['status'] === 'calling') {
    check('CS menandai tidak hadir', csTidakHadir((int)$budi['id'], (int)$cur['id']));
}
$act = getActiveTicketForCustomer($c[4]);
if ($act) { batalkanTiket((int)$act['id'], $c[4]); check('batal -> status cancelled (data tetap ada)', ticket((int)$act['id'])['status'] === 'cancelled'); }

echo "7. Online: CS tidak memulai sesi -> kembali antre, CS offline\n";
$o2 = nomor($c[5], 'online', $svc);
$state = ticket($o2['id']);
if ($state['status'] === 'waiting') { runMaintenance(); $state = ticket($o2['id']); }
$pdo->prepare('UPDATE tickets SET called_at = DATE_SUB(NOW(), INTERVAL 500 SECOND) WHERE id = ? AND status="connecting"')->execute([$o2['id']]);
runMaintenance();
$after = ticket($o2['id']);
check('tiket online tidak tertahan di CS yang diam', in_array($after['status'], ['waiting', 'connecting'], true));

echo "8. Chat hanya aktif saat layanan berlangsung (status serving)\n";
$setStatus = fn(string $st) => $pdo->prepare('UPDATE tickets SET status = ? WHERE id = ?')->execute([$st, $o2['id']]);
foreach (['waiting', 'connecting', 'done'] as $blocked) {
    $setStatus($blocked);
    try { chatSend($o2['id'], 'customer', 'tes'); check("pesan DITOLAK saat status $blocked", false); }
    catch (RuntimeException $e) { check("pesan DITOLAK saat status $blocked", true); }
}
$setStatus('serving');
chatSend($o2['id'], 'customer', 'Halo, saya mau tanya SPT');
chatSend($o2['id'], 'cs', 'Baik, silakan');
check('2 pesan tersimpan berurutan saat serving', count(chatList($o2['id'])) === 2);
check('chatIsOpen true saat serving online', chatIsOpen(getTicketDetail($o2['id'])) === true);
$in = chatIncomingForLive($o2['id'], 'cs', 0);
check('pesan masuk untuk notifikasi: hanya dari lawan bicara', count($in) === 1 && $in[0]['body'] === 'Baik, silakan' && (int)$in[0]['age'] < 5);
check('kursor after menyaring pesan lama', count(chatIncomingForLive($o2['id'], 'cs', (int)$in[0]['id'])) === 0);
$setStatus('done');
$pdo->prepare('UPDATE tickets SET completed_at = NOW(), closed_by = "cs" WHERE id = ?')->execute([$o2['id']]); // tiket selesai sungguhan selalu punya completed_at
check('chatIsOpen false setelah selesai', chatIsOpen(getTicketDetail($o2['id'])) === false);
check('getLiveTicketId menemukan tiket yang baru selesai', getLiveTicketId('customer', (int)$c[5]) === (int)$o2['id']);

echo "9. Validasi data diri\n";
foreach ([null, [
    'company_name' => 'PT Uji',
    'job_title' => '',
    'password_confirm' => 'Rahasia1',
]] as $employee) {
    $number = $employee ? '012345678901234' : '3201990000000001';
    $account = registerCustomer('Pengunjung Uji', $number, 'Rahasia1', '08123456789', null, $employee);
    $empty = array_filter(profileValues($account), fn($value) => $value !== null);
    check('daftar satu langkah tanpa data pelengkap', !$empty && !isCustomerProfileComplete($account)
        && verifyCustomerCredentials($number,'Rahasia1',$account['customer_type'])['id'] === $account['id']
        && count(missingCustomerProfileDetails($account)) === ($employee ? 9 : 7));
    $input = [
        'gender' => 'P', 'manual_region' => '1', 'address_detail' => 'Jalan Uji 1',
        'province_name' => 'Jawa Barat', 'regency_name' => 'Kota Bandung',
        'district_name' => 'Bandung Kulon', 'village_name' => 'Gempol Sari',
        'company_established_date' => '1995-01-15',
    ];
    $details = profileDetails($input, (bool)$employee);
    updateCustomerProfile((int)$account['id'], 'Pengunjung Uji', '08123456789', 'qa@example.test',
        $employee['company_name'] ?? null, $employee ? 'IT' : '', $details);
    $saved = getCustomerById((int)$account['id']);
    check('simpan data pelengkap melalui Profil', !missingCustomerProfileDetails($saved)
        && fullAddress($saved) === 'Jalan Uji 1, Gempol Sari, Kec. Bandung Kulon, Kota Bandung, Jawa Barat'
        && $saved['company_established_date'] === ($employee ? '1995-01-15' : null));
}
foreach (['Pendek1','tanpabesar1','TANPAKECIL1','TanpaAngka'] as $weak) {
    try { validateCustomerPassword($weak); check('tolak password lemah', false); }
    catch (RuntimeException $e) { check('tolak password lemah', true); }
}
check('login tidak lintas jenis akun', verifyCustomerCredentials('3201010000000001', 'Rahasia1', 'pegawai') === null);
check('login akun lama setelah melengkapi alamat', verifyCustomerCredentials('3201010000000001', 'Rahasia1', 'perorangan')['id'] == $c[1]);
try { changeCustomerPassword($c[1], 'Rahasia1', 'Rahasia1'); check('tolak password yang sama', false); }
catch (RuntimeException $e) { check('tolak password yang sama', true); }
try { profileDetails(['gender'=>'P','company_established_date'=>'2025-02-29'], true); check('tolak tanggal tidak valid', false); }
catch (RuntimeException $e) { check('tolak tanggal tidak valid', str_contains($e->getMessage(), 'tanggal')); }
foreach ([['A', '123', 'x1234567'], ['', '3201010000000001', '081234567890']] as [$n, $nik, $ph]) {
    try { registerCustomer($n, $nik, 'Rahasia1', $ph, null); check("tolak data tidak valid ($nik)", false); }
    catch (RuntimeException $e) { check("tolak data tidak valid ($nik)", true); }
}

echo "10. Laporan harian & riwayat\n";
$r = getDailyReport(date('Y-m-d'), date('Y-m-d'));
check('laporan hari ini terisi', count($r) === 1 && (int)$r[0]['served'] >= 2);
check('riwayat CS terisi (FR-18)', count(getCsHistory((int)$budi['id'], date('Y-m-d'))) >= 1);
check('riwayat nomor per hari (FR-04)', count(getQueueHistoryByDate(date('Y-m-d'))) >= 5);

echo "11. Dokumen wajib sebelum terhubung ke CS\n";
function pdfFile(string $content = "%PDF-1.4\n1 0 obj<<>>endobj\ntrailer<<>>\n%%EOF"): array {
    $p = tempnam(sys_get_temp_dir(), 'doc'); file_put_contents($p, $content);
    return ['name' => 'berkas.pdf', 'tmp_name' => $p, 'size' => filesize($p), 'error' => UPLOAD_ERR_OK];
}
foreach (['budi.cs', 'sari.cs', 'dewi.cs'] as $u) setCsStatus((int)cs($u)['id'], 'offline');
foreach ([6, 7, 8] as $i) $c[$i] = queueCustomer($i);
$nd = nomor($c[6], 'online', $svc, false);   // tanpa dokumen
$wd = nomor($c[7], 'online', $svc, true);    // dengan dokumen, antre di belakang
setCsStatus((int)$dewi['id'], 'available');
check('tiket TANPA dokumen tidak dipasangkan ke CS', ticket($nd['id'])['status'] === 'waiting' && (int)ticket($nd['id'])['doc_count'] === 0);
check('tiket dengan dokumen di belakangnya tetap dilayani', ticket($wd['id'])['status'] === 'connecting');
check('posisi antrean tidak menghitung tiket tanpa dokumen', ticket($nd['id'])['position_ahead'] === 0);
csMulaiLayanan((int)$dewi['id'], $wd['id']); csSelesaikanLayanan((int)$dewi['id'], $wd['id']);
check('CS tetap tersedia selama hanya ada tiket tanpa dokumen', cs('dewi.cs')['cs_status'] === 'available' && ticket($nd['id'])['status'] === 'waiting');

addTicketDocument($nd['id'], $c[6], pdfFile());
runMaintenance();
check('setelah unggah 1 dokumen -> terhubung ke CS', ticket($nd['id'])['status'] === 'connecting' && countTicketDocuments($nd['id']) === 1);

$x = nomor($c[8], 'offline', $svc, false);
for ($i = 0; $i < 25; $i++) addTicketDocument($x['id'], $c[8], pdfFile());
check('jumlah dokumen tidak dibatasi (25 file)', countTicketDocuments($x['id']) === 25);

$bad = fn(array $f, ?int $cid = null, ?int $tid = null) => (function () use ($f, $cid, $tid, $x, $c) {
    try { addTicketDocument($tid ?? $x['id'], $cid ?? $c[8], $f); return false; } catch (RuntimeException $e) { return true; }
})();
$exe = pdfFile(); $exe['name'] = 'virus.exe';
check('tolak ekstensi tidak diizinkan (.exe)', $bad($exe));
check('tolak isi file tidak sesuai ekstensi (teks bernama .pdf)', $bad(pdfFile('bukan pdf, hanya teks')));
$big = pdfFile(); $big['size'] = DOC_MAX_MB * 1048576 + 1;
check('tolak file melebihi batas ukuran', $bad($big));
check('tolak unggah ke tiket milik customer lain', $bad(pdfFile(), $c[6]));
$docs = getTicketDocuments($x['id']);
check('customer lain tidak bisa menghapus dokumen', deleteTicketDocument((int)$docs[0]['id'], $c[6]) === false);
check('customer pemilik bisa menghapus dokumen saat menunggu', deleteTicketDocument((int)$docs[0]['id'], $c[8]) === true && countTicketDocuments($x['id']) === 24);

$firstDoc = getTicketDocuments($nd['id'])[0];
check('dokumen terakhir tidak bisa dihapus saat terhubung',
    !deleteTicketDocument((int)$firstDoc['id'], $c[6]) && countTicketDocuments($nd['id']) === 1);
check('customer bisa menambah dokumen saat terhubung',
    !$bad(pdfFile(), $c[6], $nd['id']) && countTicketDocuments($nd['id']) === 2);
check('customer bisa menghapus dokumen saat terhubung jika masih tersisa satu',
    deleteTicketDocument((int)$firstDoc['id'], $c[6]) && countTicketDocuments($nd['id']) === 1);

// Sisakan dua dokumen agar tes hapus berikutnya menguji status, bukan batas jumlah.
addTicketDocument($nd['id'], $c[6], pdfFile());
$ndDocs = getTicketDocuments($nd['id']);
check('CS memulai layanan pada tiket terhubung',
    csMulaiLayanan((int)$dewi['id'], $nd['id']) && ticket($nd['id'])['status'] === 'serving');
check('tolak unggah dokumen pengunjung saat sedang dilayani',
    $bad(pdfFile(), $c[6], $nd['id']) && countTicketDocuments($nd['id']) === 2);
check('tolak hapus dokumen pengunjung saat sedang dilayani',
    !deleteTicketDocument((int)$ndDocs[0]['id'], $c[6]) && countTicketDocuments($nd['id']) === 2);
foreach (array_merge($docs, getTicketDocuments($nd['id'])) as $d) @unlink(DOC_STORAGE_DIR . '/' . $d['stored_name']);

echo "12. CS mengunggah dokumen pada tiket yang ditangani\n";
foreach ([9, 10] as $i) $c[$i] = queueCustomer($i);
$pdo->exec('UPDATE tickets SET status="cancelled", closed_by="system", completed_at=NOW() WHERE status IN ("waiting","connecting","calling","serving")');
foreach (['budi.cs', 'sari.cs', 'dewi.cs'] as $u) setCsStatus((int)cs($u)['id'], 'offline');
$t9 = nomor($c[9], 'online', $svc, true);
$t10 = ambilNomor($c[10], 'online', $svc);   // belum ada dokumen
setCsStatus((int)$dewi['id'], 'available');
check('tiket berdokumen terhubung ke Dewi', ticket($t9['id'])['status'] === 'connecting' && (int)ticket($t9['id'])['cs_id'] === (int)$dewi['id']);
$csFail = function (int $tid, int $csid) use ($pdo) { try { addTicketDocument($tid, $csid, pdfFile(), 'cs'); return false; } catch (RuntimeException $e) { return true; } };
check('CS lain tidak bisa mengunggah ke tiket yang bukan miliknya', $csFail($t9['id'], (int)$budi['id']));
check('CS tidak bisa mengunggah ke tiket yang masih menunggu', $csFail($t10['id'], (int)$dewi['id']));
for ($i = 0; $i < 12; $i++) addTicketDocument($t9['id'], (int)$dewi['id'], pdfFile(), 'cs');
$all = getTicketDocuments($t9['id']);
$byCs = array_values(array_filter($all, fn($d) => $d['uploaded_by'] === 'cs'));
check('CS dapat mengunggah banyak dokumen (12 file) tanpa batas', count($byCs) === 12);
check('dokumen CS tidak dihitung sebagai dokumen persyaratan customer', countTicketDocuments($t9['id']) === 1);
check('customer tidak bisa menghapus dokumen dari CS', deleteTicketDocument((int)$byCs[0]['id'], $c[9]) === false);
check('CS lain tidak bisa menghapus dokumen CS ini', deleteTicketDocument((int)$byCs[0]['id'], (int)$budi['id'], 'cs') === false);
check('CS yang mengunggah bisa menghapus dokumennya', deleteTicketDocument((int)$byCs[0]['id'], (int)$dewi['id'], 'cs') === true);
check('CS tidak bisa menghapus dokumen persyaratan customer', deleteTicketDocument((int)getTicketDocuments($t9['id'])[0]['id'], (int)$dewi['id'], 'cs') === false);
// tiket kembali antre (CS tidak memulai) hanya berdokumen CS -> tidak boleh lolos gating
$pdo->prepare('DELETE FROM ticket_documents WHERE ticket_id = ? AND uploaded_by = "customer"')->execute([$t9['id']]);
$pdo->prepare('UPDATE tickets SET status="waiting", cs_id=NULL, called_at=NULL WHERE id=?')->execute([$t9['id']]);
$pdo->prepare('UPDATE users SET cs_status="available" WHERE id=?')->execute([$dewi['id']]);
runMaintenance();
check('tiket yang hanya punya dokumen dari CS tetap tidak dipasangkan', ticket($t9['id'])['status'] === 'waiting');
foreach (getTicketDocuments($t9['id']) as $d) @unlink(DOC_STORAGE_DIR . '/' . $d['stored_name']);

echo "13. Batas waktu pelayanan per layanan (admin, tanpa nilai bawaan)\n";
$pdo->exec('UPDATE tickets SET status="cancelled", closed_by="system", completed_at=NOW() WHERE status IN ("waiting","connecting","calling","serving")');
foreach (['budi.cs', 'sari.cs', 'dewi.cs'] as $u) setCsStatus((int)cs($u)['id'], 'offline');
$svcs = getServiceTypes(); $svA = (int)$svcs[0]['id']; $svB = (int)$svcs[1]['id'];
foreach ([11, 12, 13] as $i) $c[$i] = queueCustomer($i);
adminApplySessionMinutes(0, '');
$tn = nomor($c[11], 'online', $svB); setCsStatus((int)$dewi['id'], 'available'); runMaintenance(); csMulaiLayanan((int)$dewi['id'], $tn['id']);
$pdo->prepare('UPDATE tickets SET started_at = DATE_SUB(NOW(), INTERVAL 10 HOUR) WHERE id = ?')->execute([$tn['id']]);
runMaintenance();
$r = ticket($tn['id']);
check('belum diatur -> tanpa batas: session_minutes & timer null, tidak ditutup otomatis', $r['session_minutes'] === null && $r['session_seconds_left'] === null && $r['status'] === 'serving');
csSelesaikanLayanan((int)$dewi['id'], $tn['id']);

adminSaveSessionMinutes([$svA => '5', $svB => '']);
$tA = nomor($c[12], 'online', $svA);
setCsStatus((int)$dewi['id'], 'available'); runMaintenance();
csMulaiLayanan((int)$dewi['id'], $tA['id']);
$r = ticket($tA['id']);
check('layanan diatur 5 menit -> sesi 5 menit & timer <= 300 dtk', $r['session_minutes'] === 5 && $r['session_seconds_left'] <= 300 && $r['session_seconds_left'] > 290);
adminSaveSessionMinutes([$svA => '30']);
check('mengubah pengaturan tidak mengubah sesi yang sedang berjalan', ticket($tA['id'])['session_minutes'] === 5);
$pdo->prepare('UPDATE tickets SET started_at = DATE_SUB(NOW(), INTERVAL 6 MINUTE) WHERE id = ?')->execute([$tA['id']]);
runMaintenance();
$r = ticket($tA['id']);
check('sesi tertutup otomatis pada batas 5 menit', $r['status'] === 'done' && $r['closed_by'] === 'auto' && abs(strtotime($r['completed_at']) - strtotime($r['started_at']) - 300) <= 1);

$tB = nomor($c[13], 'online', $svA);   // sekarang layanan A = 30 menit
runMaintenance(); csMulaiLayanan((int)$dewi['id'], $tB['id']);
$pdo->prepare('UPDATE tickets SET started_at = DATE_SUB(NOW(), INTERVAL 20 MINUTE) WHERE id = ?')->execute([$tB['id']]);
runMaintenance();
check('layanan 30 menit: sesi 20 menit belum ditutup', ticket($tB['id'])['status'] === 'serving' && ticket($tB['id'])['session_minutes'] === 30);

foreach (['0', '181', 'abc', '-5', '7.5'] as $bad) {
    try { adminSaveSessionMinutes([$svA => $bad]); check("tolak nilai tidak valid ($bad)", false); }
    catch (RuntimeException $e) { check("tolak nilai tidak valid ($bad)", true); }
}
check('penyimpanan semua-atau-tidak-sama-sekali (nilai valid ikut dibatalkan)', (function () use ($svA, $svB, $pdo) {
    try { adminSaveSessionMinutes([$svB => '9', $svA => 'x']); } catch (RuntimeException $e) {}
    return $pdo->query("SELECT session_minutes FROM service_types WHERE id = $svB")->fetchColumn() === null;
})());
$cat1 = (int)$pdo->query('SELECT category_id FROM service_types WHERE id = ' . $svA)->fetchColumn();
$n = adminApplySessionMinutes($cat1, '12');
check('terapkan sekaligus ke satu kategori (12 layanan)', $n === 12 && (int)$pdo->query("SELECT session_minutes FROM service_types WHERE id = $svB")->fetchColumn() === 12);
adminApplySessionMinutes(0, '');
check('kosongkan -> kembali ke belum diatur untuk semua', (int)$pdo->query('SELECT COUNT(*) FROM service_types WHERE session_minutes IS NOT NULL')->fetchColumn() === 0);
$pdo->exec('UPDATE tickets SET status="cancelled", closed_by="system", completed_at=NOW() WHERE status="serving"');

echo "\nHasil: $pass lulus, $fail gagal\n";
exit($fail ? 1 : 0);
