<?php
/**
 * برگه چاپی QR صفحه شروع، برای ورودی محل مسابقه
 */
if (!defined('APP_INIT')) {
    die('دسترسی مستقیم مجاز نیست.');
}
$logo = event_logo_url($event);
$full = url('/start/' . $event['start_token']);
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
</head>
<body class="print-page poster-page">
    <div class="poster">
        <?php if ($logo): ?><img src="<?= e($logo) ?>" alt="" class="poster-logo"><?php endif; ?>
        <h1><?= e($event['name']) ?></h1>
        <p><?= e(t('برای شروع، این کد را با دوربین گوشی اسکن کنید')) ?></p>
        <div class="print-qr poster-qr" data-url="<?= e($full) ?>"></div>
        <p class="dir-ltr poster-url"><?= e($full) ?></p>
        <button type="button" class="btn btn-primary no-print" data-print>🖨️ <?= e(t('چاپ')) ?></button>
    </div>
    <script src="<?= e(asset_url('/assets/vendor/qrcode.js')) ?>"></script>
    <script src="<?= e(asset_url('/assets/print.js')) ?>"></script>
    <script src="<?= e(asset_url('/assets/common.js')) ?>"></script>
</body>
</html>
