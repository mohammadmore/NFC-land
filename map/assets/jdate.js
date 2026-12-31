/**
 * انتخاب تاریخ شمسی با تقویم. تایپ دستی همچنان کار می‌کند و درستی تاریخ را سرور بررسی می‌کند.
 */
(function () {
    'use strict';
    const MONTHS = ['فروردین', 'اردیبهشت', 'خرداد', 'تیر', 'مرداد', 'شهریور', 'مهر', 'آبان', 'آذر', 'دی', 'بهمن', 'اسفند'];
    const fa = function (n) { return String(n).replace(/\d/g, function (d) { return '۰۱۲۳۴۵۶۷۸۹'[d]; }); };
    const en = function (s) { return String(s).replace(/[۰-۹]/g, function (d) { return '۰۱۲۳۴۵۶۷۸۹'.indexOf(d); }); };
    // چرخه ۳۳ ساله کبیسه؛ برای سال‌های ۱۳۴۳ تا ۱۴۷۲ دقیق است
    const leap = function (y) { return [1, 5, 9, 13, 17, 22, 26, 30].indexOf(y % 33) !== -1; };
    const days = function (y, m) { return m <= 6 ? 31 : (m <= 11 ? 30 : (leap(y) ? 30 : 29)); };
    // ستون روز اول ماه (شنبه = ۰)؛ مبنا: ۱ فروردین ۱۴۰۰ یکشنبه بود
    const firstCol = function (y, m) {
        let n = 1;
        for (let i = 1400; i < y; i++) n += leap(i) ? 366 : 365;
        for (let i = y; i < 1400; i++) n -= leap(i) ? 366 : 365;
        for (let i = 1; i < m; i++) n += days(y, i);
        return ((n % 7) + 7) % 7;
    };
    const today = function () {
        try {
            const p = {};
            new Intl.DateTimeFormat('en-u-ca-persian-nu-latn', { timeZone: 'Asia/Tehran', year: 'numeric', month: 'numeric', day: 'numeric' })
                .formatToParts(new Date()).forEach(function (x) { p[x.type] = parseInt(x.value, 10); });
            return [p.year, p.month, p.day];
        } catch (e) { return null; }
    };

    document.querySelectorAll('.js-jdate').forEach(function (inp) {
        const now = today();
        if (!now || typeof HTMLDialogElement === 'undefined') return;
        const btn = document.createElement('button');
        btn.type = 'button';
        btn.className = 'btn btn-sm btn-secondary mt-2 js-jdate-open';
        btn.textContent = 'انتخاب از تقویم';
        inp.insertAdjacentElement('afterend', btn);
        btn.addEventListener('click', function () {
            const m0 = en(inp.value).match(/^(1[34]\d\d)[\/\-.](\d{1,2})[\/\-.](\d{1,2})$/);
            const sel = m0 ? [+m0[1], +m0[2], +m0[3]] : null;
            let y = (sel || now)[0], m = Math.min(12, Math.max(1, (sel || now)[1]));
            const d = document.createElement('dialog');
            d.className = 'dlg';
            d.setAttribute('aria-label', 'تقویم');
            const set = function (v) {
                inp.value = v;
                inp.dispatchEvent(new Event('input', { bubbles: true }));
                d.close();
                btn.focus();
            };
            const add = function (parent, text, label, fn, cls) {
                const b = document.createElement('button');
                b.type = 'button';
                b.textContent = text;
                if (label) b.setAttribute('aria-label', label);
                if (cls) b.className = cls;
                b.addEventListener('click', fn);
                parent.appendChild(b);
            };
            const move = function (by) {
                m += by;
                if (m > 12) { m = 1; y++; } else if (m < 1) { m = 12; y--; }
                draw();
            };
            const draw = function () {
                d.textContent = '';
                const head = document.createElement('div');
                head.className = 'cal-head';
                add(head, '›', 'ماه قبل', function () { move(-1); });
                const title = document.createElement('span');
                title.setAttribute('aria-live', 'polite');
                title.textContent = MONTHS[m - 1] + ' ' + fa(y);
                head.appendChild(title);
                add(head, '‹', 'ماه بعد', function () { move(1); });
                d.appendChild(head);
                const g = document.createElement('div');
                g.className = 'cal-grid';
                ['ش', 'ی', 'د', 'س', 'چ', 'پ', 'ج'].forEach(function (w) { const s = document.createElement('span'); s.textContent = w; g.appendChild(s); });
                for (let i = firstCol(y, m); i > 0; i--) g.appendChild(document.createElement('span'));
                for (let k = 1; k <= days(y, m); k++) {
                    const is = function (a) { return a && a[0] === y && a[1] === m && a[2] === k; };
                    add(g, fa(k), k + ' ' + MONTHS[m - 1], function () { set(fa(y + '/' + ('0' + m).slice(-2) + '/' + ('0' + k).slice(-2))); }, (is(now) ? 'is-today ' : '') + (is(sel) ? 'is-sel' : ''));
                }
                d.appendChild(g);
                const row = document.createElement('div');
                row.className = 'dlg-actions';
                add(row, 'پاک کردن', '', function () { set(''); }, 'btn btn-secondary');
                add(row, 'بستن', '', function () { d.close(); }, 'btn btn-secondary');
                d.appendChild(row);
            };
            draw();
            document.body.appendChild(d);
            d.addEventListener('close', function () { d.remove(); });
            d.showModal();
        });
    });
})();
