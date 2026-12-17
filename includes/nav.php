<?php
// Navigasi Customer. Satu markup, dua tampilan (diatur CSS):
//   >=1024px  sidebar tetap/collapsible di kiri  |  <1024px  bottom bar (nyaman untuk jempol)
// Dipanggil oleh portalHeader() dengan $active = 'beranda' | 'antrian' | 'riwayat' | 'profil'
$active = $active ?? '';
$customerNow = $c;
$queueStatus = $activeNavTicket['status'] ?? '';
$queueTicketId = in_array($queueStatus, ACTIVE_STATUSES, true) ? (int)$activeNavTicket['id'] : 0;
$queueStatusLabel = $queueTicketId ? ticketStatusMeta($queueStatus)[0] : '';
$queueHref = $queueTicketId ? 'detail-antrian.php?id=' . $queueTicketId : 'ambil-antrian.php';
$items = [
    'beranda' => ['beranda.php',       'home',     'Beranda',       false],
    'antrian' => [$queueHref,          'ticket',   'Antrian',       false],
    'riwayat' => ['riwayat.php',       'history',  'Riwayat',       false],
    'profil'  => ['profil.php',        'user',     'Profil',        false],
    'layar'   => ['layar.php',         'monitor',  'Layar Antrean', true], // hanya tampil di sidebar desktop
];
$activeIndex = array_search($active, array_keys($items), true);
?>
<nav class="shell-nav" id="shellNav" aria-label="Menu utama" data-portal-dock
     style="--dock-index: <?= (int)$activeIndex ?>">
  <div class="nav-head">
    <a class="brand" href="beranda.php">
      <span class="brand-mark"><?= icon('ticket') ?></span>
      <span class="brand-text">Pelayanan Pajak<small>Layanan antrean</small></span>
    </a>
  </div>
  <div class="nav-sections">
    <div>
      <div class="nav-group-label">Menu Utama</div>
      <ul class="nav-list">
        <?php foreach ($items as $key => [$href, $ic, $label, $extra]): ?>
          <li<?= $extra ? ' class="nav-extra"' : '' ?>>
            <a class="nav-link<?= $active === $key ? ' is-active' : '' ?>"
                href="<?= h($href) ?>"
                aria-label="<?= h($label) ?>"
                <?php if (!$extra): ?>data-dock-tab="<?= h($key) ?>"<?php endif; ?>
                <?php if ($key === 'antrian'): ?>data-queue-link data-ticket-id="<?= $queueTicketId ?>" aria-describedby="portalQueueStatus"<?php endif; ?>
                data-tooltip="<?= h($label) ?>"<?= $active === $key ? ' aria-current="page"' : '' ?>>
              <?= icon($ic) ?>
              <?php if ($key === 'antrian'): ?>
              <span class="portal-queue-badge" data-queue-badge data-tone="<?= h($queueStatus) ?>" aria-hidden="true"<?= $queueTicketId ? '' : ' hidden' ?>></span>
              <?php endif; ?>
              <span><?= h($label) ?></span>
            </a>
          </li>
        <?php endforeach; ?>
      </ul>
      <span class="visually-hidden" id="portalQueueStatus" role="status"><?= h($queueStatusLabel) ?></span>
    </div>
  </div>
  <?php if ($customerNow): ?>
  <div class="nav-foot">
    <div class="nav-user">
      <span class="avatar"><?= h(initialOf($customerNow['name'])) ?></span>
      <span class="nav-user-text"><strong><?= h($customerNow['name']) ?></strong><small>Pengunjung</small></span>
    </div>
    <a class="nav-link" href="logout.php" data-tooltip="Keluar"><?= icon('log-out') ?><span>Keluar</span></a>
  </div>
  <?php endif; ?>
</nav>
