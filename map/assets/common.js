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

    // تأیید پیش از ارسال: روی خود دکمه یا روی فرم (<form data-confirm="...">)
    document.addEventListener('submit', function (ev) {
        const form = ev.target;
        const btn = ev.submitter || (lastButton && lastButton.form === form ? lastButton : null);
        const source = btn && btn.hasAttribute('data-confirm') ? btn : (form.hasAttribute('data-confirm') ? form : null);
        if (!source) return;
        let msg = source.getAttribute('data-confirm');
        if (source === btn && form.dataset.dirty === '1') {
            msg += '\n\n⚠️ توجه: تغییرات ذخیره‌نشده این جدول از بین می‌رود.';
        }
        if (!window.confirm(msg)) {
            ev.preventDefault();
            ev.stopImmediatePropagation();
        }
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
