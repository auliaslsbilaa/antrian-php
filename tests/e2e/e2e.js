// Uji integrasi: halaman PHP asli + live.js asli di jsdom, server PHP/MariaDB sungguhan.
const { JSDOM } = require('jsdom');
const { execSync } = require('child_process');
const B = 'http://127.0.0.1:8099';
let pass = 0, fail = 0;
const ok = (n, c) => { console.log((c ? '  [OK]    ' : '  [GAGAL] ') + n); c ? pass++ : fail++; };
const sleep = ms => new Promise(r => setTimeout(r, ms));

function cookieFrom(jar) { // ambil PHPSESSID dari file cookie curl
  const line = require('fs').readFileSync(jar, 'utf8').split('\n').filter(l => l.includes('PHPSESSID')).pop();
  return 'PHPSESSID=' + line.split('\t').pop().trim();
}
const csrf = html => (html.match(/csrf: "([^"]+)"|name="csrf" value="([^"]+)"/) || []).slice(1).find(Boolean);

async function open(path, cookie, seedStorage) {
  const res = await fetch(B + '/' + path, { headers: { Cookie: cookie } });
  const html = await res.text();
  const dom = new JSDOM(html, {
    url: B + '/' + path, runScripts: 'dangerously', resources: 'usable', pretendToBeVisual: true,
    beforeParse(w) {
      w.fetch = (u, o = {}) => fetch(new URL(u, w.location.href).href, { ...o, headers: { ...(o.headers || {}), Cookie: cookie } });
      w.FormData = FormData;
      if (seedStorage) Object.entries(seedStorage).forEach(([k, v]) => v !== null && w.sessionStorage.setItem(k, v));
      w.__added = []; // semua toast yang pernah DITAMBAHKAN (toast hilang sendiri setelah beberapa detik)
      w.addEventListener('DOMContentLoaded', () => {
        new w.MutationObserver(ms => ms.forEach(m => m.addedNodes.forEach(n => {
          if (n.classList && n.classList.contains('toast')) w.__added.push(n.textContent);
        }))).observe(w.document.body, { childList: true, subtree: true });
      });
    },
  });
  await sleep(1500); // beri waktu skrip eksternal dimuat & polling pertama
  return dom;
}
const toasts = dom => [...dom.window.document.querySelectorAll('.toast')].map(t => t.textContent);

(async () => {
  const C = '/tmp/c.jar', S = '/tmp/s.jar';
  const cCookie = cookieFrom(C), sCookie = cookieFrom(S);
  const sh = c => execSync(c, { encoding: 'utf8' });
  const sPage = await (await fetch(B + '/cs/index.php', { headers: { Cookie: sCookie } })).text();

  console.log('Customer di halaman BERANDA (bukan detail-antrian): tiket sudah terhubung dengan CS, belum dimulai');
  let dom = await open('beranda.php', cCookie);
  let t = toasts(dom);
  ok('live.js aktif di beranda & toast "CS siap melayani" muncul', t.some(x => /CS siap melayani/.test(x)));
  ok('toast menjelaskan chat dibuka setelah layanan dimulai', t.some(x => /setelah CS memulai/.test(x)));
  ok('beranda tidak punya panel chat', !dom.window.document.getElementById('chatBox'));

  console.log('CS menekan Mulai Layanan');
  const tok = sPage.match(/name="csrf" value="([^"]+)"/)[1];
  await fetch(B + '/cs/index.php', { method: 'POST', headers: { Cookie: sCookie, 'Content-Type': 'application/x-www-form-urlencoded' }, body: `csrf=${tok}&ticket_id=1&start=1`, redirect: 'manual' });
  await sleep(5500);
  t = toasts(dom);
  ok('di beranda muncul toast "Layanan dimulai" tanpa pindah halaman', t.some(x => /Layanan dimulai/.test(x)));

  console.log('CS kirim pesan -> customer di halaman lain (beranda) diberi tahu');
  const csTok = (await (await fetch(B + '/cs/index.php', { headers: { Cookie: sCookie } })).text()).match(/csrf: "([^"]+)"/)[1];
  const send = (cookie, tk, as, body) => fetch(B + '/api/chat.php', { method: 'POST', headers: { Cookie: cookie, 'X-CSRF-Token': tk, 'Content-Type': 'application/x-www-form-urlencoded' }, body: `ticket_id=1&as=${as}&body=${encodeURIComponent(body)}&after=0` });
  await send(sCookie, csTok, 'cs', 'Silakan kirim dokumen SPT Anda');
  await sleep(5500);
  t = toasts(dom);
  ok('toast "Pesan baru dari CS" muncul di beranda', t.some(x => /Pesan baru dari CS/.test(x) && /dokumen SPT/.test(x)));
  await sleep(9000); // >2 siklus polling lagi
  const addedMsg = dom.window.__added.filter(x => /Pesan baru dari CS/.test(x)).length;
  ok('satu pesan = tepat 1 toast walau dipolling berkali-kali (ditambahkan: ' + addedMsg + ')', addedMsg === 1);
  dom.window.close();

  console.log('Pindah halaman (tab sama): peristiwa yang sudah ditampilkan tidak diulang');
  // jsdom tidak membagi sessionStorage antar jendela, jadi salin seperti perilaku tab yang sama
  const seen = dom.window.sessionStorage.getItem('live:seen');
  const cur = dom.window.sessionStorage.getItem('live:cursor:1');
  const dom2 = await open('riwayat.php', cCookie, { 'live:seen': seen, 'live:cursor:1': cur });
  ok('di halaman riwayat tidak ada toast ulang untuk peristiwa yang sudah ditampilkan', dom2.window.__added.length === 0);
  dom2.window.close();

  console.log('CS di halaman RIWAYAT (bukan dashboard): customer mengirim pesan');
  const cTok = (await (await fetch(B + '/detail-antrian.php?id=1', { headers: { Cookie: cCookie } })).text()).match(/csrf: "([^"]+)"/)[1];
  const csDom = await open('cs/riwayat.php', sCookie);
  await send(cCookie, cTok, 'customer', 'Ini file SPT saya ya');
  await sleep(5500);
  t = toasts(csDom);
  ok('CS di cs/riwayat.php dapat toast "Pesan baru dari customer O-001"', t.some(x => /Pesan baru dari customer O-001/.test(x)));
  csDom.window.close();

  console.log('Halaman detail menampilkan panel chat setelah layanan dimulai');
  const det = await open('detail-antrian.php?id=1', cCookie);
  ok('panel chat muncul di detail-antrian saat status serving', !!det.window.document.getElementById('chatBox'));
  det.window.close();

  console.log(`\nHasil: ${pass} lulus, ${fail} gagal`); process.exit(fail ? 1 : 0);
})().catch(e => { console.error(e); process.exit(2); });
