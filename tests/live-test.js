// Uji logika notifikasi global (assets/live.js) tanpa browser:  node tests/live-test.js
const Live = require('../assets/live.js');
const fs = require('node:fs');
const vm = require('node:vm');
let pass = 0, fail = 0;
const ok = (n, c) => { console.log((c ? '  [OK]    ' : '  [GAGAL] ') + n); c ? pass++ : fail++; };
const NOW = 1_800_000_000;
const T = (o) => Object.assign({ id: 7, code: 'O-001', channel: 'online', status: 'waiting', closed_by: null, service_name: 'Pembayaran Pajak',
  cs_name: 'Budi', loket: null, called_at: null, started_at: null, completed_at: null, customer_name: 'Agus' }, o);
const titles = ev => ev.map(e => e.title);

console.log('Customer: status');
let ev = Live.deriveTicketEvents('customer', T({ status: 'connecting', called_at: NOW - 5 }), NOW, null, null, '');
ok('CS terhubung -> notifikasi, tanpa menyebut chat sudah aktif', ev.length === 1 && /CS siap/.test(ev[0].title) && /setelah CS memulai/.test(ev[0].body));
ok('URL tujuan = halaman detail tiket', ev[0].url === 'detail-antrian.php?id=7');
ev = Live.deriveTicketEvents('customer', T({ status: 'connecting', called_at: NOW - 600 }), NOW, null, null, '');
ok('peristiwa basi (10 menit lalu) TIDAK dinotifikasikan', ev.length === 0);
ev = Live.deriveTicketEvents('customer', T({ channel: 'offline', code: 'L-003', status: 'calling', loket: 'Loket 2', called_at: NOW - 3 }), NOW, null, null, '');
ok('offline dipanggil -> peringatan menuju loket', ev.length === 1 && ev[0].level === 'warn' && /Loket 2/.test(ev[0].body));
ev = Live.deriveTicketEvents('customer', T({ status: 'calling', channel: 'offline', called_at: NOW - 98 }), NOW, null, 22, '');
ok('customer diperingatkan saat waktu panggilan hampir habis', ev.some(item => item.key.includes(':call30:') && item.level === 'warn'));
ev = Live.deriveTicketEvents('customer', T({ status: 'cancelled', closed_by: 'system', completed_at: NOW - 3 }), NOW, null, null, '');
ok('pembatalan oleh sistem menghasilkan satu pemberitahuan', ev.length === 1 && ev[0].title === 'Antrean dibatalkan');
ev = Live.deriveTicketEvents('customer', T({ status: 'serving', started_at: NOW - 2 }), NOW, 898, null, '');
ok('layanan dimulai -> chat aktif', ev.length === 1 && /Chat dengan CS kini aktif/.test(ev[0].body));

console.log('Waktu menipis');
const serving = T({ status: 'serving', started_at: NOW - 600 });
ev = Live.deriveTicketEvents('customer', serving, NOW, 299, null, '');
ok('sisa 299 dtk -> peringatan 5 menit', ev.length === 1 && /5 menit/.test(ev[0].title));
ev = Live.deriveTicketEvents('customer', serving, NOW, 59, null, '');
ok('sisa 59 dtk -> peringatan 1 menit (bukan 5 menit)', ev.length === 1 && /1 menit/.test(ev[0].title));
ok('peringatan 1 menit menandai 5 menit sebagai sudah ditampilkan', ev[0].also.length === 2);
ev = Live.deriveTicketEvents('customer', serving, NOW, 600, null, '');
ok('sisa 10 menit -> belum ada peringatan', ev.length === 0);
ev = Live.deriveTicketEvents('cs', serving, NOW, 59, null, 'x/');
ok('CS: judul menyebut nomor tiket & URL dashboard', /\(O-001\)/.test(ev[0].title) && ev[0].url === 'x/cs/index.php');

console.log('Ditutup / selesai');
ev = Live.deriveTicketEvents('customer', T({ status: 'done', closed_by: 'auto', completed_at: NOW - 20 }), NOW, null, null, '');
ok('ditutup otomatis -> peringatan', ev.length === 1 && /ditutup otomatis/.test(ev[0].title));
ev = Live.deriveTicketEvents('customer', T({ status: 'done', closed_by: 'cs', completed_at: NOW - 20 }), NOW, null, null, '');
ok('selesai oleh CS -> terima kasih (untuk customer di halaman lain)', ev.length === 1 && /Layanan selesai/.test(ev[0].title));
ev = Live.deriveTicketEvents('cs', T({ status: 'done', closed_by: 'cs', completed_at: NOW - 20 }), NOW, null, null, '');
ok('CS tidak dinotifikasi untuk aksinya sendiri', ev.length === 0);
ev = Live.deriveTicketEvents('customer', T({ status: 'done', closed_by: 'cs', completed_at: NOW - 500 }), NOW, null, null, '');
ok('selesai lama (8 menit) tidak dinotifikasi', ev.length === 0);

console.log('CS: customer baru');
ev = Live.deriveTicketEvents('cs', T({ status: 'connecting', called_at: NOW - 4 }), NOW, null, 176, '');
ok('customer baru -> peringatan dengan nama & layanan', ev.length === 1 && /Customer baru: O-001/.test(ev[0].title) && /Agus/.test(ev[0].body) && ev[0].level === 'warn');
ev = Live.deriveTicketEvents('cs', T({ status: 'calling', channel: 'offline', called_at: NOW - 100 }), NOW, null, 20, '');
ok('sisa 20 dtk menunggu customer -> peringatan', ev.some(e => /menunggu/.test(e.title)));
const k1 = Live.deriveTicketEvents('cs', T({ status: 'connecting', called_at: NOW - 4 }), NOW, null, 170, '')[0].key;
const k2 = Live.deriveTicketEvents('cs', T({ status: 'connecting', called_at: NOW - 4 }), NOW + 30, null, 140, '')[0].key;
const k3 = Live.deriveTicketEvents('cs', T({ status: 'connecting', called_at: NOW + 500 }), NOW + 505, null, 170, '')[0].key;
ok('key stabil untuk panggilan yang sama (dedupe lintas halaman)', k1 === k2);
ok('panggilan BARU (called_at berbeda) mendapat key baru', k1 !== k3);

console.log('Pesan');
let r = Live.deriveMessageEvents('customer', T({ status: 'serving' }), [{ id: 5, body: 'Halo', age: 3 }], 0, false, '');
ok('pesan baru dari CS -> 1 notifikasi + kursor maju', r.events.length === 1 && r.cursor === 5 && /Pesan baru dari CS/.test(r.events[0].title));
r = Live.deriveMessageEvents('customer', T({ status: 'serving' }), [{ id: 5, body: 'Halo', age: 3 }], 5, false, '');
ok('pesan yang sudah diketahui tidak dinotifikasi ulang', r.events.length === 0 && r.cursor === 5);
r = Live.deriveMessageEvents('customer', T({ status: 'serving' }), [{ id: 9, body: 'lama', age: 4000 }], 0, false, '');
ok('pesan lama (tab baru dibuka) tidak membanjiri notifikasi, kursor tetap maju', r.events.length === 0 && r.cursor === 9);
r = Live.deriveMessageEvents('cs', T({ status: 'serving' }), [{ id: 11, body: 'a', age: 1 }, { id: 12, body: 'b', age: 1 }], 0, false, '');
ok('beberapa pesan digabung jadi satu notifikasi', r.events.length === 1 && /2 pesan baru dari customer O-001/.test(r.events[0].title) && r.events[0].body === 'b');
r = Live.deriveMessageEvents('cs', T({ status: 'serving' }), [{ id: 13, body: 'x', age: 1 }], 12, true, '');
ok('panel chat sedang terlihat -> notifikasi ditekan, kursor tetap maju', r.events.length === 0 && r.cursor === 13);
r = Live.deriveMessageEvents('customer', T({ status: 'serving' }), [{ id: 14, body: 'y'.repeat(200), age: 1 }], 0, false, '');
ok('isi pesan panjang dipotong untuk notifikasi', r.events[0].body.length <= 91);

async function queueBadgeScenario() {
  console.log('Badge Antrian');
  const status = { textContent: '' };
  const badge = { hidden: false, textContent: '', dataset: {}, toggleAttribute() {} };
  const link = {
    href: 'detail-antrian.php?id=7', dataset: { ticketId: '7' },
    querySelector: () => badge,
    getAttribute() { return this.href; },
    setAttribute(name, value) { this.href = value; },
  };
  const listeners = new Map();
  const storage = new Map();
  let requestedUrl;
  let snapshot = { id: 7, label: 'Sedang Dilayani', status: 'serving', unread: 6, last_message_id: 32 };
  let nextPoll, nextDelay;
  const documentListeners = new Map();
  const context = {
    module: {},
    document: {
      hidden: false, querySelector: selector => selector.includes('[data-queue-link]') ? link : null,
      getElementById: () => status, addEventListener: (name, callback) => documentListeners.set(name, callback),
    },
    window: { addEventListener: (name, callback) => listeners.set(name, callback) },
    localStorage: { getItem: key => storage.get(key), setItem: (key, value) => storage.set(key, value) },
    Notifier: { init() {} },
    setTimeout(callback, delay) { nextPoll = callback; nextDelay = delay; return 1; },
    clearTimeout() { nextPoll = null; },
    fetch: async url => {
      requestedUrl = new URL(url, 'https://example.test/');
      return { ok: true, json: async () => ({ ticket: null, messages: [], queue_nav: snapshot }) };
    },
  };
  vm.runInNewContext(fs.readFileSync(require.resolve('../assets/live.js'), 'utf8'), context);
  const customerLive = context.module.exports;
  customerLive.start({ role: 'customer' });
  await new Promise(resolve => setImmediate(resolve));
  ok('badge memakai jumlah server, meski lebih dari limit notifikasi chat', badge.textContent === '6' && /6 pesan CS/.test(status.textContent));
  customerLive.markCustomerChatRead(7, 32);
  ok('pesan yang dibaca langsung hilang dari badge, titik antrean tetap terlihat', badge.textContent === '' && !badge.hidden);
  await nextPoll();
  ok('respons dengan kursor lama tidak menghidupkan ulang angka badge', badge.textContent === '' && requestedUrl.searchParams.get('nav_read') === '32');
  snapshot = { ...snapshot, unread: 1, last_message_id: 33 };
  await nextPoll();
  ok('pesan CS berikutnya memunculkan lagi angka badge', badge.textContent === '1');
  storage.set('live:customer-read:7', '33');
  listeners.get('storage')({ key: 'live:customer-read:7' });
  ok('membaca di tab lain langsung mengosongkan angka badge', badge.textContent === '');
  context.document.hidden = true;
  documentListeners.get('visibilitychange')();
  ok('customer tetap dijadwalkan saat tab disembunyikan', typeof nextPoll === 'function' && nextDelay === 20000);
  await nextPoll();
  ok('polling background menyertakan ID pemilik kursor chat', requestedUrl.searchParams.get('after_ticket') === '7');

  listeners.get('pagehide')();
  context.document.hidden = false;
  snapshot = null;
  listeners.get('pageshow')({ persisted: true });
  await new Promise(resolve => setImmediate(resolve));
  ok('Back memulihkan polling dan tiket selesai menghapus badge serta tautan detail', badge.hidden && link.href === 'ambil-antrian.php' && !status.textContent);
}

queueBadgeScenario().then(() => {
  console.log(`\nHasil: ${pass} lulus, ${fail} gagal`);
  process.exitCode = fail ? 1 : 0;
}).catch(error => {
  console.error(error);
  process.exitCode = 1;
});
