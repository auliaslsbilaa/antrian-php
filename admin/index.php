<?php
// Dashboard Admin: memantau jalannya antrian (peran Admin di SRS)
require_once __DIR__ . '/../includes/session.php';
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/staff-layout.php';
$staff = requireStaff('admin', '../');

$flash = null;
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['cancel_waiting'])) {
    requireCsrf();
    $n = adminCancelAllWaiting();
    header('Location: index.php?msg=' . $n);
    exit;
}
if (isset($_GET['msg'])) $flash = (int)$_GET['msg'] . ' antrean menunggu dibatalkan.';

runMaintenance();
$sum = adminTodaySummary();
$csList = adminListCs();
$board = getBoardState();

$csModeLabel = ['online' => 'Online', 'offline' => 'Offline', 'both' => 'Keduanya'];
$csStatusMeta = [
    'available' => ['Tersedia', 'success', 'check-circle'],
    'busy'      => ['Melayani', 'warning', 'headset'],
    'offline'   => ['Offline',  'neutral', 'coffee'],
];

staffHeader('Dashboard Admin', $staff, 'dashboard', '../', [
    ['label' => 'Admin', 'icon' => 'shield'],
    ['label' => 'Dashboard'],
]);
?>
<div class="stack">
  <?php if ($flash): ?>
    <div class="alert alert-success" role="status"><?= icon('check-circle') ?><span><?= h($flash) ?></span></div>
  <?php endif; ?>

  <?php $jlTotal = $sum['taken']; include __DIR__ . '/../includes/service-counts.php'; ?>

  <div class="split">
    <section class="card card-flush" aria-labelledby="status-cs-title">
      <div class="card-head">
        <h2 class="card-title" id="status-cs-title"><?= icon('users') ?>Status CS</h2>
      </div>
      <div class="table-wrap">
        <table class="tbl" id="dashboardStaff" data-table="true" data-mobile-layout="expand" data-search-placeholder="Cari nama CS atau loket…">
          <thead>
            <tr>
              <th>CS</th>
              <th>Mode</th>
              <th>Status</th>
              <th class="num" data-sort-type="number">Antrian</th>
              <th class="num" data-sort-type="number">Sedang Dilayani</th>
              <th class="num" data-sort-type="number">Selesai</th>
            </tr>
          </thead>
          <tbody>
            <?php $hasActiveCs = false; foreach ($csList as $c): if (!$c['is_active']) continue; $hasActiveCs = true;
              [$stLbl, $stTone, $stIcon] = $csStatusMeta[$c['cs_status']] ?? [$c['cs_status'], 'neutral', 'info'];
            ?>
              <tr data-cs-id="<?= (int)$c['id'] ?>" data-row-key="<?= (int)$c['id'] ?>">
                <td data-card-role="code" data-sort="<?= h($c['name']) ?>">
                  <strong><?= h($c['name']) ?></strong><br>
                  <small class="muted"><?= h($c['loket'] ?: 'tanpa loket') ?></small>
                </td>
                <td data-card-role="title" data-expand-anchor><span><?= $csModeLabel[$c['service_mode']] ?? h($c['service_mode']) ?></span></td>
                <td data-card-role="badge"><span data-f="status" data-key="<?= h($c['cs_status']) ?>"><span class="badge badge-<?= $stTone ?>"><?= icon($stIcon) ?><?= h($stLbl) ?></span></span></td>
                <td class="num" data-card-role="detail" data-label="Antrian" data-sort="<?= (int)$c['mulai_now'] ?>"><span data-f="mulai"><?= (int)$c['mulai_now'] ?></span></td>
                <td class="num" data-card-role="detail" data-label="Sedang Dilayani" data-sort="<?= (int)$c['serving_now'] ?>"><span data-f="serving"><?= (int)$c['serving_now'] ?></span></td>
                <td class="num" data-card-role="detail" data-label="Selesai" data-sort="<?= (int)$c['done_today'] ?>"><span data-f="done"><?= (int)$c['done_today'] ?></span></td>
              </tr>
            <?php endforeach; ?>
            <?php if (!$hasActiveCs): ?>
              <tr><td colspan="6" class="empty-row">Belum ada CS aktif.</td></tr>
            <?php endif; ?>
          </tbody>
        </table>
      </div>
    </section>

    <section class="card" aria-labelledby="antrian-now-title">
      <div class="card-head">
        <h2 class="card-title" id="antrian-now-title"><?= icon('ticket') ?>Antrian saat ini</h2>
      </div>
      <?php foreach (['online' => 'Online', 'offline' => 'Offline'] as $ch => $label): $b = $board[$ch]; ?>
        <div class="board-line">
          <div>
            <span class="label"><?= $label ?></span>
            <div id="boardActive-<?= $ch ?>">
              <?php if (!$b['active']): ?><span class="muted">Tidak ada yang dilayani</span><?php endif; ?>
              <?php foreach ($b['active'] as $a): ?>
                <span class="pill pill-ok mono"><?= h($a['ticket_code']) ?> &rarr; <?= h($a['loket'] ?: $a['cs_name']) ?></span>
              <?php endforeach; ?>
            </div>
          </div>
          <span class="badge badge-neutral" id="boardWait-<?= $ch ?>"><?= $b['waiting'] ?> menunggu</span>
        </div>
      <?php endforeach; ?>

      <form method="post"
            class="mt-4"
            data-confirm="Batalkan SEMUA antrean yang masih menunggu hari ini?"
            data-confirm-title="Batalkan semua antrean"
            data-confirm-label="Ya, batalkan semua"
            data-confirm-tone="danger">
        <?= csrfField() ?>
        <button name="cancel_waiting" value="1" class="btn btn-danger-outline btn-block">
          <?= icon('x-circle') ?><span>Batalkan semua antrean menunggu</span>
        </button>
      </form>
    </section>
  </div>
</div>
<?php
ob_start(); ?>
<script>
// Pembaruan angka tanpa memuat ulang seluruh halaman (cek ke server tiap 5 detik)
(function () {
  const $ = (id) => document.getElementById(id);
  const rows = {};
  document.querySelectorAll('tr[data-cs-id]').forEach(function (tr) {
    const f = {};
    tr.querySelectorAll('[data-f]').forEach(function (td) { f[td.dataset.f] = td; });
    rows[tr.dataset.csId] = f;
  });
  function setText(el, v) { if (el && el.textContent !== String(v)) el.textContent = v; }
  function setNum(el, value) {
    if (!el || el.textContent === String(value)) return false;
    el.textContent = value;
    el.closest('td').dataset.sort = value;
    return true;
  }

  pollJson('../api/admin-state.php', 5000, function (d) {
    setText($('jlAntrian'), d.counts.antrian);
    setText($('jlMulai'), d.counts.mulai);
    setText($('jlDilayani'), d.counts.dilayani);
    setText($('jlSelesai'), d.counts.selesai);
    setText($('jlTotalN'), d.taken);

    let tableChanged = false;
    d.cs.forEach(function (c) {
      const f = rows[c.id];
      if (!f) return;
      if (f.status && f.status.dataset.key !== c.status) {
        f.status.innerHTML = c.status_html;
        f.status.dataset.key = c.status;
        tableChanged = true;
      }
      for (const field of ['mulai', 'serving', 'done']) {
        if (setNum(f[field], c[field])) tableChanged = true;
      }
    });
    if (tableChanged) $('dashboardStaff')._dtInstance?.updateValues();

    Object.keys(d.board).forEach(function (ch) {
      const act = $('boardActive-' + ch);
      if (act && act.dataset.sig !== d.board[ch].active_html) { act.innerHTML = d.board[ch].active_html; act.dataset.sig = d.board[ch].active_html; }
      setText($('boardWait-' + ch), d.board[ch].waiting + ' menunggu');
    });
  });
})();
</script>
<?php staffFooter('../', ob_get_clean()); ?>
