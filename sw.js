const CACHE_NAME = 'task-pwa-v31';
const STATIC_ASSETS = [
    './',
    'index.php',
    'public/css/style.css',
    'public/js/app.js',
    'manifest.json',
    'public/favicon_io/favicon.ico',
    'public/favicon_io/favicon-16x16.png',
    'public/favicon_io/favicon-32x32.png',
    'public/favicon_io/apple-touch-icon.png',
    'public/favicon_io/android-chrome-192x192.png',
    'public/favicon_io/android-chrome-512x512.png'
];

// 1. Cài đặt - cache các file tĩnh
self.addEventListener('install', event => {
    console.log('[Service Worker] Đang cài đặt...');
    event.waitUntil(
        caches.open(CACHE_NAME).then(cache => cache.addAll(STATIC_ASSETS))
    );
    self.skipWaiting();
});

// 2. Kích hoạt - dọn cache cũ
self.addEventListener('activate', event => {
    console.log('[Service Worker] Đã kích hoạt');
    event.waitUntil(
        caches.keys().then(cacheNames => Promise.all(
            cacheNames.map(cache => cache !== CACHE_NAME ? caches.delete(cache) : null)
        ))
    );
    self.clients.claim();
});

// 3. Fetch - các chiến lược cache
self.addEventListener('fetch', event => {
    const { request } = event;

    // API: Network-First, fallback 503 để app.js biết offline
    if (request.url.includes('/api/')) {
        event.respondWith(
            fetch(request).catch(() => new Response(
                JSON.stringify({ error: 'Offline mode.' }),
                { status: 503, headers: { 'Content-Type': 'application/json' } }
            ))
        );
        return;
    }

    // HTML / navigation: Network-First, fallback cache
    if (request.mode === 'navigate' || (request.headers.get('accept') || '').includes('text/html')) {
        event.respondWith(
            fetch(request).then(networkResponse => {
                return caches.open(CACHE_NAME).then(cache => {
                    cache.put(request, networkResponse.clone());
                    return networkResponse;
                });
            }).catch(() => caches.match(request))
        );
        return;
    }

    // Static asset: Cache-First
    event.respondWith(
        caches.match(request).then(cachedResponse => {
            if (cachedResponse) return cachedResponse;
            return fetch(request).then(networkResponse => {
                return caches.open(CACHE_NAME).then(cache => {
                    cache.put(request, networkResponse.clone());
                    return networkResponse;
                });
            });
        })
    );
});

// 4. Background Sync - tự đồng bộ hàng đợi offline khi có mạng lại
//    Trigger từ app.js: registration.sync.register('sync-tasks')
self.addEventListener('sync', event => {
    console.log('[Service Worker] Sync event:', event.tag);
    if (event.tag === 'sync-tasks') {
        event.waitUntil(syncTasksFromQueue());
    }
});

// Mở IndexedDB trong SW (cùng tên/version với app.js)
function openDB() {
    return new Promise((resolve, reject) => {
        const req = indexedDB.open('taskManagerDB', 1);
        req.onsuccess = e => resolve(e.target.result);
        req.onerror = e => reject(e.target.error);
    });
}

async function syncTasksFromQueue() {
    try {
        const db = await openDB();
        const tx = db.transaction('sync_queue', 'readwrite');
        const store = tx.objectStore('sync_queue');
        const queue = await new Promise(res => {
            const r = store.getAll();
            r.onsuccess = () => res(r.result);
        });

        if (!queue || queue.length === 0) return;

        let synced = 0;
        for (const item of queue) {
            try {
                const swBase = self.location.pathname.substring(0, self.location.pathname.lastIndexOf('/') + 1);
                const syncUrl = self.location.origin + swBase + 'api/tasks';
                const res = await fetch(syncUrl, {
                    method: item.type,
                    headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify(item.payload)
                });
                // 5xx → giữ lại để retry. 2xx / 4xx → coi như đã xử lý xong,
                // drop khỏi queue tránh tình huống item lỗi vĩnh viễn chặn các item sau.
                if (res.status >= 500) throw new Error('Server lỗi, retry sau');

                await new Promise(resolve => {
                    const delTx = db.transaction('sync_queue', 'readwrite');
                    const delReq = delTx.objectStore('sync_queue').delete(item.temp_id);
                    delReq.onsuccess = () => resolve();
                });
                if (res.ok) synced++;
            } catch (err) {
                console.error('[SW Sync] Lỗi mạng/5xx, dừng để retry:', err);
                break;
            }
        }

        // Thông báo cho người dùng nếu đồng bộ được item nào
        if (synced > 0 && self.registration && self.registration.showNotification) {
            await self.registration.showNotification('Đồng bộ thành công', {
                body: `Đã đẩy ${synced} thao tác ngoại tuyến lên máy chủ.`,
                icon: '/public/favicon_io/android-chrome-192x192.png',
                badge: '/public/favicon_io/favicon-32x32.png',
                tag: 'sync-success'
            });
        }

        // Báo cho các tab đang mở để refresh UI
        const clients = await self.clients.matchAll({ type: 'window' });
        clients.forEach(c => c.postMessage({ type: 'SYNC_DONE', count: synced }));
    } catch (err) {
        console.error('[SW Sync] Lỗi:', err);
    }
}

// 5. Push Notification - nhận push từ server
self.addEventListener('push', event => {
    console.log('[Service Worker] Push received');
    let data = { title: 'PWA Task Manager', body: 'Bạn có thông báo mới.' };
    if (event.data) {
        try { data = event.data.json(); }
        catch (_) { data.body = event.data.text(); }
    }
    const options = {
        body: data.body,
        icon: '/public/favicon_io/android-chrome-192x192.png',
        badge: '/public/favicon_io/favicon-32x32.png',
        data: { url: data.url || '/' },
        tag: data.tag || 'push'
    };
    event.waitUntil(self.registration.showNotification(data.title, options));
});

// 6. Click vào notification → focus / mở app
self.addEventListener('notificationclick', event => {
    event.notification.close();
    const targetUrl = (event.notification.data && event.notification.data.url) || '/';
    event.waitUntil(
        self.clients.matchAll({ type: 'window', includeUncontrolled: true }).then(clients => {
            for (const client of clients) {
                if ('focus' in client) return client.focus();
            }
            if (self.clients.openWindow) return self.clients.openWindow(targetUrl);
        })
    );
});
