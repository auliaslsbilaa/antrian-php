<?php
// Dashboard CS (FR-15 .. FR-17)
require_once __DIR__ . '/../includes/session.php';
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/staff-layout.php';
$staff = requireStaff('cs', '../');
$csId = (int)$staff['id'];

if (uploadExceededPostLimit()) {
    $_SESSION['doc_flash_cs'] = ['err' => [postLimitMessage()], 'ok' => 0];
    header('Location: index.php');
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    requireCsrf();
    $ticketId = (int)($_POST['ticket_id'] ?? 0);
    if (isset($_POST['upload_doc'])) {
        $_SESSION['doc_flash_cs'] = processDocumentUploads($_FILES['dokumen'] ?? null, $ticketId, $csId, 'cs');
    } elseif (isset($_POST['delete_doc'])) {
        $_SESSION['doc_flash_cs'] = ['ok' => 0, 'err' => deleteTicketDocument((int)$_POST['delete_doc'], $csId, 'cs') ? [] : ['Dokumen tidak dapat dihapus.']];
    } elseif (isset($_POST['set_status'])) {
        setCsStatus($csId, $_POST['set_status']);
    } elseif (isset($_POST['start'])) {
        csMulaiLayanan($csId, $ticketId);
    } elseif (isset($_POST['finish'])) {
        csSelesaikanLayanan($csId, $ticketId);
    } elseif (isset($_POST['no_show'])) {
        csTidakHadir($csId, $ticketId);
    }
    header('Location: index.php');
    exit;
}

$docFlash = $_SESSION['doc_flash_cs'] ?? null;
unset($_SESSION['doc_flash_cs']);
runMaintenance();
$me = getStaffById($csId);
$cur = getCsCurrentTicket($csId);
$waiting = getWaitingCounts();
$stateKey = $me['cs_status'] . '|' . ($cur ? $cur['id'] . ':' . $cur['status'] : 'none');
$modeLabel = ['online' => 'Online saja', 'offline' => 'Offline saja', 'both' => 'Online & Offline'][$me['service_mode']];

$csStatusMeta = [
    'available' => ['Tersedia',        'success', 'check-circle'],
    'busy'      => ['Sedang melayani', 'warning', 'headset'],
    'offline'   => ['Offline',         'neutral', 'coffee'],
];
[$csStLabel, $csStTone, $csStIcon] = $csStatusMeta[$me['cs_status']] ?? [$me['cs_status'], 'neutral', 'info'];

staffHeader('Dashboard CS', $staff, 'dashboard', '../', [
    ['label' => 'CS', 'icon' => 'headset'],
    ['label' => 'Dashboard'],
]);
?>
<div class="stack">
  <?php include __DIR__ . '/../includes/service-counts.php'; ?>
<div class="split">
  <div class="stack">
    <?php if ($cur && in_array($cur['status'], ['connecting', 'calling'], true)): ?>
      <section class="card work-incoming" id="incoming" aria-label="Customer masuk">
        <span class="badge badge-warning"><?= icon('bell') ?>Customer baru</span>
        <div class="big-code"><?= h($cur['ticket_code']) ?></div>
        <p class="muted m-0">
          <?= $cur['channel'] === 'online'
              ? 'Online - terhubung, menunggu Anda memulai sesi'
              : 'Offline - dipanggil ke ' . h($cur['loket']) ?>
        </p>

        <div class="timer-box">
          <span class="label">Batas menunggu</span>
          <strong id="callTimer" class="timer-sm">--:--</strong>
        </div>

        <?php include __DIR__ . '/_customer-info.php'; ?>

        <?php if ($cur['channel'] === 'online'): ?>
          <div class="alert alert-info mt-4">
            <?= icon('message') ?>
            <span>Chat dengan customer akan terbuka setelah Anda menekan <strong>Mulai Layanan</strong>.</span>
          </div>
        <?php endif; ?>

        <div class="btn-row">
          <form method="post">
            <?= csrfField() ?><input type="hidden" name="ticket_id" value="<?= $cur['id'] ?>">
            <button name="start" value="1" class="btn btn-primary btn-lg">
              <?= icon('play') ?><span>Mulai Layanan</span>
            </button>
          </form>
          <form method="post"
                data-confirm="Tandai customer tidak hadir/tidak merespons? Nomor akan dipindah ke akhir antrian."
                data-confirm-title="Tandai tidak hadir"
                data-confirm-label="Ya, tandai tidak hadir"
                data-confirm-tone="danger">
            <?= csrfField() ?><input type="hidden" name="ticket_id" value="<?= $cur['id'] ?>">
            <button name="no_show" value="1" class="btn btn-danger-outline btn-lg">
              <?= icon('x-circle') ?><span>Tidak hadir</span>
            </button>
          </form>
        </div>
      </section>

    <?php elseif ($cur && $cur['status'] === 'serving'): ?>
      <section class="card" aria-label="Layanan aktif">
        <span class="badge badge-success"><?= icon('headset') ?>Sedang melayani</span>
        <div class="big-code"><?= h($cur['ticket_code']) ?></div>

        <?php if ($cur['session_minutes'] !== null): ?>
        <div class="timer-box">
          <span class="label">Sisa waktu sesi (maks. <?= (int)$cur['session_minutes'] ?> menit)</span>
          <span id="sessionTimer" class="timer">--:--</span>
        </div>
        <?php else: ?>
        <p class="muted">Batas waktu layanan ini belum diatur admin (sesi tidak ditutup otomatis).</p>
        <?php endif; ?>

        <?php include __DIR__ . '/_customer-info.php'; ?>
      </section>

    <?php else: ?>
      <section class="card work-empty" aria-label="Status penantian customer">
        <?php if ($me['cs_status'] === 'available'): ?>
          <span class="chip-icon"><?= icon('hourglass') ?></span>
          <strong>Menunggu customer berikutnya&hellip;</strong>
          <p class="muted">Customer akan otomatis dipasangkan ke Anda. Halaman ini diperbarui sendiri.</p>
        <?php else: ?>
          <span class="chip-icon"><?= icon('coffee') ?></span>
          <strong>Anda sedang offline</strong>
          <p class="muted">Tekan &ldquo;Mulai Bertugas&rdquo; untuk mulai menerima customer.</p>
        <?php endif; ?>
      </section>
    <?php endif; ?>

    <?php if ($cur && chatIsOpen($cur)): ?>
      <section class="card" aria-label="Chat dengan customer">
        <div class="card-head">
          <h2 class="card-title"><?= icon('message') ?>Chat dengan customer</h2>
        </div>
        <div id="chatBox" class="chat-box"></div>
        <form id="chatForm" class="chat-form">
          <input id="chatInput" type="text" maxlength="500" placeholder="Tulis balasan untuk pengunjung…" autocomplete="off" aria-label="Balasan untuk pengunjung" aria-describedby="chat-hint">
          <button type="submit" class="btn btn-primary"><?= icon('send') ?><span>Kirim</span></button>
        </form>
        <p class="field-hint" id="chat-hint">Tekan Enter untuk mengirim.</p>
      </section>
    <?php endif; ?>

    <?php if ($cur && $cur['status'] === 'serving'): ?>
      <form method="post" class="finish-form"
            data-confirm="Selesaikan sesi layanan ini?"
            data-confirm-title="Selesaikan layanan"
            data-confirm-label="Ya, selesaikan">
        <?= csrfField() ?><input type="hidden" name="ticket_id" value="<?= $cur['id'] ?>">
        <button name="finish" value="1" class="btn btn-primary btn-lg btn-block">
          <?= icon('check-circle') ?><span>Selesaikan Layanan</span>
        </button>
      </form>
    <?php endif; ?>
  </div>

  <div class="stack">
    <section class="card status-card" aria-label="Status operasional Anda">
      <div class="status-line">
        <span class="muted">Status Anda</span>
        <span class="badge badge-<?= $csStTone ?>" id="csStatusPill">
          <?= icon($csStIcon) ?><?= h($csStLabel) ?>
        </span>
      </div>
      <p class="muted m-0">
        Mode: <strong><?= h($modeLabel) ?></strong><?= $me['loket'] ? ' &middot; ' . h($me['loket']) : '' ?>
      </p>
      <?php if ($me['cs_status'] !== 'busy'): ?>
        <form method="post" class="mt-4">
          <?= csrfField() ?>
          <?php if ($me['cs_status'] === 'offline'): ?>
            <button name="set_status" value="available" class="btn btn-primary btn-block">
              <?= icon('play') ?><span>Mulai Bertugas</span>
            </button>
          <?php else: ?>
            <button name="set_status" value="offline" class="btn btn-outline btn-block">
              <?= icon('coffee') ?><span>Istirahat / Selesai Bertugas</span>
            </button>
          <?php endif; ?>
        </form>
      <?php endif; ?>
    </section>

    <section class="card" aria-label="Antrean menunggu">
      <div class="card-head">
        <h2 class="card-title"><?= icon('users') ?>Antrian menunggu</h2>
      </div>
      <div class="stat-grid stat-grid--2">
        <div class="stat">
          <span class="chip-icon"><?= icon('wifi') ?></span>
          <div>
            <div class="n" id="waitOnline"><?= $waiting['online'] ?></div>
            <div class="l">Online</div>
          </div>
        </div>
        <div class="stat">
          <span class="chip-icon"><?= icon('building') ?></span>
          <div>
            <div class="n" id="waitOffline"><?= $waiting['offline'] ?></div>
            <div class="l">Offline</div>
          </div>
        </div>
      </div>
    </section>
  </div>
</div>
</div>

<?php ob_start(); ?>
<script>
(function () {
  const initialKey = <?= jsq($stateKey) ?>;
  const tid = <?= jsq($cur ? (int)$cur['id'] : 0) ?>;
  // Notifikasi (customer baru, pesan, waktu menipis) ditangani pemantau global assets/live.js di semua halaman CS.

  <?php if ($cur && $cur['status'] === 'serving'): ?>
    <?php if ($cur['session_seconds_left'] !== null): ?>
    startCountdown(document.getElementById('sessionTimer'), <?= (int)$cur['session_seconds_left'] ?>,
      () => setTimeout(() => location.reload(), 2500));
    <?php endif; ?>
  <?php elseif ($cur): ?>
    startCountdown(document.getElementById('callTimer'), <?= (int)$cur['call_seconds_left'] ?>,
      () => setTimeout(() => location.reload(), 1500));
  <?php endif; ?>

  pollJson('../api/cs-state.php', 3000, function (d) {
    document.getElementById('waitOnline').textContent = d.waiting.online;
    document.getElementById('waitOffline').textContent = d.waiting.offline;
    if (d.key !== initialKey) location.reload();
  });

  <?php if ($cur && chatIsOpen($cur)): ?>
    initChat({ ticketId: tid, as: 'cs', csrf: <?= jsq(csrfToken()) ?>,
                apiUrl: '../api/chat.php', box: '#chatBox', form: '#chatForm', input: '#chatInput' });
  <?php endif; ?>
})();
</script>
<?php staffFooter('../', ob_get_clean()); ?>
