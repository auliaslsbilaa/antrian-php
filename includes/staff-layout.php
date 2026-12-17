<?php
require_once __DIR__ . '/ui.php';
require_once __DIR__ . '/live.php';
// Kerangka halaman CS & Admin: satu kerangka bersama, menu mengikuti peran. Pemakaian:
//   staffHeader('Judul', $staff, 'menu-aktif', '../');  ...isi...  staffFooter('../', $extraScript);
function staffMenu(string $role): array {
    return $role === 'admin'
        ? ['dashboard' => ['index.php', 'Dashboard', 'dashboard'], 'kategori' => ['kategori.php', 'Kategori', 'folder'], 'layanan' => ['layanan.php', 'Jenis Layanan', 'list'],
           'batas' => ['batas-waktu.php', 'Batas Waktu Pelayanan', 'clock'],
           'cs' => ['cs.php', 'Data CS', 'users'], 'antrian' => ['antrian.php', 'Riwayat Antrian', 'history'],
           'laporan' => ['laporan.php', 'Laporan', 'chart']]
        : ['dashboard' => ['index.php', 'Dashboard', 'dashboard'], 'riwayat' => ['riwayat.php', 'Riwayat Layanan', 'history']];
}

function staffHeader(string $title, array $staff, string $active, string $base = '../', array $breadcrumbs = []): void {
    $isAdmin = $staff['role'] === 'admin';
    $roleLabel = $isAdmin ? 'Admin' : 'Customer Service';
    $roleShort = $isAdmin ? 'Admin' : 'CS';
    $roleIcon = $isAdmin ? 'shield' : 'headset';
    $dir = $base . ($isAdmin ? 'admin/' : 'cs/'); // tautan menu selalu mengarah ke folder perannya, dari halaman mana pun
    if (!$breadcrumbs) {
        $breadcrumbs = $active === 'dashboard'
            ? [['label' => $roleShort, 'icon' => $roleIcon], ['label' => 'Dashboard']]
            : [['label' => $roleShort, 'href' => $dir . 'index.php', 'icon' => $roleIcon], ['label' => $title]];
    }
    $menu = staffMenu($staff['role']);
    $groups = $isAdmin
        ? [
            'Utama'     => array_intersect_key($menu, ['dashboard' => true]),
            'Referensi' => array_intersect_key($menu, ['kategori' => true, 'layanan' => true, 'batas' => true]),
            'Manajemen' => array_diff_key($menu, ['dashboard' => true, 'kategori' => true, 'layanan' => true, 'batas' => true]),
          ]
        : ['Operasional' => $menu];
?>
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= h($title) ?> - Pelayanan Pajak</title>
<?= faviconLink($base) ?>
<style>/* Aktifkan transisi dari halaman masuk sebelum stylesheet selesai dimuat. */
@view-transition { navigation: auto; }
</style>
<script>try{if(localStorage.getItem('antrian:sidebar')==='collapsed')document.documentElement.classList.add('sidebar-collapsed');}catch(e){}</script>
<link rel="stylesheet" href="<?= h(assetUrl('style.css', $base)) ?>">
</head>
<body class="staff-body">
<a class="skip-link" href="#main">Lewati ke konten</a>
<div class="shell shell--staff">
  <nav class="shell-nav" id="shellNav" aria-label="Menu <?= h($roleLabel) ?>">
    <div class="nav-head">
      <a class="brand" href="<?= $dir ?>index.php">
        <span class="brand-mark"><?= icon($isAdmin ? 'shield' : 'headset') ?></span>
        <span class="brand-text">Pelayanan Pajak<small><?= h($roleLabel) ?></small></span>
      </a>
      <button type="button" class="drawer-close" aria-label="Tutup menu"><?= icon('x') ?></button>
    </div>

    <div class="nav-sections">
      <?php foreach ($groups as $groupTitle => $items): ?>
        <div>
          <div class="nav-group-label"><?= h($groupTitle) ?></div>
          <ul class="nav-list">
            <?php foreach ($items as $key => [$href, $label, $ic]): ?>
              <li>
                <a class="nav-link<?= $active === $key ? ' is-active' : '' ?>"
                   href="<?= $dir . $href ?>"
                   data-tooltip="<?= h($label) ?>"<?= $active === $key ? ' aria-current="page"' : '' ?>>
                  <?= icon($ic) ?><span><?= h($label) ?></span>
                </a>
              </li>
            <?php endforeach; ?>
          </ul>
        </div>
      <?php endforeach; ?>
    </div>

    <div class="nav-foot">
      <div class="nav-user">
        <span class="avatar"><?= h(initialOf($staff['name'])) ?></span>
        <span class="nav-user-text"><strong><?= h($staff['name']) ?></strong><small><?= h($roleLabel) ?></small></span>
      </div>
      <a class="nav-link<?= $title === 'Ganti Password' ? ' is-active' : '' ?>" href="<?= $base ?>staff-password.php" data-tooltip="Ganti password">
        <?= icon('key') ?><span>Ganti password</span>
      </a>
      <a class="nav-link" href="<?= $base ?>staff-logout.php" data-tooltip="Keluar">
        <?= icon('log-out') ?><span>Keluar</span>
      </a>
    </div>
  </nav>
  <div class="nav-backdrop"></div>

  <div class="shell-main">
    <header class="topbar">
      <div class="topbar-left">
        <button type="button" class="menu-toggle" aria-label="Buka menu" aria-controls="shellNav" aria-expanded="false"><?= icon('menu') ?></button>
        <button type="button" class="sidebar-collapse-btn" data-sidebar-collapse aria-controls="shellNav" aria-expanded="true" aria-label="Ciutkan sidebar">
          <?= icon('panel-left-close', 'ic-collapse') ?><?= icon('panel-left-open', 'ic-expand') ?>
        </button>
        <div class="topbar-context">
          <?= renderBreadcrumb($breadcrumbs) ?>
        </div>
      </div>

      <div class="topbar-right">
        <div class="dropdown">
          <button type="button" class="topbar-user" data-dropdown-toggle aria-haspopup="menu" aria-expanded="false" aria-label="Menu akun <?= h($staff['name']) ?>">
            <span class="avatar" aria-hidden="true"><?= h(initialOf($staff['name'])) ?></span>
            <span class="topbar-user-meta">
              <strong><?= h($staff['name']) ?></strong>
              <small><?= h($roleLabel) ?></small>
            </span>
            <?= icon('chevron-down', 'ic-chev') ?>
          </button>
          <div class="dropdown-menu" role="menu">
            <div class="dropdown-head">
              <strong><?= h($staff['name']) ?></strong>
              <small><?= h($roleLabel) ?><?= !empty($staff['username']) ? ' &middot; ' . h($staff['username']) : '' ?></small>
            </div>
            <a class="dropdown-item" role="menuitem" href="<?= $base ?>staff-password.php"><?= icon('key') ?><span>Ganti password</span></a>
            <div class="dropdown-sep" role="separator"></div>
            <a class="dropdown-item dropdown-item--danger" role="menuitem" href="<?= $base ?>staff-logout.php"><?= icon('log-out') ?><span>Keluar</span></a>
          </div>
        </div>
      </div>
    </header>

    <main class="content" id="main">
      <div class="page-head"><h1><?= h($title) ?></h1></div>
<?php }

function staffFooter(string $base = '../', string $extraScript = ''): void { ?>
    </main>
  </div>
</div>
<script src="<?= h(assetUrl('assets/app.js', $base)) ?>"></script>
<script src="<?= h(assetUrl('assets/ui.js', $base)) ?>"></script>
<script src="<?= h(assetUrl('assets/custom-controls.js', $base)) ?>"></script>
<script src="<?= h(assetUrl('assets/datatable.js', $base)) ?>"></script>
<?php $st = currentStaff(); if ($st && $st['role'] === 'cs') echo liveScripts('cs', $base); // notifikasi global CS ?>
<?= $extraScript ?>
</body>
</html>
<?php }
