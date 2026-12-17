<?php
// Kelola data jenis layanan (FR-19)
require_once __DIR__ . '/../includes/session.php';
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/staff-layout.php';
$staff = requireStaff('admin', '../');

$error = $success = null;
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    requireCsrf();
    try {
        if (isset($_POST['save'])) {
            $id = (int)($_POST['id'] ?? 0);
            adminSaveServiceType($id ?: null, (int)($_POST['category_id'] ?? 0), $_POST['name'] ?? '', $_POST['description'] ?? '', isset($_POST['is_active']));
            $success = $id ? 'Layanan diperbarui.' : 'Layanan ditambahkan.';
        } elseif (isset($_POST['delete'])) {
            adminDeleteServiceType((int)$_POST['delete']);
            $success = 'Layanan dihapus.';
        }
    } catch (Throwable $e) {
        $error = $e instanceof RuntimeException ? $e->getMessage() : 'Terjadi kesalahan, coba lagi.';
    }
}

$list = adminListServiceTypes();
$categories = getServiceCategories();
$editId = (int)($_GET['edit'] ?? 0);
$edit = null;
foreach ($list as $s) if ((int)$s['id'] === $editId) $edit = $s;

staffHeader('Jenis Layanan', $staff, 'layanan', '../', $edit
    ? [
        ['label' => 'Admin', 'href' => 'index.php', 'icon' => 'shield'],
        ['label' => 'Jenis Layanan', 'href' => 'layanan.php'],
        ['label' => 'Ubah Layanan'],
      ]
    : [
        ['label' => 'Admin', 'href' => 'index.php', 'icon' => 'shield'],
        ['label' => 'Jenis Layanan'],
      ]
);
?>
<div class="stack">
  <?php if ($error): ?><div class="alert alert-danger" role="alert"><?= icon('alert') ?><span><?= h($error) ?></span></div><?php endif; ?>
  <?php if ($success): ?><div class="alert alert-success" role="status"><?= icon('check-circle') ?><span><?= h($success) ?></span></div><?php endif; ?>

  <div class="split split--rev">
    <div class="card">
      <div class="card-head">
        <h2 class="card-title"><?= icon($edit ? 'pencil' : 'plus') ?><?= $edit ? 'Ubah layanan' : 'Tambah layanan' ?></h2>
      </div>
      <form method="post">
        <?= csrfField() ?>
        <input type="hidden" name="id" value="<?= $edit ? (int)$edit['id'] : 0 ?>">
        <div class="field">
          <label for="svc_cat">Kategori</label>
          <select id="svc_cat" name="category_id" required data-searchable="true">
            <option value="">Pilih kategori</option>
            <?php foreach ($categories as $c): ?>
              <option value="<?= (int)$c['id'] ?>"<?= (int)($edit['category_id'] ?? 0) === (int)$c['id'] ? ' selected' : '' ?>><?= h($c['name']) ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <div class="field">
          <label for="svc_name">Nama layanan</label>
          <input id="svc_name" type="text" name="name" required maxlength="100" placeholder="Contoh: Pelaporan SPT" value="<?= h($edit['name'] ?? '') ?>">
        </div>
        <div class="field">
          <label for="svc_desc">Deskripsi (opsional)</label>
          <input id="svc_desc" type="text" name="description" maxlength="255" placeholder="Ringkasan syarat dokumen atau alur singkat layanan" value="<?= h($edit['description'] ?? '') ?>">
        </div>
        <label class="check">
          <input type="checkbox" name="is_active" <?= !$edit || $edit['is_active'] ? 'checked' : '' ?>>
          <span>Aktif (tampil untuk customer)</span>
        </label>
        <div class="btn-row mt-4">
          <button name="save" value="1" class="btn btn-primary"><?= $edit ? 'Simpan perubahan' : 'Tambah' ?></button>
          <?php if ($edit): ?><a href="layanan.php" class="btn btn-ghost">Batal</a><?php endif; ?>
        </div>
      </form>
    </div>

    <div class="card card-flush">
      <div class="card-head">
        <h2 class="card-title"><?= icon('list') ?>Daftar layanan</h2>
        <span class="badge badge-neutral"><?= count($list) ?> layanan</span>
      </div>
      <div class="table-wrap">
        <table class="tbl" data-table="true" data-mobile-layout="card" data-search-placeholder="Cari nama layanan…">
          <thead>
            <tr>
              <th>Kategori</th>
              <th>Nama</th>
              <th>Status</th>
              <th class="num" data-sort-type="number">Dipakai</th>
              <th class="actions" data-sortable="false">Aksi</th>
            </tr>
          </thead>
          <tbody>
            <?php if (!$list): ?>
              <tr><td colspan="5" class="empty-row">Belum ada jenis layanan.</td></tr>
            <?php endif; ?>
            <?php foreach ($list as $s): ?>
              <tr<?= $edit && (int)$edit['id'] === (int)$s['id'] ? ' class="is-editing"' : '' ?>>
                <td data-card-role="meta" data-label="Kategori" data-sort="<?= h($s['category_name'] ?? 'zzz') ?>">
                  <span class="badge badge-neutral"><?= h($s['category_name'] ?? 'Tanpa kategori') ?></span>
                </td>
                <td data-card-role="code" data-sort="<?= h($s['name']) ?>">
                  <strong><?= h($s['name']) ?></strong><br>
                  <small class="muted"><?= h($s['description']) ?></small>
                </td>
                <td data-card-role="badge">
                  <span class="badge <?= $s['is_active'] ? 'badge-success' : 'badge-neutral' ?>">
                    <?= icon($s['is_active'] ? 'check-circle' : 'x-circle') ?>
                    <?= $s['is_active'] ? 'Aktif' : 'Nonaktif' ?>
                  </span>
                </td>
                <td class="num" data-card-role="meta" data-label="Dipakai" data-sort="<?= (int)$s['used_count'] ?>"><?= (int)$s['used_count'] ?>x</td>
                <td class="actions" data-card-role="actions">
                  <div class="btn-group">
                    <a href="?edit=<?= $s['id'] ?>" class="btn btn-outline btn-sm"><?= icon('pencil') ?><span>Ubah</span></a>
                    <form method="post"
                          data-confirm="Hapus layanan ini?"
                          data-confirm-title="Hapus layanan"
                          data-confirm-label="Ya, hapus"
                          data-confirm-tone="danger">
                      <?= csrfField() ?><button name="delete" value="<?= $s['id'] ?>" class="btn btn-danger-outline btn-sm" aria-label="Hapus <?= h($s['name']) ?>"><?= icon('trash') ?></button>
                    </form>
                  </div>
                </td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    </div>
  </div>
</div>
<?php staffFooter('../'); ?>
