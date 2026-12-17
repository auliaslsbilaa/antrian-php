<?php
require_once __DIR__ . '/includes/session.php';
require_once __DIR__ . '/includes/db.php';
require_once __DIR__ . '/includes/staff-layout.php';

$staff = currentStaff();
if (!$staff) { header('Location: staff-login.php'); exit; }

$error = $success = null;
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    requireCsrf();
    try {
        changeStaffPassword($staff['id'], $_POST['old_password'] ?? '', $_POST['new_password'] ?? '');
        $success = 'Password berhasil diganti.';
    } catch (Throwable $e) {
        $error = $e->getMessage();
    }
}

$isAdmin = $staff['role'] === 'admin';
staffHeader('Ganti Password', $staff, '', '', [
    ['label' => $isAdmin ? 'Admin' : 'CS', 'href' => ($isAdmin ? 'admin/' : 'cs/') . 'index.php', 'icon' => $isAdmin ? 'shield' : 'headset'],
    ['label' => 'Ganti Password'],
]);
?>
<div class="staff-pw-stage">
  <div class="staff-portal-bg" aria-hidden="true">
    <span class="sp-geo sp-geo--1"></span>
    <span class="sp-geo sp-geo--2"></span>
  </div>

  <div class="staff-pw-grid">
    <!-- Kiri: Panel Informasi Keamanan & Ilustrasi 3D Clay -->
    <section class="staff-pw-aside" data-tilt-zone aria-label="Informasi keamanan akun">
      <span class="staff-pw-role-pill staff-ent staff-ent--1">
        <span class="scene-live-dot" aria-hidden="true"></span>
        <span><?= h($isAdmin ? 'Admin' : 'Customer Service') ?> &middot; <?= h($staff['username'] ?? $staff['name']) ?></span>
      </span>

      <div class="staff-hero-copy">
        <div class="staff-ent staff-ent--2">
          <h2>Keamanan Akun Petugas</h2>
          <p>Perbarui password secara berkala untuk menjaga integritas akses operasional dan data pelayanan.</p>
        </div>
        <a href="<?= $staff['role'] === 'admin' ? 'admin' : 'cs' ?>/index.php" class="staff-portal-link staff-ent staff-ent--3">
          <?= icon('arrow-left', 'ic-slide-left') ?>
          <span>Kembali ke Dashboard</span>
        </a>
      </div>

      <figure class="staff-3d-stage staff-3d-stage--pw staff-ent staff-ent--4">
        <div class="staff-3d-tilt" data-tilt-target>
          <img class="staff-3d-img" src="<?= h(assetUrl('assets/img/staff-login-3d.webp')) ?>" width="1100" height="934"
               alt="Ilustrasi 3D keamanan dan portal operasional layanan pajak" decoding="async">
        </div>
      </figure>
    </section>

    <!-- Kanan: Elevated White Sheet Card -->
    <div class="staff-sheet staff-sheet--embedded staff-ent staff-ent--5<?= $error ? ' is-shake' : '' ?>">
      <div class="staff-sheet-inner">
        <div class="staff-sheet-brand">
          <span class="staff-sheet-logo"><?= icon('key') ?></span>
          <span class="staff-sheet-brand-name">Keamanan Akun</span>
        </div>

        <div class="staff-sheet-head">
          <h2>Ganti Password</h2>
          <p class="page-sub">Kata sandi saat ini dan tentukan password baru.</p>
        </div>

        <?php if ($error): ?><div class="alert alert-danger auth-alert" role="alert"><?= icon('alert') ?><span><?= h($error) ?></span></div><?php endif; ?>
        <?php if ($success): ?><div class="alert alert-success auth-alert" role="status"><?= icon('check-circle') ?><span><?= h($success) ?></span></div><?php endif; ?>

        <form method="post" class="staff-sheet-form stagger">
          <?= csrfField() ?>
          <div class="field staff-field">
            <label for="staff_old_pw">Password lama</label>
            <div class="input-wrap input-wrap--pw">
              <?= icon('lock') ?>
              <input id="staff_old_pw" type="password" name="old_password" required placeholder="Kata sandi saat ini" autocomplete="current-password">
              <button type="button" class="pw-toggle" data-pw-toggle aria-pressed="false" aria-label="Tampilkan password">
                <?= icon('eye', 'ic-show') ?><?= icon('eye-off', 'ic-hide') ?>
              </button>
            </div>
          </div>
          <div class="field staff-field">
            <label for="staff_new_pw">Password baru</label>
            <div class="input-wrap input-wrap--pw">
              <?= icon('key') ?>
              <input id="staff_new_pw" type="password" name="new_password" required minlength="6" placeholder="Minimal 6 karakter" autocomplete="new-password" aria-describedby="staff-pw-hint">
              <button type="button" class="pw-toggle" data-pw-toggle aria-pressed="false" aria-label="Tampilkan password">
                <?= icon('eye', 'ic-show') ?><?= icon('eye-off', 'ic-hide') ?>
              </button>
            </div>
            <p class="field-hint" id="staff-pw-hint">Minimal 6 karakter.</p>
          </div>
          <button type="submit" class="btn btn-primary staff-cta btn-block btn-lg">
            <?= icon('check') ?><span>Simpan Password</span>
          </button>
        </form>
      </div>
    </div>
  </div>
</div>
<?php staffFooter(''); ?>
