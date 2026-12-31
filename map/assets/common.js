/**
 * NFC Event Tag Scoring - Shared behaviour for all pages
 *
 * سیاست امنیتی صفحه (CSP) اجرای کد داخل HTML را می‌بندد؛ تأیید عملیات و چاپ با ویژگی‌های data- انجام می‌شود.
 * متن data-confirm فقط به‌صورت متن خوانده می‌شود و هیچ‌وقت اجرا نمی‌شود.
 */
(function () {
    'use strict';

    // مرورگرهای قدیمی‌تر ev.submitter ندارند؛ آخرین دکمه لمس‌شده نگه داشته می‌شود
    let lastButton = null;
    document.addEventListener('click', function (ev) {
        const btn = ev.target.closest('button, input[type=submit]');
        lastButton = btn && btn.type === 'submit' ? btn : null;
    }, true);

    /* ---------- پنجره پیام، تأیید و پرسش (به‌جای پنجره‌های خود مرورگر) ---------- */
    function dialog(opt) {
        return new Promise(function (resolve) {
            const d = document.createElement('dialog');
            if (!d.showModal) { // مرورگر خیلی قدیمی
                if (opt.input !== undefined) resolve(window.prompt(opt.text, opt.input));
                else if (opt.cancel) resolve(window.confirm(opt.text));
                else { window.alert(opt.text); resolve(true); }
                return;
            }
            d.className = 'dlg';
            const form = document.createElement('form');
            form.method = 'dialog';
            const p = document.createElement('p');
            p.id = 'dlgText';
            p.textContent = opt.text;
            d.setAttribute('aria-labelledby', 'dlgText');
            form.appendChild(p);
            let input = null;
            if (opt.input !== undefined) {
                input = document.createElement('input');
                input.className = 'form-control';
                input.value = opt.input;
                input.setAttribute('aria-labelledby', 'dlgText');
                form.appendChild(input);
            }
            const row = document.createElement('div');
            row.className = 'dlg-actions';
            const ok = document.createElement('button');
            ok.type = 'submit';
            ok.value = 'ok';
            ok.className = 'btn btn-' + (opt.danger ? 'danger' : 'primary');
            ok.textContent = opt.ok || 'باشه';
            row.appendChild(ok);
            if (opt.cancel) {
                const no = document.createElement('button');
                no.type = 'button';
                no.className = 'btn btn-secondary';
                no.textContent = 'انصراف';
                no.addEventListener('click', function () { d.close(''); });
                row.appendChild(no);
            }
            form.appendChild(row);
            d.appendChild(form);
            document.body.appendChild(d);
            d.addEventListener('close', function () {
                const yes = d.returnValue === 'ok';
                d.remove();
                resolve(input ? (yes ? input.value : null) : yes);
            });
            d.showModal();
            if (input) input.select(); else ok.focus();
        });
    }
    window.NfcDialog = {
        alert: function (text) { return dialog({ text: text }); },
        confirm: function (text, danger) { return dialog({ text: text, cancel: true, ok: 'بله، انجام شود', danger: danger }); },
        prompt: function (text, value) { return dialog({ text: text, cancel: true, input: value || '', ok: 'ثبت' }); }
    };

    // تأیید پیش از ارسال: روی خود دکمه یا روی فرم (<form data-confirm="...">)
    let confirmed = null;
    document.addEventListener('submit', function (ev) {
        const form = ev.target;
        if (form.method === 'dialog') return;
        const btn = ev.submitter || (lastButton && lastButton.form === form ? lastButton : null);
        const source = btn && btn.hasAttribute('data-confirm') ? btn : (form.hasAttribute('data-confirm') ? form : null);
        if (!source) return;
        if (confirmed === form) { confirmed = null; return; }
        let msg = source.getAttribute('data-confirm');
        if (source === btn && form.dataset.dirty === '1') {
            msg += '\n\nتوجه: تغییرات ذخیره‌نشده این جدول از بین می‌رود.';
        }
        ev.preventDefault();
        ev.stopImmediatePropagation();
        window.NfcDialog.confirm(msg, !!btn && btn.classList.contains('btn-danger')).then(function (yes) {
            if (!yes) return;
            // کلیک روی همان دکمه، تا مقدار و مقصد آن هم فرستاده شود
            confirmed = form;
            if (btn) btn.click(); else form.requestSubmit();
            confirmed = null;
        });
    }, true);

    /* ---------- منوی بالای صفحه روی گوشی ---------- */
    const toggle = document.querySelector('.nav-toggle');
    if (toggle) {
        const nav = document.getElementById('mainNav');
        document.body.classList.add('js-nav');
        const open = function (on) {
            nav.classList.toggle('is-open', on);
            toggle.setAttribute('aria-expanded', on ? 'true' : 'false');
        };
        toggle.addEventListener('click', function () { open(!nav.classList.contains('is-open')); });
        document.addEventListener('keydown', function (ev) {
            if (ev.key === 'Escape' && nav.classList.contains('is-open')) { open(false); toggle.focus(); }
        });
    }

    /* ---------- جدول‌ها روی گوشی به شکل کارت؛ نام ستون کنار هر مقدار ---------- */
    function labelTables(root) {
        root.querySelectorAll('.app-main table.table:not(.keep-table)').forEach(function (t) {
            if (t.closest('.is-board-view, .is-scan-view')) return;
            const heads = Array.prototype.map.call(t.querySelectorAll('thead th'), function (h) { return h.textContent.trim(); });
            if (heads.length < 3) return;
            t.classList.add('stack');
            Array.prototype.forEach.call(t.tBodies, function (b) {
                Array.prototype.forEach.call(b.rows, function (r) {
                    if (r.cells.length !== heads.length) return;
                    Array.prototype.forEach.call(r.cells, function (c, i) {
                        if (heads[i] && !c.hasAttribute('data-label')) c.setAttribute('data-label', heads[i]);
                    });
                });
            });
        });
    }
    labelTables(document);
    const main = document.querySelector('.app-main');
    if (main && main.querySelector('table.table, #livePart')) {
        new MutationObserver(function () { labelTables(document); }).observe(main, { childList: true, subtree: true });
    }

    /* ---------- دکمه انتخاب فایل به زبان صفحه (متن خود مرورگر ممکن است انگلیسی باشد) ---------- */
    document.querySelectorAll('input[type=file]:not([hidden])').forEach(function (inp) {
        const box = document.createElement('div');
        box.className = 'file-wrap';
        inp.parentNode.insertBefore(box, inp);
        const btn = document.createElement('span');
        btn.className = 'btn btn-secondary';
        btn.setAttribute('aria-hidden', 'true');
        btn.textContent = inp.getAttribute('data-pick') || 'انتخاب فایل';
        const name = document.createElement('span');
        name.className = 'file-name';
        const show = function () { name.textContent = inp.files.length ? inp.files[0].name : (inp.getAttribute('data-none') || 'فایلی انتخاب نشده'); };
        box.appendChild(inp);
        box.appendChild(btn);
        box.appendChild(name);
        inp.classList.remove('form-control', 'task-file');
        inp.addEventListener('change', show);
        window.addEventListener('pageshow', show);
        show();
    });

    // پیوند به یک بخش جمع‌شده، همان بخش را باز می‌کند؛ خطای فرم هم نباید پشت بخش بسته بماند
    function openHash() {
        const id = decodeURIComponent(location.hash.slice(1));
        const t = id && document.getElementById(id);
        if (t && t.tagName === 'DETAILS') { t.open = true; t.scrollIntoView(); }
    }
    openHash();
    window.addEventListener('hashchange', openHash);
    document.addEventListener('invalid', function (ev) {
        for (let d = ev.target.closest('details'); d; d = d.parentElement.closest('details')) d.open = true;
    }, true);

    document.addEventListener('click', function (ev) {
        if (ev.target.closest('[data-print]')) window.print();
    });

    // صفحه‌های آماده‌شده نصاب پس از خروج نباید روی گوشی بماند (صف کارهای ارسال‌نشده می‌ماند)
    function clearField() {
        if ('caches' in window) caches.delete('nfc-field');
    }
    document.addEventListener('submit', function (ev) {
        if (ev.target.classList.contains('js-logout')) clearField();
    });
    if (document.querySelector('.js-login-form')) clearField();
})();
