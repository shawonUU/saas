'use strict';
self.addEventListener('push', event => {
    let data;
    try { data = event.data?.json(); } catch (_) { return; }
    if (!data || typeof data.id !== 'string' || !/^[a-f0-9-]{36}$/i.test(data.id)) return;
    // Never render arbitrary external URLs or private data supplied by a push provider.
    event.waitUntil(Promise.all([
        self.registration.showNotification('ERP notification', {
            body: 'You have a new notification. Open your business portal.',
            tag: 'erp-' + data.id, renotify: false,
            data: {url:'/settings/business/notifications'}
        }),
        self.clients.matchAll({type:'window',includeUncontrolled:true}).then(clients => {
            clients.forEach(client => client.postMessage({type:'erp-notifications-changed'}));
        })
    ]));
});
self.addEventListener('notificationclick', event => {
    event.notification.close();
    const url = new URL('/settings/business/notifications', self.location.origin).href;
    event.waitUntil(self.clients.matchAll({type:'window',includeUncontrolled:true}).then(async clients => {
        const client = clients.find(c=>c.url===url);
        if(client) return client.focus();
        return self.clients.openWindow(url);
    }));
});
