<?php
require_once __DIR__ . '/includes/session.php';
require_once __DIR__ . '/includes/db.php';
require_once __DIR__ . '/includes/auth-layout.php';

$s = currentStaff();
if ($s) { header('Location: ' . ($s['role'] === 'admin' ? 'admin/index.php' : 'cs/index.php')); exit; }

$error = null;
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    requireCsrf();
    try {
        $staff = authenticateStaff($_POST['username'] ?? '', $_POST['password'] ?? '');
        staffLoginSession($staff);
        header('Location: ' . ($staff['role'] === 'admin' ? 'admin/index.php' : 'cs/index.php'));
        exit;
    } catch (Throwable $e) {
        $error = $e->getMessage();
    }
}
authHeader('Masuk Petugas', 'staff', (bool)$error);
?>
          <div class="staff-sheet-head">
            <h2>Masuk Petugas</h2>
            <p class="page-sub">Khusus Admin dan Customer Service terdaftar.</p>
          </div>

          <?php if ($error): ?>
            <div class="alert alert-danger auth-alert" role="alert"><?= icon('alert') ?><span><?= h($error) ?></span></div>
          <?php endif; ?>

          <form method="post" autocomplete="off" class="staff-sheet-form stagger">
            <?= csrfField() ?>
            <div class="field staff-field">
              <label for="username">Username</label>
              <div class="input-wrap">
                <?= icon('user') ?>
                <input id="username" type="text" name="username" required autofocus placeholder="Username petugas" value="<?= h($_POST['username'] ?? '') ?>">
              </div>
            </div>
            <div class="field staff-field">
              <label for="password">Password</label>
              <div class="input-wrap input-wrap--pw">
                <?= icon('lock') ?>
                <input id="password" type="password" name="password" required placeholder="Kata sandi akun Anda" autocomplete="current-password">
                <button type="button" class="pw-toggle" data-pw-toggle aria-pressed="false" aria-label="Tampilkan password">
                  <?= icon('eye', 'ic-show') ?><?= icon('eye-off', 'ic-hide') ?>
                </button>
              </div>
            </div>
            <button type="submit" class="btn btn-primary staff-cta btn-block btn-lg">
              <span>Masuk</span><?= icon('arrow-right', 'ic-slide') ?>
            </button>
          </form>
<?php authFooter(); ?>
