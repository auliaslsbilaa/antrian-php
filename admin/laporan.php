<?php
// Laporan sederhana jumlah customer yang dilayani per hari (FR-21)
require_once __DIR__ . '/../includes/session.php';
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/staff-layout.php';
$staff = requireStaff('admin', '../');

$to = $_GET['to'] ?? date('Y-m-d');
$from = $_GET['from'] ?? date('Y-m-d', strtotime('-6 day'));
foreach (['from', 'to'] as $k) if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $$k)) $$k = $k === 'to' ? date('Y-m-d') : date('Y-m-d', strtotime('-6 day'));
if ($from > $to) [$from, $to] = [$to, $from];

// ekspor CSV
if (isset($_GET['csv'])) {
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="laporan-' . $from . '_' . $to . '.csv"');
    $out = fopen('php://output', 'w');
    fputcsv($out, ['Tanggal', 'Nomor diambil', 'Dilayani', 'Online', 'Offline', 'Dibatalkan', 'Ditutup otomatis', 'Dilewati', 'Rata-rata menit']);
    foreach (getDailyReport($from, $to) as $r) {
        fputcsv($out, [$r['queue_date'], $r['taken'], $r['served'], $r['served_online'], $r['served_offline'], $r['cancelled'], $r['auto_closed'], $r['skipped'], $r['avg_minutes']]);
    }
    exit;
}

$daily = getDailyReport($from, $to);
$byService = getReportByService($from, $to);
$byCs = getReportByCs($from, $to);
$totalServed = array_sum(array_map(fn($r) => (int)$r['served'], $daily));
$totalTaken = array_sum(array_map(fn($r) => (int)$r['taken'], $daily));
$totalOnline = array_sum(array_map(fn($r) => (int)$r['served_online'], $daily));
$totalOffline = array_sum(array_map(fn($r) => (int)$r['served_offline'], $daily));

staffHeader('Laporan', $staff, 'laporan', '../', [
    ['label' => 'Admin', 'href' => 'index.php', 'icon' => 'shield'],
    ['label' => 'Laporan'],
]);
?>
<div class="stack">
  <div class="card">
    <form method="get" class="filter-bar">
      <label>Dari <input type="date" name="from" value="<?= h($from) ?>"></label>
      <label>Sampai <input type="date" name="to" value="<?= h($to) ?>"></label>
      <button class="btn btn-primary" type="submit">Tampilkan</button>
      <button class="btn btn-outline" type="submit" name="csv" value="1" data-no-loading>
        <?= icon('download') ?><span>Unduh CSV</span>
      </button>
    </form>
  </div>

  <section class="stat-grid" aria-label="Ringkasan periode">
    <div class="stat">
      <span class="chip-icon tone-success"><?= icon('check-circle') ?></span>
      <div><div class="n"><?= $totalServed ?></div><div class="l">Total customer dilayani</div></div>
    </div>
    <div class="stat">
      <span class="chip-icon"><?= icon('ticket') ?></span>
      <div><div class="n"><?= $totalTaken ?></div><div class="l">Nomor diambil</div></div>
    </div>
    <div class="stat">
      <span class="chip-icon"><?= icon('wifi') ?></span>
      <div><div class="n"><?= $totalOnline ?></div><div class="l">Dilayani Online</div></div>
    </div>
    <div class="stat">
      <span class="chip-icon"><?= icon('building') ?></span>
      <div><div class="n"><?= $totalOffline ?></div><div class="l">Dilayani Offline</div></div>
    </div>
  </section>

  <section class="card card-flush" aria-labelledby="lap-harian-title">
    <div class="card-head">
      <h2 class="card-title" id="lap-harian-title"><?= icon('calendar') ?>Per hari</h2>
    </div>
    <div class="table-wrap">
      <table class="tbl" data-table="true" data-mobile-layout="sticky-scroll" data-search-placeholder="Cari tanggal…">
        <thead>
          <tr>
            <th data-sort-type="date">Tanggal</th>
            <th class="num" data-sort-type="number">Nomor diambil</th>
            <th class="num" data-sort-type="number">Dilayani</th>
            <th class="num" data-sort-type="number">Online</th>
            <th class="num" data-sort-type="number">Offline</th>
            <th class="num" data-sort-type="number">Batal</th>
            <th class="num" data-sort-type="number">Auto-tutup</th>
            <th class="num" data-sort-type="number">Dilewati</th>
            <th class="num" data-sort-type="number">Rata-rata (mnt)</th>
          </tr>
        </thead>
        <tbody>
          <?php if (!$daily): ?>
            <tr><td colspan="9" class="empty-row">Tidak ada data.</td></tr>
          <?php endif; ?>
          <?php foreach ($daily as $r): ?>
            <tr>
              <td class="mono" data-sort="<?= h($r['queue_date']) ?>"><?= date('d M Y', strtotime($r['queue_date'])) ?></td>
              <td class="num"><?= (int)$r['taken'] ?></td>
              <td class="num"><strong><?= (int)$r['served'] ?></strong></td>
              <td class="num"><?= (int)$r['served_online'] ?></td>
              <td class="num"><?= (int)$r['served_offline'] ?></td>
              <td class="num"><?= (int)$r['cancelled'] ?></td>
              <td class="num"><?= (int)$r['auto_closed'] ?></td>
              <td class="num"><?= (int)$r['skipped'] ?></td>
              <td class="num" data-sort="<?= $r['avg_minutes'] !== null ? h((string)$r['avg_minutes']) : '' ?>"><?= $r['avg_minutes'] ?? '-' ?></td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  </section>

  <div class="split split--even">
    <section class="card card-flush" aria-labelledby="lap-layanan-title">
      <div class="card-head">
        <h2 class="card-title" id="lap-layanan-title"><?= icon('list') ?>Per jenis layanan</h2>
      </div>
      <div class="table-wrap">
        <table class="tbl tbl--compact" data-table="true" data-mobile-layout="sticky-scroll" data-search-placeholder="Cari layanan…">
          <thead><tr><th>Layanan</th><th class="num" data-sort-type="number">Dilayani</th></tr></thead>
          <tbody>
            <?php if (!$byService): ?><tr><td colspan="2" class="empty-row">Tidak ada data.</td></tr><?php endif; ?>
            <?php foreach ($byService as $r):
              $pct = $totalServed > 0 ? min(100, round(((int)$r['served'] / $totalServed) * 100)) : 0;
            ?>
              <tr>
                <td data-sort="<?= h($r['name']) ?>">
                  <?= h($r['name']) ?>
                  <div class="bar-track" aria-hidden="true"><div class="bar-fill" style="width:<?= $pct ?>%"></div></div>
                </td>
                <td class="num" data-sort="<?= (int)$r['served'] ?>"><strong><?= (int)$r['served'] ?></strong></td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    </section>

    <section class="card card-flush" aria-labelledby="lap-cs-title">
      <div class="card-head">
        <h2 class="card-title" id="lap-cs-title"><?= icon('users') ?>Per CS</h2>
      </div>
      <div class="table-wrap">
        <table class="tbl tbl--compact" data-table="true" data-mobile-layout="sticky-scroll" data-search-placeholder="Cari nama CS…">
          <thead><tr><th>CS</th><th class="num" data-sort-type="number">Dilayani</th><th class="num" data-sort-type="number">Rata-rata (mnt)</th></tr></thead>
          <tbody>
            <?php if (!$byCs): ?><tr><td colspan="3" class="empty-row">Tidak ada data.</td></tr><?php endif; ?>
            <?php foreach ($byCs as $r): ?>
              <tr>
                <td><?= h($r['name']) ?></td>
                <td class="num" data-sort="<?= (int)$r['served'] ?>"><strong><?= (int)$r['served'] ?></strong></td>
                <td class="num" data-sort="<?= $r['avg_minutes'] !== null ? h((string)$r['avg_minutes']) : '' ?>"><?= $r['avg_minutes'] ?? '-' ?></td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    </section>
  </div>
</div>
<?php staffFooter('../'); ?>
