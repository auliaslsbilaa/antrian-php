<?php
require_once __DIR__ . '/ui.php';
require_once __DIR__ . '/live.php';
require_once __DIR__ . '/db.php';
// Kerangka halaman Customer (setelah login). Pemakaian:
//   portalHeader('Judul', 'menu-aktif', ['back' => ['beranda.php', 'Beranda'], 'sub' => '...']);  ...isi...  portalFooter($extraScript);
// Opsi: back [url,label] | sub | heading=false (halaman menulis <h1> sendiri) | head (HTML tambahan di <head>) | breadcrumbs (array)
function portalHeader(string $title, string $active, array $o = []): void {
    $c = currentCustomer();
    $activeNavTicket = array_key_exists('activeTicket', $o)
        ? $o['activeTicket']
        : ($c ? getActiveTicketSummaryForCustomer((int)$c['id']) : null);
    $heading = $o['heading'] ?? true;
    $breadcrumbs = $o['breadcrumbs'] ?? (
        $active === 'beranda'
            ? [['label' => 'Beranda', 'icon' => 'home']]
            : [['label' => 'Beranda', 'href' => 'beranda.php', 'icon' => 'home'], ['label' => $title]]
    );
?>
<!DOCTYPE html>
<html lang="id" class="portal-customer">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<meta name="portal-app-base" content="./">
<title><?= h($title) ?> - Pelayanan Pajak</title>
<?= faviconLink() ?>
<script>try{if(localStorage.getItem('antrian:sidebar')==='collapsed')document.documentElement.classList.add('sidebar-collapsed');}catch(e){}</script>
<link rel="stylesheet" href="<?= h(assetUrl('style.css')) ?>">
<style media="(min-width: 1024px)">@view-transition { navigation: auto; }</style>
<style media="(max-width: 1023.98px)">/* Indikator dock menangani transisi antarhalaman mobile. */
@view-transition { navigation: none; }
</style>
<?= $o['head'] ?? '' ?>
</head>
<body>
<a class="skip-link" href="#main">Lewati ke konten</a>
<div class="shell shell--customer">
  <?php include __DIR__ . '/nav.php'; ?>
  <div class="shell-main">
    <header class="topbar">
      <div class="topbar-left">
        <a class="brand" href="beranda.php">
          <span class="brand-mark"><?= icon('ticket') ?></span>
          <span class="brand-text">Pelayanan Pajak</span>
        </a>
        <button type="button" class="sidebar-collapse-btn" data-sidebar-collapse aria-controls="shellNav" aria-expanded="true" aria-label="Ciutkan sidebar">
          <?= icon('panel-left-close', 'ic-collapse') ?><?= icon('panel-left-open', 'ic-expand') ?>
        </button>
        <div class="topbar-context">
          <?= renderBreadcrumb($breadcrumbs) ?>
        </div>
      </div>

      <?php if ($c): ?>
      <div class="topbar-right">
        <div class="dropdown">
          <button type="button" class="topbar-user" data-dropdown-toggle aria-haspopup="menu" aria-expanded="false" aria-label="Menu akun <?= h($c['name']) ?>">
            <span class="avatar" aria-hidden="true"><?= h(initialOf($c['name'])) ?></span>
            <span class="topbar-user-meta">
              <strong><?= h($c['name']) ?></strong>
              <small>Pengunjung</small>
            </span>
            <?= icon('chevron-down', 'ic-chev') ?>
          </button>
          <div class="dropdown-menu" role="menu">
            <div class="dropdown-head">
              <strong><?= h($c['name']) ?></strong>
              <small><?= h(($c['customer_type'] ?? '') === 'pegawai' ? 'NPWP ' . formatNpwp($c['nik_npwp']) : ($c['nik_npwp'] ?? 'Pengunjung')) ?></small>
            </div>
            <a class="dropdown-item" role="menuitem" href="profil.php"><?= icon('user') ?><span>Profil Saya</span></a>
            <a class="dropdown-item" role="menuitem" href="layar.php"><?= icon('monitor') ?><span>Layar Antrean</span></a>
            <div class="dropdown-sep" role="separator"></div>
            <a class="dropdown-item dropdown-item--danger" role="menuitem" href="logout.php"><?= icon('log-out') ?><span>Keluar</span></a>
          </div>
        </div>
      </div>
      <?php endif; ?>
    </header>

    <main class="content" id="main">
      <aside class="portal-notify-banner" id="notifyBanner" aria-labelledby="notifyBannerTitle" hidden>
        <span class="portal-notify-icon"><?= icon('bell') ?></span>
        <div class="portal-notify-copy">
          <strong id="notifyBannerTitle"></strong>
          <p data-notify-hint></p>
        </div>
        <div class="portal-notify-actions">
          <button type="button" class="btn btn-primary btn-sm" data-notify-enable>Aktifkan</button>
          <a class="btn btn-outline btn-sm" data-notify-settings href="profil.php#notifikasi">Pengaturan</a>
          <button type="button" class="btn btn-ghost btn-sm" data-notify-dismiss>Nanti</button>
        </div>
      </aside>
      <?php if ($heading): ?>
      <div class="page-head">
        <?php if (!empty($o['back'])): ?><a class="back-link" href="<?= h($o['back'][0]) ?>"><?= icon('arrow-left') ?><?= h($o['back'][1]) ?></a><?php endif; ?>
        <h1><?= h($title) ?></h1>
        <?php if (!empty($o['sub'])): ?><p class="page-sub"><?= h($o['sub']) ?></p><?php endif; ?>
      </div>
      <?php endif; ?>
<?php }

function portalFooter(string $extraScript = ''): void { ?>
    </main>
  </div>
</div>
<script src="<?= h(assetUrl('assets/app.js')) ?>"></script>
<script src="<?= h(assetUrl('assets/ui.js')) ?>"></script>
<script src="<?= h(assetUrl('assets/custom-controls.js')) ?>"></script>
<script src="<?= h(assetUrl('assets/datatable.js')) ?>"></script>
<?php if ($customer = currentCustomer()) echo liveScripts('customer', '', (int)$customer['id']); ?>
<?= $extraScript ?>
</body>
</html>
<?php }
