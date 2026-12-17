<?php
// Riwayat layanan yang diselesaikan CS (FR-18)
require_once __DIR__ . '/../includes/session.php';
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/staff-layout.php';
$staff = requireStaff('cs', '../');

$date = $_GET['date'] ?? date('Y-m-d');
if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) $date = date('Y-m-d');
$rows = getCsLog((int)$staff['id'], $date);
$totalSec = array_sum(array_map(fn($r) => (int)$r['duration_sec'], $rows));

staffHeader('Riwayat Layanan', $staff, 'riwayat', '../', [
    ['label' => 'CS', 'href' => 'index.php', 'icon' => 'headset'],
    ['label' => 'Riwayat Layanan'],
]);
?>
<div class="stack">
  <div class="card">
    <form method="get" class="filter-bar">
      <label>Tanggal
        <input type="date" name="date" value="<?= h($date) ?>" max="<?= date('Y-m-d') ?>">
      </label>
      <button class="btn btn-primary" type="submit">Tampilkan</button>
    </form>
  </div>

  <div class="stat-grid stat-grid--2">
    <div class="stat">
      <span class="chip-icon tone-success"><?= icon('check-circle') ?></span>
      <div><div class="n"><?= count($rows) ?></div><div class="l">Customer dilayani</div></div>
    </div>
    <div class="stat">
      <span class="chip-icon"><?= icon('clock') ?></span>
      <div><div class="n"><?= $rows ? round($totalSec / count($rows) / 60, 1) : 0 ?></div><div class="l">Rata-rata menit</div></div>
    </div>
  </div>

  <div class="card card-flush">
    <div class="card-head">
      <h2 class="card-title"><?= icon('history') ?>Daftar Layanan Selesai</h2>
      <span class="badge badge-neutral"><?= count($rows) ?> layanan</span>
    </div>
    <div class="table-wrap">
      <table class="tbl" data-table="true" data-mobile-layout="card" data-filter-col="3" data-search-placeholder="Cari nomor, pengunjung, layanan…">
        <thead>
          <tr>
            <th data-sort-type="queue">Nomor</th>
            <th>Customer</th>
            <th>Layanan</th>
            <th data-quick-filter="Online|Offline">Metode</th>
            <th data-sort-type="date">Tanggal Pendaftaran</th>
            <th data-sort-type="date">Jam Antrian</th>
            <th data-sort-type="date">Jam Unggah Dokumen</th>
            <th data-sort-type="date">Jam Mulai</th>
            <th data-sort-type="date">Jam Dilayani</th>
            <th data-sort-type="date">Jam Selesai</th>
            <th class="num" data-sort-type="number">Durasi</th>
            <th>Penutup</th>
          </tr>
        </thead>
        <tbody>
          <?php if (!$rows): ?>
            <tr><td colspan="12" class="empty-row">Belum ada layanan selesai pada tanggal ini.</td></tr>
          <?php endif; ?>
          <?php foreach ($rows as $r): ?>
            <tr>
              <td data-card-role="code"><strong class="mono"><?= h($r['ticket_code']) ?></strong></td>
              <td data-card-role="title" data-sort="<?= h($r['customer_name']) ?>">
                <?= h($r['customer_name']) ?><br>
                <?php if ($r['customer_type'] === 'pegawai'): ?>
                  <small class="staff-company"><?= icon('building') ?> <?= h($r['company_name']) ?></small>
                <?php endif; ?>
                <small class="muted mono"><?= $r['customer_type'] === 'pegawai' ? 'NPWP ' : '' ?><?= h(maskNik($r['nik_npwp'])) ?></small>
              </td>
              <td data-card-role="subtitle"><?= h($r['service_name']) ?></td>
              <td data-card-role="badge" data-filter-value="<?= $r['channel'] === 'online' ? 'Online' : 'Offline' ?>">
                <span class="badge <?= $r['channel'] === 'online' ? 'badge-info' : 'badge-neutral' ?>">
                  <?= $r['channel'] === 'online' ? 'Online' : 'Offline' ?>
                </span>
              </td>
              <td class="mono" data-card-role="context" data-label="Tanggal Pendaftaran" data-sort="<?= h($r['taken_at'] ?? '') ?>"><?= logDate($r['taken_at'] ?? null) ?></td>
              <td class="mono" data-card-role="context" data-label="Jam Antrian" data-sort="<?= h($r['taken_at'] ?? '') ?>"><?= logClock($r['taken_at'] ?? null) ?></td>
              <td class="mono" data-card-role="context" data-label="Jam Unggah Dokumen" data-sort="<?= h($r['doc_at'] ?? '') ?>"><?= logClock($r['doc_at'] ?? null) ?></td>
              <td class="mono" data-card-role="context" data-label="Jam Mulai" data-sort="<?= h($r['called_at'] ?? '') ?>"><?= logClock($r['called_at'] ?? null) ?></td>
              <td class="mono" data-card-role="context" data-label="Jam Dilayani" data-sort="<?= h($r['started_at'] ?? '') ?>"><?= logClock($r['started_at'] ?? null) ?></td>
              <td class="mono" data-card-role="meta" data-label="Waktu Selesai" data-sort="<?= h($r['completed_at'] ?? '') ?>"><?= h(logDate($r['completed_at'] ?? null)) ?> · <?= h(logClock($r['completed_at'] ?? null)) ?></td>
              <td class="num mono" data-card-role="meta" data-label="Durasi" data-sort="<?= $r['duration_sec'] !== null ? (int)$r['duration_sec'] : '' ?>"><?= $r['duration_sec'] !== null ? floor($r['duration_sec'] / 60) . 'm ' . ($r['duration_sec'] % 60) . 'd' : '-' ?></td>
              <td data-card-role="context" data-label="Penutup">
                <?php if ($r['closed_by'] === 'auto'): ?>
                  <span class="badge badge-warning"><?= icon('clock') ?>Otomatis 15 mnt</span>
                <?php else: ?>
                  <span class="badge badge-success"><?= icon('check-circle') ?>CS</span>
                <?php endif; ?>
              </td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  </div>
</div>
<?php staffFooter('../'); ?>
