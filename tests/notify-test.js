// Jalankan dengan node tests/notify-test.js.
const assert = require('node:assert/strict');
const fs = require('node:fs');
const vm = require('node:vm');
const script = fs.readFileSync(require.resolve('../assets/notify.js'), 'utf8');
const storage = new Map();
const os = [], fallback = [], registrations = [];
let lock = Promise.resolve();

function tab({ hidden = false, rejectWorker = false, secure = true, useLocks = true } = {}) {
  const toast = [], eventHandlers = {};
  const base = 'https://example.test/antrian-php/';
  const options = { scope: base, active: {}, async showNotification(title, values) {
    if (rejectWorker) throw new Error('unavailable');
    os.push({ title, ...values });
  } };
  class Notification {
    static permission = 'granted';
    constructor(title, values) { fallback.push({ title, ...values }); }
  }
  const document = {
    title: 'Portal', hidden, hasFocus() { return !this.hidden; },
    querySelector: () => ({ content: './' }),
    getElementById: () => null, querySelectorAll: () => [],
    addEventListener(name, callback) { eventHandlers[name] = callback; },
  };
  const context = {
    URL, Notification, document, location: { href: base + 'riwayat.php' },
    window: { isSecureContext: secure, Notification, addEventListener() {}, matchMedia: () => ({ matches: true }) },
    navigator: {
      serviceWorker: { ready: Promise.resolve(options), async register(url, config) { registrations.push({ url, config }); return { ...options, active: null }; } },
      locks: useLocks ? { request(name, callback) { const next = lock.then(callback); lock = next.catch(() => {}); return next; } } : null,
    },
    localStorage: { getItem: key => storage.get(key) ?? null, setItem: (key, value) => storage.set(key, value) },
    PortalFeedback: { toast: event => toast.push(event) },
    setTimeout, clearTimeout, setInterval, clearInterval,
  };
  const notifier = vm.runInNewContext(script + '\nCustomerNotifier', context);
  notifier.init({ customerId: 1 });
  return { notifier, toast, document, eventHandlers };
}

async function main() {
  const a = tab({ hidden: true }), b = tab({ hidden: true });
  const event = { key: 't1:calling:999', title: 'Nomor dipanggil', level: 'warn', url: 'detail-antrian.php?id=1' };
  await Promise.all([a.notifier.notify(event), b.notifier.notify(event)]);
  assert.equal(os.length, 1);
  assert.equal(registrations[0].url, 'https://example.test/antrian-php/sw.js');
  assert.equal(registrations[0].config.scope, '/antrian-php/');
  assert.equal(os[0].data.url, 'https://example.test/antrian-php/detail-antrian.php?id=1');
  assert.equal(os[0].requireInteraction, true);
  assert.equal(os[0].renotify, true);
  assert.match(os[0].badge, /\/antrian-php\/assets\/img\/notification\.png$/);
  assert.equal(a.toast.length + b.toast.length, 0);
  for (const page of [a, b]) {
    page.document.hidden = false;
    page.eventHandlers.visibilitychange();
    assert.equal(page.document.title, 'Portal');
  }
  assert.equal(a.toast.length + b.toast.length, 1);

  const visible = tab();
  const chat = id => ({ id, body: 'Pesan ' + id });
  await visible.notifier.notify({ ...event, key: 't1:msg:2', messages: [chat(1), chat(2)] });
  await visible.notifier.notify({ ...event, key: 't1:msg:3', messages: [chat(2), chat(3)] });
  assert.equal(visible.toast[0].title, '2 pesan baru dari CS');
  assert.equal(visible.toast[1].title, 'Pesan baru dari CS');
  assert.equal(os.length, 1);

  const unavailable = tab({ hidden: true, rejectWorker: true });
  await unavailable.notifier.notify({ ...event, key: 't1:done' });
  assert.equal(fallback.length, 1);
  const insecure = tab({ hidden: true, secure: false, useLocks: false });
  const another = tab({ hidden: true, secure: false, useLocks: false });
  const registrationsBefore = registrations.length;
  const withoutWorker = { ...event, key: 't1:waiting' };
  await Promise.all([insecure.notifier.notify(withoutWorker), another.notifier.notify(withoutWorker)]);
  assert.equal([insecure, another].filter(page => page.document.title.startsWith('(1)')).length, 1);
  assert.equal(registrations.length, registrationsBefore);
  assert.equal(fallback.length, 1);
  console.log('Deduplikasi lintas tab, scope subfolder, prioritas SW, fallback, judul tab, dan toast lulus.');

  const handlers = new Map();
  const actions = [];
  const base = 'https://example.test/antrian-php/';
  const customerTab = {
    url: base + 'riwayat.php', async navigate(url) { actions.push(url); return this; },
    async focus() { actions.push('focus customer'); },
  };
  const clients = {
    async matchAll() { return [{ url: base + 'cs/index.php' }, customerTab]; },
    async openWindow(url) { actions.push(url); },
  };
  vm.runInNewContext(fs.readFileSync(require.resolve('../sw.js'), 'utf8'), {
    URL, self: { clients, registration: { scope: base }, addEventListener: (name, handler) => handlers.set(name, handler) },
  });
  async function click(url) {
    let completion;
    handlers.get('notificationclick')({
      notification: { data: { url }, close() {} },
      waitUntil(promise) { completion = promise; },
    });
    await completion;
  }
  await click(base + 'detail-antrian.php?id=1');
  assert.deepEqual(actions, [base + 'detail-antrian.php?id=1', 'focus customer']);
  actions.length = 0;
  await click('https://other.test/detail-antrian.php?id=1');
  assert.deepEqual(actions, [base, 'focus customer']);
  console.log('Klik notifikasi memilih tab customer dan menjaga navigasi di scope aplikasi.');
}

main().catch(error => { console.error(error); process.exitCode = 1; });
