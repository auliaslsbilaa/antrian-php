/* Notifier: pemberitahuan untuk pesan masuk, peringatan waktu menipis, dan customer/panggilan baru.
 * Lapisan yang dipakai bersamaan:
 *   1. Toast di dalam halaman     (selalu)
 *   2. Suara                      (setelah ada interaksi pertama - aturan autoplay browser)
 *   3. Badge/judul tab berkedip   (saat tab di latar belakang)
 *   4. Notifikasi sistem          (saat tab di latar belakang & izin diberikan; via Service Worker)
 * Catatan: ini bekerja selama halaman masih terbuka (tab boleh di belakang). Untuk notifikasi saat browser
 * ditutup diperlukan Web Push (VAPID + HTTPS), lihat README. sw.js sudah punya handler 'push'. */
const Notifier = (function () {
  const state = { swReg: null, unread: 0, baseTitle: document.title, flashTimer: null, audio: null, opts: {} };

  function supportsNotification() { return 'Notification' in window; }
  function secureEnough() {
    return location.protocol === 'https:' || ['localhost', '127.0.0.1', '[::1]'].includes(location.hostname);
  }

  // ---------- util: tampil sekali per tab-session (mis. jangan notif ulang saat halaman reload) ----------
  function once(key, fn) {
    const k = 'notif:' + key;
    try { if (sessionStorage.getItem(k)) return false; sessionStorage.setItem(k, '1'); } catch (e) {}
    fn();
    return true;
  }

  // ---------- suara ----------
  function unlockAudio() {
    try {
      if (!state.audio) state.audio = new (window.AudioContext || window.webkitAudioContext)();
      if (state.audio.state === 'suspended') state.audio.resume();
    } catch (e) {}
  }
  function beep(level) {
    try {
      unlockAudio();
      const ctx = state.audio;
      if (!ctx || ctx.state !== 'running') return; // belum ada interaksi -> diam (bukan error)
      const pattern = level === 'warn' ? [[880, 0], [880, 0.22], [880, 0.44]] : [[660, 0], [880, 0.16]];
      pattern.forEach(function (p) {
        const o = ctx.createOscillator(), g = ctx.createGain();
        o.type = 'sine'; o.frequency.value = p[0]; o.connect(g); g.connect(ctx.destination);
        const t = ctx.currentTime + p[1];
        g.gain.setValueAtTime(0.0001, t); g.gain.exponentialRampToValueAtTime(0.15, t + 0.02); g.gain.exponentialRampToValueAtTime(0.0001, t + 0.15);
        o.start(t); o.stop(t + 0.16);
      });
    } catch (e) {}
    if (level === 'warn' && navigator.vibrate) navigator.vibrate([200, 100, 200]);
  }

  // ---------- toast ----------
  function toast(title, body, level, url) {
    let box = document.getElementById('toastBox');
    if (!box) { box = document.createElement('div'); box.id = 'toastBox'; box.setAttribute('aria-live', 'polite'); document.body.appendChild(box); }
    const el = document.createElement('div');
    el.className = 'toast toast-' + (level || 'info');
    el.innerHTML = '<strong></strong><span></span>';
    el.firstChild.textContent = title; el.lastChild.textContent = body || '';
    el.addEventListener('click', function () {
      el.remove();
      if (url && new URL(url, location.href).href !== location.href) location.href = url; // buka halaman terkait
    });
    box.appendChild(el);
    while (box.children.length > 4) box.firstChild.remove();
    setTimeout(function () { el.classList.add('out'); setTimeout(function () { el.remove(); }, 400); }, level === 'warn' ? 9000 : 6000);
  }

  // ---------- judul tab ----------
  function startFlash(text) {
    state.unread++;
    stopFlash(true);
    let on = false;
    state.flashTimer = setInterval(function () {
      on = !on;
      document.title = on ? '🔔 ' + text : '(' + state.unread + ') ' + state.baseTitle;
    }, 1000);
    document.title = '(' + state.unread + ') ' + state.baseTitle;
  }
  function stopFlash(keepCount) {
    if (state.flashTimer) { clearInterval(state.flashTimer); state.flashTimer = null; }
    if (!keepCount) { state.unread = 0; document.title = state.baseTitle; }
  }

  // ---------- notifikasi sistem ----------
  function systemNotify(title, body, tag, level, url) {
    if (!supportsNotification() || Notification.permission !== 'granted') return;
    const target = new URL(url || location.href, location.href).href;
    const o = { body: body || '', tag: tag || undefined, renotify: !!tag, requireInteraction: level === 'warn', data: { url: target } };
    try {
      if (state.swReg && state.swReg.showNotification) { state.swReg.showNotification(title, o); return; }
      const n = new Notification(title, o);
      n.onclick = function () { window.focus(); n.close(); if (target !== location.href) location.href = target; };
    } catch (e) {}
  }

  function inBackground() { return document.hidden || !document.hasFocus(); }

  // Tampilkan pemberitahuan. opts: {title, body, tag, level: 'info'|'warn', url}
  // Tab terlihat -> toast + suara. Tab di belakang -> notifikasi sistem (bunyi dari OS) + judul tab berkedip.
  // Suara hanya diputar di tab yang terlihat agar beberapa tab terbuka tidak berbunyi bersamaan.
  function notify(opts) {
    if (state.opts.role === 'customer') { CustomerNotifier.notify(opts); return; }
    const level = opts.level || 'info';
    toast(opts.title, opts.body, level, opts.url);
    if (!document.hidden) beep(level);
    if (inBackground()) {
      systemNotify(opts.title, opts.body, opts.tag, level, opts.url);
      startFlash(opts.title);
    }
  }

  // ---------- banner izin ----------
  function mountBanner() {
    if (!supportsNotification()) return;
    const host = document.querySelector('.content');
    if (!host) return;
    let bar = document.getElementById('notifyBanner');
    if (bar) bar.remove();
    if (Notification.permission === 'granted') return;
    bar = document.createElement('div');
    bar.id = 'notifyBanner'; bar.className = 'notify-banner';
    if (Notification.permission === 'denied') {
      bar.innerHTML = '<span>🔕 Notifikasi diblokir di browser. Anda tetap mendapat pemberitahuan di halaman ini; izinkan lewat ikon gembok di address bar untuk notifikasi saat tab di belakang.</span>';
    } else if (!secureEnough()) {
      bar.innerHTML = '<span>🔔 Notifikasi sistem memerlukan HTTPS (atau localhost). Pemberitahuan di halaman tetap aktif.</span>';
    } else {
      bar.innerHTML = '<span>🔔 Aktifkan notifikasi agar Anda tahu ada pesan masuk dan waktu sesi hampir habis, walau tab ini di belakang.</span><button type="button" class="btn-primary">Aktifkan</button>';
      bar.querySelector('button').addEventListener('click', function () {
        unlockAudio();
        Notification.requestPermission().then(function (p) {
          mountBanner();
          if (p === 'granted') { toast('Notifikasi aktif', 'Anda akan diberi tahu walau tab ini di belakang.', 'info'); beep('info'); }
        });
      });
    }
    host.insertBefore(bar, host.firstChild);
  }

  function init(opts) {
    state.opts = opts || {};
    if (state.opts.role === 'customer') { CustomerNotifier.init(state.opts); return; }
    state.baseTitle = document.title;
    ['pointerdown', 'keydown', 'touchstart'].forEach(function (ev) { document.addEventListener(ev, unlockAudio, { once: true, passive: true }); });
    window.addEventListener('focus', function () { stopFlash(false); });
    document.addEventListener('visibilitychange', function () { if (!document.hidden) stopFlash(false); });
    if ('serviceWorker' in navigator && secureEnough()) {
      navigator.serviceWorker.register(state.opts.swUrl || 'sw.js').then(function (reg) { state.swReg = reg; }).catch(function () {});
    }
    mountBanner();
  }

  return { init: init, notify: notify, once: once };
})();

const CustomerNotifier = (function () {
  const copy = {
    default: ['Belum diaktifkan', 'Izinkan notifikasi untuk menerima panggilan antrean dan pesan CS saat tab di latar depan atau belakang.'],
    granted: ['Diizinkan oleh browser', 'Gunakan tes untuk memastikan notifikasi tampil. Periksa pengaturan notifikasi perangkat jika popup tidak terlihat.'],
    denied: ['Diblokir oleh browser', 'Buka kontrol situs di sebelah alamat browser, lalu ubah izin Notifikasi menjadi Izinkan. Pemberitahuan di portal tetap tersedia.'],
    insecure: ['Koneksi perlu HTTPS', 'Buka portal lewat HTTPS atau localhost untuk menampilkan notifikasi sistem. Pemberitahuan di portal, suara, dan penanda tab tetap tersedia.'],
    unsupported: ['Notifikasi sistem tidak tersedia', 'Gunakan browser yang mendukung notifikasi situs. Pemberitahuan di portal, suara, dan penanda tab tetap tersedia.'],
  };
  let base, namespace, banner, panel, channel, ledgerKey, worker, audio, flashTimer;
  let title, unread = 0, muted = false, dismissed = false, initialized = false;
  const ledger = new Map();
  const inFlight = new Set();
  const pending = [];
  const visible = () => !document.hidden && document.hasFocus();
  const sleep = delay => new Promise(resolve => setTimeout(resolve, delay));
  const preference = () => namespace + ':muted';

  function stored(key) {
    try { return localStorage.getItem(key); } catch (e) { return null; }
  }

  function persist(key, value) {
    try { localStorage.setItem(key, value); return true; } catch (e) { return false; }
  }

  function permission() {
    if (!window.isSecureContext) return 'insecure';
    return 'Notification' in window ? Notification.permission : 'unsupported';
  }

  function refreshSettings() {
    const status = permission();
    const [label, hint] = copy[status];
    if (banner) {
      banner.hidden = !!panel || dismissed || status === 'granted';
      banner.dataset.state = status;
      banner.querySelector('strong').textContent = status === 'default' ? 'Pemberitahuan antrean' : label;
      banner.querySelector('[data-notify-hint]').textContent = hint;
      banner.querySelector('[data-notify-enable]').hidden = status !== 'default';
      banner.querySelector('[data-notify-settings]').hidden = status === 'default';
    }
    if (panel) {
      panel.querySelector('[data-notify-state]').textContent = label;
      panel.querySelector('[data-notify-state]').dataset.state = status;
      panel.querySelector('[data-notify-hint]').textContent = hint;
      panel.querySelector('[data-notify-enable]').hidden = status !== 'default';
      panel.querySelector('[data-notify-sound]').checked = !muted;
    }
  }

  async function enable(button) {
    unlockAudio();
    button.disabled = true;
    try {
      const result = await Notification.requestPermission();
      if (result === 'granted') PortalFeedback.toast({ title: 'Izin notifikasi aktif', body: 'Jalankan tes di Profil untuk memeriksa tampilan popup.', url: new URL('profil.php#notifikasi', base).href });
    } catch (e) {
      PortalFeedback.toast({ title: 'Izin belum dapat diminta', body: 'Periksa setelan notifikasi untuk situs ini.' });
    } finally {
      button.disabled = false;
      refreshSettings();
    }
  }

  function unlockAudio() {
    if (muted) return;
    try {
      const Audio = window.AudioContext || window.webkitAudioContext;
      if (!Audio) return;
      audio ||= new Audio();
      if (audio.state !== 'running') audio.resume().catch(() => {});
    } catch (e) {}
  }

  function chime(level) {
    if (muted || audio?.state !== 'running') return false;
    try {
      const notes = level === 'warn' ? [740, 880] : [660, 784];
      notes.forEach((frequency, index) => {
        const note = audio.createOscillator();
        const gain = audio.createGain();
        note.frequency.value = frequency;
        note.connect(gain);
        gain.connect(audio.destination);
        const start = audio.currentTime + index * .15;
        gain.gain.setValueAtTime(.001, start);
        gain.gain.exponentialRampToValueAtTime(.065, start + .02);
        gain.gain.exponentialRampToValueAtTime(.001, start + .14);
        note.start(start);
        note.stop(start + .15);
        note.onended = () => { note.disconnect(); gain.disconnect(); };
      });
      return true;
    } catch (e) { return false; }
  }

  function startWorker() {
    if (!window.isSecureContext || !navigator.serviceWorker) return;
    worker = navigator.serviceWorker.register(new URL('sw.js', base).href, { scope: base.pathname })
      .then(registration => {
        if (registration.scope !== base.href) return null;
        if (registration.active) return registration;
        const activating = registration.installing || registration.waiting;
        if (!activating) return navigator.serviceWorker.ready.then(ready => ready.scope === base.href ? ready : null);
        return new Promise(resolve => {
          function onState() {
            if (activating.state !== 'activated' && activating.state !== 'redundant') return;
            activating.removeEventListener('statechange', onState);
            resolve(registration.active ? registration : null);
          }
          activating.addEventListener('statechange', onState);
          onState();
        });
      })
      .catch(() => null);
  }

  async function resolveWorker() {
    if (!worker) return null;
    let timeout;
    try {
      return await Promise.race([worker, new Promise(resolve => { timeout = setTimeout(() => resolve(null), 2400); })]);
    } finally { clearTimeout(timeout); }
  }

  async function systemNotify(event, silent = muted) {
    if (permission() !== 'granted') return false;
    const target = new URL(event.url || 'profil.php#notifikasi', base);
    if (target.origin !== base.origin || !target.pathname.startsWith(base.pathname)) return false;
    const tag = namespace + ':' + (event.tag || event.key || 'test');
    const asset = new URL('assets/img/notification.png', base).href;
    const options = {
      body: event.messages ? 'Buka portal untuk membaca pesan dari CS.' : event.body,
      tag, renotify: true, requireInteraction: event.level === 'warn', silent,
      icon: asset, badge: asset, data: { url: target.href },
    };
    const registration = await resolveWorker();
    try {
      if (registration?.active) {
        await registration.showNotification(event.title, options);
        return true;
      }
    } catch (e) { /* Coba constructor bila browser mendukungnya. */ }
    try {
      const popup = new Notification(event.title, options);
      popup.onclick = () => { popup.close(); window.focus(); location.assign(target.href); };
      return true;
    } catch (e) { return false; }
  }

  function flash(text) {
    unread++;
    clearInterval(flashTimer);
    const count = '(' + unread + ') ';
    document.title = count + text + ' - ' + title;
    if (window.matchMedia?.('(prefers-reduced-motion: reduce)').matches) return;
    let showEvent = true;
    flashTimer = setInterval(() => {
      showEvent = !showEvent;
      document.title = count + (showEvent ? text + ' - ' : '') + title;
    }, 1500);
  }

  function onReturn() {
    refreshSettings();
    if (!visible()) return;
    clearInterval(flashTimer);
    unread = 0;
    document.title = title;
    pending.splice(0).forEach(PortalFeedback.toast);
  }

  function merge(entries) {
    if (!Array.isArray(entries)) return;
    for (const pair of entries) {
      if (!Array.isArray(pair)) continue;
      const [key, time] = pair;
      if (typeof key === 'string' && Number.isFinite(time)) ledger.set(key, Math.max(time, ledger.get(key) || 0));
    }
  }

  function claim(event) {
    try { merge(JSON.parse(stored(ledgerKey))); } catch (e) {}
    const now = Date.now();
    for (const [key, time] of ledger) if (now - time > 600000) ledger.delete(key);
    if (ledger.has(event.key)) return null;
    let unseen = null;
    if (event.messages) {
      const prefix = event.key.slice(0, event.key.lastIndexOf(':') + 1);
      const ticketId = /^t(\d+):msg:$/.exec(prefix)?.[1];
      const read = ticketId ? Number(stored('live:customer-read:' + ticketId)) || 0 : 0;
      unseen = event.messages.filter(message => message.id > read && !ledger.has(prefix + message.id));
      if (!unseen.length) return null;
      unseen.forEach(message => ledger.set(prefix + message.id, now));
    }
    [event.key, ...(event.also || [])].forEach(key => ledger.set(key, now));
    while (ledger.size > 300) ledger.delete(ledger.keys().next().value);
    const entries = Array.from(ledger);
    persist(ledgerKey, JSON.stringify(entries));
    channel?.postMessage(entries);
    return unseen ? {
      ...event,
      title: unseen.length > 1 ? unseen.length + ' pesan baru dari CS' : 'Pesan baru dari CS',
      body: unseen.at(-1).body.length > 90 ? unseen.at(-1).body.slice(0, 90) + '…' : unseen.at(-1).body,
    } : event;
  }

  async function claimAcrossTabs(event) {
    if (navigator.locks?.request) {
      try { return await navigator.locks.request(namespace, () => claim(event)); } catch (e) {}
    }
    // Beri tab lain waktu menulis penanda sebelum membaca kembali klaim di storage.
    const key = ledgerKey + ':lease';
    const token = Math.random().toString(36).slice(2);
    for (let attempt = 0; attempt < 5; attempt++) {
      const expires = Number(stored(key)?.split(':')[0]) || 0;
      if (expires <= Date.now()) {
        const lease = (Date.now() + 500) + ':' + token;
        if (!persist(key, lease)) return claim(event);
        await sleep(55);
        if (stored(key) === lease) {
          try { return claim(event); } finally { if (stored(key) === lease) persist(key, ''); }
        }
      }
      await sleep(100 + attempt * 35);
    }
    return null;
  }

  async function notify(event) {
    if (inFlight.has(event.key) || ledger.has(event.key)) return;
    inFlight.add(event.key);
    try {
      if (!visible()) await sleep(280);
      const claimed = await claimAcrossTabs(event);
      if (!claimed) return;
      if (visible()) {
        PortalFeedback.toast(claimed);
        chime(claimed.level);
        return;
      }
      pending.push(claimed);
      if (pending.length > 3) pending.shift();
      flash(claimed.title);
      if (!await systemNotify(claimed) && !visible()) chime(claimed.level);
    } finally {
      inFlight.delete(event.key);
    }
  }

  async function testNotification(button) {
    unlockAudio();
    const event = { title: 'Tes notifikasi', body: 'Ini contoh pemberitahuan dari Pelayanan Pajak.', tag: 'test' };
    PortalFeedback.toast(event);
    const result = panel?.querySelector('[data-notify-result]');
    const status = permission();
    if (result) result.textContent = status === 'granted' ? 'Mengirim tes ke sistem…' : copy[status][0] + '.';
    if (button) button.disabled = true;
    try {
      if (audio?.state === 'suspended' && !muted) await Promise.race([audio.resume().catch(() => {}), sleep(350)]);
      const sounded = chime('info');
      const sent = await systemNotify(event, true);
      const desktop = sent ? 'Tes dikirim ke sistem. Cek pusat notifikasi jika popup tidak terlihat.'
        : status === 'granted' ? 'Tes sistem gagal dikirim. Coba muat ulang portal atau periksa setelan browser.'
          : copy[status][0] + '.';
      if (result) result.textContent = desktop + (muted ? ' Suara portal dimatikan.' : sounded ? ' Nada tes diputar.' : ' Audio belum dapat diputar.');
      return sent;
    } finally { if (button) button.disabled = false; }
  }

  function init(options) {
    if (initialized) return;
    initialized = true;
    base = new URL(document.querySelector('meta[name="portal-app-base"]')?.content || './', location.href);
    namespace = 'portal-notify:' + base.pathname + ':' + options.customerId;
    ledgerKey = namespace + ':events';
    title = document.title;
    banner = document.getElementById('notifyBanner');
    panel = document.getElementById('notifikasi');
    muted = stored(preference()) === '1';
    try { dismissed = sessionStorage.getItem(namespace + ':later') === '1'; } catch (e) {}
    try {
      channel = new BroadcastChannel(namespace);
      channel.onmessage = event => merge(event.data);
    } catch (e) {}
    window.addEventListener('storage', event => {
      if (event.key === ledgerKey) { try { merge(JSON.parse(event.newValue)); } catch (e) {} }
      if (event.key === preference()) { muted = event.newValue === '1'; refreshSettings(); }
    });
    document.addEventListener('pointerdown', unlockAudio, { passive: true });
    document.addEventListener('pointerup', unlockAudio, { passive: true });
    document.addEventListener('keydown', unlockAudio);
    window.addEventListener('focus', onReturn);
    window.addEventListener('pageshow', onReturn);
    window.addEventListener('pagehide', () => clearInterval(flashTimer));
    document.addEventListener('visibilitychange', onReturn);
    document.querySelectorAll('[data-notify-enable]').forEach(button => button.addEventListener('click', () => enable(button)));
    if (banner) {
      const dismiss = () => {
        dismissed = true;
        try { sessionStorage.setItem(namespace + ':later', '1'); } catch (e) {}
        PortalFeedback.dismiss(banner, () => { banner.hidden = true; });
      };
      banner.querySelector('[data-notify-dismiss]').addEventListener('click', dismiss);
      PortalFeedback.swipe(banner, dismiss);
    }
    if (panel) {
      const test = panel.querySelector('[data-notify-test]');
      test.addEventListener('click', () => testNotification(test));
      panel.querySelector('[data-notify-sound]').addEventListener('change', event => {
        muted = !event.target.checked;
        persist(preference(), muted ? '1' : '0');
        if (!muted) unlockAudio();
      });
    }
    if (window.isSecureContext) navigator.permissions?.query({ name: 'notifications' })
      .then(status => status.addEventListener('change', refreshSettings)).catch(() => {});
    startWorker();
    refreshSettings();
  }

  return { init, notify, testNotification };
})();
