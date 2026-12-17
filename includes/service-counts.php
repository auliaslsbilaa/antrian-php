<?php
// Kartu "Jumlah Layanan" hari ini: Antrian, Mulai, Dilayani, Selesai (usulan #3)
// Dipakai di dashboard Admin dan dashboard CS.
$jl = $jl ?? getServiceCountsToday();
$jlTitle = $jlTitle ?? 'Jumlah Layanan Hari Ini';
?>
<section class="card" aria-label="Jumlah layanan hari ini">
  <div class="card-head">
    <h2 class="card-title"><?= icon('ticket') ?><?= h($jlTitle) ?></h2>
    <?php if (isset($jlTotal)): ?><span class="badge badge-neutral" id="jlTotal"><span id="jlTotalN"><?= (int)$jlTotal ?></span> nomor diambil hari ini</span><?php endif; ?>
  </div>
  <div class="stat-grid">
    <div class="stat">
      <span class="chip-icon tone-warning"><?= icon('hourglass') ?></span>
      <div><div class="n" id="jlAntrian"><?= $jl['antrian'] ?></div><div class="l">Antrian</div></div>
    </div>
    <div class="stat">
      <span class="chip-icon"><?= icon('bell') ?></span>
      <div><div class="n" id="jlMulai"><?= $jl['mulai'] ?></div><div class="l">Mulai</div></div>
    </div>
    <div class="stat">
      <span class="chip-icon"><?= icon('headset') ?></span>
      <div><div class="n" id="jlDilayani"><?= $jl['dilayani'] ?></div><div class="l">Dilayani</div></div>
    </div>
    <div class="stat">
      <span class="chip-icon tone-success"><?= icon('check-circle') ?></span>
      <div><div class="n" id="jlSelesai"><?= $jl['selesai'] ?></div><div class="l">Selesai</div></div>
    </div>
  </div>
</section>