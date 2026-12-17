<?php
// Layar informasi pemanggilan nomor antrian (FR-03, FR-14). Publik, diperbarui lewat polling api/board.php
require_once __DIR__ . '/includes/session.php';
require_once __DIR__ . '/includes/db.php';
require_once __DIR__ . '/includes/ui.php';

$backHref = 'login.php';
$backLabel = 'Masuk';
if (currentCustomer()) {
    $backHref = 'beranda.php';
    $backLabel = 'Beranda';
} elseif ($staffNow = currentStaff()) {
    $backHref = ($staffNow['role'] === 'admin' ? 'admin/index.php' : 'cs/index.php');
    $backLabel = 'Dashboard';
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Layar Antrian - Pelayanan Pajak</title>
<?= faviconLink() ?>
<link rel="stylesheet" href="<?= h(assetUrl('style.css')) ?>">
</head>
<body>
<div class="display">
  <header class="display-bar">
    <div class="brand">
      <span class="brand-mark"><?= icon('monitor') ?></span>
      <span class="brand-text">Layar Antrian<small>Pelayanan Pajak</small></span>
    </div>
    <p id="clock" class="display-clock" aria-live="off">&nbsp;</p>
    <a href="<?= h($backHref) ?>" class="back-link"><?= icon('arrow-left') ?><span><?= h($backLabel) ?></span></a>
  </header>

  <main class="display-main" id="main">
    <div id="callBanner" class="call-banner" role="alert" hidden></div>
    <div class="board" id="board" aria-live="polite"></div>
    <footer class="display-foot">
      <span>Diperbarui otomatis setiap 3 detik.</span>
      <button type="button" id="soundBtn" class="btn btn-outline btn-sm" aria-pressed="false">
        <?= icon('volume') ?><span>Aktifkan suara panggilan</span>
      </button>
    </footer>
  </main>
</div>

<script src="<?= h(assetUrl('assets/app.js')) ?>"></script>
<script>
(function () {
  const labels = { online: 'Online', offline: 'Offline (Loket)' };
  const statusText = { connecting: 'Menghubungkan', calling: 'Dipanggil', serving: 'Dilayani' };
  let soundOn = false;
  let known = null; // kode nomor yang sudah pernah dipanggil (agar hanya suara untuk panggilan baru)

  const soundBtn = document.getElementById('soundBtn');
  const soundLabel = soundBtn.querySelector('span');
  soundBtn.addEventListener('click', function () {
    soundOn = !soundOn;
    soundBtn.setAttribute('aria-pressed', soundOn ? 'true' : 'false');
    soundBtn.classList.toggle('btn-primary', soundOn);
    soundBtn.classList.toggle('btn-outline', !soundOn);
    if (soundLabel) soundLabel.textContent = soundOn ? 'Suara panggilan aktif' : 'Aktifkan suara panggilan';
    if (soundOn) speak('Suara panggilan diaktifkan');
  });

  function speak(text) {
    if (!soundOn || !('speechSynthesis' in window)) return;
    const u = new SpeechSynthesisUtterance(text);
    u.lang = 'id-ID'; u.rate = 0.9;
    speechSynthesis.cancel(); speechSynthesis.speak(u);
  }

  function spell(code) { // "L-003" -> "L 0 0 3" agar terbaca jelas
    return code.replace('-', ' ').split('').join(' ');
  }

  function render(data) {
    document.getElementById('clock').textContent = data.time + ' WIB';
    const el = document.getElementById('board');
    el.innerHTML = '';
    const calledNow = [];
    ['offline', 'online'].forEach(function (ch) {
      const b = data.board[ch];
      const main = b.active.find(a => a.status === 'calling') || b.active[0];
      const card = document.createElement('section');
      card.className = 'board-card' + (main && main.status === 'calling' ? ' calling' : '');
      let html = '<div class="name">' + labels[ch] + '</div>';
      html += '<div class="serving ' + (main ? '' : 'empty') + '">' + (main ? escapeHtml(main.ticket_code) : 'Belum ada') + '</div>';
      if (main) html += '<div class="waiting">' + (statusText[main.status] || '') + (main.loket ? ' &middot; ' + escapeHtml(main.loket) : (main.cs_name ? ' &middot; ' + escapeHtml(main.cs_name) : '')) + '</div>';
      if (b.active.length > 1) {
        html += '<div class="others">' + b.active.filter(a => a !== main).map(a =>
          '<span class="pill pill-ok mono">' + escapeHtml(a.ticket_code) + (a.loket ? ' &rarr; ' + escapeHtml(a.loket) : '') + '</span>').join(' ') + '</div>';
      }
      html += '<div class="waiting">' + b.waiting + ' menunggu' +
              (b.next.length ? ' &middot; berikut: ' + b.next.slice(0, 3).map(escapeHtml).join(', ') : '') + '</div>';
      card.innerHTML = html;
      el.appendChild(card);
      b.active.forEach(a => { if (a.status === 'calling') calledNow.push(a); });
    });

    // spanduk + suara untuk panggilan offline yang baru
    const banner = document.getElementById('callBanner');
    const fresh = calledNow.filter(a => known !== null && !known.has(a.ticket_code));
    if (fresh.length) {
      const a = fresh[0];
      banner.hidden = false;
      banner.innerHTML = 'Nomor <strong>' + escapeHtml(a.ticket_code) + '</strong> silakan menuju <strong>' + escapeHtml(a.loket || '') + '</strong>';
      speak('Nomor antrian ' + spell(a.ticket_code) + ', silakan menuju ' + (a.loket || 'loket'));
      setTimeout(() => { banner.hidden = true; }, 12000);
    }
    known = new Set(calledNow.map(a => a.ticket_code));
  }

  pollJson('api/board.php', 3000, render);
})();
</script>
</body>
</html>
