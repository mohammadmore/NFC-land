<?php
/**
 * حالت نمایشگر و پروژکتور: شمارش معکوس، جدول با حرکت رتبه‌ها و سکوی برندگان
 */
if (!defined('APP_INIT')) {
    die('دسترسی مستقیم مجاز نیست.');
}
$logo = event_logo_url($event);
$txt = [];
foreach (['before' => 'تا شروع مسابقه', 'running' => 'تا پایان مسابقه', 'live' => 'مسابقه در جریان است.', 'after' => 'برندگان مسابقه', 'off' => 'این رویداد در حال حاضر فعال نیست.', 'points' => 'امتیاز', 'tags' => 'تگ', 'day' => 'روز', 'empty' => 'هنوز امتیازی ثبت نشده است.'] as $k => $fa) {
    $txt[$k] = t($fa);
}
?>
<!DOCTYPE html>
<html lang="<?= e(current_lang()) ?>" dir="<?= current_lang() === 'en' ? 'ltr' : 'rtl' ?>">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="robots" content="noindex, nofollow">
    <title><?= e($event['name']) ?></title>
    <link rel="stylesheet" href="<?= e(asset_url('/assets/style.css')) ?>">
    <link rel="stylesheet" href="<?= e(asset_url('/assets/features.css')) ?>">
    <style><?= brand_css_vars(event_brand_palette($event)) ?><?= brand_font_css($event) ?></style>
</head>
<body class="display-page" id="display" data-src="<?= e(path_url('/board/' . $event['board_token'] . '/data')) ?>" data-lang="<?= e(current_lang()) ?>" data-i18n="<?= e(json_encode($txt, JSON_UNESCAPED_UNICODE)) ?>">
    <header class="display-head">
        <div class="display-name">
            <?php if ($logo): ?><img src="<?= e($logo) ?>" alt=""><?php endif; ?>
            <h1><?= e($event['name']) ?></h1>
        </div>
        <div class="display-clock"><span id="dClockLabel"></span><strong id="dClock"></strong></div>
    </header>
    <main id="dBoard" class="display-board" aria-live="off"></main>
    <button type="button" id="dFull" class="display-full"><?= e(t('تمام‌صفحه')) ?></button>
    <script src="<?= e(asset_url('/assets/display.js')) ?>"></script>
</body>
</html>
