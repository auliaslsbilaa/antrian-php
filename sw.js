/* Service worker: menampilkan notifikasi sistem (juga di Android Chrome, yang tidak mengizinkan
 * `new Notification`) dan memfokuskan tab saat notifikasi diklik.
 * Handler 'push' sudah disiapkan bila nanti memakai Web Push (VAPID) untuk notifikasi saat tab ditutup. */
self.addEventListener('install', () => self.skipWaiting());
self.addEventListener('activate', e => e.waitUntil(self.clients.claim()));

self.addEventListener('notificationclick', event => {
  event.notification.close();
  event.waitUntil(openTarget(event.notification.data?.url));
});

function notificationTarget(value) {
  const scope = new URL(self.registration.scope);
  try {
    const target = new URL(value || './', scope);
    if (target.origin === scope.origin && target.pathname.startsWith(scope.pathname)) return target;
  } catch (e) {}
  return scope;
}

async function openTarget(value) {
  const target = notificationTarget(value);
  const scope = new URL(self.registration.scope);
  const relative = url => url.pathname.slice(scope.pathname.length);
  const isStaff = /^(cs|admin)\//.test(relative(target));
  const windows = await self.clients.matchAll({ type: 'window', includeUncontrolled: true });
  const samePage = windows.find(client => client.url === target.href);
  if (samePage) {
    try { return await samePage.focus(); } catch (e) {}
  }
  for (const client of windows) {
    const url = new URL(client.url);
    if (url.origin !== scope.origin || !url.pathname.startsWith(scope.pathname)) continue;
    const route = relative(url);
    if (isStaff ? !route.startsWith('cs/') : !/^(beranda|ambil-antrian|detail-antrian|riwayat|profil)\.php$/.test(route)) continue;
    try {
      const navigated = await client.navigate(target.href);
      if (navigated) return await navigated.focus();
    } catch (e) {}
  }
  return self.clients.openWindow(target.href);
}

self.addEventListener('push', function (event) {
  let d = {};
  try { d = event.data ? event.data.json() : {}; } catch (e) { d = { title: 'Pelayanan Pajak', body: event.data ? event.data.text() : '' }; }
  const asset = new URL('assets/img/notification.png', self.registration.scope).href;
  event.waitUntil(self.registration.showNotification(d?.title || 'Pelayanan Pajak', {
    body: d?.body || '', tag: d?.tag || 'pajak', renotify: true, icon: asset, badge: asset,
    data: { url: notificationTarget(d?.url).href },
  }));
});
