const homeUrl = new URL('./', self.location.href);
const indexUrl = new URL('index.php', homeUrl);
const offlineUrl = new URL('offline.html', homeUrl).href;
const cachePrefix = `autoshop-offline:${homeUrl.pathname}:`;
const cacheName = `${cachePrefix}v1`;

self.addEventListener('install', event => {
    event.waitUntil(caches.open(cacheName).then(cache => cache.add(new Request(offlineUrl, {
        cache: 'reload',
        credentials: 'omit',
        redirect: 'error',
    }))));
});

self.addEventListener('activate', event => {
    event.waitUntil((async () => {
        const keys = await caches.keys();
        await Promise.all(keys
            .filter(key => key.startsWith(cachePrefix) && key !== cacheName)
            .map(key => caches.delete(key)));
        await self.clients.claim();
    })());
});

self.addEventListener('fetch', event => {
    const { request } = event;
    if (request.method !== 'GET' || request.mode !== 'navigate') return;

    const url = new URL(request.url);
    if (url.origin !== homeUrl.origin || (url.pathname !== homeUrl.pathname && url.pathname !== indexUrl.pathname)) return;

    // PHP pages and submissions stay online. Only the public offline page is cached.
    event.respondWith(fetch(request).catch(async () => {
        const fallback = await caches.match(offlineUrl, { cacheName });
        return fallback ?? Response.error();
    }));
});
