/**
 * سرویس‌ورکر: وقتی اینترنت نیست، به جای خطای مرورگر صفحه «ذخیره برای بعد» یا صفحه آماده‌شده نصاب را نشان می‌دهد.
 * تا وقتی شبکه هست همه چیز از سرور خوانده می‌شود؛ هیچ صفحه‌ای قدیمی نمایش داده نمی‌شود.
 */
'use strict';
const SHELL = 'nfc-shell-v1';
const FIELD = 'nfc-field'; // صفحه‌هایی که نصاب عمداً برای کار بدون اینترنت آماده کرده است
const BASE = new URL('./', self.location).pathname;

async function cacheShell() {
    const cache = await caches.open(SHELL);
    const url = BASE + 'offline';
    const res = await fetch(url, { cache: 'no-store' });
    if (!res.ok) return;
    const html = await res.clone().text();
    await cache.put(url, res);
    const assets = [...html.matchAll(/(?:href|src)="([^"]*\/assets\/[^"]+)"/g)].map((m) => m[1]);
    assets.push(BASE + 'assets/fonts/vazirmatn-regular.woff2', BASE + 'assets/fonts/vazirmatn-bold.woff2');
    await Promise.all(assets.map((a) => cache.add(a).catch(() => null)));
}

self.addEventListener('install', (ev) => { ev.waitUntil(cacheShell().then(() => self.skipWaiting())); });
self.addEventListener('activate', (ev) => { ev.waitUntil(self.clients.claim()); });

self.addEventListener('fetch', (ev) => {
    const req = ev.request;
    const url = new URL(req.url);
    if (req.method !== 'GET' || url.origin !== location.origin) return;

    const photo = url.pathname.startsWith(BASE + 'admin/photo/');
    if (req.mode === 'navigate') {
        ev.respondWith(fetch(req).catch(async () => {
            const field = await (await caches.open(FIELD)).match(url.pathname);
            return field || (await (await caches.open(SHELL)).match(BASE + 'offline')) || Response.error();
        }));
    } else if (photo) {
        ev.respondWith(fetch(req).catch(async () => (await (await caches.open(FIELD)).match(url.pathname)) || Response.error()));
    } else if (url.pathname.startsWith(BASE + 'assets/')) {
        ev.respondWith(fetch(req).then((res) => {
            if (res.ok && !url.pathname.includes('/uploads/')) {
                const copy = res.clone();
                caches.open(SHELL).then((c) => c.put(url.pathname, copy));
            }
            return res;
        }).catch(async () => (await caches.match(url.pathname, { ignoreSearch: true })) || Response.error()));
    }
});
