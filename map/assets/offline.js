/**
 * NFC Event Tag Scoring - کار نصاب بدون اینترنت
 *
 * ۱) پیش از رفتن به محل، صفحه همه تگ‌های رویداد روی گوشی آماده می‌شود.
 * ۲) نصب، عکس، تأیید و جمع‌آوری در نبود اینترنت در همین گوشی (IndexedDB) صف می‌شود.
 * ۳) با وصل شدن اینترنت به همان ترتیب فرستاده می‌شود. هر کار یک شناسه یکتا دارد تا دوبار ثبت نشود.
 */
(function () {
    'use strict';
    var meta = document.getElementById('fieldOffline');
    if (!meta || !window.indexedDB || !window.fetch) return;
    var base = meta.getAttribute('data-base');
    var userId = parseInt(meta.getAttribute('data-user'), 10);
    var CACHE = 'nfc-field';
    var LABELS = { place: 'ثبت نصب', photos: 'عکس محل', verify: 'تأیید', collect: 'جمع‌آوری' };
    function fa(n) { return String(n).replace(/\d/g, function (d) { return '۰۱۲۳۴۵۶۷۸۹'[d]; }); }

    function newId() {
        var a = new Uint8Array(16);
        crypto.getRandomValues(a);
        return Array.prototype.map.call(a, function (b) { return ('0' + b.toString(16)).slice(-2); }).join('');
    }

    /* ---------- انبار صف ---------- */
    function open() {
        return new Promise(function (ok, no) {
            var r = indexedDB.open('nfc-field', 1);
            r.onupgradeneeded = function () { r.result.createObjectStore('queue', { keyPath: 'n', autoIncrement: true }); };
            r.onsuccess = function () { ok(r.result); };
            r.onerror = function () { no(r.error); };
        });
    }
    function store(mode, fn) {
        return open().then(function (db) {
            return new Promise(function (ok, no) {
                var tx = db.transaction('queue', mode);
                var req = fn(tx.objectStore('queue'));
                tx.oncomplete = function () { db.close(); ok(req.result); };
                tx.onerror = tx.onabort = function () { db.close(); no(tx.error); };
            });
        });
    }
    function all() { return store('readonly', function (s) { return s.getAll(); }); }

    function actionOf(url) {
        var m = new URL(url, location.href).pathname.match(/\/admin\/field\/tag\/\d+\/(place|photos|verify|collect)$/);
        return m ? m[1] : null;
    }

    function queue(url, fd, op) {
        var fields = [];
        fd.forEach(function (v, k) {
            if (k !== 'csrf_token') fields.push(typeof v === 'string' ? [k, v] : [k, v, v.name || k + '.jpg']);
        });
        var h = document.querySelector('.field-tag-name');
        var item = { op: op || newId(), user: userId, url: new URL(url, location.href).pathname, fields: fields, label: LABELS[actionOf(url)] + (h ? ' «' + h.textContent.trim() + '»' : '') };
        return store('readwrite', function (s) { return s.add(item); }).then(render);
    }

    /* ---------- نوار وضعیت ---------- */
    var bar = document.createElement('div');
    bar.className = 'offline-bar';
    bar.setAttribute('role', 'status');
    bar.hidden = true;
    document.body.appendChild(bar);
    var done = 0;

    function button(text, fn) {
        var b = document.createElement('button');
        b.type = 'button';
        b.className = 'btn btn-sm btn-secondary';
        b.textContent = text;
        b.addEventListener('click', fn);
        return b;
    }
    function line(text) {
        var p = document.createElement('p');
        p.textContent = text;
        return p;
    }
    function render() {
        return all().then(function (items) {
            bar.textContent = '';
            var wait = items.filter(function (i) { return !i.error; });
            var bad = items.filter(function (i) { return i.error; });
            bar.hidden = !items.length && !done;
            if (wait.length) bar.appendChild(line(fa(wait.length) + ' کار روی این گوشی ذخیره شده و با وصل شدن اینترنت فرستاده می‌شود: ' + wait.map(function (i) { return i.label; }).join('، ')));
            if (wait.some(function (i) { return i.user !== userId; })) bar.appendChild(line('بخشی از این کارها مال کاربر دیگری است و پس از ورود همان کاربر فرستاده می‌شود.'));
            bad.forEach(function (i) {
                var p = line('✕ ' + i.label + ': ' + i.error + ' ');
                p.appendChild(button('تلاش دوباره', function () {
                    delete i.error;
                    store('readwrite', function (s) { return s.put(i); }).then(render).then(sync);
                }));
                p.appendChild(button('حذف', function () {
                    window.NfcDialog.confirm('این کار ذخیره‌شده برای همیشه حذف شود؟', true).then(function (yes) {
                        if (yes) store('readwrite', function (s) { return s.delete(i.n); }).then(render);
                    });
                }));
                bar.appendChild(p);
            });
            if (done) {
                var ok = line('✓ ' + fa(done) + ' کار ذخیره‌شده با موفقیت فرستاده شد. ');
                ok.appendChild(button('تازه کردن صفحه', function () { location.reload(); }));
                bar.appendChild(ok);
            }
        });
    }

    /* ---------- ارسال صف ---------- */
    var syncing = false;
    function sync() {
        if (syncing || navigator.onLine === false) return;
        syncing = true;
        all().then(function (items) {
            items = items.filter(function (i) { return !i.error && i.user === userId; });
            if (!items.length) return null;
            return fetch(base + '/sync-token', { credentials: 'same-origin', cache: 'no-store' })
                .then(function (r) { return r.json(); })
                .then(function (tok) {
                    if (tok.user !== userId) throw new Error('login');
                    return items.reduce(function (chain, i) {
                        return chain.then(function () {
                            var fd = new FormData();
                            fd.append('csrf_token', tok.csrf);
                            i.fields.forEach(function (f) { f.length === 3 ? fd.append(f[0], f[1], f[2]) : fd.append(f[0], f[1]); });
                            return fetch(i.url, { method: 'POST', body: fd, credentials: 'same-origin', headers: { 'X-Requested-With': 'fetch', 'X-Offline-Op': i.op } })
                                .then(function (r) {
                                    if (r.status >= 500) throw new Error('server');
                                    return r.json();
                                })
                                .then(function (res) {
                                    if (res.ok) {
                                        done++;
                                        return store('readwrite', function (s) { return s.delete(i.n); });
                                    }
                                    i.error = res.message || res.error || 'سرور این کار را نپذیرفت.';
                                    return store('readwrite', function (s) { return s.put(i); });
                                })
                                .then(render);
                        });
                    }, Promise.resolve());
                });
        }).catch(function () { /* هنوز اینترنت نیست */ }).then(function () { syncing = false; });
    }

    window.NfcOffline = { newId: newId, queue: queue, canQueue: function (url) { return !!actionOf(url); } };

    // تأیید و جمع‌آوری: ارسال با fetch تا قطع اینترنت کار را از بین نبرد
    document.addEventListener('submit', function (ev) {
        var form = ev.target;
        var act = actionOf(form.action);
        if (ev.defaultPrevented) return;
        if (act !== 'verify' && act !== 'collect') {
            if (navigator.onLine === false && !act) {
                ev.preventDefault();
                window.NfcDialog.alert('این کار به اینترنت نیاز دارد. نصب، عکس، تأیید و جمع‌آوری بدون اینترنت هم ذخیره می‌شوند.');
            }
            return;
        }
        ev.preventDefault();
        if (form.dataset.sending === '1') return;
        form.dataset.sending = '1';
        var btn = form.querySelector('button[type=submit]');
        if (btn) btn.disabled = true;
        var fd = new FormData(form);
        var op = newId();
        fetch(form.action, { method: 'POST', body: fd, credentials: 'same-origin', headers: { 'X-Requested-With': 'fetch', 'X-Offline-Op': op, 'X-Offline-First': '1' } })
            .then(function (r) {
                return r.json().catch(function () { return { error: 'سرور پاسخ درستی نداد. دوباره تلاش کنید.' }; });
            }, function () {
                return queue(form.action, fd, op).then(function () {
                    return { queued: true };
                });
            })
            .then(function (res) {
                if (res.redirect) { location.href = res.redirect; return; }
                form.dataset.sending = '';
                if (res.queued) { if (btn) btn.textContent = '✓ روی گوشی ذخیره شد'; return; }
                if (btn) btn.disabled = false;
                var token = form.querySelector('input[name=csrf_token]');
                if (res.csrf && token) token.value = res.csrf;
                window.NfcDialog.alert(res.error || 'انجام نشد. دوباره تلاش کنید.');
            })
            .catch(function () {
                form.dataset.sending = '';
                if (btn) btn.disabled = false;
                window.NfcDialog.alert('ذخیره روی گوشی هم انجام نشد؛ حافظه گوشی را بررسی کنید.');
            });
    });

    /* ---------- آماده‌سازی صفحه‌ها ---------- */
    var prep = document.getElementById('btnPrepOffline');
    if (prep) {
        var st = document.getElementById('prepStatus');
        if (!('caches' in window) || !('serviceWorker' in navigator)) {
            prep.disabled = true;
            st.textContent = 'این مرورگر یا این آدرس (بدون https) کار بدون اینترنت را پشتیبانی نمی‌کند.';
        }
        prep.addEventListener('click', function () {
            var tags = JSON.parse(prep.getAttribute('data-tags'));
            prep.disabled = true;
            var ok = 0;
            var failed = 0;
            var seen = {};
            var cache;
            var asset = function (u) {
                var p = new URL(u, location.href);
                if (p.origin !== location.origin || seen[p.pathname]) return Promise.resolve();
                seen[p.pathname] = 1;
                return fetch(p.href, { credentials: 'same-origin' }).then(function (r) { return r.ok ? cache.put(p.pathname, r) : null; }).catch(function () { delete seen[p.pathname]; });
            };
            var page = function (path, alias) {
                return fetch(base + path, { credentials: 'same-origin', cache: 'no-store' }).then(function (r) {
                    // پس از خروج از حساب، سرور صفحه ورود را برمی‌گرداند
                    if (!r.ok || r.redirected) throw new Error();
                    return r.text().then(function (h) { return [h, r.headers.get('Content-Security-Policy') || '']; });
                }).then(function (got) {
                    var html = got[0];
                    var doc = new DOMParser().parseFromString(html, 'text/html');
                    var urls = Array.prototype.map.call(doc.querySelectorAll('script[src], link[rel=stylesheet], img[src]'), function (n) { return n.getAttribute('src') || n.getAttribute('href'); });
                    var put = function (p) { return cache.put(base + p, new Response(html, { headers: { 'Content-Type': 'text/html; charset=UTF-8', 'Content-Security-Policy': got[1] } })); };
                    return Promise.all([put(path)].concat(alias ? [put(alias)] : []).concat(urls.map(asset)));
                });
            };
            navigator.serviceWorker.register(base + '/sw.js', { scope: base + '/' }).then(function () {
                return caches.delete(CACHE);
            }).then(function () { return caches.open(CACHE); }).then(function (c) {
                cache = c;
                return page(location.pathname.slice(base.length));
            }).then(function () {
                var next = function () {
                    var t = tags.shift();
                    if (!t) return null;
                    return page('/admin/field/tag/' + t[0], '/' + t[1]).then(function () { ok++; }, function () { failed++; }).then(function () {
                        st.textContent = 'آماده شد: ' + fa(ok) + ' تگ' + (tags.length ? '، مانده: ' + fa(tags.length) : '');
                        return next();
                    });
                };
                return Promise.all([next(), next(), next()]);
            }).then(function () {
                st.textContent = failed ? '' + fa(failed) + ' تگ آماده نشد؛ دوباره بزنید.' : '✓ ' + fa(ok) + ' تگ آماده است. حالا بدون اینترنت هم تگ را لمس کنید تا صفحه‌اش باز شود. اگر حالت کار یا محل تگ‌ها عوض شد، دوباره آماده کنید.';
            }).catch(function () {
                st.textContent = 'آماده‌سازی انجام نشد. اینترنت را بررسی کنید و دوباره بزنید.';
            }).then(function () { prep.disabled = false; });
        });
    }

    render().then(sync);
    window.addEventListener('online', sync);
    setInterval(sync, 20000);
})();
