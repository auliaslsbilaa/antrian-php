<?php
require_once __DIR__ . '/includes/session.php';
require_once __DIR__ . '/includes/db.php';
require_once __DIR__ . '/includes/portal-layout.php';
require_once __DIR__ . '/includes/service-templates.php';
require_once __DIR__ . '/includes/file-upload.php';
$customer = requireLogin();

runMaintenance();
$ticketId = (int)($_GET['id'] ?? 0);
$ticket = $ticketId ? getTicketDetail($ticketId) : null;

if (!$ticket || (int)$ticket['customer_id'] !== (int)$customer['id']) {
    header('Location: beranda.php');
    exit;
}

// Upload melebihi post_max_size: PHP mengosongkan $_POST & $_FILES (token CSRF ikut hilang)
if (uploadExceededPostLimit()) {
    $_SESSION['doc_flash'] = ['err' => [postLimitMessage()], 'ok' => 0];
    header('Location: detail-antrian.php?id=' . $ticketId);
    exit;
}

// Dokumen persyaratan: unggah (banyak file sekaligus, jumlah tidak dibatasi) & hapus
if ($_SERVER['REQUEST_METHOD'] === 'POST' && (isset($_POST['upload']) || isset($_POST['hapus_dokumen']))) {
    requireCsrf();
    if (isset($_POST['hapus_dokumen'])) {
        $flash = ['err' => [], 'ok' => 0];
        if (!deleteTicketDocument((int)$_POST['hapus_dokumen'], (int)$customer['id'])) {
            $flash['err'][] = 'Dokumen tidak dapat dihapus.';
        }
    } else {
        $flash = processDocumentUploads($_FILES['dokumen'] ?? null, $ticketId, (int)$customer['id'], 'customer');
        if ($flash['ok']) runMaintenance();   // dokumen pertama masuk -> langsung coba pasangkan ke CS yang tersedia
    }
    $_SESSION['doc_flash'] = $flash;
    header('Location: detail-antrian.php?id=' . $ticketId);
    exit;
}
$docFlash = $_SESSION['doc_flash'] ?? null;
unset($_SESSION['doc_flash']);

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['batalkan'])) {
    requireCsrf();
    batalkanTiket($ticketId, (int)$customer['id']);
    header('Location: beranda.php');
    exit;
}

$st = $ticket['status'];
$isOnline = $ticket['channel'] === 'online';
$statusLabel = [
    'waiting' => 'Menunggu', 'connecting' => 'Menghubungkan', 'calling' => 'Dipanggil',
    'serving' => 'Sedang Dilayani', 'done' => 'Selesai', 'cancelled' => 'Dibatalkan',
][$st] ?? $st;
$stepIndex = ['waiting' => 0, 'connecting' => 1, 'calling' => 1, 'serving' => 2, 'done' => 3][$st] ?? 0;
$stepLabels = ['Menunggu', $isOnline ? 'Terhubung' : 'Dipanggil', 'Dilayani', 'Selesai'];
$chatOpen = chatIsOpen($ticket); // chat hanya setelah CS menekan Mulai Layanan
$stateKey = $st . '|' . ($ticket['cs_id'] ?? '0') . '|' . ($ticket['closed_by'] ?? '');
$allDocs = getTicketDocuments((int)$ticket['id']);
$docs   = array_values(array_filter($allDocs, fn($d) => $d['uploaded_by'] === 'customer'));   // dokumen persyaratan
$csDocs = array_values(array_filter($allDocs, fn($d) => $d['uploaded_by'] === 'cs'));         // dokumen dari CS
$canUpload = in_array($st, ['waiting', 'connecting', 'calling'], true);
$needDocs = $st === 'waiting' && !$docs;   // belum ada dokumen -> belum bisa terhubung ke CS

portalHeader('Detail Antrian', 'antrian', [
    'back'        => ['beranda.php', 'Beranda'],
    'breadcrumbs' => [
        ['label' => 'Beranda', 'href' => 'beranda.php', 'icon' => 'home'],
        ['label' => 'Antrian', 'href' => 'ambil-antrian.php'],
        ['label' => 'Tiket ' . $ticket['ticket_code']],
    ],
]);
?>
<div id="ticketDetail" data-state="<?= h($stateKey) ?>" class="<?= $chatOpen ? 'split' : 'stack narrow-md' ?>">
  <?php if ($chatOpen): ?><div class="stack"><?php endif; ?>

  <section class="ticket" aria-label="Informasi nomor antrean">
    <div class="ticket-main">
      <div class="ticket-top">
        <span>Nomor Antrean Anda</span>
        <div class="btn-group">
          <span class="badge <?= $isOnline ? 'badge-info' : 'badge-neutral' ?>">
            <?= icon($isOnline ? 'wifi' : 'building') ?>
            <?= $isOnline ? 'Online' : 'Offline' ?>
          </span>
          <?= statusBadge($st, $statusLabel) ?>
        </div>
      </div>

      <div class="ticket-code"><?= h($ticket['ticket_code']) ?></div>

      <?php if ($st !== 'cancelled'): ?>
        <ol class="stepper" aria-label="Tahap antrean">
          <?php foreach ($stepLabels as $i => $lbl):
            $isDone = $i < $stepIndex || ($i === $stepIndex && $st === 'done');
            $isCurrent = !$isDone && $i === $stepIndex;
          ?>
            <li class="step<?= $isDone ? ' done' : ($isCurrent ? ' current' : '') ?>">
              <div class="dot"><?= $isDone ? icon('check') : ($i + 1) ?></div>
              <div class="label"><?= h($lbl) ?></div>
            </li>
          <?php endforeach; ?>
        </ol>
      <?php endif; ?>
    </div>

    <div class="ticket-cut" aria-hidden="true"></div>
    <dl class="ticket-meta">
      <?php if ($address = fullAddress($customer)): ?>
        <div class="address-summary"><dt>Alamat</dt><dd><?= h($address) ?></dd></div>
      <?php endif; ?>
      <?php if (($customer['customer_type'] ?? '') === 'pegawai'): ?>
        <div class="ticket-company">
          <dt>Identitas pemohon</dt>
          <dd><?= companyIdentity($customer, 'Perwakilan Perusahaan') ?></dd>
        </div>
      <?php endif; ?>
      <div>
        <dt>Jenis layanan</dt>
        <dd><?= h($ticket['service_name']) ?></dd>
      </div>
      <div>
        <dt>Metode pelayanan</dt>
        <dd><?= $isOnline ? 'Layanan Online' : 'Layanan Offline' ?></dd>
      </div>
      <?php if ($ticket['loket']): ?>
        <div>
          <dt>Loket tujuan</dt>
          <dd><?= h($ticket['loket']) ?></dd>
        </div>
      <?php elseif ($ticket['cs_name']): ?>
        <div>
          <dt>Customer Service</dt>
          <dd><?= h($ticket['cs_name']) ?></dd>
        </div>
      <?php endif; ?>
    </dl>
  </section>

  <?php if ($st === 'waiting'): ?>
    <div class="stat-grid stat-grid--2" role="status" aria-live="polite">
      <div class="stat">
        <span class="chip-icon"><?= icon('clock') ?></span>
        <div>
          <div class="n">&plusmn; <span id="estMin"><?= $ticket['estimated_minutes'] ?></span> mnt</div>
          <div class="l">Estimasi waktu tunggu</div>
        </div>
      </div>
      <div class="stat">
        <span class="chip-icon"><?= icon('users') ?></span>
        <div>
          <div class="n"><span id="posAhead"><?= $ticket['position_ahead'] ?></span></div>
          <div class="l">Antrean di depan Anda</div>
        </div>
      </div>
    </div>

    <?php if ($needDocs): ?>
    <div class="alert alert-warning" id="docNotice" role="alert">
      <?= icon('alert') ?>
      <div>
        <strong>Unggah dokumen persyaratan terlebih dahulu.</strong>
        <p>Anda belum dapat <?= $isOnline ? 'terhubung ke CS' : 'dipanggil ke loket' ?> sebelum mengunggah minimal 1 dokumen pada bagian &quot;Dokumen Persyaratan&quot; di bawah. Nomor antrean Anda tetap tersimpan.</p>
      </div>
    </div>
    <?php endif; ?>
    <div class="alert alert-info" id="waitNotice">
      <?= icon('info') ?>
      <div>
        <?php if ($isOnline): ?>
          <?php if ($ticket['cs_active'] === 0): ?>
            <strong>Belum ada CS yang bertugas.</strong>
            <p>Anda tetap berada di antrean tunggu dan akan otomatis terhubung begitu CS tersedia. Biarkan halaman ini terbuka.</p>
          <?php else: ?>
            <strong>Semua CS sedang melayani.</strong>
            <p>Anda akan otomatis terhubung dengan CS yang pertama tersedia. Halaman ini diperbarui otomatis.</p>
          <?php endif; ?>
        <?php else: ?>
          <p>Silakan menunggu hingga nomor antrean Anda dipanggil di layar monitor ruang pelayanan. Halaman ini akan memberi tahu saat Anda dipanggil.</p>
        <?php endif; ?>
      </div>
    </div>

  <?php elseif ($st === 'connecting'): ?>
    <div class="alert alert-success" role="status">
      <?= icon('check-circle') ?>
      <div>
        <strong>CS tersedia!</strong>
        <p>Anda terhubung dengan <?= h($ticket['cs_name']) ?>. Menunggu CS memulai layanan - chat akan dibuka otomatis begitu layanan dimulai.</p>
      </div>
    </div>

  <?php elseif ($st === 'calling'): ?>
    <div class="alert alert-warning alert-call" role="alert">
      <?= icon('bell') ?>
      <div>
        <strong>Nomor Anda dipanggil!</strong>
        <p>Silakan menuju <strong><?= h($ticket['loket']) ?></strong> sekarang. Jika tidak hadir dalam <?= (int)(CALL_TIMEOUT_SECONDS / 60) ?> menit, nomor Anda dipindah ke akhir antrian.</p>
      </div>
    </div>

  <?php elseif ($st === 'serving'): ?>
    <?php if ($ticket['session_minutes'] !== null): ?>
    <div class="card">
      <div class="timer-box">
        <span class="label">Sisa waktu sesi layanan</span>
        <span id="sessionTimer" class="timer">--:--</span>
      </div>
      <p class="muted m-0">Sesi tertutup otomatis setelah <?= (int)$ticket['session_minutes'] ?> menit.</p>
    </div>
    <?php endif; ?>

  <?php elseif ($st === 'done'): ?>
    <div class="alert alert-success">
      <?= icon('check-circle') ?>
      <div>
        <strong>Pelayanan sudah selesai. Terima kasih!</strong>
        <?php if ($ticket['closed_by'] === 'auto' && $ticket['session_minutes'] !== null): ?><p>Sesi ditutup otomatis setelah <?= (int)$ticket['session_minutes'] ?> menit.</p><?php endif; ?>
      </div>
    </div>
    <a href="ambil-antrian.php" class="btn btn-primary btn-block"><?= icon('ticket') ?><span>Ambil Antrian Baru</span></a>

  <?php else: ?>
    <div class="alert alert-danger">
      <?= icon('x-circle') ?>
      <span>Antrean ini telah dibatalkan.</span>
    </div>
    <a href="ambil-antrian.php" class="btn btn-primary btn-block"><?= icon('ticket') ?><span>Ambil Antrian Baru</span></a>
  <?php endif; ?>


  <?php foreach (serviceTemplates($ticket['category_name'] ?? '', $ticket['service_name']) as $file): ?>
    <div class="card service-form-link">
      <strong><?= h($file['title']) ?></strong>
      <?php if ($file['available']): ?>
        <a class="btn btn-secondary" href="<?= h($file['download_url']) ?>" download data-download-template>
          <?= icon('download') ?><span>Unduh <?= h($file['filename']) ?></span>
        </a>
      <?php else: ?>
        <span class="muted">Berkas formulir sedang disiapkan oleh petugas.</span>
      <?php endif; ?>
    </div>
  <?php endforeach; ?>

  <?php if ($canUpload || $allDocs): ?>
  <section class="card" id="dokumen" aria-labelledby="docTitle">
    <div class="card-head">
      <h2 class="card-title" id="docTitle"><?= icon('file-text') ?>Dokumen Persyaratan</h2>
      <span class="badge <?= $docs ? 'badge-success' : 'badge-warning' ?>"><?= count($docs) ?> dokumen</span>
    </div>

    <?php if ($docFlash): ?>
      <?php if (!empty($docFlash['ok'])): ?>
        <div class="alert alert-success" role="status"><?= icon('check-circle') ?><span><?= (int)$docFlash['ok'] ?> dokumen berhasil diunggah.</span></div>
      <?php endif; ?>
      <?php foreach ($docFlash['err'] as $m): ?>
        <div class="alert alert-danger" role="alert"><?= icon('alert') ?><span><?= h($m) ?></span></div>
      <?php endforeach; ?>
    <?php endif; ?>

    <?php if ($canUpload): ?>
      <form method="post" enctype="multipart/form-data" class="doc-form">
        <?= csrfField() ?>
        <input type="hidden" name="upload" value="1">
        <?php documentPicker(); ?>
      </form>
    <?php endif; ?>

    <?php if ($docs): ?>
      <ul class="doc-list">
        <?php foreach ($docs as $d): ?>
          <li>
            <?php uploadedFileInfo($d); ?>
            <?php if ($canUpload && ($st === 'waiting' || count($docs) > 1)): ?>
              <form method="post" data-confirm="Hapus dokumen ini?" data-confirm-title="Hapus dokumen"
                    data-confirm-label="Ya, hapus" data-confirm-tone="danger">
                <?= csrfField() ?>
                <button name="hapus_dokumen" value="<?= (int)$d['id'] ?>" class="btn btn-danger-outline btn-sm" aria-label="Hapus <?= h($d['original_name']) ?>"><?= icon('trash') ?></button>
              </form>
            <?php endif; ?>
          </li>
        <?php endforeach; ?>
      </ul>
    <?php endif; ?>

    <?php if ($csDocs): ?>
      <h3 class="doc-subtitle">Dokumen dari CS (<?= count($csDocs) ?>)</h3>
      <ul class="doc-list">
        <?php foreach ($csDocs as $d): ?>
          <li>
            <?php uploadedFileInfo($d); ?>
          </li>
        <?php endforeach; ?>
      </ul>
    <?php endif; ?>
  </section>
  <?php endif; ?>

  <?php if (in_array($st, ['waiting', 'connecting', 'calling'], true)): ?>
    <form method="post"
          data-confirm="Batalkan antrean ini?"
          data-confirm-title="Batalkan antrean"
          data-confirm-label="Ya, batalkan"
          data-confirm-tone="danger">
      <?= csrfField() ?>
      <input type="hidden" name="batalkan" value="1">
      <button type="submit" class="btn btn-danger-outline btn-block"><?= icon('x-circle') ?><span>Batalkan Antrean</span></button>
    </form>
  <?php endif; ?>

  <?php if ($chatOpen): ?>
  </div>

  <div class="card">
    <div class="card-head">
      <h2 class="card-title"><?= icon('message') ?>Chat dengan CS</h2>
    </div>
    <div id="chatBox" class="chat-box"></div>
    <form id="chatForm" class="chat-form">
      <input id="chatInput" type="text" maxlength="500" placeholder="Tulis pesan untuk petugas CS…" autocomplete="off" aria-label="Pesan untuk petugas CS" aria-describedby="chat-hint">
      <button type="submit" class="btn btn-primary"><?= icon('send') ?><span>Kirim</span></button>
    </form>
    <p class="field-hint" id="chat-hint">Tekan Enter untuk mengirim.</p>
  </div>
  <?php endif; ?>
</div>

<?php ob_start(); ?>
<script>
(function () {
  let stateKey = <?= jsq($stateKey) ?>;
  let latestKey = stateKey;
  const tid = <?= (int)$ticket['id'] ?>;
  // Notifikasi (status, pesan, waktu menipis) ditangani pemantau global assets/live.js di semua halaman.

  <?php if ($ticket['status'] === 'serving' && $ticket['session_seconds_left'] !== null): ?>
    startCountdown(document.getElementById('sessionTimer'), <?= (int)$ticket['session_seconds_left'] ?>,
      () => setTimeout(() => { if (!document.hidden) location.reload(); }, 2500));
  <?php endif; ?>

  <?php if (in_array($st, ACTIVE_STATUSES, true)): ?>
    pollJson('api/ticket-status.php?id=' + tid, 3000, function (d) {
      latestKey = d.key;
      if (d.key !== stateKey) {
        const input = document.getElementById('docFiles');
        if (input?.files.length && ['waiting', 'connecting', 'calling'].includes(d.status)) {
          refreshTicket(d.key, input.form);
        } else if (!document.hidden) location.reload();
        return;
      }
      const pos = document.getElementById('posAhead'), est = document.getElementById('estMin');
      if (pos) pos.textContent = d.position_ahead;
      if (est) est.textContent = d.estimated_minutes;
    });
  <?php endif; ?>

  // Pertahankan FileList dan listener saat tiket berpindah antarstatus pra-layanan.
  async function refreshTicket(key, form) {
    try {
      const response = await fetch(location.href, {cache: 'no-store'});
      if (!response.ok) throw new Error();
      const next = new DOMParser().parseFromString(await response.text(), 'text/html').getElementById('ticketDetail');
      if (key !== latestKey || !form.isConnected) return;
      if (!next || next.dataset.state !== key || !next.querySelector('.doc-form')) throw new Error();
      const focused = form.contains(document.activeElement) && document.activeElement;
      next.querySelector('.doc-form').replaceWith(form);
      document.getElementById('ticketDetail').replaceWith(next);
      stateKey = key;
      if (focused) focused.focus({preventScroll: true});
    } catch {
      form.querySelector('.upload-errors').textContent = 'Status antrean berubah. Muat ulang halaman untuk melihat status terbaru.';
    }
  }

  <?php if ($chatOpen): ?>
    initChat({ ticketId: tid, as: 'customer', csrf: <?= jsq(csrfToken()) ?>,
               apiUrl: 'api/chat.php', box: '#chatBox', form: '#chatForm', input: '#chatInput',
               onRead: id => Live.markCustomerChatRead(tid, id) });
  <?php endif; ?>
})();
</script>
<?php portalFooter(ob_get_clean()); ?>
