<?php
// Riwayat nomor antrian per hari (FR-04)
require_once __DIR__ . '/../includes/session.php';
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/staff-layout.php';
$staff = requireStaff('admin', '../');

$date = $_GET['date'] ?? date('Y-m-d');
if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) $date = date('Y-m-d');
$channel = in_array($_GET['channel'] ?? '', ['online', 'offline'], true) ? $_GET['channel'] : null;
$rows = getQueueLogByDate($date, $channel);
$statusLabel = ['waiting' => 'Menunggu', 'connecting' => 'Menghubungkan', 'calling' => 'Dipanggil', 'serving' => 'Dilayani', 'done' => 'Selesai', 'cancelled' => 'Dibatalkan'];

staffHeader('Riwayat Antrian', $staff, 'antrian', '../', [
    ['label' => 'Admin', 'href' => 'index.php', 'icon' => 'shield'],
    ['label' => 'Riwayat Antrian'],
]);
?>
<div class="stack">
  <div class="card">
    <form method="get" class="filter-bar">
      <label>Tanggal
        <input type="date" name="date" value="<?= h($date) ?>">
      </label>
      <label>Metode
        <select name="channel">
          <option value="">Semua</option>
          <option value="online" <?= $channel === 'online' ? 'selected' : '' ?>>Online</option>
          <option value="offline" <?= $channel === 'offline' ? 'selected' : '' ?>>Offline</option>
        </select>
      </label>
      <button class="btn btn-primary" type="submit">Tampilkan</button>
    </form>
  </div>

  <div class="card card-flush">
    <div class="card-head">
      <h2 class="card-title"><?= icon('history') ?>Daftar Antrian</h2>
      <span class="badge badge-neutral"><?= count($rows) ?> data</span>
    </div>
    <div class="table-wrap">
      <table class="tbl" id="staffQueue" data-table="true" data-mobile-layout="expand" data-filter-col="11"
             data-search-placeholder="Cari nomor, pengunjung, layanan, CS…">
        <thead>
          <tr>
            <th data-sort-type="queue">Nomor</th>
            <th>Customer</th>
            <th>Layanan</th>
            <th>Metode</th>
            <th>CS</th>
            <th data-sort-type="date">Tanggal Pendaftaran</th>
            <th data-sort-type="date">Jam Antrian</th>
            <th data-sort-type="date">Jam Unggah Dokumen</th>
            <th data-sort-type="date">Jam Mulai</th>
            <th data-sort-type="date">Jam Dilayani</th>
            <th data-sort-type="date">Jam Selesai</th>
            <th data-quick-filter="<?= h(implode('|', $statusLabel)) ?>">Status</th>
            <th class="num" data-sort-type="number">Dilewati</th>
          </tr>
        </thead>
        <tbody>
          <?php if (!$rows): ?>
            <tr><td colspan="13" class="empty-row">Tidak ada data pada tanggal ini.</td></tr>
          <?php endif; ?>
          <?php foreach ($rows as $r): ?>
            <tr data-row-key="<?= h($date . '-' . $r['ticket_code']) ?>">
              <td data-card-role="code"><strong class="mono"><?= h($r['ticket_code']) ?></strong></td>
              <td data-card-role="title" data-expand-anchor data-sort="<?= h($r['customer_name']) ?>">
                <span><?= h($r['customer_name']) ?></span><br class="dt-desktop-only">
                <?php if ($r['customer_type'] === 'pegawai'): ?>
                  <small class="staff-company"><?= icon('building') ?> <?= h($r['company_name']) ?></small>
                <?php endif; ?>
                <small class="muted mono dt-desktop-only"><?= $r['customer_type'] === 'pegawai' ? 'NPWP ' : '' ?><?= h(maskNik($r['nik_npwp'])) ?></small>
              </td>
              <td data-card-role="detail" data-label="Layanan"><?= h($r['service_name']) ?><small class="muted mono dt-mobile-only"><?= $r['customer_type'] === 'pegawai' ? 'NPWP' : 'NIK/NPWP' ?> <?= h(maskNik($r['nik_npwp'])) ?></small></td>
              <td data-card-role="detail" data-label="Metode"><?= $r['channel'] === 'online' ? 'Online' : 'Offline' ?></td>
              <td data-card-role="detail" data-label="Petugas CS"><?= h($r['cs_name'] ?: '-') ?></td>
              <td class="mono" data-card-role="detail" data-label="Tanggal Pendaftaran" data-sort="<?= h($r['taken_at'] ?? '') ?>"><?= logDate($r['taken_at'] ?? null) ?></td>
              <td class="mono" data-card-role="detail" data-label="Jam Antrian" data-sort="<?= h($r['taken_at'] ?? '') ?>"><?= logClock($r['taken_at'] ?? null) ?></td>
              <td class="mono" data-card-role="detail" data-label="Jam Unggah Dokumen" data-sort="<?= h($r['doc_at'] ?? '') ?>"><?= logClock($r['doc_at'] ?? null) ?></td>
              <td class="mono" data-card-role="detail" data-label="Jam Mulai" data-sort="<?= h($r['called_at'] ?? '') ?>"><?= logClock($r['called_at'] ?? null) ?></td>
              <td class="mono" data-card-role="detail" data-label="Jam Dilayani" data-sort="<?= h($r['started_at'] ?? '') ?>"><?= logClock($r['started_at'] ?? null) ?></td>
              <td class="mono" data-card-role="detail" data-label="Jam Selesai" data-sort="<?= h($r['completed_at'] ?? '') ?>"><?= logClock($r['completed_at'] ?? null) ?></td>
              <td data-card-role="badge" data-filter-value="<?= h($statusLabel[$r['status']] ?? $r['status']) ?>">
                <?= statusBadge($r['status'], $statusLabel[$r['status']] ?? $r['status']) ?>
                <?php if ($r['closed_by'] === 'auto'): ?><small class="muted">(otomatis)</small><?php endif; ?>
              </td>
              <td class="num" data-card-role="detail" data-label="Dilewati" data-sort="<?= (int)$r['skip_count'] ?>"><?= (int)$r['skip_count'] ?: '-' ?></td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  </div>
</div>
<?php staffFooter('../'); ?>
