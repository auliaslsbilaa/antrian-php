<?php
require_once __DIR__ . '/includes/session.php';
require_once __DIR__ . '/includes/db.php';
require_once __DIR__ . '/includes/portal-layout.php';
require_once __DIR__ . '/includes/profile-fields.php';
$customer = requireLogin();
$customer = getCustomerById((int)$customer['id']);
if (!$customer) { logoutSession(); header('Location: login.php'); exit; }
$errors = [];
$validation = validateCustomerProfile($customer);
if (isset($validation['errors']['nik_npwp'])) $errors['nik_npwp'] = $validation['errors']['nik_npwp'];
$employee = ($customer['customer_type'] ?? '') === 'pegawai';
$profile = $customer;

$error = null; $success = null;
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    requireCsrf();
    if (isset($_POST['update_profile'])) {
        foreach (['name', 'phone', 'email', 'company_name', 'job_title', 'manual_region', ...PROFILE_FIELDS] as $key) {
            $profile[$key] = postString($key);
        }
        try {
            updateCustomerProfile((int)$customer['id'], $profile['name'], $profile['phone'], $profile['email'],
                $employee ? $profile['company_name'] : null, $profile['job_title'], $profile);
            $customer = getCustomerById((int)$customer['id']);
            $profile = $customer;
            loginSession($customer);
            $validation = validateCustomerProfile($customer);
            $service = filter_input(INPUT_GET,'service',FILTER_VALIDATE_INT);
            $channel = $_GET['channel'] ?? '';
            if ($validation['is_complete'] && $service && in_array($channel,['online','offline'],true) && getServiceType($service)) {
                $_SESSION['profile_return'] = [$customer['id'],$service,$channel];
                header("Location: ambil-antrian.php?service=$service&channel=$channel",true,303);
                exit;
            }
            $success = $validation['is_complete'] ? PROFILE_SUCCESS : 'Periksa kembali data profil Anda.';
        } catch (IncompleteProfile $e) {
            $errors = $e->validation['errors'];
            $validation = $e->validation;
            $error = $e->getMessage();
        } catch (PDOException $e) {
            error_log($e->getMessage());
            $error = 'Profil belum tersimpan. Coba lagi nanti.';
        } catch (RuntimeException $e) {
            $error = $e->getMessage();
        }
    } elseif (isset($_POST['change_password'])) {
        try {
            if (postString('new_password') !== postString('password_confirm')) throw new RuntimeException('Konfirmasi password baru belum sesuai.');
            changeCustomerPassword((int)$customer['id'], postString('old_password'), postString('new_password'));
            session_regenerate_id(true);
            $success = 'Password berhasil diganti.';
        } catch (PDOException | ValueError $e) {
            error_log($e->getMessage());
            $error = 'Password belum tersimpan. Coba lagi nanti.';
        } catch (RuntimeException $e) {
            $error = $e->getMessage();
        }
    }
}


portalHeader('Profil', 'profil', [
    'back'        => ['beranda.php', 'Beranda'],
    'sub'         => 'Kelola informasi akun dan keamanan password Anda.',
    'breadcrumbs' => [
        ['label' => 'Beranda', 'href' => 'beranda.php', 'icon' => 'home'],
        ['label' => 'Profil'],
    ],
]);
?>
<div class="stack">
  <?php if ($error): ?><div class="alert alert-danger" role="alert"><?= icon('alert') ?><span><?= h($error) ?></span></div><?php endif; ?>
  <?php if ($success): ?><div class="alert alert-success" role="status"><?= icon('check-circle') ?><span><?= h($success) ?></span></div><?php endif; ?>

  <div class="card">
    <div class="profile-head">
      <div class="profile-id">
        <span class="avatar avatar-lg" aria-hidden="true"><?= h(initialOf($customer['name'])) ?></span>
        <div>
          <strong><?= h($customer['name']) ?></strong>
          <?php if ($employee): ?>
            <?= companyIdentity($customer) ?>
          <?php else: ?>
            <span class="muted">NIK / NPWP: <span class="mono"><?= h($customer['nik_npwp']) ?></span></span>
          <?php endif; ?>
        </div>
      </div>
      <a href="logout.php" class="btn btn-danger-outline btn-sm"><?= icon('log-out') ?><span>Keluar</span></a>
    </div>
  </div>

  <div class="split split--even customer-profile">
    <form method="post" class="card" id="data-profil">
      <?= csrfField() ?>
      <input type="hidden" name="update_profile" value="1">
      <div class="card-head">
        <h2 class="card-title"><?= icon('user') ?>Data Wajib Pajak</h2>
      </div>
      <?php profileProgress($validation); ?>
      <p class="field-hint">Pastikan seluruh data yang Anda masukkan benar, lengkap, dan sesuai dengan identitas sebenarnya. Data tersebut akan digunakan untuk keperluan pelayanan.</p>
      <p class="field-hint"><?= PROFILE_REQUIRED ?> Seluruh data profil wajib diisi.</p>
      <h3 class="profile-section">Identitas utama</h3>
      <div class="field">
        <label for="prof_name"><?= $employee ? 'Nama lengkap pegawai (PIC)' : 'Nama lengkap' ?><?= PROFILE_REQUIRED ?></label>
        <input id="prof_name" type="text" name="name" required maxlength="150" placeholder="Sesuai KTP" value="<?= h($profile['name']) ?>">
        <?php profileFieldError($errors,'name'); ?>
      </div>
      <?php genderFields($profile,$errors); ?>
      <?php if (!$employee) profileFieldError($errors,'nik_npwp'); ?>
      <?php if ($employee): ?>
        <h3 class="profile-section">Data perusahaan</h3>
        <div class="field">
          <label for="prof_company">Nama perusahaan / instansi<?= PROFILE_REQUIRED ?></label>
          <input id="prof_company" type="text" name="company_name" required maxlength="150" autocomplete="organization" placeholder="Contoh: PT Maju Bersama" value="<?= h($profile['company_name']) ?>">
          <?php profileFieldError($errors,'company_name'); ?>
        </div>
        <?php companyDateField($profile,$errors); ?>
        <div class="field">
          <label for="prof_job">Jabatan / Bagian<?= PROFILE_REQUIRED ?></label>
          <input id="prof_job" type="text" name="job_title" required maxlength="100" autocomplete="organization-title" placeholder="Contoh: Staf Pajak, Finance, HRD, Direktur" value="<?= h($profile['job_title']) ?>">
          <?php profileFieldError($errors,'job_title'); ?>
        </div>
        <div class="field">
          <label for="prof_npwp">NPWP (hanya baca)</label>
          <input id="prof_npwp" type="text" readonly value="<?= h(formatNpwp($customer['nik_npwp'])) ?>">
          <?php profileFieldError($errors,'nik_npwp'); ?>
        </div>
      <?php endif; ?>
      <div class="field">
        <label for="prof_phone"><?= $employee ? 'Nomor HP / WhatsApp' : 'Nomor kontak' ?><?= PROFILE_REQUIRED ?></label>
        <input id="prof_phone" type="tel" name="phone" required placeholder="081234567890" value="<?= h($profile['phone'] ?? '') ?>">
        <?php profileFieldError($errors,'phone'); ?>
      </div>
      <div class="field">
        <label for="prof_email">Email<?= PROFILE_REQUIRED ?></label>
        <input id="prof_email" type="email" name="email" required maxlength="150" placeholder="<?= $employee ? 'nama@perusahaan.co.id' : 'nama@email.com' ?>" value="<?= h($profile['email'] ?? '') ?>">
        <?php profileFieldError($errors,'email'); ?>
        <small class="field-hint">Gunakan alamat email aktif yang dapat Anda akses.</small>
      </div>
      <?php addressFields($profile, $employee,$errors); ?>
      <button type="submit" class="btn btn-primary">Simpan Perubahan</button>
    </form>

    <div class="stack">
    <form method="post" class="card">
      <?= csrfField() ?>
      <input type="hidden" name="change_password" value="1">
      <div class="card-head">
        <h2 class="card-title"><?= icon('key') ?>Ganti Password</h2>
      </div>
      <div class="field">
        <label for="old_password">Password lama</label>
        <div class="input-wrap input-wrap--pw">
          <?= icon('lock') ?>
          <input id="old_password" type="password" name="old_password" required autocomplete="current-password" placeholder="Kata sandi saat ini">
          <button type="button" class="pw-toggle" data-pw-toggle aria-pressed="false" aria-label="Tampilkan password">
            <?= icon('eye', 'ic-show') ?><?= icon('eye-off', 'ic-hide') ?>
          </button>
        </div>
      </div>
      <div class="field">
        <label for="new_password">Password baru</label>
        <div class="input-wrap input-wrap--pw">
          <?= icon('lock') ?>
          <input id="new_password" type="password" name="new_password" required minlength="8" autocomplete="new-password" placeholder="Minimal 8 karakter" aria-describedby="prof-pw-hint">
          <button type="button" class="pw-toggle" data-pw-toggle aria-pressed="false" aria-label="Tampilkan password">
            <?= icon('eye', 'ic-show') ?><?= icon('eye-off', 'ic-hide') ?>
          </button>
        </div>
      </div>
      <?php passwordMeter('prof-pw-hint'); confirmPasswordField('prof_confirm','password_confirm','Konfirmasi password baru'); ?>
      <button type="submit" class="btn btn-outline">Ganti Password</button>
    </form>
      <section class="card portal-notify-settings" id="notifikasi" aria-labelledby="notificationTitle">
        <div class="card-head">
          <h2 class="card-title" id="notificationTitle"><?= icon('bell') ?>Notifikasi</h2>
        </div>
        <div class="portal-notify-settings-body">
          <div>
            <strong class="portal-notify-permission" data-notify-state>Memeriksa izin browser</strong>
            <p data-notify-hint></p>
          </div>
          <div class="portal-notify-actions">
            <button type="button" class="btn btn-primary btn-sm" data-notify-enable hidden>Aktifkan</button>
            <button type="button" class="btn btn-outline btn-sm" data-notify-test>Tes notifikasi</button>
          </div>
        </div>
        <label class="portal-notify-sound"><input type="checkbox" data-notify-sound checked> Suara pemberitahuan di portal</label>
        <p class="portal-notify-result" data-notify-result role="status"></p>
      </section>
    </div>
  </div>
</div>
<?php portalFooter(
    '<script src="' . h(assetUrl('assets/form-validation.js')) . '"></script>'
    . '<script src="' . h(assetUrl('assets/wilayah.js')) . '"></script>'
); ?>
