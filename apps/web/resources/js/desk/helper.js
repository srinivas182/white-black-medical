/*
 * Keeps the page /desk on this computer, so it opens without internet. Nothing else: its reach is only /desk,
 * so no page with a patient can ever get in here. Data lies locked in another place (js/desk/lock.ts).
 */
const version = '__VERSION__';
const files = __FILES__;
const box = `bwm-desk-${version}`;

self.addEventListener('install', (e) => {
    e.waitUntil((async () => {
        const cache = await caches.open(box);
        await cache.addAll(files);
        const page = await fetch('/desk', { cache: 'no-store', credentials: 'omit' });
        if (!page.ok || !page.headers.get('X-Desk')) throw new Error('This is not our page.');
        await cache.put('/desk', page);
        await self.skipWaiting();
    })());
});

self.addEventListener('activate', (e) => {
    e.waitUntil((async () => {
        // An open page has everything in its memory already. The old files are not needed any more.
        for (const name of await caches.keys()) if (name.startsWith('bwm-desk-') && name !== box) await caches.delete(name);
        await self.clients.claim();
    })());
});

self.addEventListener('fetch', (e) => {
    const url = new URL(e.request.url);
    if (e.request.method !== 'GET' || url.origin !== self.location.origin) return;
    // The page and its files belong together, so both come from here. A new version is fetched as a whole: see install.
    if (url.pathname === '/desk') e.respondWith(caches.open(box).then((c) => c.match('/desk')).then((kept) => kept ?? fetch(e.request)));
    else if (files.includes(url.pathname)) e.respondWith(caches.match(url.pathname).then((kept) => kept ?? fetch(e.request)));
});
