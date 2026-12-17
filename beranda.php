<?php
require_once __DIR__ . '/includes/session.php';
require_once __DIR__ . '/includes/db.php';
require_once __DIR__ . '/includes/portal-layout.php';
$customer = requireLogin();
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['dismiss_profile_reminder'])) {
    requireCsrf();
    $_SESSION['profile_reminder_dismissed'] = (int)$customer['id'];
    header('Location: beranda.php', true, 303);
    exit;
}
$customer = getCustomerById((int)$customer['id']);
if (!$customer) { logoutSession(); header('Location: login.php'); exit; }
$missingProfile = missingCustomerProfileDetails($customer);
runMaintenance();
$activeTicket = getActiveTicketForCustomer((int)$customer['id']);

$statusLabels = [
    'waiting'    => 'Sedang Menunggu',
    'connecting' => 'Menghubungkan',
    'calling'    => 'Dipanggil',
    'serving'    => 'Sedang Dilayani',
];

portalHeader('Beranda', 'beranda', [
    'activeTicket' => $activeTicket,
    'heading'     => false,
    'breadcrumbs' => [['label' => 'Beranda', 'icon' => 'home']],
]);
?>
<div class="stack">
  <div class="page-head greeting">
    <span class="avatar avatar-lg" aria-hidden="true"><?= h(initialOf($customer['name'])) ?></span>
    <div>
      <h1>Halo, <?= h($customer['name']) ?></h1>
      <?php if (($customer['customer_type'] ?? '') === 'pegawai'): ?>
        <?= companyIdentity($customer) ?>
      <?php else: ?>
        <p class="page-sub">NIK / NPWP: <span class="mono"><?= h($customer['nik_npwp']) ?></span></p>
      <?php endif; ?>
    </div>
  </div>

  <?php if ($missingProfile && ($_SESSION['profile_reminder_dismissed'] ?? null) !== (int)$customer['id']): ?>
    <section class="profile-reminder" aria-labelledby="profile-reminder-title">
      <?= icon('user') ?>
      <div>
        <h2 id="profile-reminder-title">Lengkapi data profil</h2>
        <p>Lengkapi atau perbaiki <?= h(implode(', ', $missingProfile)) ?>.</p>
      </div>
      <a class="btn btn-outline btn-sm" href="profil.php#data-profil">Lengkapi Profil</a>
      <form method="post">
        <?= csrfField() ?>
        <button type="submit" class="link-btn" name="dismiss_profile_reminder" value="1" aria-label="Lengkapi profil nanti">Nanti</button>
      </form>
    </section>
  <?php endif; ?>

    <section class="ticket" aria-label="Antrean aktif" data-home-ticket
             data-status="<?= h($activeTicket['status'] ?? '') ?>"<?= $activeTicket ? '' : ' hidden' ?>>
      <div class="ticket-main">
        <div class="ticket-top">
          <span>Antrean aktif Anda</span>
          <div class="btn-group">
            <span class="badge badge-info" data-home-online<?= ($activeTicket['channel'] ?? '') === 'online' ? '' : ' hidden' ?>><?= icon('wifi') ?>Online</span>
            <span class="badge badge-neutral" data-home-offline<?= ($activeTicket['channel'] ?? '') === 'offline' ? '' : ' hidden' ?>><?= icon('building') ?>Offline</span>
            <span data-home-status><?php if ($activeTicket) echo statusBadge($activeTicket['status'], $statusLabels[$activeTicket['status']] ?? $activeTicket['status']); ?></span>
          </div>
        </div>
        <div class="ticket-code" data-home-code><?= h($activeTicket['ticket_code'] ?? '') ?></div>
      </div>
      <div class="ticket-cut" aria-hidden="true"></div>
      <dl class="ticket-meta">
        <div>
          <dt>Jenis layanan</dt>
          <dd data-home-service><?= h($activeTicket['service_name'] ?? '') ?></dd>
        </div>
        <div>
          <dt>Metode</dt>
          <dd data-home-method><?= ($activeTicket['channel'] ?? '') === 'online' ? 'Online' : 'Offline (Loket)' ?></dd>
        </div>
        <div data-home-counter<?= empty($activeTicket['loket']) ? ' hidden' : '' ?>>
          <dt>Loket</dt>
          <dd><?= h($activeTicket['loket'] ?? '') ?></dd>
        </div>
      </dl>
      <div class="ticket-actions">
        <a href="<?= $activeTicket ? 'detail-antrian.php?id=' . (int)$activeTicket['id'] : 'ambil-antrian.php' ?>" class="btn btn-primary" data-home-link>
          <span>Lihat Detail Antrian</span>
          <?= icon('arrow-right') ?>
        </a>
      </div>
    </section>
    <?php foreach ($statusLabels as $status => $label): ?>
      <template data-home-ticket-status="<?= h($status) ?>"><?= statusBadge($status, $label) ?></template>
    <?php endforeach; ?>

  <section aria-labelledby="menu-utama-title">
    <h2 class="section-title" id="menu-utama-title">Menu Utama</h2>
    <div class="tiles">
      <a href="ambil-antrian.php" class="tile">
        <span class="chip-icon"><?= icon('ticket') ?></span>
        <div>
          <strong>Ambil Antrian</strong>
          <small>Pilih layanan online atau offline</small>
        </div>
      </a>
      <a href="layar.php" class="tile">
        <span class="chip-icon"><?= icon('monitor') ?></span>
        <div>
          <strong>Cek Antrean</strong>
          <small>Pantau nomor yang sedang dipanggil</small>
        </div>
      </a>
      <a href="riwayat.php" class="tile">
        <span class="chip-icon"><?= icon('history') ?></span>
        <div>
          <strong>Riwayat Pelayanan</strong>
          <small>Daftar layanan yang telah selesai</small>
        </div>
      </a>
      <a href="profil.php" class="tile">
        <span class="chip-icon"><?= icon('user') ?></span>
        <div>
          <strong>Profil</strong>
          <small>Perbarui data diri dan password</small>
        </div>
      </a>
    </div>
  </section>

  <section class="card" aria-labelledby="panduan-title">
    <div class="card-head">
      <h2 class="card-title" id="panduan-title"><?= icon('info') ?>Panduan Penggunaan</h2>
    </div>
    <ol class="guide">
      <li>
        <div>
          <strong>Pilih jenis layanan dan metode</strong>
          <span>Buka menu Ambil Antrian, pilih layanan pajak yang dibutuhkan, lalu tentukan metode Online atau Offline.</span>
        </div>
      </li>
      <li>
        <div>
          <strong>Pantau giliran Anda secara otomatis</strong>
          <span>Lihat estimasi waktu tunggu dan posisi antrean di halaman Detail Antrian atau layar monitor publik.</span>
        </div>
      </li>
      <li>
        <div>
          <strong>Mulai pelayanan saat giliran tiba</strong>
          <span>Pada metode Online, chat dengan CS terbuka setelah layanan dimulai. Pada metode Offline, segera menuju loket yang dipanggil.</span>
        </div>
      </li>
    </ol>
  </section>
</div>
<?php portalFooter(); ?>
