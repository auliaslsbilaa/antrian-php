<?php
const PROFILE_SUCCESS = 'Profil berhasil diperbarui. Seluruh data profil Anda telah lengkap. Anda dapat melanjutkan pengambilan nomor antrean.';
const PROFILE_REQUIRED = ' <span class="profile-required" aria-hidden="true">*</span>';

function profileProgress(array $validation): void {
    $percent = $validation['completion_percentage'];
?>
  <div class="profile-progress">
    <strong><?= $validation['is_complete'] ? 'Profil Lengkap' : 'Kelengkapan Profil' ?></strong>
    <strong><?= $percent ?>%</strong>
    <progress max="100" value="<?= $percent ?>" aria-label="Kelengkapan profil"></progress>
    <span><?= $validation['is_complete'] ? 'Seluruh data profil telah dilengkapi.' :
        $validation['completed_fields'].' dari '.$validation['total_fields'].' data telah dilengkapi.' ?></span>
  </div>
<?php }

function profileFieldError(array $errors, string $key): void {
    if (isset($errors[$key])) echo '<span class="employee-error" id="profile-error-'.$key.'" aria-live="polite">'.h($errors[$key]).'</span>';
}

function genderFields(array $data, array $errors): void { ?>
  <fieldset class="gender-field field"><legend>Jenis kelamin<?= PROFILE_REQUIRED ?></legend>
    <div class="form-pair">
      <?php foreach (['L'=>'Laki-laki','P'=>'Perempuan'] as $code=>$label): ?>
        <label><input type="radio" required name="gender" value="<?= $code ?>" <?= ($data['gender'] ?? '') === $code ? 'checked' : '' ?>>
          <span><?= icon('user') ?><?= $label ?><?= icon('check') ?></span></label>
      <?php endforeach; ?>
    </div>
    <?php profileFieldError($errors,'gender'); ?>
  </fieldset>
<?php }

function companyDateField(array $data, array $errors): void { ?>
  <div class="field">
    <label for="company-established-date">Tanggal berdiri perusahaan / PT<?= PROFILE_REQUIRED ?></label>
    <input id="company-established-date" type="date" name="company_established_date" min="1900-01-01" max="<?= date('Y-m-d') ?>"
           data-placeholder="dd/mm/yyyy" aria-describedby="company-date-hint" required value="<?= h($data['company_established_date'] ?? '') ?>">
    <?php profileFieldError($errors,'company_established_date'); ?>
    <p class="field-hint" id="company-date-hint">Gunakan tanggal pendirian sesuai akta perusahaan.</p>
  </div>
<?php }

function addressFields(array $data, bool $employee, array $errors): void {
    $manual = !empty($data['manual_region']) || (!empty($data['province_name'])
        && !regionCode($data['village_id'] ?? '', 4));
    $labels = REGION_LABELS;
?>
  <fieldset class="region-fields" data-regions>
    <legend>Alamat <?= $employee ? 'perusahaan' : 'domisili' ?></legend>
    <input type="hidden" name="manual_region" value="<?= (int)$manual ?>">
    <div class="form-pair region-grid" <?= $manual ? 'hidden' : '' ?>>
      <?php $previous = ''; foreach (REGION_LEVELS as $key=>$level): ?>
        <label class="field form-label"><?= $labels[$key] ?><?= PROFILE_REQUIRED ?>
          <select name="<?= $key ?>_id" data-level="<?= $level ?>" data-placeholder="Pilih <?= h(strtolower($labels[$key])) ?>"
                  data-value="<?= h($manual ? '' : ($data[$key.'_id'] ?? '')) ?>" required <?= $previous || $manual ? 'disabled' : '' ?>>
            <option value=""><?= $previous ? 'Pilih '.strtolower($previous).' dahulu' : 'Pilih provinsi' ?></option>
          </select>
          <?php if (!$manual) profileFieldError($errors,$key.'_name'); ?>
        </label>
      <?php $previous = $labels[$key]; endforeach; ?>
    </div>
    <div class="form-pair manual-grid" <?= $manual ? '' : 'hidden' ?>>
      <?php foreach ($labels as $key=>$label): ?>
        <label class="field form-label"><?= $label ?><?= PROFILE_REQUIRED ?>
          <input type="text" name="<?= $key ?>_name" required maxlength="150" value="<?= h($data[$key.'_name'] ?? '') ?>" <?= $manual ? '' : 'disabled' ?>>
          <?php if ($manual) profileFieldError($errors,$key.'_name'); ?>
        </label>
      <?php endforeach; ?>
    </div>
    <p class="region-status" role="status"></p>
    <button class="link-btn" type="button" data-retry <?= $manual ? '' : 'hidden' ?>>Muat ulang daftar wilayah</button>
    <button class="link-btn" type="button" data-manual hidden>Wilayah tidak ada? Isi manual</button>
    <label class="field form-label">Detail alamat<?= PROFILE_REQUIRED ?>
      <textarea name="address_detail" required rows="2" maxlength="500" placeholder="Nama jalan, nomor gedung/rumah, RT/RW, atau patokan"><?= h($data['address_detail'] ?? '') ?></textarea>
      <?php profileFieldError($errors,'address_detail'); ?>
    </label>
  </fieldset>
<?php }

function passwordMeter(string $id): void { ?>
  <div class="pw-rules field-hint" id="<?= h($id) ?>" data-password-rules>
    <meter min="0" max="3" value="0" aria-label="Syarat password terpenuhi"></meter>
    <div><span>8+ karakter</span><span>Huruf besar &amp; kecil</span><span>Angka</span></div>
  </div>
<?php }

function confirmPasswordField(string $id, string $name, string $label): void { ?>
  <div class="field">
    <label for="<?= h($id) ?>"><?= h($label) ?></label>
    <div class="input-wrap input-wrap--pw">
      <?= icon('lock') ?>
      <input id="<?= h($id) ?>" name="<?= h($name) ?>" type="password" required autocomplete="new-password" placeholder="Ulangi kata sandi baru">
      <button type="button" class="pw-toggle" data-pw-toggle aria-label="Tampilkan password" aria-pressed="false">
        <?= icon('eye','ic-show') ?><?= icon('eye-off','ic-hide') ?>
      </button>
    </div>
  </div>
<?php }

