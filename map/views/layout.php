<?php
/**
 * NFC Event Tag Scoring - Base Layout Template
 */
if (!defined('APP_INIT')) {
    die('دسترسی مستقیم مجاز نیست.');
}
$isLoggedIn = function_exists('is_admin_logged_in') && is_admin_logged_in();
$adminUser = isset($_SESSION['admin_username']) ? $_SESSION['admin_username'] : '';
// صفحات عمومی شرکت‌کنندگان (اسکن تگ و لیدربورد عمومی) بدون هدر پنل مدیریت نمایش داده می‌شوند
$brandEvent = isset($brand_event) && is_array($brand_event) ? $brand_event : [];
$isPublicView = !empty($body_class) && (strpos($body_class, 'is-scan-view') !== false || strpos($body_class, 'is-board-view') !== false);
?>
<!DOCTYPE html>
<html lang="<?= e(current_lang()) ?>" dir="<?= current_lang() === 'en' ? 'ltr' : 'rtl' ?>">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=5.0">
    <title><?= isset($page_title) ? e($page_title) . (empty($body_class) ? ' | ' : '') : '' ?><?= empty($body_class) ? 'سامانه امتیازدهی تگ NFC' : '' ?></title>
    <meta name="robots" content="noindex, nofollow">
    <?php $brandPalette = (isset($theme_palette) && is_array($theme_palette)) ? $theme_palette : default_brand_palette(); ?>
    <meta name="theme-color" content="<?= $isPublicView && strpos($body_class, 'is-scan-view') !== false ? '#0c0a1d' : e($brandPalette[2]) ?>">
    <link rel="stylesheet" href="<?= e(asset_url('/assets/style.css')) ?>">
    <style><?= brand_css_vars($brandPalette) ?><?= $isPublicView ? brand_font_css($brandEvent) : '' ?></style>
</head>
<body class="app-body<?= !empty($body_class) ? ' ' . e($body_class) : '' ?>">
    <?= liquid_background_html() ?>
    <?php if (!$isPublicView): ?>
    <header class="app-header">
        <div class="header-container">
            <div class="header-brand">
                <a href="<?= e($isLoggedIn && function_exists('staff_home_url') ? staff_home_url() : path_url('/admin/login')) ?>" class="brand-link">
                    <span class="brand-icon"><?= ic('tag') ?></span>
                    <span class="brand-text">امتیازدهی تگ‌های NFC</span>
                </a>
            </div>

            <?php if ($isLoggedIn): ?>
            <button type="button" class="nav-toggle" aria-expanded="false" aria-controls="mainNav"><?= ic('menu') ?><span>منو</span></button>
            <nav class="header-nav" id="mainNav">
                <?php if (function_exists('is_admin_role') && is_admin_role()): ?>
                    <a href="<?= e(path_url('/admin/events')) ?>" class="nav-link <?= (isset($active_nav) && $active_nav === 'events') ? 'active' : '' ?>">رویدادها</a>
                    <a href="<?= e(path_url('/admin/audit')) ?>" class="nav-link <?= (isset($active_nav) && $active_nav === 'audit') ? 'active' : '' ?>">تاریخچه</a>
                    <a href="<?= e(path_url('/admin/venues')) ?>" class="nav-link <?= (isset($active_nav) && $active_nav === 'venues') ? 'active' : '' ?>">محل‌ها</a>
                    <a href="<?= e(path_url('/admin/users')) ?>" class="nav-link <?= (isset($active_nav) && $active_nav === 'users') ? 'active' : '' ?>">کاربران</a>
                <?php elseif (isset($_SESSION['admin_role']) && $_SESSION['admin_role'] === 'manager'): ?>
                    <a href="<?= e(path_url('/admin/events')) ?>" class="nav-link <?= (isset($active_nav) && $active_nav === 'events') ? 'active' : '' ?>">رویدادها</a>
                <?php endif; ?>
                <?php if (isset($_SESSION['admin_role']) && $_SESSION['admin_role'] === 'client'): ?>
                    <a href="<?= e(path_url('/admin/client')) ?>" class="nav-link <?= (isset($active_nav) && $active_nav === 'client') ? 'active' : '' ?>">رویداد من</a>
                <?php else: ?>
                <a href="<?= e(path_url('/admin/field')) ?>" class="nav-link <?= (isset($active_nav) && $active_nav === 'field') ? 'active' : '' ?>">کار میدانی</a>
                <?php endif; ?>
                <a href="<?= e(path_url('/admin/password')) ?>" class="nav-link <?= (isset($active_nav) && $active_nav === 'password') ? 'active' : '' ?>">حساب من</a>
                <form method="POST" action="<?= e(path_url('/admin/logout')) ?>" class="nav-logout-form js-logout">
                    <?= csrf_field() ?>
                    <button type="submit" class="nav-link logout-link">خروج (<?= e($adminUser) ?>)</button>
                </form>
            </nav>
            <?php endif; ?>
        </div>
    </header>
    <?php endif; ?>

    <?php if ($isPublicView && !empty($GLOBALS['app_lang_switch'])): ?>
        <nav class="lang-switch" aria-label="Language">
            <?php foreach (app_languages() as $lk => $ln): ?>
                <a href="?lang=<?= e($lk) ?>" lang="<?= e($lk) ?>"<?= $lk === current_lang() ? ' aria-current="true"' : '' ?>><?= e($ln) ?></a>
            <?php endforeach; ?>
        </nav>
    <?php endif; ?>

    <main class="app-main">
        <div class="main-container">
            <?php
            // نمایش پیام‌های Flash
            if (function_exists('flash_get')):
                $flashes = ['success', 'error', 'warning', 'info', 'auth_error'];
                foreach ($flashes as $fKey):
                    $fData = flash_get($fKey);
                    if ($fData):
                        $msgText = is_array($fData) ? $fData['message'] : $fData;
                        $msgType = is_array($fData) && isset($fData['type']) ? $fData['type'] : ($fKey === 'auth_error' ? 'error' : $fKey);
                        $typeClass = in_array($msgType, ['success', 'error', 'warning', 'info'], true) ? $msgType : 'info';
            ?>
                <div class="alert alert-<?= e($typeClass) ?>" role="alert">
                    <div class="alert-content">
                        <?php if ($typeClass === 'success'): ?><span class="alert-icon"><?= ic('check') ?></span><?php endif; ?>
                        <?php if ($typeClass === 'error'): ?><span class="alert-icon"><?= ic('x') ?></span><?php endif; ?>
                        <?php if ($typeClass === 'warning'): ?><span class="alert-icon"><?= ic('warn') ?></span><?php endif; ?>
                        <?php if ($typeClass === 'info'): ?><span class="alert-icon"><?= ic('info') ?></span><?php endif; ?>
                        <span><?= e($msgText) ?></span>
                    </div>
                </div>
            <?php
                    endif;
                endforeach;
            endif;
            ?>

            <?= isset($content) ? $content : '' ?>
        </div>
    </main>

    <footer class="app-footer">
        <div class="footer-container">
            <?php if ($isPublicView && !empty($brandEvent['footer_text'])): ?>
                <p class="footer-credit-line1"><?= e($brandEvent['footer_text']) ?></p>
            <?php endif; ?>
            <?php if (!$isPublicView || !isset($brandEvent['show_credit']) || (int)$brandEvent['show_credit'] === 1): ?>
                <p class="footer-credit-line1">Powered by Asva Studio</p>
            <?php endif; ?>
            <?php if (!$isPublicView): ?>
                <p class="footer-credit-line2">توسعه یافته توسط شرکت داده‌پردازان اسوا</p>
            <?php endif; ?>
        </div>
    </footer>

    <script src="<?= e(asset_url('/assets/common.js')) ?>"></script>
    <?php if (isset($extra_scripts) && is_array($extra_scripts)): ?>
        <?php foreach ($extra_scripts as $script): ?>
            <script src="<?= e(asset_url($script)) ?>"></script>
        <?php endforeach; ?>
    <?php endif; ?>
</body>
</html>
