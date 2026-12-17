<?php
function uploadedFileInfo(array $doc): void {
    $url = 'dokumen.php?id=' . (int)$doc['id'];
    $time = strtotime($doc['uploaded_at'] ?? '');
    ?>
    <span class="upload-kind"><?= h(strtoupper(pathinfo($doc['original_name'], PATHINFO_EXTENSION))) ?></span>
    <div class="main">
      <a href="<?= h($url) ?>" target="_blank" rel="noopener"><?= h($doc['original_name']) ?></a>
      <small class="muted"><?= h(formatFileSize((int)$doc['file_size'])) ?><?= $time ? ' · ' . date('d/m/Y H:i', $time) : '' ?></small>
    </div>
    <a class="btn btn-ghost btn-sm" href="<?= h($url) ?>&amp;dl=1" aria-label="Unduh <?= h($doc['original_name']) ?>"><?= icon('download') ?></a>
<?php }

function documentPicker(bool $staff = false): void {
    $id = $staff ? 'csDocFiles' : 'docFiles';
    $hint = $staff ? 'cs-doc-files-hint' : 'doc-files-hint';
    $groups = [['pdf'], ['jpg', 'jpeg', 'png'], ['doc', 'docx'], ['xls', 'xlsx']];
    ?>
    <div class="upload-picker" data-upload-picker data-max-mb="<?= (int)DOC_MAX_MB ?>"
         data-max-files="<?= (int)ini_get('max_file_uploads') ?>">
      <input id="<?= $id ?>" class="file-input" type="file" name="dokumen[]" multiple required
             aria-label="<?= $staff ? 'Dokumen untuk pengunjung' : 'Dokumen persyaratan' ?>"
             aria-describedby="<?= $hint ?>" accept=".<?= h(implode(',.', DOC_ALLOWED_EXT)) ?>">
      <div class="upload-zone" hidden>
        <span class="chip-icon"><?= icon('file-text') ?></span>
        <div class="upload-copy">
          <strong class="upload-wide">Seret &amp; lepas dokumen ke sini</strong>
          <span class="upload-wide muted">atau pilih berkas dari perangkat Anda</span>
          <strong class="upload-small">Ketuk untuk memilih dokumen<?= $staff ? ' untuk pengunjung' : ' persyaratan' ?></strong>
          <strong class="upload-drop">Lepaskan berkas untuk menambahkan</strong>
        </div>
        <button type="button" class="btn btn-outline" aria-describedby="<?= $hint ?>">Pilih Berkas</button>
      </div>
      <div id="<?= $hint ?>" class="upload-info muted">
        <?php foreach ($groups as $group):
            $extensions = array_intersect($group, DOC_ALLOWED_EXT);
            if (!$extensions) continue; ?>
          <span class="badge badge-neutral"><?= h(strtoupper(implode(' / ', $extensions))) ?></span>
        <?php endforeach; ?>
        <span>Maks. <?= (int)DOC_MAX_MB ?> MB per berkas</span>
        <span><?= $staff ? 'Pengunjung dapat melihat dokumen di Detail Antrian.' : 'Unggah minimal satu dokumen agar dapat dilayani.' ?></span>
      </div>
      <div class="upload-errors" aria-live="polite"></div>
      <div class="upload-queue" hidden>
        <div class="upload-tools">
          <strong>Berkas Siap Diunggah</strong>
          <button type="button" class="btn btn-ghost" data-add>Tambah berkas lagi</button>
          <button type="button" class="btn btn-ghost" data-clear>Bersihkan semua</button>
        </div>
        <ul class="doc-list"></ul>
      </div>
      <template>
        <li>
          <span class="upload-kind"></span>
          <div class="main"><strong></strong><small class="muted"></small></div>
          <button type="button" class="btn btn-ghost"><?= icon('x') ?></button>
        </li>
      </template>
      <button type="submit" class="btn btn-primary btn-block" data-no-loading><?= icon('plus') ?><span aria-live="polite">Unggah Dokumen</span></button>
    </div>
    <script defer src="<?= h(assetUrl('assets/file-upload.js', $staff ? '../' : '')) ?>"></script>
<?php }
