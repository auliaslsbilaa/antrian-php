/* JS bersama: polling status (REST/JSON), timer, chat, nav drawer.
 * Komunikasi real-time memakai polling berkala (sesuai SRS 6.2). */

// Panggil endpoint dengan recursive setTimeout, AbortController timeout, jeda saat tab tidak aktif,
// dan hanya memanggil onData ketika payload JSON benar-benar berubah.
function pollJson(url, intervalMs, onData) {
  let stopped = false;
  let inFlight = false;
  let timer = null;
  let activeCtrl = null;
  let lastJson = null;

  function schedule() {
    if (timer) { clearTimeout(timer); timer = null; }
    if (stopped || (typeof document !== 'undefined' && document.hidden)) return;
    timer = setTimeout(tick, intervalMs);
  }

  async function tick() {
    timer = null;
    if (stopped || inFlight || (typeof document !== 'undefined' && document.hidden)) return;
    inFlight = true;
    let timeoutId = null;
    const ctrl = typeof AbortController !== 'undefined' ? new AbortController() : null;
    activeCtrl = ctrl;
    if (ctrl) timeoutId = setTimeout(() => ctrl.abort(), 9000);
    try {
      const opts = { credentials: 'same-origin', cache: 'no-store' };
      if (ctrl) opts.signal = ctrl.signal;
      const r = await fetch(url, opts);
      if (r.status === 401 || r.status === 403) { stopped = true; location.reload(); return; }
      if (r.ok) {
        const data = await r.json();
        const sig = JSON.stringify(data);
        if (sig !== lastJson) {
          lastJson = sig;
          onData(data);
        }
      }
    } catch (e) { /* koneksi putus / dibatalkan: coba lagi di tick berikutnya */ }
    finally {
      if (timeoutId) clearTimeout(timeoutId);
      if (activeCtrl === ctrl) activeCtrl = null;
      inFlight = false;
    }
    schedule();
  }

  function onVis() {
    if (stopped) return;
    if (document.hidden) {
      if (timer) { clearTimeout(timer); timer = null; }
      if (activeCtrl) { try { activeCtrl.abort(); } catch (e) {} activeCtrl = null; }
    } else {
      tick();
    }
  }

  function stop() {
    stopped = true;
    if (timer) { clearTimeout(timer); timer = null; }
    if (activeCtrl) { try { activeCtrl.abort(); } catch (e) {} activeCtrl = null; }
    if (typeof document !== 'undefined' && document.removeEventListener) {
      document.removeEventListener('visibilitychange', onVis);
    }
  }

  if (typeof document !== 'undefined' && document.addEventListener) {
    document.addEventListener('visibilitychange', onVis);
  }
  if (typeof window !== 'undefined' && window.addEventListener) {
    window.addEventListener('pagehide', stop, { once: true });
  }

  tick();
  return stop;
}

function fmtClock(sec) {
  sec = Math.max(0, Math.floor(sec));
  return String(Math.floor(sec / 60)).padStart(2, '0') + ':' + String(sec % 60).padStart(2, '0');
}

// Hitung mundur lokal dari sisa detik server; onEnd dipanggil sekali saat 0.
// marks: [{at: detikSisa, fn: () => ...}] -> peringatan "waktu menipis". Hanya ambang TERKECIL yang
// sudah terlewati yang dipanggil (mis. halaman dibuka saat sisa 40 dtk -> hanya peringatan 60 dtk).
function startCountdown(el, seconds, onEnd, marks) {
  if (!el || seconds === null || seconds === undefined) return;
  const end = Date.now() + seconds * 1000;
  const list = (marks || []).slice().sort((x, y) => y.at - x.at); // besar -> kecil
  const fired = new Set();
  let ended = false;
  function tick() {
    const left = (end - Date.now()) / 1000;
    el.textContent = fmtClock(left);
    el.classList.toggle('danger', left <= 60);
    let hit = null;
    list.forEach(m => { if (left <= m.at) hit = m; }); // hit = ambang terkecil yang terlewati
    if (hit && !fired.has(hit.at)) {
      list.forEach(m => { if (m.at >= hit.at) fired.add(m.at); });
      if (left > 0) hit.fn(Math.ceil(left));
    }
    if (left <= 0 && !ended) { ended = true; clearInterval(id); if (onEnd) onEnd(); }
  }
  const id = setInterval(tick, 500);
  tick();
}

function escapeHtml(s) {
  return String(s).replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
}

// Widget chat customer <-> CS.
// cfg: {ticketId, as, csrf, apiUrl, box, form, input, onIncoming(msgs), onRead(id)}
// - Setiap pesan dirender SEKALI (dideduplikasi berdasar id), jadi aman walau polling dan respons POST
//   mengembalikan pesan yang sama.
// - onIncoming dipanggil hanya untuk pesan BARU dari lawan bicara (bukan riwayat saat halaman dibuka).
function initChat(cfg) {
  const seen = new Set();
  let lastId = 0;
  let primed = false; // false sampai polling pertama selesai (riwayat awal tidak memicu notifikasi)
  const box = document.querySelector(cfg.box);
  const form = document.querySelector(cfg.form);
  const input = document.querySelector(cfg.input);
  const base = cfg.apiUrl + '?ticket_id=' + cfg.ticketId + '&as=' + cfg.as;
  const unreadElements = cfg.onRead ? new Map() : null;
  const readObserver = cfg.onRead && typeof IntersectionObserver === 'function'
    ? new IntersectionObserver(entries => {
        entries.forEach(entry => {
          const message = unreadElements.get(entry.target);
          if (message) message.visible = entry.intersectionRatio >= .5;
        });
        reportRead();
      }, { threshold: .5 })
    : null;

  function reportRead() {
    if (document.hidden || !document.hasFocus()) return;
    let readThrough = 0;
    for (const message of unreadElements.values()) {
      if (message.visible) readThrough = Math.max(readThrough, message.id);
    }
    if (!readThrough) return;
    cfg.onRead(readThrough);
    for (const [element, message] of unreadElements) {
      if (message.id <= readThrough) {
        readObserver.unobserve(element);
        unreadElements.delete(element);
      }
    }
  }

  if (readObserver) {
    window.addEventListener('focus', reportRead);
    document.addEventListener('visibilitychange', reportRead);
  }

  function render(msgs) {
    const fresh = (msgs || []).filter(m => !seen.has(m.id));
    if (!fresh.length) return;
    const stick = box.scrollTop + box.clientHeight >= box.scrollHeight - 30;
    let mineSent = false;
    const incoming = [];
    fresh.forEach(m => {
      seen.add(m.id);
      lastId = Math.max(lastId, m.id);
      const mine = m.sender === cfg.as;
      if (mine) mineSent = true; else incoming.push(m);
      const div = document.createElement('div');
      div.className = 'chat-msg ' + (mine ? 'mine' : 'theirs');
      div.innerHTML = '<span>' + escapeHtml(m.body) + '</span><small>' + escapeHtml(String(m.created_at).substring(11, 16)) + '</small>';
      box.appendChild(div);
      if (!mine && readObserver) {
        unreadElements.set(div, { id: Number(m.id), visible: false });
        readObserver.observe(div);
      }
    });
    if (stick || mineSent) box.scrollTop = box.scrollHeight;
    if (primed && incoming.length && cfg.onIncoming) cfg.onIncoming(incoming);
  }

  function setClosed(open) {
    if (open) return;
    input.disabled = true;
    input.placeholder = 'Sesi chat telah berakhir';
  }

  // polling pesan baru memakai id pesan terakhir ('after'); tetap jalan di tab latar belakang
  (async function loop() {
    try {
      const r = await fetch(base + '&after=' + lastId, { credentials: 'same-origin', cache: 'no-store' });
      if (r.ok) {
        const d = await r.json();
        render(d.messages);
        primed = true;
        setClosed(d.open);
      }
    } catch (e) {}
    setTimeout(loop, 2500);
  })();

  let sending = false;
  form.addEventListener('submit', async function (e) {
    e.preventDefault();
    const body = input.value.trim();
    if (!body || sending) return;
    sending = true;
    input.value = '';
    const fd = new FormData();
    fd.append('ticket_id', cfg.ticketId); fd.append('as', cfg.as); fd.append('body', body);
    fd.append('after', lastId); // server hanya mengembalikan pesan yang belum diterima klien
    try {
      const r = await fetch(cfg.apiUrl, { method: 'POST', body: fd, credentials: 'same-origin', headers: { 'X-CSRF-Token': cfg.csrf } });
      const d = await r.json();
      if (d.messages) { render(d.messages); setClosed(d.open); }
      else if (d.error) { alert(d.error); input.value = body; }
    } catch (err) { alert('Pesan gagal terkirim. Periksa koneksi Anda.'); input.value = body; }
    sending = false;
    input.focus();
  });
}

// Drawer menu (layar lebar)
document.addEventListener('click', function (e) {
  if (e.target.closest('.menu-toggle')) document.body.classList.toggle('nav-open');
  else if (e.target.closest('.nav-backdrop')) document.body.classList.remove('nav-open');
});
