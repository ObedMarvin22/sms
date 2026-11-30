// Staff service worker: only web push for parents' chat messages (Sprint 7). It caches nothing,
// so the staff app always loads fresh from the server.

self.addEventListener('install', () => self.skipWaiting());
self.addEventListener('activate', (event) => event.waitUntil(self.clients.claim()));

self.addEventListener('push', (event) => {
    let data = {};
    try {
        data = event.data ? event.data.json() : {};
    } catch {
        data = { title: event.data?.text() ?? 'New message' };
    }

    event.waitUntil(
        self.registration.showNotification(data.title ?? 'New message', {
            body: data.body ?? '',
            tag: data.tag,
            renotify: Boolean(data.renotify),
            data: data.data ?? {},
        }),
    );
});

self.addEventListener('notificationclick', (event) => {
    event.notification.close();
    const url = new URL(event.notification.data?.url ?? '/messages', self.location.origin).href;

    event.waitUntil(
        self.clients.matchAll({ type: 'window', includeUncontrolled: true }).then((windows) => {
            const open = windows.find((w) => w.url === url);
            return open ? open.focus() : self.clients.openWindow(url);
        }),
    );
});
