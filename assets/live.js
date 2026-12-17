/* Live: pemantau notifikasi global, berjalan di SETIAP halaman customer & CS (dimuat lewat includes/live.php).
 *
 * Cara kerja:
 *  - Polling api/live.php mengambil tiket dan pesan. Interval customer lebih longgar saat tab tersembunyi.
 *  - Peristiwa (CS siap/dipanggil/layanan dimulai/selesai/ditutup otomatis, pesan masuk, waktu menipis)
 *    diturunkan di sisi klien oleh fungsi murni deriveTicketEvents / deriveMessageEvents (bisa diuji di Node).
 *  - Deduplikasi customer lintas tab dilakukan saat pengiriman oleh Notifier.
 */
const Live = (function () {
  const FRESH = 90;            // peristiwa lebih tua dari ini (detik) dianggap basi dan tidak dinotifikasikan
  const TIME_MARKS = [300, 60]; // peringatan sisa waktu sesi (detik)
  const CALL_MARK = 30;        // peringatan CS: customer yang dipanggil hampir kehabisan waktu tunggu
  const POLL_MS = 4000;

  // ------------------------------------------------------------------ fungsi murni (tanpa DOM)
  function ticketUrl(role, t, base) {
    return role === 'cs' ? base + 'cs/index.php' : base + 'detail-antrian.php?id=' + t.id;
  }
  function fresh(now, ts, limit) { return ts && (now - ts) <= (limit || FRESH); }

  // Peristiwa berbasis status/waktu tiket. left = sisa detik sesi (dihitung klien dari deadline).
  // Mengembalikan [{key, also:[key...], title, body, level, tag, url}]
  function deriveTicketEvents(role, t, now, left, callLeft, base) {
    const ev = [];
    if (!t) return ev;
    const url = ticketUrl(role, t, base || '');
    const id = 't' + t.id;
    const tag = id + '-status';
    const who = role === 'cs' ? 'customer' : 'CS';

    if (role === 'customer') {
      if (t.status === 'connecting' && fresh(now, t.called_at)) {
        ev.push({ key: id + ':connecting:' + t.called_at, title: 'CS siap melayani Anda',
          body: (t.cs_name || 'CS') + ' sudah terhubung. Chat dibuka setelah CS memulai layanan.', level: 'info', tag, url });
      }
      if (t.status === 'calling' && fresh(now, t.called_at)) {
        ev.push({ key: id + ':calling:' + t.called_at, title: 'Nomor ' + t.code + ' dipanggil!',
          body: 'Silakan menuju ' + (t.loket || 'loket') + ' sekarang.', level: 'warn', tag, url });
      }
      if (t.status === 'calling' && callLeft > 0 && callLeft <= CALL_MARK) {
        ev.push({ key: id + ':call30:' + t.called_at, title: 'Waktu panggilan hampir habis',
          body: 'Segera menuju ' + (t.loket || 'loket') + ' untuk nomor ' + t.code + '.', level: 'warn', tag, url });
      }
      if (t.status === 'serving' && fresh(now, t.started_at)) {
        ev.push({ key: id + ':serving:' + t.started_at, title: 'Layanan dimulai',
          body: t.channel === 'online' ? 'Chat dengan CS kini aktif.' + (t.session_minutes ? ' Sesi maksimal ' + t.session_minutes + ' menit.' : '') : 'Anda sedang dilayani di ' + (t.loket || 'loket') + '.', level: 'info', tag, url });
      }
    } else {
      if ((t.status === 'connecting' || t.status === 'calling') && fresh(now, t.called_at)) {
        ev.push({ key: id + ':incoming:' + t.called_at, title: 'Customer baru: ' + t.code,
          body: (t.customer_name || 'Customer') + ' · ' + t.service_name + ' - tekan "Mulai Layanan".', level: 'warn', tag: 'cs-incoming', url });
      }
      if ((t.status === 'connecting' || t.status === 'calling') && callLeft !== null && callLeft > 0 && callLeft <= CALL_MARK) {
        ev.push({ key: id + ':call30:' + t.called_at, title: 'Customer ' + t.code + ' menunggu',
          body: 'Mulai layanan atau tandai tidak hadir (sisa ±' + Math.ceil(callLeft) + ' detik).', level: 'warn', tag: 'cs-call', url });
      }
    }

    if (t.status === 'serving' && left !== null && left > 0) {
      // hanya ambang TERKECIL yang sudah terlewati (dibuka saat sisa 40 dtk -> hanya "1 menit")
      let hit = null;
      TIME_MARKS.forEach(m => { if (left <= m && (hit === null || m < hit)) hit = m; });
      if (hit !== null) {
        const keyOf = m => id + ':' + t.started_at + ':m' + m;
        ev.push({
          key: keyOf(hit), also: TIME_MARKS.filter(m => m >= hit).map(keyOf),
          title: 'Sisa waktu sesi ' + (hit >= 60 ? hit / 60 + ' menit' : hit + ' detik') + (role === 'cs' ? ' (' + t.code + ')' : ''),
          body: role === 'cs' ? 'Rangkum layanan dan selesaikan sebelum sesi ditutup otomatis.' : 'Sampaikan kebutuhan Anda sebelum sesi ditutup otomatis.',
          level: 'warn', tag: id + '-time', url });
      }
    }

    if (t.status === 'done' && fresh(now, t.completed_at, 120)) {
      if (t.closed_by === 'auto') {
        ev.push({ key: id + ':autoclosed', title: 'Sesi ditutup otomatis',
          body: 'Batas waktu sesi' + (t.session_minutes ? ' (' + t.session_minutes + ' menit)' : '') + ' tercapai' + (role === 'cs' ? ' untuk ' + t.code + '.' : '.'), level: 'warn', tag, url });
      } else if (role === 'customer' && t.closed_by === 'cs') {
        ev.push({ key: id + ':done', title: 'Layanan selesai', body: 'Terima kasih telah menggunakan layanan kami.', level: 'info', tag, url });
      }
    }
    if (role === 'customer' && t.status === 'cancelled' && t.closed_by === 'system' && fresh(now, t.completed_at, 120)) {
      ev.push({ key: id + ':cancelled:' + t.completed_at, title: 'Antrean dibatalkan',
        body: 'Buka detail untuk melihat status nomor ' + t.code + '.', level: 'info', tag, url });
    }
    return ev;
  }

  // Pesan baru dari lawan bicara. msgs: [{id, body, age}]. Kursor 'known' = id terbesar yang sudah diketahui tab ini.
  function deriveMessageEvents(role, t, msgs, known, suppress, base) {
    const list = (msgs || []).filter(m => m.id > known);
    if (!t || !list.length) return { events: [], cursor: known };
    const cursor = Math.max(known, ...list.map(m => m.id));
    const freshMsgs = list.filter(m => m.age <= FRESH);
    if (!freshMsgs.length || suppress) return { events: [], cursor };
    const last = freshMsgs[freshMsgs.length - 1].body;
    const from = role === 'cs' ? 'customer ' + t.code : 'CS';
    return { cursor, events: [{
      key: 't' + t.id + ':msg:' + cursor,
      messages: role === 'customer' ? freshMsgs : undefined,
      title: freshMsgs.length > 1 ? freshMsgs.length + ' pesan baru dari ' + from : 'Pesan baru dari ' + from,
      body: last.length > 90 ? last.slice(0, 90) + '…' : last, level: 'info', tag: 't' + t.id + '-chat', url: ticketUrl(role, t, base || '') }] };
  }

  // ------------------------------------------------------------------ bagian yang menyentuh browser
  let cfg = null, current = null, deadline = null, callDeadline = null, started = false;
  let stopped = false, unauthorized = false, polling = false, pollTimer = null, tickTimer = null, activeCtrl = null;
  let lastPayloadSig = null;
  let failures = 0;
  let seenCache = null;
  let queueLink = null, queueBadge = null, queueStatus = null, queueSnapshot = null;
  const readCursors = new Map();
  const readKey = ticketId => 'live:customer-read:' + ticketId;

  function customerReadCursor(ticketId) {
    let stored = 0;
    try { stored = Number(localStorage.getItem(readKey(ticketId))) || 0; } catch (e) {}
    return Math.max(stored, readCursors.get(ticketId) || 0);
  }

  function renderQueueBadge() {
    const snapshot = queueSnapshot;
    const id = snapshot?.id || 0;
    const unread = snapshot && snapshot.last_message_id > customerReadCursor(id) ? snapshot.unread : 0;
    const description = [snapshot?.label, unread ? unread + ' pesan CS belum dibaca' : ''].filter(Boolean).join('. ');
    const href = id ? ticketUrl('customer', snapshot, cfg.base) : cfg.base + 'ambil-antrian.php';
    if (queueLink.getAttribute('href') !== href) queueLink.setAttribute('href', href);
    queueLink.dataset.ticketId = id;
    queueBadge.hidden = !id;
    if (queueBadge.dataset.tone !== (snapshot?.status || '')) queueBadge.dataset.tone = snapshot?.status || '';
    queueBadge.toggleAttribute('data-count', unread > 0);
    const counter = unread > 99 ? '99+' : unread ? String(unread) : '';
    if (queueBadge.textContent !== counter) queueBadge.textContent = counter;
    if (queueStatus.textContent !== description) queueStatus.textContent = description;
  }

  function renderHomeTicket(ticket) {
    const home = document.querySelector('[data-home-ticket]');
    if (!home) return;
    const active = ticket && ['waiting', 'connecting', 'calling', 'serving'].includes(ticket.status);
    home.hidden = !active;
    if (!active) return;
    const online = ticket.channel === 'online';
    home.querySelector('[data-home-online]').hidden = !online;
    home.querySelector('[data-home-offline]').hidden = online;
    home.querySelector('[data-home-code]').textContent = ticket.code;
    home.querySelector('[data-home-service]').textContent = ticket.service_name;
    home.querySelector('[data-home-method]').textContent = online ? 'Online' : 'Offline (Loket)';
    const counter = home.querySelector('[data-home-counter]');
    counter.hidden = !ticket.loket;
    counter.firstElementChild.nextElementSibling.textContent = ticket.loket || '';
    home.querySelector('[data-home-link]').href = ticketUrl('customer', ticket, cfg.base);
    if (home.dataset.status !== ticket.status) {
      const template = document.querySelector('template[data-home-ticket-status="' + ticket.status + '"]');
      if (template) home.querySelector('[data-home-status]').replaceChildren(template.content.cloneNode(true));
      home.dataset.status = ticket.status;
    }
  }

  function markCustomerChatRead(ticketId, messageId) {
    if (!queueLink || messageId <= customerReadCursor(ticketId)) return;
    readCursors.set(ticketId, messageId);
    try { localStorage.setItem(readKey(ticketId), String(messageId)); } catch (e) {}
    if (queueSnapshot?.id === ticketId) renderQueueBadge();
  }

  const store = {
    get(k, d) { try { const v = sessionStorage.getItem(k); return v === null ? d : JSON.parse(v); } catch (e) { return d; } },
    set(k, v) { try { sessionStorage.setItem(k, JSON.stringify(v)); } catch (e) {} },
  };
  function getSeenSet() {
    if (!seenCache) seenCache = new Set(store.get('live:seen', []));
    return seenCache;
  }
  function seenHas(key) { return getSeenSet().has(key); }
  function seenAdd(keys) {
    const set = getSeenSet();
    let changed = false;
    keys.forEach(k => { if (!set.has(k)) { set.add(k); changed = true; } });
    if (!changed) return;
    const arr = Array.from(set).slice(-300);
    seenCache = new Set(arr);
    store.set('live:seen', arr);
  }

  function emit(events) {
    events.forEach(e => {
      if (cfg.role === 'customer') { Notifier.notify(e); return; }
      if (seenHas(e.key)) return;
      seenAdd([e.key].concat(e.also || []));
      Notifier.notify({ title: e.title, body: e.body, level: e.level, tag: e.tag, url: e.url });
    });
  }

  // Apakah panel chat sedang terlihat & halaman sedang difokuskan? Jika ya, pesan sudah tampil di layar.
  function chatOnScreen() {
    return !!document.getElementById('chatBox') && !document.hidden && document.hasFocus();
  }

  function clearTimers() {
    if (pollTimer) { clearTimeout(pollTimer); pollTimer = null; }
    if (tickTimer) { clearTimeout(tickTimer); tickTimer = null; }
  }

  // Recursive setTimeout (bukan setInterval): hanya aktif saat ada batas waktu berjalan & tab terlihat.
  function scheduleTick() {
    if (tickTimer) { clearTimeout(tickTimer); tickTimer = null; }
    if (stopped || document.hidden || !current || (deadline === null && callDeadline === null)) return;
    tickTimer = setTimeout(tick, 1000);
  }

  function tick() {
    tickTimer = null;
    if (stopped || document.hidden || !current) return;
    const now = Math.floor(Date.now() / 1000);
    const left = deadline !== null ? Math.max(0, (deadline - Date.now()) / 1000) : null;
    const callLeft = callDeadline !== null ? Math.max(0, (callDeadline - Date.now()) / 1000) : null;
    emit(deriveTicketEvents(cfg.role, current, now, left, callLeft, cfg.base));
    if ((left !== null && left > 0) || (callLeft !== null && callLeft > 0)) {
      scheduleTick();
    }
  }

  function schedulePoll(delayMs) {
    if (pollTimer) { clearTimeout(pollTimer); pollTimer = null; }
    if (stopped || (cfg.role === 'cs' && document.hidden)) return;
    pollTimer = setTimeout(poll, delayMs);
  }

  async function poll() {
    clearTimeout(pollTimer);
    pollTimer = null;
    if (stopped || polling || (cfg.role === 'cs' && document.hidden)) return;
    polling = true;
    let again = true;
    let timeoutId = null;
    const ctrl = typeof AbortController !== 'undefined' ? new AbortController() : null;
    activeCtrl = ctrl;
    if (ctrl) timeoutId = setTimeout(() => ctrl.abort(), 9000);

    try {
      const ticketId = current?.id || (queueLink ? Number(queueLink.dataset.ticketId) : 0);
      const msgKey = 'live:cursor:' + ticketId;
      const after = ticketId ? store.get(msgKey, 0) : 0;
      const fetchOpts = { credentials: 'same-origin', cache: 'no-store' };
      if (ctrl) fetchOpts.signal = ctrl.signal;
      let url = cfg.api + '?role=' + cfg.role + '&after=' + after;
      if (cfg.role === 'customer') url += '&after_ticket=' + ticketId;
      if (queueLink) {
        const queueId = Number(queueLink.dataset.ticketId);
        if (queueId) url += '&nav_ticket=' + queueId + '&nav_read=' + customerReadCursor(queueId);
      }
      const r = await fetch(url, fetchOpts);
      if (r.status === 401 || r.status === 403) {
        again = false;
        unauthorized = true;
        stopped = true;
      } else if (r.ok) {
        const d = await r.json();
        failures = 0;
        if (queueLink && 'queue_nav' in d) {
          queueSnapshot = d.queue_nav;
          renderQueueBadge();
        }
        const sig = JSON.stringify([d.ticket, d.messages]);
        const changed = sig !== lastPayloadSig;
        lastPayloadSig = sig;

        const t = d.ticket;
        current = t;
        if (cfg.role === 'customer' && changed) renderHomeTicket(t);
        deadline = t && t.session_seconds_left !== null && t.status === 'serving' ? Date.now() + t.session_seconds_left * 1000 : null;
        callDeadline = t && t.call_seconds_left !== null ? Date.now() + t.call_seconds_left * 1000 : null;

        if (t && (changed || cfg.role === 'customer')) {
          const left = deadline !== null ? Math.max(0, (deadline - Date.now()) / 1000) : null;
          const callLeft = callDeadline !== null ? Math.max(0, (callDeadline - Date.now()) / 1000) : null;
          emit(deriveTicketEvents(cfg.role, t, d.now, left, callLeft, cfg.base));
          const mk = 'live:cursor:' + t.id;
          const known = store.get(mk, 0);
          const read = cfg.role === 'customer' ? customerReadCursor(t.id) : 0;
          const res = deriveMessageEvents(cfg.role, t, d.messages, Math.max(known, read), cfg.role === 'cs' && chatOnScreen(), cfg.base);
          if (res.cursor > known) store.set(mk, res.cursor);
          emit(res.events);
        }
        scheduleTick();
      } else if (cfg.role === 'customer') failures++;
    } catch (e) { if (cfg.role === 'customer' && !stopped) failures++; }
    finally {
      if (timeoutId) clearTimeout(timeoutId);
      if (activeCtrl === ctrl) activeCtrl = null;
      polling = false;
    }
    if (again && !stopped) {
      const delay = cfg.role === 'customer' && document.hidden ? (current ? 8000 : 20000) : POLL_MS;
      schedulePoll(Math.min(60000, delay * 2 ** Math.min(failures, 4)));
    }
  }

  function handleVisibility() {
    if (stopped) return;
    if (cfg.role === 'customer') {
      if (document.hidden) {
        clearTimeout(tickTimer);
        tickTimer = null;
        if (!polling) schedulePoll(current ? 8000 : 20000);
      } else {
        scheduleTick();
        poll();
      }
      return;
    }
    if (document.hidden) {
      clearTimers();
      if (activeCtrl) { try { activeCtrl.abort(); } catch (e) {} activeCtrl = null; }
    } else {
      scheduleTick();
      poll();
    }
  }

  function handleUnload() {
    stopped = true;
    clearTimers();
    if (activeCtrl) { try { activeCtrl.abort(); } catch (e) {} activeCtrl = null; }
  }

  function start(options) {
    if (started) return;
    started = true;
    cfg = Object.assign({ role: 'customer', api: 'api/live.php', swUrl: 'sw.js', base: '' }, options || {});
    Notifier.init({ swUrl: cfg.swUrl, role: cfg.role, customerId: cfg.customerId });
    if (cfg.role === 'customer') {
      queueLink = document.querySelector('[data-portal-dock] [data-queue-link]');
      if (queueLink) {
        queueBadge = queueLink.querySelector('[data-queue-badge]');
        queueStatus = document.getElementById('portalQueueStatus');
        window.addEventListener('storage', event => {
          if (queueSnapshot && event.key === readKey(queueSnapshot.id)) renderQueueBadge();
        });
      }
      window.addEventListener('pageshow', event => {
        if (!event.persisted || unauthorized) return;
        stopped = false;
        handleVisibility();
      });
    }
    if (typeof document !== 'undefined' && document.addEventListener) {
      document.addEventListener('visibilitychange', handleVisibility);
    }
    if (typeof window !== 'undefined' && window.addEventListener) {
      window.addEventListener('pagehide', handleUnload);
    }
    if (cfg.role === 'customer' || !document.hidden) poll();
  }

  return { start, markCustomerChatRead, deriveTicketEvents, deriveMessageEvents, constants: { FRESH, TIME_MARKS, CALL_MARK } };
})();

if (typeof module !== 'undefined') module.exports = Live; // untuk uji Node
