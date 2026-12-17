// Uji klien chat tanpa browser:  node tests/chat-client-test.js
// Mensimulasikan server (riwayat pesan) + DOM minimal, lalu memeriksa duplikasi & notifikasi.
const fs = require('fs');
let pass = 0, fail = 0;
const ok = (n, c) => { console.log((c ? '  [OK]    ' : '  [GAGAL] ') + n); c ? pass++ : fail++; };

function makeEnv(serverMode) {
  const rendered = [];
  const box = { scrollTop: 0, clientHeight: 100, scrollHeight: 100, appendChild(el) { rendered.push(el); this.scrollHeight += 40; } };
  const input = { value: '', disabled: false, placeholder: '', focus() {} };
  let submit; const form = { addEventListener: (e, f) => { submit = f; } };
  const els = { '#box': box, '#form': form, '#input': input };
  const db = []; // pesan di "server"
  let nextId = 1;
  const add = (sender, body) => db.push({ id: nextId++, sender, body, created_at: '2026-10-21 15:38:00' });

  global.document = { querySelector: s => els[s], createElement: () => ({ set innerHTML(v) { this.html = v; }, className: '' }), addEventListener() {}, hidden: false };
  global.FormData = class { constructor() { this.m = {}; } append(k, v) { this.m[k] = v; } };
  global.alert = () => {};
  global.fetch = async (url, opt) => {
    if (opt && opt.method === 'POST') {
      const after = serverMode === 'old' ? 0 : Number(opt.body.m.after || 0); // 'old' = perilaku bug: 'after' tidak dikirim
      add(opt.body.m.as, opt.body.m.body);
      return { ok: true, json: async () => ({ open: true, messages: db.filter(m => m.id > after) }) };
    }
    const after = Number(new URL('http://x/' + url).searchParams.get('after') || 0);
    return { ok: true, json: async () => ({ open: true, messages: db.filter(m => m.id > after) }) };
  };
  return { rendered, input, add, db, submit: () => submit({ preventDefault() {} }) };
}

async function scenario(label, serverMode, patchClient) {
  console.log(label);
  let src = fs.readFileSync(__dirname + '/../assets/app.js', 'utf8');
  if (patchClient) src = patchClient(src);
  const timers = []; global.setTimeout = f => { timers.push(f); return 0; }; global.setInterval = () => 0; global.clearInterval = () => {};
  global.location = { reload() {} };
  const env = makeEnv(serverMode);
  const incoming = [];
  const api = new Function(src + '; return { initChat };')();
  env.add('cs', 'kusolat dulu yhhh');               // pesan CS yang sudah ada sebelum halaman dibuka
  api.initChat({ ticketId: 2, as: 'customer', csrf: 't', apiUrl: 'api/chat.php', box: '#box', form: '#form', input: '#input', onIncoming: m => incoming.push(...m) });
  await new Promise(r => setImmediate(r));
  const afterOpen = env.rendered.length;
  env.input.value = 'hooh'; await env.submit();     // customer kirim pesan
  await new Promise(r => setImmediate(r));
  return { env, incoming, afterOpen };
}

(async () => {
  // 1) reproduksi bug lama: POST tanpa 'after' + render tanpa dedupe
  const bugPatch = s => s.replace("const fresh = (msgs || []).filter(m => !seen.has(m.id));", "const fresh = (msgs || []);").replace("fd.append('after', lastId);", "");
  let r = await scenario('Reproduksi bug lama (tanpa dedupe, tanpa after)', 'old', bugPatch);
  ok('bug terreproduksi: pesan CS tampil ganda setelah customer kirim pesan', r.env.rendered.length > r.env.db.length);

  // 2) versi baru
  r = await scenario('Versi baru', 'new');
  ok('riwayat awal tampil 1 pesan', r.afterOpen === 1);
  ok('setelah kirim: tepat 2 elemen (tidak ada duplikat)', r.env.rendered.length === 2);
  ok('riwayat awal TIDAK memicu notifikasi', r.incoming.length === 0);

  // 3) server lama (mengabaikan 'after') tetap aman karena dedupe di klien
  r = await scenario('Versi baru + server yang mengembalikan semua riwayat', 'old');
  ok('dedupe klien menahan duplikat walau server mengirim ulang', r.env.rendered.length === 2);

  // 4) pesan baru dari CS memicu notifikasi tepat sekali
  console.log('Pesan masuk dari CS saat halaman terbuka');
  let src = fs.readFileSync(__dirname + '/../assets/app.js', 'utf8');
  const loops = []; global.setTimeout = f => { loops.push(f); return 0; }; global.setInterval = () => 0;
  const env = makeEnv('new'); const got = [];
  const api = new Function(src + '; return { initChat };')();
  api.initChat({ ticketId: 2, as: 'customer', csrf: 't', apiUrl: 'api/chat.php', box: '#box', form: '#form', input: '#input', onIncoming: m => got.push(...m) });
  await new Promise(r => setImmediate(r));
  env.add('cs', 'Halo, ada yang bisa dibantu?');
  await loops.shift()(); await new Promise(r => setImmediate(r));
  ok('1 notifikasi untuk pesan CS baru', got.length === 1 && got[0].body.startsWith('Halo'));
  await loops.shift()(); await new Promise(r => setImmediate(r));
  ok('polling berikutnya tidak menotifikasi ulang', got.length === 1);

  console.log('Kursor pesan yang terlihat');
  const read = [];
  const reading = makeEnv('new');
  const observed = new Set();
  const windows = new Map();
  let reportIntersection;
  let hasFocus = false;
  global.window = { addEventListener: (name, callback) => windows.set(name, callback) };
  document.hasFocus = () => hasFocus;
  global.IntersectionObserver = class {
    constructor(callback) { reportIntersection = callback; }
    observe(element) { observed.add(element); }
    unobserve(element) { observed.delete(element); }
  };
  reading.add('cs', 'Pesan yang belum dibaca');
  reading.add('customer', 'Pesan milik sendiri');
  api.initChat({ ticketId: 2, as: 'customer', apiUrl: 'api/chat.php', box: '#box', form: '#form', input: '#input', onRead: id => read.push(id) });
  await new Promise(resolve => setImmediate(resolve));
  const target = reading.rendered[0];
  ok('observer membaca pesan CS saja, termasuk riwayat awal', observed.size === 1 && observed.has(target));
  reportIntersection([{ target, intersectionRatio: 1 }]);
  ok('pesan di tab tanpa fokus tetap belum dibaca', read.length === 0);
  hasFocus = true;
  windows.get('focus')();
  ok('pesan yang sudah terlihat dicatat saat fokus kembali', read.join() === '1' && !observed.size);

  // 5) peringatan waktu: hanya ambang terkecil, sekali
  console.log('Peringatan waktu menipis');
  const fired = []; const els = { textContent: '', classList: { toggle() {} } };
  let tick; global.setInterval = f => { tick = f; return 1; }; global.clearInterval = () => {};
  const t0 = Date.now(); const realNow = Date.now; Date.now = () => t0;
  const api2 = new Function(src + '; return { startCountdown };')();
  api2.startCountdown(els, 40, () => fired.push('end'), [{ at: 300, fn: () => fired.push(300) }, { at: 60, fn: () => fired.push(60) }]);
  ok('dibuka saat sisa 40 dtk: hanya peringatan 60 dtk (tidak 300)', fired.join() === '60');
  Date.now = () => t0 + 41000; tick();
  ok('saat habis: onEnd dipanggil, tanpa peringatan ganda', fired.join() === '60,end');
  Date.now = realNow;

  console.log(`\nHasil: ${pass} lulus, ${fail} gagal`); process.exit(fail ? 1 : 0);
})();
