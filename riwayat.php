<?php
require_once __DIR__ . '/includes/session.php';
require_once __DIR__ . '/includes/db.php';
require_once __DIR__ . '/includes/portal-layout.php';
$customer = requireLogin();
$history = getTicketHistory((int)$customer['id']);
$timeColumns = [
    'taken_at' => ['Waktu Ambil', 'Ambil Antrian'],
    'doc_at' => ['Unggah Dokumen', 'Unggah Dokumen'],
    'started_at' => ['Mulai Dilayani', 'Mulai Dilayani'],
    'completed_at' => ['Waktu Selesai', 'Waktu Selesai'],
];
$months = ['Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des'];

portalHeader('Riwayat Pelayanan', 'riwayat', [
    'back'        => ['beranda.php', 'Beranda'],
    'sub'         => 'Daftar pelayanan pajak yang telah Anda selesaikan.',
    'breadcrumbs' => [
        ['label' => 'Beranda', 'href' => 'beranda.php', 'icon' => 'home'],
        ['label' => 'Riwayat Pelayanan'],
    ],
]);
?>
  <div class="card card-flush history-table">
    <div class="card-head">
      <h2 class="card-title" id="historyTableTitle"><?= icon('history') ?>Riwayat Selesai</h2>
      <span class="badge badge-neutral"><?= count($history) ?> layanan</span>
    </div>
    <div class="table-wrap">
      <table class="tbl" role="table" aria-labelledby="historyTableTitle" data-table="true" data-mobile-layout="card"
             data-scroll-columns="true" data-empty-text="Belum ada riwayat pelayanan."
             data-no-results-text="Tidak ada riwayat yang cocok."
             data-search-placeholder="Cari nomor, layanan, CS…">
        <thead role="rowgroup">
          <tr role="row">
            <th scope="col" role="columnheader" data-sort-type="queue">Nomor</th>
            <th scope="col" role="columnheader">Layanan</th>
            <th scope="col" role="columnheader" data-quick-filter="Online|Offline">Metode</th>
            <th scope="col" role="columnheader">Petugas CS</th>
            <?php foreach ($timeColumns as $key => [$heading]): ?>
              <th scope="col" role="columnheader" data-sort-type="number" class="history-time-head"
                  data-sort-asc-label="<?= h($heading) ?> (terlama)"
                  data-sort-desc-label="<?= h($heading) ?> (terbaru)"<?= $key === 'completed_at' ? ' data-sort-default="desc"' : '' ?>><?= h($heading) ?></th>
            <?php endforeach; ?>
            <th scope="col" role="columnheader">Status</th>
          </tr>
        </thead>
        <tbody role="rowgroup">
          <?php if (!$history): ?>
            <tr><td colspan="9" class="empty-row dt-empty-cell"><div class="dt-empty-box">
              <p>Belum ada riwayat pelayanan.</p>
            </div></td></tr>
          <?php endif; ?>
          <?php foreach ($history as $row): ?>
            <?php
              $online = $row['channel'] === 'online';
              $method = $online ? 'Online' : 'Offline';
            ?>
            <tr role="row">
              <td role="cell" data-card-role="code"><strong class="mono"><?= h($row['ticket_code']) ?></strong></td>
              <td role="cell" data-card-role="title"><?= h($row['service_name']) ?></td>
              <td role="cell" data-card-role="badge" data-filter-value="<?= h($method) ?>" data-sort="<?= h($method) ?>">
                <span class="badge <?= $online ? 'badge-info' : 'badge-neutral' ?>">
                  <?= h($method) ?>
                </span>
              </td>
              <td role="cell" class="history-staff-cell" data-card-role="meta" data-label="Petugas CS" data-sort="<?= h($row['cs_name'] ?? '') ?>">
                <span class="history-staff">
                  <?php if ($row['cs_name']): ?><span class="avatar history-initial" aria-hidden="true"><?= h(initialOf($row['cs_name'])) ?></span><?php endif; ?>
                  <span><?= h($row['cs_name'] ?: '-') ?></span>
                </span>
              </td>
              <?php foreach ($timeColumns as $key => [, $label]): ?>
                <?php
                $timestamp = $key === 'doc_at' && !$online ? null : ($row[$key] ?? null);
                $time = $timestamp ? new DateTimeImmutable($timestamp) : null;
                $missing = $key !== 'doc_at' ? 'Waktu belum tercatat'
                    : ($online ? 'Tidak ada dokumen diunggah' : 'Waktu unggah tidak ditampilkan untuk layanan offline');
                ?>
                <td role="cell" class="history-time-cell" data-card-role="meta" data-label="<?= h($label) ?>"
                    data-sort="<?= $time ? (int)$time->getTimestamp() : 0 ?>">
                  <?php if ($time): ?>
                    <time class="history-time" datetime="<?= h($time->format(DATE_ATOM)) ?>">
                      <span class="history-date"><?= h($time->format('d') . ' ' . $months[(int)$time->format('n') - 1] . ' ' . $time->format('Y')) ?></span>
                      <span class="history-hour"><?= h($time->format('H:i')) ?></span>
                    </time>
                  <?php else: ?>
                    <span class="muted" aria-label="<?= h($missing) ?>" title="<?= h($missing) ?>">—</span>
                  <?php endif; ?>
                </td>
              <?php endforeach; ?>
              <td role="cell" class="history-status"><?= statusBadge('done', 'Selesai') ?></td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  </div>
<?php portalFooter(); ?>
