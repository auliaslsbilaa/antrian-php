<?php
// Kelola data CS (FR-20)
require_once __DIR__ . '/../includes/session.php';
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/staff-layout.php';
$staff = requireStaff('admin', '../');

$error = $success = null;
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    requireCsrf();
    try {
        if (isset($_POST['create'])) {
            adminCreateCs($_POST['name'] ?? '', $_POST['username'] ?? '', $_POST['password'] ?? '', $_POST['service_mode'] ?? '', $_POST['loket'] ?? '');
            $success = 'CS ditambahkan.';
        } elseif (isset($_POST['update'])) {
            adminUpdateCs((int)$_POST['id'], $_POST['name'] ?? '', $_POST['service_mode'] ?? '', $_POST['loket'] ?? '', isset($_POST['is_active']));
            $success = 'Data CS diperbarui.';
        } elseif (isset($_POST['reset_pw'])) {
            adminResetCsPassword((int)$_POST['id'], $_POST['new_password'] ?? '');
            $success = 'Password CS direset.';
        }
    } catch (Throwable $e) {
        $error = $e instanceof RuntimeException ? $e->getMessage() : 'Terjadi kesalahan, coba lagi.';
    }
}

$list = adminListCs();
$editId = (int)($_GET['edit'] ?? 0);
$edit = null;
foreach ($list as $c) if ((int)$c['id'] === $editId) $edit = $c;

$csStatusMeta = [
    'available' => ['Tersedia', 'success', 'check-circle'],
    'busy'      => ['Melayani', 'warning', 'headset'],
    'offline'   => ['Offline',  'neutral', 'coffee'],
];

staffHeader('Data CS', $staff, 'cs', '../', $edit
    ? [
        ['label' => 'Admin', 'href' => 'index.php', 'icon' => 'shield'],
        ['label' => 'Data CS', 'href' => 'cs.php'],
        ['label' => 'Ubah CS'],
      ]
    : [
        ['label' => 'Admin', 'href' => 'index.php', 'icon' => 'shield'],
        ['label' => 'Data CS'],
      ]
);
?>
<div class="stack">
  <?php if ($error): ?><div class="alert alert-danger" role="alert"><?= icon('alert') ?><span><?= h($error) ?></span></div><?php endif; ?>
  <?php if ($success): ?><div class="alert alert-success" role="status"><?= icon('check-circle') ?><span><?= h($success) ?></span></div><?php endif; ?>

  <div class="split split--rev">
    <div class="stack">
      <?php if ($edit): ?>
        <div class="card">
          <div class="card-head">
            <h2 class="card-title"><?= icon('pencil') ?>Ubah CS: <?= h($edit['username']) ?></h2>
          </div>
          <form method="post">
            <?= csrfField() ?><input type="hidden" name="id" value="<?= (int)$edit['id'] ?>">

            <div class="form-section">Identitas Petugas</div>
            <div class="field">
              <label for="edit_cs_name">Nama</label>
              <input id="edit_cs_name" type="text" name="name" required placeholder="Contoh: Budi Santoso" value="<?= h($edit['name']) ?>">
            </div>

            <div class="form-section">Penugasan &amp; Status</div>
            <div class="field">
              <label for="edit_cs_mode">Mode layanan</label>
              <select id="edit_cs_mode" name="service_mode">
                <?php foreach (['both' => 'Online & Offline', 'online' => 'Online saja', 'offline' => 'Offline saja'] as $v => $l): ?>
                  <option value="<?= $v ?>" <?= $edit['service_mode'] === $v ? 'selected' : '' ?>><?= $l ?></option>
                <?php endforeach; ?>
              </select>
            </div>
            <div class="field">
              <label for="edit_cs_loket">Loket</label>
              <input id="edit_cs_loket" type="text" name="loket" maxlength="20" placeholder="Contoh: Loket 3" aria-describedby="edit-cs-loket-hint" value="<?= h($edit['loket']) ?>">
              <p class="field-hint" id="edit-cs-loket-hint">Wajib untuk mode offline atau keduanya.</p>
            </div>
            <label class="check">
              <input type="checkbox" name="is_active" <?= $edit['is_active'] ? 'checked' : '' ?>>
              <span>Akun aktif</span>
            </label>

            <div class="btn-row mt-4">
              <button name="update" value="1" class="btn btn-primary">Simpan</button>
              <a href="cs.php" class="btn btn-ghost">Batal</a>
            </div>
          </form>
        </div>

        <div class="card">
          <div class="card-head">
            <h2 class="card-title"><?= icon('key') ?>Reset password</h2>
          </div>
          <form method="post">
            <?= csrfField() ?><input type="hidden" name="id" value="<?= (int)$edit['id'] ?>">
            <div class="field">
              <label for="reset_new_pw">Password baru</label>
              <input id="reset_new_pw" type="text" name="new_password" required minlength="6" placeholder="Minimal 6 karakter" aria-describedby="cs-reset-password-hint" autocomplete="off">
              <p class="field-hint" id="cs-reset-password-hint">Minimal 6 karakter.</p>
            </div>
            <button name="reset_pw" value="1" class="btn btn-outline btn-block">Reset password</button>
          </form>
        </div>

      <?php else: ?>
        <div class="card">
          <div class="card-head">
            <h2 class="card-title"><?= icon('plus') ?>Tambah CS</h2>
          </div>
          <form method="post" autocomplete="off">
            <?= csrfField() ?>

            <div class="form-section">Identitas Akun</div>
            <div class="field">
              <label for="add_cs_name">Nama</label>
              <input id="add_cs_name" type="text" name="name" required placeholder="Contoh: Budi Santoso">
            </div>
            <div class="field">
              <label for="add_cs_user">Username</label>
              <input id="add_cs_user" type="text" name="username" required placeholder="Contoh: cs.budi" aria-describedby="cs-username-hint" pattern="[a-zA-Z0-9._-]{3,50}">
              <p class="field-hint" id="cs-username-hint">3&ndash;50 karakter: huruf, angka, titik, garis bawah, atau tanda hubung.</p>
            </div>
            <div class="field">
              <label for="add_cs_pw">Password awal</label>
              <div class="input-wrap input-wrap--pw">
                <?= icon('lock') ?>
                <input id="add_cs_pw" type="password" name="password" required minlength="6" placeholder="Minimal 6 karakter" aria-describedby="cs-create-password-hint" autocomplete="new-password">
                <button type="button" class="pw-toggle" data-pw-toggle aria-pressed="false" aria-label="Tampilkan password">
                  <?= icon('eye', 'ic-show') ?><?= icon('eye-off', 'ic-hide') ?>
                </button>
              </div>
              <p class="field-hint" id="cs-create-password-hint">Minimal 6 karakter.</p>
            </div>

            <div class="form-section">Penugasan Layanan</div>
            <div class="field">
              <label for="add_cs_mode">Mode layanan</label>
              <select id="add_cs_mode" name="service_mode">
                <option value="both">Online &amp; Offline</option>
                <option value="online">Online saja</option>
                <option value="offline">Offline saja</option>
              </select>
            </div>
            <div class="field">
              <label for="add_cs_loket">Loket</label>
              <input id="add_cs_loket" type="text" name="loket" maxlength="20" placeholder="Contoh: Loket 3" aria-describedby="add-cs-loket-hint">
              <p class="field-hint" id="add-cs-loket-hint">Wajib untuk mode offline atau keduanya.</p>
            </div>
            <button name="create" value="1" class="btn btn-primary btn-block">Tambah CS</button>
          </form>
        </div>
      <?php endif; ?>
    </div>

    <div class="card card-flush">
      <div class="card-head">
        <h2 class="card-title"><?= icon('users') ?>Daftar CS</h2>
        <span class="badge badge-neutral"><?= count($list) ?> petugas</span>
      </div>
      <div class="table-wrap">
        <table class="tbl" id="staffDirectory" data-table="true" data-mobile-layout="card" data-filter-col="2" data-search-placeholder="Cari nama CS, username, loket…">
          <thead>
            <tr>
              <th>Nama</th>
              <th>Mode / Loket</th>
              <th data-quick-filter="<?= h(implode('|', array_column($csStatusMeta, 0)) . '|Nonaktif') ?>">Status</th>
              <th class="actions" data-sortable="false">Aksi</th>
            </tr>
          </thead>
          <tbody>
            <?php if (!$list): ?>
              <tr><td colspan="4" class="empty-row">Belum ada data CS.</td></tr>
            <?php endif; ?>
            <?php foreach ($list as $c):
              [$stLbl, $stTone, $stIcon] = $csStatusMeta[$c['cs_status']] ?? [$c['cs_status'], 'neutral', 'info'];
            ?>
              <tr<?= $edit && (int)$edit['id'] === (int)$c['id'] ? ' class="is-editing"' : '' ?>>
                <td data-card-role="code" data-sort="<?= h($c['name']) ?>">
                  <span class="dt-staff-profile"><span class="avatar" aria-hidden="true"><?= h(initialOf($c['name'])) ?></span>
                    <span><strong><?= h($c['name']) ?></strong><br>
                    <small class="muted mono"><?= h($c['username']) ?></small></span>
                  </span>
                </td>
                <td data-card-role="meta" data-label="Mode / Loket">
                  <?= ['online' => 'Online', 'offline' => 'Offline', 'both' => 'Keduanya'][$c['service_mode']] ?><br>
                  <small class="muted"><?= h($c['loket'] ?: '-') ?></small>
                </td>
                <td data-card-role="badge" data-filter-value="<?= h($c['is_active'] ? $stLbl : 'Nonaktif') ?>">
                  <?php if (!$c['is_active']): ?>
                    <span class="badge badge-neutral"><?= icon('x-circle') ?>Nonaktif</span>
                  <?php else: ?>
                    <span class="badge badge-<?= $stTone ?>"><?= icon($stIcon) ?><?= h($stLbl) ?></span>
                  <?php endif; ?>
                </td>
                <td class="actions" data-card-role="actions">
                  <a href="?edit=<?= $c['id'] ?>" class="btn btn-outline btn-sm"><?= icon('pencil') ?><span>Ubah</span></a>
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
