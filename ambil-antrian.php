<?php
require_once __DIR__ . '/includes/session.php';
require_once __DIR__ . '/includes/db.php';
require_once __DIR__ . '/includes/portal-layout.php';
require_once __DIR__ . '/includes/service-templates.php';
$customer = requireLogin();

// data terbaru dari database (bukan hanya dari sesi)
require_once __DIR__ . '/includes/profile-fields.php';
$customer = getCustomerById((int)$customer['id']);
if (!$customer) { logoutSession(); header('Location: login.php'); exit; }
$serviceTypeId = (int)($_POST['service_type_id'] ?? $_GET['service'] ?? 0);
$channel = $_POST['channel'] ?? $_GET['channel'] ?? 'offline';
$activeTicket = getActiveTicketForCustomer((int)$customer['id']);
$error = null;
if ($_SERVER['REQUEST_METHOD'] === 'POST' && !$activeTicket) {
    requireCsrf();
    if (!isset($_POST['service_type_id'],$_POST['channel']) || !in_array($channel,['online','offline'],true) || $serviceTypeId <= 0) {
        $error = 'Pilih jenis layanan dan metode terlebih dahulu.';
    } else {
        try {
            $ticket = ambilNomor((int)$customer['id'], $channel, $serviceTypeId);
            header('Location: detail-antrian.php?id=' . $ticket['id'],true,303);
            exit;
        } catch (IncompleteProfile $e) {
            $_SESSION['blocked_profile'] = [$customer['id'],$serviceTypeId,$channel];
            header("Location: ambil-antrian.php?service=$serviceTypeId&channel=$channel",true,303);
            exit;
        } catch (PDOException $e) {
            error_log($e->getMessage());
            $error = 'Gagal mengambil nomor. Coba lagi.';
        } catch (RuntimeException $e) {
            $error = $e->getMessage();
        }
    }
}
$channel = $channel === 'online' ? 'online' : 'offline';
$context = [$customer['id'],$serviceTypeId,$channel];
$blocked = ($_SESSION['blocked_profile'] ?? null) === $context;
$returned = ($_SESSION['profile_return'] ?? null) === $context;
unset($_SESSION['blocked_profile'], $_SESSION['profile_return']);
$validation = $blocked || $returned ? validateCustomerProfile($customer) : null;
$selectedService = $serviceTypeId ? getServiceType($serviceTypeId) : null;
$serviceTypes = getServiceTypes();
$serviceGroups = getServiceTypesGrouped();

// Langkah pemilihan: 1) kategori (PBB/BPHTB/PAD)  2) daftar layanan dalam kategori  3) metode pelayanan
$groupsById = [];
foreach ($serviceGroups as $g) $groupsById[(int)$g['id']] = $g;
$categoryId = $selectedService ? (int)($selectedService['category_id'] ?? 0) : (int)($_GET['category'] ?? -1);
$selectedGroup = $groupsById[$categoryId] ?? null;   // null -> tampilkan daftar kategori
$waiting = getWaitingCounts();
$csOnline = countActiveCs('online');
$csOffline = countActiveCs('offline');


$catHref = 'ambil-antrian.php?category=' . (int)$categoryId;
if ($selectedService) {
    $hdr = [
        'back' => [$selectedGroup ? $catHref : 'ambil-antrian.php', 'Ubah layanan'],
        'sub'  => 'Pilih metode pelayanan untuk ' . $selectedService['name'] . '.',
        'breadcrumbs' => array_values(array_filter([
            ['label' => 'Beranda', 'href' => 'beranda.php', 'icon' => 'home'],
            ['label' => 'Ambil Antrian', 'href' => 'ambil-antrian.php'],
            $selectedGroup ? ['label' => $selectedGroup['name'], 'href' => $catHref] : null,
            ['label' => $selectedService['name']],
        ])),
    ];
} elseif ($selectedGroup) {
    $hdr = [
        'back' => ['ambil-antrian.php', 'Kategori'],
        'sub'  => 'Pilih layanan ' . $selectedGroup['name'] . ' yang Anda butuhkan.',
        'breadcrumbs' => [
            ['label' => 'Beranda', 'href' => 'beranda.php', 'icon' => 'home'],
            ['label' => 'Ambil Antrian', 'href' => 'ambil-antrian.php'],
            ['label' => $selectedGroup['name']],
        ],
    ];
} else {
    $hdr = [
        'back' => ['beranda.php', 'Beranda'],
        'sub'  => 'Pilih kategori layanan pajak yang Anda butuhkan.',
        'breadcrumbs' => [
            ['label' => 'Beranda', 'href' => 'beranda.php', 'icon' => 'home'],
            ['label' => 'Ambil Antrian'],
        ],
    ];
}
portalHeader('Ambil Antrian', 'antrian', $hdr + ['activeTicket' => $activeTicket]);
?>
<div class="stack narrow-md">
  <?php if ($error): ?>
    <div class="alert alert-danger" role="alert"><?= icon('alert') ?><span><?= h($error) ?></span></div>
  <?php endif; ?>

  <?php if ($returned && $validation['is_complete']): ?>
    <div class="alert alert-success" role="status"><?= icon('check-circle') ?><span><?= PROFILE_SUCCESS ?></span></div>
  <?php endif; ?>
  <?php if ($blocked && !$validation['is_complete'] && !$activeTicket && $selectedService): ?>
    <section class="card profile-warning" id="profile-warning">
      <div class="profile-warning-title"><?= icon('alert') ?>
        <h2 class="modal-title" id="profile-warning-title"><?= $customer['customer_type'] === 'pegawai' ? 'Profil Pegawai Belum Lengkap' : 'Profil Anda Belum Lengkap' ?></h2>
      </div>
      <p class="modal-text">Sebelum mengambil nomor antrean, lengkapi seluruh data <?= $customer['customer_type'] === 'pegawai' ? 'pribadi dan perusahaan' : 'profil' ?> sesuai dengan identitas Anda.</p>
      <?php profileProgress($validation); ?>
      <?php foreach (['missing_fields'=>'Data yang perlu dilengkapi','invalid_fields'=>'Data yang perlu diperbaiki'] as $key=>$title): ?>
        <?php if ($validation[$key]): ?>
          <strong><?= $title ?></strong>
          <ul><?php foreach ($validation[$key] as $label): ?><li><?= h($label) ?></li><?php endforeach; ?></ul>
        <?php endif; ?>
      <?php endforeach; ?>
      <?php if (isset($validation['errors']['nik_npwp'])): ?><p><?= h($validation['errors']['nik_npwp']) ?></p><?php endif; ?>
      <div class="modal-actions">
        <a href="#queue-submit" class="btn btn-outline" id="profile-back">Kembali</a>
        <a class="btn btn-primary" href="profil.php?service=<?= $serviceTypeId ?>&amp;channel=<?= $channel ?>">Lengkapi Profil</a>
      </div>
    </section>
  <?php endif; ?>
  <?php if ($activeTicket): ?>
    <div class="card empty">
      <?= icon('ticket') ?>
      <strong>Anda masih punya antrean aktif (<?= h($activeTicket['ticket_code']) ?>)</strong>
      <p>Satu akun hanya dapat memiliki satu nomor antrean aktif dalam satu waktu.</p>
      <a href="detail-antrian.php?id=<?= $activeTicket['id'] ?>" class="btn btn-primary">
        <span>Lihat Detail Antrian</span>
        <?= icon('arrow-right') ?>
      </a>
    </div>

  <?php elseif (!$selectedService): ?>
    <?php if (!$serviceGroups): ?>
      <h2 class="section-title">Pilih Kategori Layanan</h2>
      <div class="card empty">
        <?= icon('list') ?>
        <strong>Belum ada jenis layanan</strong>
        <p>Belum ada jenis layanan yang tersedia saat ini.</p>
      </div>

    <?php elseif (!$selectedGroup): ?>
      <h2 class="section-title">Pilih Kategori Layanan</h2>
      <div class="stack">
        <?php foreach ($serviceGroups as $g): ?>
          <a href="?category=<?= (int)$g['id'] ?>" class="row-card">
            <span class="chip-icon"><?= icon($g['icon'] ?: 'folder') ?></span>
            <div class="main">
              <div class="name"><?= h($g['name']) ?></div>
              <div class="desc"><?= count($g['services']) ?> layanan tersedia</div>
            </div>
            <span class="trail" aria-hidden="true"><?= icon('chevron-right') ?></span>
          </a>
        <?php endforeach; ?>
      </div>

    <?php else: ?>
      <h2 class="section-title">Layanan <?= h($selectedGroup['name']) ?></h2>
      <div class="stack">
        <?php foreach ($selectedGroup['services'] as $s): ?>
          <a href="?service=<?= $s['id'] ?>" class="row-card">
            <span class="chip-icon"><?= icon($s['icon'] ?: ($s['category_icon'] ?: 'list')) ?></span>
            <div class="main">
              <div class="name"><?= h($s['name']) ?></div>
              <?php if (!empty($s['description'])): ?><div class="desc"><?= h($s['description']) ?></div><?php endif; ?>
            </div>
            <span class="trail" aria-hidden="true"><?= icon('chevron-right') ?></span>
          </a>
        <?php endforeach; ?>
      </div>
    <?php endif; ?>

  <?php else: ?>
    <div class="row-card">
      <span class="chip-icon"><?= icon($selectedService['icon'] ?: ($selectedService['category_icon'] ?: 'list')) ?></span>
      <div class="main">
        <?php if (!empty($selectedService['category_name'])): ?><div class="desc"><?= h($selectedService['category_name']) ?></div><?php endif; ?>
        <div class="name"><?= h($selectedService['name']) ?></div>
        <?php if (!empty($selectedService['description'])): ?><div class="desc"><?= h($selectedService['description']) ?></div><?php endif; ?>
      </div>
      <a href="<?= h($selectedGroup ? $catHref : 'ambil-antrian.php') ?>" class="btn btn-ghost btn-sm">Ubah</a>
    </div>

    <?php foreach (serviceTemplates($selectedService['category_name'] ?? '', $selectedService['name']) as $file): ?>
      <section class="card service-form">
        <div class="service-form-main">
          <span class="chip-icon"><?= icon('file-text') ?></span>
          <div>
            <div class="muted">Dokumen Persyaratan</div>
            <h2><?= h($file['title']) ?></h2>
            <p><?= h($file['description']) ?></p>
            <?php if ($file['available']): ?>
              <div class="service-form-meta">
                <span class="badge badge-info"><?= h(strtoupper($file['extension'])) ?></span>
                <span class="badge badge-neutral"><?= h($file['size_formatted']) ?></span>
                <span><?= h($file['filename']) ?></span>
              </div>
            <?php endif; ?>
          </div>
          <div class="service-form-actions">
            <?php if ($file['available']): ?>
              <a class="btn btn-secondary" href="<?= h($file['download_url']) ?>" download data-download-template>
                <?= icon('download') ?><span>Unduh Formulir</span>
              </a>
              <?php if ($file['preview_url']): ?>
                <a class="btn btn-ghost" href="<?= h($file['preview_url']) ?>" target="_blank" rel="noopener noreferrer">
                  <?= icon('eye') ?>Pratinjau
                </a>
              <?php endif; ?>
            <?php else: ?>
              <button type="button" class="btn btn-secondary" disabled><?= icon('download') ?>Unduh Formulir</button>
            <?php endif; ?>
          </div>
        </div>
        <div class="service-form-tip" role="status">
          <?= icon('info') ?>
          <?php if ($file['available']): ?>
            <span data-form-tip="offline">Cetak dan isi formulir, lalu bawa ke loket bersama dokumen pendukung saat nomor Anda dipanggil.</span>
            <span data-form-tip="online" hidden>Isi formulir, lalu unggah hasil pindai atau foto di Detail Antrian setelah mengambil nomor.</span>
          <?php else: ?>
            <span>Berkas formulir sedang disiapkan oleh petugas.</span>
          <?php endif; ?>
        </div>
      </section>
    <?php endforeach; ?>

    <h2 class="section-title">Pilih Metode Pelayanan</h2>
    <form method="post" class="stack">
      <?= csrfField() ?>
      <input type="hidden" name="service_type_id" value="<?= $selectedService['id'] ?>">

      <label class="choice" id="opt-offline">
        <div class="choice-body">
          <span class="chip-icon"><?= icon('building') ?></span>
          <div>
            <div class="name">Datang langsung (offline)</div>
            <div class="desc">Ambil nomor, dipanggil di loket lokasi</div>
            <div class="choice-meta">
              <span class="badge badge-neutral"><?= $waiting['offline'] ?> menunggu</span>
              <span class="badge <?= $csOffline > 0 ? 'badge-success' : 'badge-neutral' ?>"><?= $csOffline ?> CS bertugas</span>
            </div>
          </div>
        </div>
        <input type="radio" name="channel" value="offline" <?= $channel === 'offline' ? 'checked' : '' ?> onclick="selectChannel('offline')">
      </label>

      <label class="choice" id="opt-online">
        <div class="choice-body">
          <span class="chip-icon"><?= icon('wifi') ?></span>
          <div>
            <div class="name">Online</div>
            <div class="desc">Terhubung langsung dengan CS secara real-time</div>
            <div class="choice-meta">
              <span class="badge badge-neutral"><?= $waiting['online'] ?> menunggu</span>
              <span class="badge <?= $csOnline > 0 ? 'badge-success' : 'badge-neutral' ?>"><?= $csOnline ?> CS bertugas</span>
            </div>
          </div>
        </div>
        <input type="radio" name="channel" value="online" <?= $channel === 'online' ? 'checked' : '' ?> onclick="selectChannel('online')">
      </label>

      <?php if (ENFORCE_JAM_OPERASIONAL): ?>
        <div class="alert alert-info">
          <?= icon('clock') ?>
          <span>Jam operasional pengambilan nomor: <strong><?= JAM_BUKA ?> &ndash; <?= JAM_TUTUP ?></strong>.</span>
        </div>
      <?php endif; ?>

      <button type="submit" id="queue-submit" class="btn btn-primary btn-lg btn-block">
        <?= icon('ticket') ?>
        <span>Ambil Nomor</span>
      </button>
    </form>
  <?php endif; ?>
</div>

<?php
$extra = '';
if ($selectedService && !$activeTicket) {
    ob_start(); ?>
<script>
  function selectChannel(v) {
    document.getElementById('opt-offline').classList.toggle('checked', v === 'offline');
    document.getElementById('opt-online').classList.toggle('checked', v === 'online');
  }
  selectChannel(document.querySelector('[name=channel]:checked').value);
  const warning = document.getElementById('profile-warning');
  if (warning && window.HTMLDialogElement) {
    const dialog = document.createElement('dialog');
    dialog.className = 'modal profile-dialog';
    dialog.setAttribute('aria-labelledby','profile-warning-title');
    document.body.append(dialog);
    dialog.append(warning);
    const back = document.getElementById('profile-back');
    back.addEventListener('click', event => { event.preventDefault(); dialog.close(); });
    dialog.addEventListener('close', () => document.getElementById('queue-submit').focus());
    dialog.showModal();
    back.focus({preventScroll:true});
  }
</script>
<?php
    $extra = ob_get_clean();
}
portalFooter($extra);
?>
