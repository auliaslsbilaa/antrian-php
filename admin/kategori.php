<?php
// Kelola kategori jenis layanan (PBB, BPHTB, PAD, dst.)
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
            adminSaveServiceCategory($id ?: null, $_POST['name'] ?? '', (int)($_POST['sort_order'] ?? 0));
            $success = $id ? 'Kategori diperbarui.' : 'Kategori ditambahkan.';
        } elseif (isset($_POST['delete'])) {
            adminDeleteServiceCategory((int)$_POST['delete']);
            $success = 'Kategori dihapus.';
        }
    } catch (Throwable $e) {
        $error = $e instanceof RuntimeException ? $e->getMessage() : 'Terjadi kesalahan, coba lagi.';
    }
}

$list = adminListServiceCategories();
$editId = (int)($_GET['edit'] ?? 0);
$edit = null;
foreach ($list as $c) if ((int)$c['id'] === $editId) $edit = $c;
$nextOrder = $list ? max(array_column($list, 'sort_order')) + 1 : 1;

staffHeader('Kategori Layanan', $staff, 'kategori', '../', $edit
    ? [
        ['label' => 'Admin', 'href' => 'index.php', 'icon' => 'shield'],
        ['label' => 'Kategori Layanan', 'href' => 'kategori.php'],
        ['label' => 'Ubah Kategori'],
      ]
    : [
        ['label' => 'Admin', 'href' => 'index.php', 'icon' => 'shield'],
        ['label' => 'Kategori Layanan'],
      ]
);
?>
<div class="stack">
  <?php if ($error): ?><div class="alert alert-danger" role="alert"><?= icon('alert') ?><span><?= h($error) ?></span></div><?php endif; ?>
  <?php if ($success): ?><div class="alert alert-success" role="status"><?= icon('check-circle') ?><span><?= h($success) ?></span></div><?php endif; ?>

  <div class="split split--rev">
    <div class="card">
      <div class="card-head">
        <h2 class="card-title"><?= icon($edit ? 'pencil' : 'plus') ?><?= $edit ? 'Ubah kategori' : 'Tambah kategori' ?></h2>
      </div>
      <form method="post">
        <?= csrfField() ?>
        <input type="hidden" name="id" value="<?= $edit ? (int)$edit['id'] : 0 ?>">
        <div class="field">
          <label for="cat_name">Nama kategori</label>
          <input id="cat_name" type="text" name="name" required maxlength="100" placeholder="Contoh: Pajak Daerah" value="<?= h($edit['name'] ?? '') ?>">
        </div>
        <div class="field">
          <label for="cat_order">Urutan tampil</label>
          <input id="cat_order" type="number" name="sort_order" value="<?= (int)($edit['sort_order'] ?? $nextOrder) ?>">
        </div>
        <div class="btn-row mt-4">
          <button name="save" value="1" class="btn btn-primary"><?= $edit ? 'Simpan perubahan' : 'Tambah' ?></button>
          <?php if ($edit): ?><a href="kategori.php" class="btn btn-ghost">Batal</a><?php endif; ?>
        </div>
      </form>
    </div>

    <div class="card card-flush">
      <div class="card-head">
        <h2 class="card-title"><?= icon('folder') ?>Daftar kategori</h2>
        <span class="badge badge-neutral"><?= count($list) ?> kategori</span>
      </div>
      <div class="table-wrap">
        <table class="tbl" data-table="true" data-mobile-layout="card" data-search-placeholder="Cari kategori…">
          <thead>
            <tr>
              <th class="num">Urutan</th>
              <th>Nama</th>
              <th class="num">Layanan</th>
              <th class="actions">Aksi</th>
            </tr>
          </thead>
          <tbody>
            <?php if (!$list): ?>
              <tr><td colspan="4" class="empty-row">Belum ada kategori.</td></tr>
            <?php endif; ?>
            <?php foreach ($list as $c): ?>
              <tr<?= $edit && (int)$edit['id'] === (int)$c['id'] ? ' class="is-editing"' : '' ?>>
                <td class="num" data-card-role="meta" data-label="Urutan"><?= (int)$c['sort_order'] ?></td>
                <td data-card-role="code"><strong><?= h($c['name']) ?></strong></td>
                <td class="num" data-card-role="badge" data-sort="<?= (int)$c['service_count'] ?>"><a class="badge badge-neutral dt-card-link" href="layanan.php"><?= (int)$c['service_count'] ?> layanan</a></td>
                <td class="actions" data-card-role="actions">
                  <div class="btn-group">
                    <a href="?edit=<?= $c['id'] ?>" class="btn btn-outline btn-sm"><?= icon('pencil') ?><span>Ubah</span></a>
                    <form method="post"
                          data-confirm="Hapus kategori ini?"
                          data-confirm-title="Hapus kategori"
                          data-confirm-label="Ya, hapus"
                          data-confirm-tone="danger">
                      <?= csrfField() ?><button name="delete" value="<?= $c['id'] ?>" class="btn btn-danger-outline btn-sm" aria-label="Hapus <?= h($c['name']) ?>"><?= icon('trash') ?></button>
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
