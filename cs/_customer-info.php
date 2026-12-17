<?php /* Data diri customer yang sedang ditangani (hanya tampil untuk CS yang ditugaskan - NFR-02). Butuh $cur. */ ?>
<div class="staff-ticket-details" data-staff-disclosure data-row-key="<?= (int)$cur['id'] ?>">
  <?php if ($cur['customer_type'] === 'pegawai'): ?>
    <span class="badge badge-info"><?= icon('building') ?>Perwakilan Perusahaan</span>
  <?php endif; ?>
  <div class="staff-ticket-summary">
    <div><strong><?= h($cur['customer_name']) ?></strong><br>
      <span class="muted"><?= h($cur['service_name']) ?> · <?= $cur['channel'] === 'online' ? 'Online' : 'Offline' ?></span></div>
    <button type="button" class="dt-disclosure" aria-expanded="false" aria-controls="cs-ticket-details-<?= (int)$cur['id'] ?>">
      <span>Detail</span><?= icon('chevron-down') ?>
    </button>
  </div>
  <div id="cs-ticket-details-<?= (int)$cur['id'] ?>" class="dt-expand-track">
    <div class="dt-expand-content">
<div class="info-grid">
  <div><span>Nama</span><strong><?= h($cur['customer_name']) ?></strong></div>
  <?php if (!empty($cur['gender'])): ?><div><span>Jenis kelamin</span><strong><?= $cur['gender'] === 'L' ? 'Laki-laki' : 'Perempuan' ?></strong></div><?php endif; ?>
  <?php if (!empty($cur['company_established_date'])): ?><div><span>Perusahaan berdiri</span><strong><?= h(date('d/m/Y', strtotime($cur['company_established_date']))) ?></strong></div><?php endif; ?>
  <?php if ($address = fullAddress($cur)): ?><div class="address-summary"><span>Alamat</span><strong><?= h($address) ?></strong></div><?php endif; ?>
  <?php if ($cur['customer_type'] === 'pegawai'): ?>
    <div><span>Perusahaan / instansi</span><strong><?= h($cur['company_name']) ?></strong></div>
    <div><span>NPWP</span><strong><?= h(formatNpwp($cur['nik_npwp'])) ?></strong></div>
    <?php if ($cur['job_title'] !== null): ?><div><span>Jabatan / bagian</span><strong><?= h($cur['job_title']) ?></strong></div><?php endif; ?>
  <?php else: ?>
    <div><span>NIK / NPWP</span><strong><?= h($cur['nik_npwp']) ?></strong></div>
  <?php endif; ?>
  <div><span>Kontak</span><strong><?= h($cur['phone'] ?: '-') ?></strong></div>
  <div><span>Email</span><strong><?= h($cur['email'] ?: '-') ?></strong></div>
  <div><span>Jenis layanan</span><strong><?= h($cur['service_name']) ?></strong></div>
  <div><span>Metode</span><strong><?= $cur['channel'] === 'online' ? 'Online' : 'Offline' ?></strong></div>
</div>
<?php
$allDocs = getTicketDocuments((int)$cur['id']);
$custDocs = array_values(array_filter($allDocs, fn($d) => $d['uploaded_by'] === 'customer'));
$myDocs   = array_values(array_filter($allDocs, fn($d) => $d['uploaded_by'] === 'cs'));
?>
<div class="doc-cs">
  <strong>Dokumen dari customer (<?= count($custDocs) ?>)</strong>
  <?php if (!$custDocs): ?>
    <p class="muted m-0">Tidak ada dokumen.</p>
  <?php else: ?>
    <ul class="doc-list">
      <?php foreach ($custDocs as $d): ?>
        <li>
          <span class="chip-icon"><?= icon('file-text') ?></span>
          <div class="main">
            <a href="../dokumen.php?id=<?= (int)$d['id'] ?>" target="_blank" rel="noopener"><?= h($d['original_name']) ?></a>
            <small class="muted"><?= h(formatFileSize((int)$d['file_size'])) ?></small>
          </div>
        </li>
      <?php endforeach; ?>
    </ul>
  <?php endif; ?>
</div>

<div class="doc-cs">
  <strong>Dokumen dari CS (<?= count($myDocs) ?>)</strong>
  <?php if ($docFlash): ?>
    <?php if (!empty($docFlash['ok'])): ?>
      <div class="alert alert-success" role="status"><?= icon('check-circle') ?><span><?= (int)$docFlash['ok'] ?> dokumen berhasil diunggah.</span></div>
    <?php endif; ?>
    <?php foreach ($docFlash['err'] as $m): ?>
      <div class="alert alert-danger" role="alert"><?= icon('alert') ?><span><?= h($m) ?></span></div>
    <?php endforeach; ?>
  <?php endif; ?>

  <?php if ($myDocs): ?>
    <ul class="doc-list">
      <?php foreach ($myDocs as $d): ?>
        <li>
          <span class="chip-icon"><?= icon('headset') ?></span>
          <div class="main">
            <a href="../dokumen.php?id=<?= (int)$d['id'] ?>" target="_blank" rel="noopener"><?= h($d['original_name']) ?></a>
            <small class="muted"><?= h(formatFileSize((int)$d['file_size'])) ?></small>
          </div>
          <form method="post" data-confirm="Hapus dokumen ini?" data-confirm-title="Hapus dokumen"
                data-confirm-label="Ya, hapus" data-confirm-tone="danger">
            <?= csrfField() ?><input type="hidden" name="ticket_id" value="<?= (int)$cur['id'] ?>">
            <button name="delete_doc" value="<?= (int)$d['id'] ?>" class="btn btn-danger-outline btn-sm" aria-label="Hapus <?= h($d['original_name']) ?>"><?= icon('trash') ?></button>
          </form>
        </li>
      <?php endforeach; ?>
    </ul>
  <?php endif; ?>

  <form method="post" enctype="multipart/form-data" class="doc-form mt-4">
    <?= csrfField() ?>
    <input type="hidden" name="ticket_id" value="<?= (int)$cur['id'] ?>">
    <input type="hidden" name="upload_doc" value="1">
    <?php require_once __DIR__ . '/../includes/file-upload.php'; documentPicker(true); ?>
  </form>
</div>
    </div>
  </div>
</div>
