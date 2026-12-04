const CACHE_NAME = 'families-app-v2';
const OFFLINE_URL = '/familias/offline';

self.addEventListener('install', (event) => {
    event.waitUntil(caches.open(CACHE_NAME).then((cache) => cache.addAll([OFFLINE_URL, '/pwa/guardian-icon.svg'])));
    self.skipWaiting();
});

self.addEventListener('activate', (event) => {
    event.waitUntil(caches.keys().then((keys) => Promise.all(keys.filter((key) => key.startsWith('families-app-') && key !== CACHE_NAME).map((key) => caches.delete(key)))));
    self.clients.claim();
});

self.addEventListener('fetch', (event) => {
    if (event.request.mode === 'navigate' && new URL(event.request.url).pathname.startsWith('/familias/')) {
        event.respondWith(fetch(event.request).catch(() => caches.match(OFFLINE_URL)));
    }
});

self.addEventListener('push', (event) => {
    let payload = {};

    try {
        payload = event.data?.json() ?? {};
    } catch {
        payload = { body: event.data?.text() ?? 'Hay una nueva marcación de asistencia.' };
    }

    event.waitUntil(Promise.all([
        self.registration.showNotification(payload.title ?? 'Asistencia escolar', {
            body: payload.body ?? 'Hay una nueva marcación de asistencia.',
            icon: payload.icon ?? '/pwa/guardian-icon.svg',
            badge: payload.badge ?? '/pwa/guardian-icon.svg',
            tag: payload.tag ?? 'attendance-update',
            renotify: true,
            data: { url: payload.url ?? '/familias/app' },
        }),
        'setAppBadge' in self.navigator && payload.attendanceId
            ? self.navigator.setAppBadge(1)
            : Promise.resolve(),
    ]));
});

self.addEventListener('notificationclick', (event) => {
    event.notification.close();
    const destination = event.notification.data?.url ?? '/familias/app';

    event.waitUntil(self.clients.matchAll({ type: 'window', includeUncontrolled: true }).then(async (clients) => {
        for (const client of clients) {
            if ('navigate' in client) {
                await client.navigate(destination);
            }

            if ('focus' in client) {
                return client.focus();
            }
        }

        return self.clients.openWindow(destination);
    }));
});
