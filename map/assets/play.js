/**
 * NFC Event Tag Scoring - صفحه‌های شرکت‌کننده: شمارش معکوس و ثبت در نبود اینترنت
 *
 * ثبتِ بدون اینترنت فقط در همین گوشی صف می‌شود و رتبه را سرور هنگام رسیدن تعیین می‌کند؛
 * به همین دلیل ساعت گوشی هیچ اثری روی امتیاز ندارد.
 */
(function () {
    'use strict';
    var el = document.getElementById('playData');
    var KEY = 'nfcPlay';
    var state = { queue: [], results: [], me: null, i18n: null };
    try {
        state = Object.assign(state, JSON.parse(localStorage.getItem(KEY) || '{}'));
    } catch (e) { /* حافظه مرورگر در دسترس نیست */ }

    function save() {
        try { localStorage.setItem(KEY, JSON.stringify(state)); return true; } catch (e) { return false; }
    }
    function data(name) { return el ? el.getAttribute('data-' + name) : ''; }

    var base = data('base') || '';
    var isShell = !!document.getElementById('offText');
    if (el && !isShell) {
        state.i18n = JSON.parse(data('i18n') || '{}');
        state.lang = data('lang');
        state.geo = data('geo') === '1';
        if (parseInt(data('team-id'), 10) > 0) {
            state.me = { id: parseInt(data('team-id'), 10), name: data('team-name') };
        }
        save();
    }
    var own = {};
    try { own = JSON.parse(data('i18n') || '{}'); } catch (e) { /* متن پیش‌فرض */ }

    function text(key, vars) {
        var s = (state.i18n && state.i18n[key]) || own[key] || '';
        Object.keys(vars || {}).forEach(function (k) { s = s.replace('{' + k + '}', vars[k]); });
        return s;
    }
    function num(n) {
        return (state.lang || 'fa') === 'fa' ? String(n).replace(/\d/g, function (d) { return '۰۱۲۳۴۵۶۷۸۹'[d]; }) : String(n);
    }

    /* ---------- شمارش معکوس (بر اساس ساعت سرور) ---------- */
    var offset = el ? parseInt(data('now'), 10) * 1000 - Date.now() : 0;
    var clocks = Array.prototype.slice.call(document.querySelectorAll('[data-countdown]'));
    function pad(n) { return (n < 10 ? '0' : '') + n; }
    function tick() {
        clocks.forEach(function (c) {
            var left = Math.ceil(parseInt(c.getAttribute('data-countdown'), 10) - (Date.now() + offset) / 1000);
            if (left <= 0) {
                if (!c.dataset.done) {
                    c.dataset.done = '1';
                    // پراکنده کردن بازدیدها تا همه گوشی‌ها هم‌زمان به سرور نیایند
                    setTimeout(function () { location.reload(); }, 1000 + Math.random() * 3000);
                }
                left = 0;
            }
            var d = Math.floor(left / 86400);
            c.textContent = (d ? num(d) + ' ' + text('d') + ' ' : '') + num(pad(Math.floor(left % 86400 / 3600)) + ':' + pad(Math.floor(left % 3600 / 60)) + ':' + pad(left % 60));
        });
    }
    if (clocks.length) { tick(); setInterval(tick, 1000); }

    /* ---------- صف ثبت‌ها ---------- */
    var bar = null;
    function notice(msg) {
        var n = document.createElement('div');
        n.className = 'play-notice';
        n.setAttribute('role', 'status');
        n.textContent = msg;
        document.body.appendChild(n);
        setTimeout(function () { n.remove(); }, 5000);
    }
    function render() {
        if (bar) bar.remove();
        bar = null;
        if (!state.queue.length && !state.results.length) return;
        bar = document.createElement('div');
        bar.className = 'play-queue';
        bar.setAttribute('role', 'status');
        if (state.queue.length) {
            var p = document.createElement('p');
            p.textContent = text('waiting', { n: num(state.queue.length) });
            bar.appendChild(p);
        }
        if (state.results.length) {
            var h = document.createElement('strong');
            h.textContent = text('sent');
            bar.appendChild(h);
            state.results.forEach(function (r) {
                var q = document.createElement('p');
                q.textContent = (r.ok ? '✓ ' : '✕ ') + r.message;
                bar.appendChild(q);
            });
            var b = document.createElement('button');
            b.type = 'button';
            b.className = 'btn btn-glass-secondary';
            b.textContent = text('close');
            b.addEventListener('click', function () { state.results = []; save(); render(); });
            bar.appendChild(b);
        }
        document.body.appendChild(bar);
    }
    function enqueue(code, teamId, extra) {
        state.queue = state.queue.filter(function (q) { return q.code !== code; });
        state.queue.push(Object.assign({ code: code, team_id: teamId }, extra || {}));
        var ok = save();
        render();
        return ok;
    }

    var syncing = false;
    function sync() {
        if (syncing || !state.queue.length || navigator.onLine === false) return;
        syncing = true;
        fetch(base + '/sync-token', { credentials: 'same-origin', cache: 'no-store' })
            .then(function (r) { if (!r.ok) throw new Error(); return r.json(); })
            .then(function (tok) {
                var next = function () {
                    var q = state.queue[0];
                    if (!q) return null;
                    var fd = new FormData();
                    fd.append('csrf_token', tok.csrf);
                    ['team_id', 'answer', 'team_pin', 'geo'].forEach(function (k) { if (q[k]) fd.append(k, q[k]); });
                    return fetch(base + '/' + q.code, { method: 'POST', body: fd, credentials: 'same-origin', headers: { 'X-Requested-With': 'fetch', 'X-Offline-Sync': '1' } })
                        .then(function (r) {
                            if (r.status >= 500 || r.status === 403) throw new Error();
                            return r.json();
                        })
                        .then(function (res) {
                            if (res.retry) throw new Error();
                            state.queue.shift();
                            state.results.push({ ok: res.type === 'success', message: res.message || res.error || '' });
                            save();
                            render();
                            return next();
                        });
                };
                return next();
            })
            .catch(function () { /* هنوز اینترنت نیست؛ دفعه بعد */ })
            .then(function () { syncing = false; });
    }

    /* ---------- ثبت معمولی، با برگشت به صف در صورت قطع اینترنت ---------- */
    // محل گوشی فقط وقتی خواسته می‌شود که رویداد آن را لازم کرده باشد؛ بدون پاسخ، سرور دلیل را به بازیکن می‌گوید
    function locate(needed, next) {
        if (!needed || !navigator.geolocation) { next(''); return; }
        navigator.geolocation.getCurrentPosition(function (p) {
            next(p.coords.latitude.toFixed(6) + ',' + p.coords.longitude.toFixed(6) + ',' + Math.round(p.coords.accuracy));
        }, function () { next(''); }, { enableHighAccuracy: true, timeout: 15000, maximumAge: 60000 });
    }

    function submitClaim(form, teamName, reset) {
        var needed = form.getAttribute('data-geo') === '1';
        locate(needed, function (pos) {
            if (needed) {
                if (!pos) { reset(); notice(text('geo')); return; }
                form.querySelector('input[name=geo]').value = pos;
            }
            sendClaim(form, teamName, reset);
        });
    }

    function sendClaim(form, teamName, reset) {
        if (!window.fetch || !window.FormData) { form.submit(); return; }
        var fd = new FormData(form);
        fetch(form.action, { method: 'POST', body: fd, credentials: 'same-origin', headers: { 'X-Requested-With': 'fetch' } })
            .then(function (r) { return r.json().catch(function () { return {}; }); })
            .then(function (res) {
                // پاسخ بدون آدرس مقصد (مثلاً پایان مسابقه در همین لحظه): صفحه دوباره وضعیت درست را نشان می‌دهد
                if (res.redirect) { location.href = res.redirect; return; }
                if (res.error || res.message) notice(res.error || res.message);
                setTimeout(function () { location.reload(); }, 2500);
            })
            .catch(function () {
                reset();
                var photo = form.querySelector('input[type=file]');
                if (photo) { notice(text('photo')); return; }
                var code = form.getAttribute('action').split('?')[0].split('/').pop();
                state.me = { id: parseInt(fd.get('team_id'), 10), name: teamName };
                if (enqueue(code, fd.get('team_id'), { answer: fd.get('answer') || '', team_pin: fd.get('team_pin') || '', geo: fd.get('geo') || '' })) {
                    notice(text('saved'));
                }
            });
    }

    window.NfcPlay = { text: text, notice: notice, submitClaim: submitClaim };

    /* ---------- پوسته بدون اینترنت ---------- */
    if (isShell) {
        var code = (location.pathname.split('/').pop() || '');
        var isTag = /^[A-Za-z0-9_-]{22}$/.test(code) && location.pathname === base + '/' + code;
        var out = document.getElementById('offText');
        var btn = document.getElementById('offSave');
        document.getElementById('offTitle').textContent = text('title');
        document.getElementById('offRetry').textContent = text('retry');
        document.getElementById('offRetry').addEventListener('click', function () { location.reload(); });
        if (state.lang === 'en') { document.documentElement.dir = 'ltr'; }
        if (isTag && state.me) {
            btn.hidden = false;
            btn.textContent = text('save', { team: state.me.name });
            btn.addEventListener('click', function () {
                locate(state.geo, function (pos) {
                    if (state.geo && !pos) { out.textContent = text('geo'); return; }
                    if (enqueue(code, state.me.id, { geo: pos })) {
                        btn.hidden = true;
                        out.textContent = text('saved');
                    }
                });
            });
        } else if (isTag) {
            out.textContent = text('noteam');
        }
        window.addEventListener('online', function () {
            if (!isTag || !state.queue.length) location.reload();
        });
    }

    render();
    sync();
    window.addEventListener('online', sync);
    setInterval(sync, 15000);
    if ('serviceWorker' in navigator && el) {
        navigator.serviceWorker.register(base + '/sw.js', { scope: base + '/' }).catch(function () { /* بدون https کار نمی‌کند */ });
    }
})();
