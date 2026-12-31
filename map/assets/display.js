/**
 * NFC Event Tag Scoring - حالت نمایشگر: شمارش معکوس، جابه‌جایی نرم رتبه‌ها و سکوی برندگان
 */
(function () {
    'use strict';
    var root = document.getElementById('display');
    var box = document.getElementById('dBoard');
    var T = JSON.parse(root.getAttribute('data-i18n'));
    var fa = root.getAttribute('data-lang') === 'fa';
    var calm = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
    var last = null;
    var offset = 0;
    var page = 0;
    var mode = '';

    function num(s) { return fa ? String(s).replace(/\d/g, function (d) { return '۰۱۲۳۴۵۶۷۸۹'[d]; }) : String(s); }
    function pad(n) { return (n < 10 ? '0' : '') + n; }
    function node(tag, cls, text) {
        var n = document.createElement(tag);
        if (cls) n.className = cls;
        if (text !== undefined) n.textContent = text;
        return n;
    }

    function clock() {
        if (!last) return;
        var target = last.phase === 'before' ? last.starts : (last.phase === 'running' ? last.ends : null);
        document.getElementById('dClockLabel').textContent = target ? T[last.phase] : (last.phase === 'running' ? T.live : (last.phase === 'off' ? T.off : ''));
        var out = '';
        if (target) {
            var left = Math.max(0, Math.ceil(target - (Date.now() + offset) / 1000));
            var d = Math.floor(left / 86400);
            out = (d ? num(d) + ' ' + T.day + ' ' : '') + num(pad(Math.floor(left % 86400 / 3600)) + ':' + pad(Math.floor(left % 3600 / 60)) + ':' + pad(left % 60));
            root.classList.toggle('is-final-minute', last.phase === 'running' && left <= 60);
            if (left === 0) load();
        } else {
            root.classList.remove('is-final-minute');
        }
        document.getElementById('dClock').textContent = out;
    }

    // تعداد ردیف‌هایی که در این نمایشگر جا می‌شود؛ تیم‌های بیشتر صفحه‌به‌صفحه نشان داده می‌شوند
    function perPage() { return Math.max(4, Math.floor(box.clientHeight / (parseFloat(getComputedStyle(root).fontSize) * 3.6))); }

    function table(rows) {
        var size = perPage();
        var pages = Math.max(1, Math.ceil(rows.length / size));
        page = page % pages;
        var old = {};
        Array.prototype.forEach.call(box.querySelectorAll('.dsp-row'), function (r) { old[r.dataset.team] = r.getBoundingClientRect().top; });
        box.textContent = '';
        rows.slice(page * size, page * size + size).forEach(function (r) {
            var row = node('div', 'dsp-row' + (r.medal ? ' is-top' : ''));
            row.dataset.team = r.team;
            row.appendChild(node('span', 'dsp-rank', r.rank_fa));
            row.appendChild(node('span', 'dsp-team', r.team));
            row.appendChild(node('span', 'dsp-tags', r.tags_fa + ' ' + T.tags));
            row.appendChild(node('strong', 'dsp-points', r.points_fa));
            box.appendChild(row);
            if (!calm && old[r.team] !== undefined && row.animate) {
                var dy = old[r.team] - row.getBoundingClientRect().top;
                if (dy) row.animate([{ transform: 'translateY(' + dy + 'px)' }, { transform: 'none' }], { duration: 700, easing: 'cubic-bezier(.2,.8,.2,1)' });
            }
        });
        if (!rows.length) box.appendChild(node('p', 'dsp-empty', T.empty));
    }

    function podium(rows) {
        var win = rows.filter(function (r) { return r.points > 0; }).slice(0, 3);
        box.textContent = '';
        if (!win.length) { box.appendChild(node('p', 'dsp-empty', T.empty)); return; }
        box.appendChild(node('h2', 'dsp-win-title', T.after));
        var stage = node('div', 'dsp-stage');
        [1, 0, 2].forEach(function (i) {
            if (!win[i]) return;
            var c = node('div', 'dsp-place dsp-place-' + (i + 1));
            c.appendChild(node('span', 'dsp-team', win[i].team));
            c.appendChild(node('strong', 'dsp-points', win[i].points_fa + ' ' + T.points));
            c.appendChild(node('span', 'dsp-block', win[i].rank_fa));
            stage.appendChild(c);
        });
        box.appendChild(stage);
    }

    function draw() {
        if (!last) return;
        var m = last.phase === 'after' ? 'podium' : 'table';
        var key = JSON.stringify(last.rows.slice(0, 3));
        if (m === 'podium') {
            // سکو فقط با تغییر نتیجه دوباره ساخته می‌شود تا حرکت آن تکرار نشود
            if (mode !== 'podium' + key) podium(last.rows);
            mode = 'podium' + key;
        } else {
            mode = 'table';
            table(last.rows);
        }
    }

    var loading = false;
    function load() {
        if (loading) return;
        loading = true;
        fetch(root.getAttribute('data-src'), { cache: 'no-store' })
            .then(function (r) { if (!r.ok) throw new Error(); return r.json(); })
            .then(function (d) {
                offset = d.now * 1000 - Date.now();
                last = d;
                draw();
                clock();
            })
            .catch(function () { /* قطعی موقت: آخرین وضعیت روی صفحه می‌ماند */ })
            .then(function () { setTimeout(function () { loading = false; }, 900); });
    }
    load();
    if (document.fonts) document.fonts.ready.then(draw);
    setInterval(load, 8000);
    setInterval(clock, 1000);
    setInterval(function () { page++; if (last && last.phase !== 'after') draw(); }, 12000);
    window.addEventListener('resize', draw);

    var full = document.getElementById('dFull');
    if (!document.documentElement.requestFullscreen) full.hidden = true;
    full.addEventListener('click', function () { document.documentElement.requestFullscreen(); });
    document.addEventListener('fullscreenchange', function () { full.hidden = !!document.fullscreenElement; });
    if (navigator.wakeLock) {
        var awake = function () { if (!document.hidden) navigator.wakeLock.request('screen').catch(function () {}); };
        awake();
        document.addEventListener('visibilitychange', awake);
    }
})();
