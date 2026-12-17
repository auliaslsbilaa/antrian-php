<?php
// Referensi > Konfigurasi Batas Waktu Pelayanan: admin mengatur lama sesi konsultasi per layanan.
// Langkah 1: pilih kategori (PBB / BPHTB / PAD)  ->  langkah 2: atur waktu setiap layanan di kategori itu.
// Tidak ada nilai bawaan: layanan yang belum diatur tidak ditutup otomatis.
require_once __DIR__ . '/../includes/session.php';
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/staff-layout.php';
$staff = requireStaff('admin', '../');

$categories = getServiceCategories();
$services = adminListServiceTypes();
$byCat = [];
foreach ($services as $s) {
    if ($s['category_id'] !== null) $byCat[(int)$s['category_id']][] = $s;   // layanan lama tanpa kategori tidak ditampilkan
}
$catId = (int)($_GET['category'] ?? $_POST['category'] ?? 0);
$category = null;
foreach ($categories as $c) if ((int)$c['id'] === $catId) $category = $c;
$rows = $category ? ($byCat[$catId] ?? []) : [];

$error = $success = null;
if ($category && $_SERVER['REQUEST_METHOD'] === 'POST') {
    requireCsrf();
    try {
        if (isset($_POST['apply'])) {
            $n = adminApplySessionMinutes($catId, $_POST['apply_minutes'] ?? '');
            $success = trim((string)($_POST['apply_minutes'] ?? '')) === ''
                ? "Batas waktu $n layanan {$category['name']} dikosongkan (belum diatur)."
                : "Batas waktu diterapkan ke $n layanan {$category['name']}.";
        } elseif (isset($_POST['save'])) {
            $allowed = array_flip(array_map(fn($r) => (int)$r['id'], $rows));
            $vals = array_intersect_key((array)($_POST['minutes'] ?? []), $allowed);   // hanya layanan milik kategori ini
            $n = adminSaveSessionMinutes($vals);
            $success = "Batas waktu $n layanan {$category['name']} disimpan.";
        }
        $services = adminListServiceTypes();   // muat ulang setelah perubahan
        $byCat = [];
        foreach ($services as $s) if ($s['category_id'] !== null) $byCat[(int)$s['category_id']][] = $s;
        $rows = $byCat[$catId] ?? [];
    } catch (Throwable $e) {
        $error = $e instanceof RuntimeException ? $e->getMessage() : 'Terjadi kesalahan, coba lagi.';
    }
}

$unsetCount = fn(array $list) => count(array_filter($list, fn($r) => $r['session_minutes'] === null && $r['is_active']));

staffHeader('Batas Waktu Pelayanan', $staff, 'batas', '../', array_values(array_filter([
    ['label' => 'Admin', 'href' => 'index.php', 'icon' => 'shield'],
    ['label' => 'Referensi'],
    $category ? ['label' => 'Batas Waktu Pelayanan', 'href' => 'batas-waktu.php'] : ['label' => 'Batas Waktu Pelayanan'],
    $category ? ['label' => $category['name']] : null,
])));
?>
<div class="stack">
  <?php if ($error): ?><div class="alert alert-danger" role="alert"><?= icon('alert') ?><span><?= h($error) ?></span></div><?php endif; ?>
  <?php if ($success): ?><div class="alert alert-success" role="status"><?= icon('check-circle') ?><span><?= h($success) ?></span></div><?php endif; ?>

  <?php if (!$category): ?>
    <!-- Langkah 1: pilih kategori -->
    <div class="alert alert-info">
      <?= icon('info') ?>
      <div>
        <strong>Lama sesi konsultasi per layanan.</strong>
        <p>Pilih kategori untuk mengatur batas waktu setiap layanannya. Sesi ditutup otomatis saat batas waktu tercapai.
           Layanan yang belum diatur tidak ditutup otomatis. Perubahan berlaku untuk sesi yang dimulai setelahnya.</p>
      </div>
    </div>
    <h2 class="section-title">Pilih Kategori</h2>
    <?php if (!$categories): ?>
      <div class="card empty"><?= icon('folder') ?><strong>Belum ada kategori.</strong></div>
    <?php endif; ?>
    <div class="stack">
      <?php foreach ($categories as $c): $list = $byCat[(int)$c['id']] ?? []; $un = $unsetCount($list); ?>
        <a href="?category=<?= (int)$c['id'] ?>" class="row-card">
          <span class="chip-icon"><?= icon($c['icon'] ?: 'folder') ?></span>
          <div class="main">
            <div class="name"><?= h($c['name']) ?></div>
            <div class="desc"><?= count($list) ?> layanan</div>
          </div>
          <?php if ($un > 0): ?>
            <span class="badge badge-warning"><?= $un ?> belum diatur</span>
          <?php elseif ($list): ?>
            <span class="badge badge-success">Semua diatur</span>
          <?php endif; ?>
          <span class="trail" aria-hidden="true"><?= icon('chevron-right') ?></span>
        </a>
      <?php endforeach; ?>
    </div>

  <?php else: ?>
    <!-- Langkah 2: atur waktu layanan dalam kategori -->
    <div class="btn-row">
      <a href="batas-waktu.php" class="btn btn-ghost"><?= icon('arrow-left') ?><span>Kembali ke kategori</span></a>
    </div>

    <div class="card">
      <div class="card-head">
        <h2 class="card-title"><?= icon($category['icon'] ?: 'folder') ?>Terapkan ke semua layanan <?= h($category['name']) ?></h2>
      </div>
      <form method="post" class="filter-bar limit-apply">
        <?= csrfField() ?>
        <input type="hidden" name="category" value="<?= $catId ?>">
        <div class="field">
          <label for="apply_minutes">Batas waktu (menit)</label>
          <input id="apply_minutes" type="number" name="apply_minutes" min="<?= (int)SESSION_MIN_MINUTES ?>" max="<?= (int)SESSION_MAX_MINUTES ?>"
                 placeholder="Contoh: 15" aria-describedby="apply-minutes-hint">
          <p class="field-hint" id="apply-minutes-hint"><?= (int)SESSION_MIN_MINUTES ?>–<?= (int)SESSION_MAX_MINUTES ?> menit. Kosongkan untuk menghapus pengaturan.</p>
        </div>
        <button name="apply" value="1" class="btn btn-outline"
                data-confirm="Terapkan batas waktu ini ke semua layanan <?= h($category['name']) ?>? Nilai yang sudah diatur akan ditimpa (kosong = hapus pengaturan)."
                data-confirm-title="Terapkan ke semua layanan" data-confirm-label="Ya, terapkan">Terapkan</button>
      </form>
    </div>

    <form method="post" class="stack">
      <?= csrfField() ?>
      <input type="hidden" name="category" value="<?= $catId ?>">
      <div class="card card-flush">
        <div class="card-head">
          <h2 class="card-title"><?= icon('clock') ?>Layanan <?= h($category['name']) ?></h2>
          <span class="badge badge-neutral"><?= count($rows) ?> layanan</span>
        </div>
        <p class="field-hint field-hint--table" id="service-minutes-hint"><?= (int)SESSION_MIN_MINUTES ?>–<?= (int)SESSION_MAX_MINUTES ?> menit. Kosongkan jika layanan tidak perlu batas waktu.</p>
        <div class="table-wrap">
          <table class="tbl" data-table="true" data-mobile-layout="card" data-pagination="false" data-search="false">
            <thead>
              <tr>
                <th>Layanan</th>
                <th class="num" data-sortable="false">Batas waktu (menit)</th>
                <th>Status</th>
              </tr>
            </thead>
            <tbody>
              <?php if (!$rows): ?>
                <tr><td colspan="3" class="empty-row">Belum ada layanan pada kategori ini.</td></tr>
              <?php endif; ?>
              <?php foreach ($rows as $s): ?>
                <tr>
                  <td data-card-role="code">
                    <strong><?= h($s['name']) ?></strong>
                    <?php if (!$s['is_active']): ?> <span class="badge badge-neutral">Nonaktif</span><?php endif; ?>
                  </td>
                  <td class="num" data-card-role="meta-wide" data-label="Batas waktu (menit)">
                    <input type="number" name="minutes[<?= (int)$s['id'] ?>]" class="input-minutes"
                           min="<?= (int)SESSION_MIN_MINUTES ?>" max="<?= (int)SESSION_MAX_MINUTES ?>"
                           value="<?= $s['session_minutes'] !== null ? (int)$s['session_minutes'] : '' ?>"
                           placeholder="Contoh: 15" aria-describedby="service-minutes-hint"
                           aria-label="Batas waktu <?= h($s['name']) ?> (menit)">
                  </td>
                  <td data-card-role="badge">
                    <?php if ($s['session_minutes'] !== null): ?>
                      <span class="badge badge-success"><?= (int)$s['session_minutes'] ?> menit</span>
                    <?php else: ?>
                      <span class="badge badge-warning">Belum diatur</span>
                    <?php endif; ?>
                  </td>
                </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>
      </div>
      <?php if ($rows): ?>
        <div class="btn-row">
          <button name="save" value="1" class="btn btn-primary btn-lg"><?= icon('check-circle') ?><span>Simpan <?= h($category['name']) ?></span></button>
        </div>
      <?php endif; ?>
    </form>
  <?php endif; ?>
</div>
<?php staffFooter('../'); ?>
