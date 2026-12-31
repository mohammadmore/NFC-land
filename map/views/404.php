<?php
/**
 * NFC Event Tag Scoring - 404 Not Found View
 */
if (!defined('APP_INIT')) {
    die('دسترسی مستقیم مجاز نیست.');
}
?>

<div class="error-container text-center">
    <div class="error-card">
        <div class="error-icon"><?= ic('search') ?></div>
        <h1 class="error-title">صفحه پیدا نشد (۴۰۴)</h1>
        <p class="error-desc text-muted">
            آدرس مورد نظر شما در سامانه وجود ندارد یا کد تگ معتبر نمی‌باشد.
        </p>
        <?php if (function_exists('is_admin_logged_in') && is_admin_logged_in()): ?>
            <div class="error-actions mt-4">
                <a href="<?= e(staff_home_url()) ?>" class="btn btn-outline-primary">بازگشت به پنل</a>
            </div>
        <?php else: ?>
            <p class="error-desc text-muted">اگر تگ مسابقه را لمس کرده‌اید، دوباره آن را اسکن کنید یا به برگزارکننده خبر دهید.</p>
        <?php endif; ?>
    </div>
</div>
