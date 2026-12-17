<?php
require_once __DIR__ . '/ui.php';
require_once __DIR__ . '/profile-fields.php';

// Kerangka autentikasi petugas (Admin & CS): kanvas biru solid modern + ilustrasi 3D dashboard operasional + elevated white sheet.
// Terpisah sepenuhnya dari slider pengunjung (renderCustomerAuthSlider).
// Pemakaian: authHeader('Masuk Petugas', 'staff', $hasError);  ...isi form...  authFooter();
function authHeader(string $title, string $variant = 'staff', bool $hasError = false): void {
?>
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= h($title) ?> - Pelayanan Pajak</title>
<?= faviconLink() ?>
<link rel="stylesheet" href="<?= h(assetUrl('style.css')) ?>">
<link rel="preload" as="image" type="image/webp" media="(min-width: 1024px)"
      href="<?= h(assetUrl('assets/img/staff-login-3d.webp')) ?>" fetchpriority="high">
</head>
<body class="staff-portal-body">
<a class="skip-link" href="#main">Lewati ke konten</a>

<div class="staff-portal">
  <!-- Ornamen diagonal solid transparan halus di latar biru -->
  <div class="staff-portal-bg" aria-hidden="true">
    <span class="sp-geo sp-geo--1"></span>
    <span class="sp-geo sp-geo--2"></span>
    <span class="sp-geo sp-geo--3"></span>
  </div>

  <div class="staff-portal-grid">
    <!-- KIRI: Identitas Brand, Headline Operasional & Ilustrasi 3D Clay -->
    <section class="staff-showcase" data-tilt-zone aria-label="Informasi portal petugas">
      <div class="staff-showcase-top">
        <a class="staff-brand staff-ent staff-ent--1" href="staff-login.php">
          <span class="staff-brand-icon"><?= icon('shield') ?></span>
          <span class="staff-brand-text">
            <strong>Pelayanan Pajak</strong>
            <small>Sistem Antrian Operasional</small>
          </span>
        </a>

        <div class="staff-hero-copy">
          <div class="staff-ent staff-ent--2">
            <h1>Portal Operasional Layanan</h1>
            <p>Kelola antrean loket, sesi online CS, dan monitoring layanan harian secara terpadu.</p>
          </div>
        </div>
      </div>

      <!-- Ilustrasi 3D Clay transparan tanpa background di atas kanvas navy -->
      <figure class="staff-3d-stage staff-ent staff-ent--4">
        <div class="staff-3d-tilt" data-tilt-target>
          <img class="staff-3d-img" src="<?= h(assetUrl('assets/img/staff-login-3d.webp')) ?>" width="1100" height="934"
               alt="Ilustrasi 3D dashboard antrean dan pelayanan pajak" decoding="async">
        </div>
      </figure>
    </section>

    <!-- KANAN: Elevated White Rounded Sheet Card -->
    <main class="staff-sheet-col" id="main">
      <div class="staff-sheet staff-ent staff-ent--5<?= $hasError ? ' is-shake' : '' ?>">
        <div class="staff-sheet-inner">
          <div class="staff-sheet-brand">
            <span class="staff-sheet-logo"><?= icon('shield') ?></span>
            <span class="staff-sheet-brand-name">Pelayanan Pajak</span>
          </div>
<?php }

function authFooter(): void { ?>
          <div class="staff-sheet-foot">
            <p class="staff-sheet-note"><?= icon('lock') ?><span>Akses terbatas petugas internal. Pendaftaran mandiri tidak tersedia.</span></p>
            <div class="staff-sheet-links">
              <a href="layar.php">Layar Antrean</a>
            </div>
          </div>
        </div>
      </div>
    </main>
  </div>
</div>
<script src="<?= h(assetUrl('assets/ui.js')) ?>"></script>
</body>
</html>
<?php }

function customerAuthType(): string {
    $type = $_POST['account_type'] ?? $_GET['type'] ?? 'perorangan';
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && !in_array($type, ['pegawai', 'perorangan'], true)) {
        http_response_code(400);
        exit('Jenis akun tidak valid. Pilih Perorangan atau Pegawai Perusahaan.');
    }
    return $type === 'pegawai' ? 'pegawai' : 'perorangan';
}

function authTypeSwitch(string $mode, bool $employee): void { ?>
  <nav class="auth-types" aria-label="Jenis akun pengunjung">
    <a href="<?= h($mode) ?>.php" data-auth-type="perorangan"<?= !$employee ? ' aria-current="page"' : '' ?>><?= icon('user') ?>Perorangan</a>
    <a href="<?= h($mode) ?>.php?type=pegawai" data-auth-type="pegawai"<?= $employee ? ' aria-current="page"' : '' ?>><?= icon('building') ?>Pegawai Perusahaan</a>
  </nav>
  <p class="auth-purpose" data-employee-note<?= $employee ? '' : ' hidden' ?>>Untuk pegawai yang mengurus pajak perusahaan.</p>
<?php }

function employeeAuthForm(string $mode, bool $visible, bool $restore): void {
    $register = $mode === 'register';
    $prefix = $register ? 'emp_reg_' : 'emp_login_';
    $old = static fn(string $key): string => $restore ? h(postString($key)) : '';
?>
  <form method="post" action="<?= h($mode) ?>.php?type=pegawai" class="employee-form" data-account="pegawai"<?= $visible ? '' : ' hidden' ?>>
    <?= csrfField() ?>
    <input type="hidden" name="account_type" value="pegawai">
    <?php if ($register): ?>
      <input hidden type="text" name="website" tabindex="-1" autocomplete="off">
      <div class="field">
        <label for="emp_reg_name">Nama lengkap pegawai (PIC)</label>
        <div class="input-wrap"><?= icon('user') ?>
          <input id="emp_reg_name" name="name" type="text" required maxlength="150" autocomplete="name" placeholder="Sesuai KTP" value="<?= $old('name') ?>">
        </div>
      </div>
      <div class="field">
        <label for="emp_reg_company">Nama perusahaan / instansi</label>
        <div class="input-wrap"><?= icon('building') ?>
          <input id="emp_reg_company" name="company_name" type="text" required maxlength="150" autocomplete="organization" placeholder="Contoh: PT Maju Bersama" value="<?= $old('company_name') ?>">
        </div>
      </div>
      <div class="employee-pair">
        <div class="field">
          <label for="emp_reg_job">Jabatan / Bagian <span>(dapat dilengkapi di profil)</span></label>
          <input id="emp_reg_job" name="job_title" type="text" maxlength="100" autocomplete="organization-title" placeholder="Contoh: Staf Pajak / Finance" value="<?= $old('job_title') ?>">
        </div>
        <div class="field">
          <label for="emp_reg_phone">Nomor HP / WhatsApp</label>
          <input id="emp_reg_phone" name="phone" type="tel" required autocomplete="tel" placeholder="081234567890" value="<?= $old('phone') ?>">
        </div>
      </div>
    <?php endif; ?>
    <div class="field">
      <label for="<?= $prefix ?>npwp">NPWP Perusahaan / Pegawai</label>
      <div class="input-wrap"><?= icon('id-card') ?>
        <input id="<?= $prefix ?>npwp" name="npwp" type="text" required inputmode="numeric" autocomplete="username"
               placeholder="01.234.567.8-901.000" aria-describedby="<?= $prefix ?>hint" value="<?= !$register && $visible && isset($_SESSION['registered']) ? h(formatNpwp($_SESSION['registered']['identity'])) : $old('npwp') ?>">
      </div>
      <p class="field-hint" id="<?= $prefix ?>hint">15 atau 16 digit NPWP. Tanda titik dan strip diatur otomatis.</p>
    </div>
    <div class="<?= $register ? 'employee-pair' : 'employee-password' ?>">
      <?php foreach ($register ? ['password', 'password_confirm'] : ['password'] as $key): ?>
        <div class="field">
          <label for="<?= $prefix . $key ?>"><?= $key === 'password' ? 'Password' : 'Konfirmasi password' ?></label>
          <div class="input-wrap input-wrap--pw">
            <?php if (!$register) echo icon('lock'); ?>
            <input id="<?= $prefix . $key ?>" name="<?= $key ?>" type="password" required
                   <?= $register ? 'minlength="8" autocomplete="new-password" aria-describedby="emp-password-hint" placeholder="' . ($key === 'password' ? 'Minimal 8 karakter' : 'Ulangi kata sandi baru') . '"' : 'autocomplete="current-password" placeholder="Kata sandi akun Anda"' ?>>
            <button type="button" class="pw-toggle" data-pw-toggle aria-pressed="false" aria-label="Tampilkan password" aria-controls="<?= $prefix . $key ?>">
              <?= icon('eye', 'ic-show') ?><?= icon('eye-off', 'ic-hide') ?>
            </button>
          </div>
        </div>
      <?php endforeach; ?>
    </div>
    <?php if ($register) passwordMeter('emp-password-hint'); ?>
    <button type="submit" class="btn btn-primary btn-block btn-lg"><?= $register ? 'Daftar' : 'Masuk' ?> sebagai Pegawai</button>
    <?php if ($register): ?><p class="auth-profile-note">Alamat dan detail profil bisa dilengkapi di menu Profil setelah masuk.</p><?php endif; ?>
  </form>
<?php }

// Antarmuka split-screen interaktif Login <-> Register pengunjung dengan:
// - Animasi slider mulus (gambar KIRI saat Login -> meluncur ke KANAN saat Register)
// - Organic SVG wave divider yang beradaptasi mulus di sisi pertemuan panel
// - Elemen dekoratif floating 3D-clay / mural ringan berbasis GPU
// Semua form tetap mengirim POST langsung ke login.php / register.php dengan CSRF & field name asli.
function renderCustomerAuthSlider(string $initialMode = 'login', ?string $loginError = null, ?string $registerError = null): void {
    $isRegister = $initialMode === 'register';
    $title = $isRegister ? 'Daftar' : 'Masuk';
    $employee = customerAuthType() === 'pegawai';
    $query = $employee ? '?type=pegawai' : '';
    $loginNik = !$employee && !$isRegister ? postString('nik_npwp') : '';
    $registered = $_SESSION['registered'] ?? null;
    if ($isRegister || $_SERVER['REQUEST_METHOD'] !== 'GET' || ($registered['type'] ?? '') !== customerAuthType()) {
        unset($_SESSION['registered']);
        $registered = null;
    } elseif (!$employee) $loginNik = $registered['identity'];
    $regName  = !$employee && $isRegister ? postString('name') : '';
    $regNik   = !$employee && $isRegister ? postString('nik_npwp') : '';
    $regPhone = !$employee && $isRegister ? postString('phone') : '';
?>
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= h($title) ?> - Pelayanan Pajak</title>
<?= faviconLink() ?>
<link rel="stylesheet" href="<?= h(assetUrl('style.css')) ?>">
<style media="(min-width: 1024px)">@view-transition { navigation: auto; }</style>
<style media="(max-width: 1023.98px)">/* Selaras dengan portal pengunjung setelah masuk. */
@view-transition { navigation: none; }
</style>
</head>
<body class="auth-slider-body">
<a class="skip-link" href="#main">Lewati ke konten</a>

<div class="auth-slider<?= $isRegister ? ' is-register' : '' ?>" data-auth-slider data-type="<?= $employee ? 'pegawai' : 'perorangan' ?>" data-mode="<?= $isRegister ? 'register' : 'login' ?>">
  <!-- Header visual & tab mobile (< 900px) dengan organic bottom wave + floating badges -->
  <div class="auth-mobile-top">
    <div class="auth-mobile-bg" aria-hidden="true">
      <span class="floater-orb floater-orb--m1"></span>
      <span class="floater-orb floater-orb--m2"></span>
      <span class="floater-pill floater-pill--m1"><?= icon('ticket') ?><span>A-012</span></span>
      <span class="floater-badge floater-badge--m2"><?= icon('check') ?></span>
    </div>
    <div class="auth-mobile-head">
      <a class="brand" href="login.php">
        <span class="brand-mark"><?= icon('ticket') ?></span>
        <span class="brand-text">Pelayanan Pajak<small>Layanan antrean</small></span>
      </a>
    </div>
    <figure class="auth-mobile-figure">
      <img src="assets/img/hero-clay.jpg" width="1200" height="896" alt="" decoding="async">
    </figure>
    <div class="auth-mode-tabs" role="tablist" aria-label="Pilih mode autentikasi">
      <span class="auth-mode-indicator" aria-hidden="true"></span>
      <a href="login.php<?= $query ?>" role="tab" class="auth-mode-tab<?= !$isRegister ? ' is-active' : '' ?>"
         aria-selected="<?= !$isRegister ? 'true' : 'false' ?>" data-auth-switch="login">Masuk</a>
      <a href="register.php<?= $query ?>" role="tab" class="auth-mode-tab<?= $isRegister ? ' is-active' : '' ?>"
         aria-selected="<?= $isRegister ? 'true' : 'false' ?>" data-auth-switch="register">Daftar</a>
    </div>
    <svg class="auth-mobile-wave" viewBox="0 0 1440 72" preserveAspectRatio="none" aria-hidden="true">
      <path d="M0,26 C260,72 520,2 820,44 C1090,80 1280,18 1440,38 L1440,72 L0,72 Z" fill="#FFFFFF"/>
    </svg>
  </div>

  <!-- Panel Form (Desktop: 2 kolom sejajar di bawah visual overlay; Mobile: transisi slide bersih) -->
  <main class="auth-panes" id="main">
    <!-- Slot KIRI desktop: Form Daftar -->
    <section class="auth-pane auth-pane--register<?= $isRegister ? ' is-active' : '' ?>"
             data-auth-pane="register" aria-label="Formulir pendaftaran"<?= !$isRegister ? ' aria-hidden="true" inert' : '' ?>>
      <div class="auth-card<?= $registerError ? ' is-shake' : '' ?>">
        <span class="auth-eyebrow"><?= icon('user') ?>Pengunjung baru</span>
        <h1>Buat akun</h1>
        <?php authTypeSwitch('register', $employee); ?>

        <?php if ($registerError): ?>
          <div class="alert alert-danger auth-alert" role="alert"><?= icon('alert') ?><span><?= h($registerError) ?></span></div>
        <?php endif; ?>

        <?php employeeAuthForm('register', $employee, $employee && $isRegister); ?>
        <form method="post" action="register.php" autocomplete="off" data-account="perorangan"<?= $employee ? ' hidden' : '' ?>>
          <?= csrfField() ?>
          <input type="hidden" name="account_type" value="perorangan">
          <input hidden type="text" name="website" tabindex="-1" autocomplete="off">
          <div class="field">
            <label for="reg_name">Nama lengkap</label>
            <div class="input-wrap">
              <?= icon('user') ?>
              <input id="reg_name" type="text" name="name" required autocomplete="off" placeholder="Sesuai KTP" value="<?= h($regName) ?>">
            </div>
          </div>
          <div class="field">
            <label for="reg_nik_npwp">NIK / NPWP</label>
            <div class="input-wrap">
              <?= icon('id-card') ?>
              <input id="reg_nik_npwp" type="text" name="nik_npwp" required inputmode="numeric" placeholder="16 digit NIK atau 15–16 digit NPWP" autocomplete="off" aria-describedby="reg-nik-hint" value="<?= h($regNik) ?>">
            </div>
            <p class="field-hint" id="reg-nik-hint">Masukkan 16 digit NIK atau 15–16 digit NPWP (hanya angka).</p>
          </div>
          <div class="field">
            <label for="reg_phone">Nomor kontak</label>
            <div class="input-wrap">
              <?= icon('phone') ?>
              <input id="reg_phone" type="tel" name="phone" required placeholder="081234567890" autocomplete="off" value="<?= h($regPhone) ?>">
            </div>
          </div>
          <div class="field">
            <label for="reg_password">Password</label>
            <div class="input-wrap input-wrap--pw">
              <?= icon('lock') ?>
              <input id="reg_password" type="password" name="password" required minlength="8" autocomplete="new-password" placeholder="Minimal 8 karakter" aria-describedby="reg-pw-hint">
              <button type="button" class="pw-toggle" data-pw-toggle aria-pressed="false" aria-label="Tampilkan password">
                <?= icon('eye', 'ic-show') ?><?= icon('eye-off', 'ic-hide') ?>
              </button>
            </div>
          </div>
          <?php confirmPasswordField('reg_confirm','password_confirm','Konfirmasi password'); passwordMeter('reg-pw-hint'); ?>
          <button type="submit" class="btn btn-primary btn-block btn-lg">Daftar Sekarang</button>
          <p class="auth-profile-note">Alamat dan detail profil bisa dilengkapi di menu Profil setelah masuk.</p>
        </form>
        <p class="auth-switch">Sudah punya akun? <a href="login.php<?= $query ?>" data-auth-switch="login">Masuk di sini</a></p>
      </div>
    </section>

    <!-- Slot KANAN desktop: Form Masuk -->
    <section class="auth-pane auth-pane--login<?= !$isRegister ? ' is-active' : '' ?>"
             data-auth-pane="login" aria-label="Formulir masuk"<?= $isRegister ? ' aria-hidden="true" inert' : '' ?>>
      <div class="auth-card<?= $loginError ? ' is-shake' : '' ?>">
        <span class="auth-eyebrow"><?= icon('log-in') ?>Portal pengunjung</span>
        <h1>Selamat datang</h1>
        <?php authTypeSwitch('login', $employee); ?>

        <?php if ($registered): ?>
          <div class="alert alert-success auth-alert" role="status"><?= icon('check-circle') ?><span>Pendaftaran berhasil. Masuk dengan <?= $employee ? 'NPWP' : 'NIK/NPWP' ?> dan password yang baru Anda daftarkan.</span></div>
        <?php endif; ?>
        <?php if ($loginError): ?>
          <div class="alert alert-danger auth-alert" role="alert"><?= icon('alert') ?><span><?= h($loginError) ?></span></div>
        <?php endif; ?>

        <?php employeeAuthForm('login', $employee, $employee && !$isRegister); ?>
        <?php unset($_SESSION['registered']); ?>
        <form method="post" action="login.php" class="stagger" data-account="perorangan"<?= $employee ? ' hidden' : '' ?>>
          <?= csrfField() ?>
          <input type="hidden" name="account_type" value="perorangan">
          <div class="field">
            <label for="login_nik_npwp">NIK / NPWP</label>
            <div class="input-wrap">
              <?= icon('id-card') ?>
              <input id="login_nik_npwp" type="text" name="nik_npwp" required inputmode="numeric" placeholder="16 digit NIK atau 15–16 digit NPWP" aria-describedby="login-nik-hint" autocomplete="username" value="<?= h($loginNik) ?>">
            </div>
            <p class="field-hint" id="login-nik-hint">Masukkan 16 digit NIK atau 15–16 digit NPWP (hanya angka).</p>
          </div>
          <div class="field">
            <label for="login_password">Password</label>
            <div class="input-wrap input-wrap--pw">
              <?= icon('lock') ?>
              <input id="login_password" type="password" name="password" required placeholder="Kata sandi akun Anda" autocomplete="current-password">
              <button type="button" class="pw-toggle" data-pw-toggle aria-pressed="false" aria-label="Tampilkan password">
                <?= icon('eye', 'ic-show') ?><?= icon('eye-off', 'ic-hide') ?>
              </button>
            </div>
          </div>
          <button type="submit" class="btn btn-primary btn-block btn-lg">Masuk</button>
        </form>
        <p class="auth-switch">Belum punya akun? <a href="register.php<?= $query ?>" data-auth-switch="register">Daftar di sini</a></p>
        <p class="auth-alt-link"><a href="layar.php">Layar antrean</a></p>
      </div>
    </section>
  </main>

  <!-- Panel Visual Sliding Desktop (>= 900px) dengan Organic Liquid Wave & Floating 3D-Clay Elements -->
  <aside class="auth-visual" aria-label="Ilustrasi dan navigasi autentikasi">
    <!-- Lapisan latar geometris -->
    <div class="auth-visual-bg" aria-hidden="true">
      <svg class="auth-decor" viewBox="0 0 600 800" fill="none" preserveAspectRatio="xMidYMid slice">
        <circle cx="510" cy="110" r="185" stroke="currentColor" stroke-width="1.5"/>
        <circle cx="510" cy="110" r="115" stroke="currentColor" stroke-width="1.5"/>
        <circle cx="80" cy="690" r="200" stroke="currentColor" stroke-width="1.5"/>
        <circle cx="80" cy="690" r="125" stroke="currentColor" stroke-width="1.5"/>
      </svg>
      <span class="floater-orb floater-orb--1"></span>
      <span class="floater-orb floater-orb--2"></span>
      <span class="floater-ring floater-ring--1"></span>
    </div>

    <!-- Organic SVG Wave Divider berlapis untuk efek liquid suction kiri <-> kanan -->
    <svg class="auth-wave auth-wave--right" viewBox="0 0 72 900" preserveAspectRatio="none" aria-hidden="true">
      <path class="auth-wave-trail" d="M0,0 L34,0 C74,140 16,290 54,450 C82,610 18,765 44,900 L0,900 Z" fill="#C4DCFD"/>
      <path class="auth-wave-main" d="M0,0 L26,0 C62,135 8,285 42,450 C74,615 10,760 34,900 L0,900 Z" fill="#D6E7FD"/>
      <path class="auth-wave-stroke" d="M26,0 C62,135 8,285 42,450 C74,615 10,760 34,900" fill="none" stroke="#B7D2F8" stroke-width="2"/>
    </svg>
    <svg class="auth-wave auth-wave--left" viewBox="0 0 72 900" preserveAspectRatio="none" aria-hidden="true">
      <path class="auth-wave-trail" d="M72,0 L38,0 C-2,140 56,290 18,450 C-10,610 54,765 28,900 L72,900 Z" fill="#C4DCFD"/>
      <path class="auth-wave-main" d="M72,0 L46,0 C10,135 64,285 30,450 C-2,615 62,760 38,900 L72,900 Z" fill="#D6E7FD"/>
      <path class="auth-wave-stroke" d="M46,0 C10,135 64,285 30,450 C-2,615 62,760 38,900" fill="none" stroke="#B7D2F8" stroke-width="2"/>
    </svg>

    <div class="auth-visual-top">
      <a class="brand" href="login.php">
        <span class="brand-mark"><?= icon('ticket') ?></span>
        <span class="brand-text">Pelayanan Pajak<small>Layanan antrean</small></span>
      </a>
    </div>

    <div class="auth-visual-media">
      <img src="assets/img/auth-clay.jpg" width="896" height="1200" alt="Ilustrasi antrean layanan pajak digital" decoding="async">
    </div>

    <!-- Elemen floating 3D-clay di depan bidang ilustrasi dengan wrapper inertia terpisah -->
    <div class="auth-floaters" aria-hidden="true">
      <div class="floater-inertia floater-inertia--ticket">
        <div class="floater-card floater-card--ticket">
          <span class="floater-ic"><?= icon('ticket') ?></span>
          <div>
            <strong>A-042</strong>
            <small>Antrean aktif</small>
          </div>
        </div>
      </div>

      <div class="floater-inertia floater-inertia--clock">
        <div class="floater-card floater-card--clock">
          <span class="floater-ic floater-ic--info"><?= icon('clock') ?></span>
          <div>
            <strong>~3 mnt</strong>
            <small>Estimasi tunggu</small>
          </div>
        </div>
      </div>

      <div class="floater-inertia floater-inertia--check">
        <div class="floater-badge floater-badge--check">
          <?= icon('check') ?>
        </div>
      </div>

      <div class="floater-inertia floater-inertia--monitor">
        <div class="floater-badge floater-badge--monitor">
          <?= icon('monitor') ?>
        </div>
      </div>
    </div>

    <div class="auth-visual-copy">
      <div class="auth-copy-slot auth-copy-slot--login" aria-hidden="<?= $isRegister ? 'true' : 'false' ?>">
        <strong>Ambil nomor, pantau giliran</strong>
        <p>Belum punya akun? Daftar sekarang untuk mengambil antrean online maupun loket tanpa antre panjang.</p>
        <a href="register.php<?= $query ?>" class="btn btn-primary" data-auth-switch="register"<?= $isRegister ? ' tabindex="-1"' : '' ?>>
          <span>Daftar Akun</span><?= icon('arrow-right') ?>
        </a>
      </div>
      <div class="auth-copy-slot auth-copy-slot--register" aria-hidden="<?= $isRegister ? 'false' : 'true' ?>">
        <strong>Sudah terdaftar sebelumnya?</strong>
        <p>Masuk dengan akun Anda untuk melihat antrean aktif dan riwayat layanan.</p>
        <a href="login.php<?= $query ?>" class="btn btn-primary" data-auth-switch="login"<?= !$isRegister ? ' tabindex="-1"' : '' ?>>
          <?= icon('arrow-left') ?><span>Masuk Sekarang</span>
        </a>
      </div>
    </div>
  </aside>
</div>

<script src="<?= h(assetUrl('assets/ui.js')) ?>"></script>
<script src="<?= h(assetUrl('assets/form-validation.js')) ?>"></script>
</body>
</html>
<?php }
