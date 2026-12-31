<?php
/**
 * NFC Event Tag Scoring - Host health page (بررسی هاست)
 */
if (!defined('APP_INIT')) {
    die('دسترسی مستقیم مجاز نیست.');
}
$active_nav = 'events';
$extra_scripts = ['/assets/admin.js'];
$marks = ['ok' => ['badge-success', '✓ درست'], 'warn' => ['badge-secondary', 'توجه'], 'bad' => ['badge-danger', '✕ مشکل']];
$count = ['ok' => 0, 'warn' => 0, 'bad' => 0];
foreach ($health as $h) {
    $count[$h['state']]++;
}
?>
<div class="page-header">
    <div class="page-title-group">
        <h1 class="page-title">بررسی هاست</h1>
        <p class="page-subtitle"><?= $count['bad'] > 0 ? fa_num($count['bad']) . ' مشکل باید پیش از مسابقه رفع شود.' : ($count['warn'] > 0 ? 'برنامه کار می‌کند؛ ' . fa_num($count['warn']) . ' مورد را ببینید.' : 'همه موردها درست است.') ?></p>
    </div>
    <a href="<?= e(path_url('/admin/events')) ?>" class="btn btn-secondary">بازگشت به رویدادها</a>
</div>
<div id="dataExposedWarning" class="alert alert-error" role="alert" data-probe="<?= e(path_url('/data/.htaccess')) ?>" hidden>
    <div class="alert-content"><span class="alert-icon"><?= ic('x') ?></span><span>خطر امنیتی: پوشه <code class="dir-ltr">data</code> از وب قابل دانلود است. این متن را برای پشتیبانی هاست بفرستید: «لطفاً دسترسی وب به پوشه‌های data و inc و views داخل برنامه را ببندید.»</span></div>
</div>
<div class="card">
    <div class="card-body">
        <ul class="health-list">
            <?php foreach ($health as $h): ?>
                <li>
                    <span class="badge <?= e($marks[$h['state']][0]) ?>"><?= e($marks[$h['state']][1]) ?></span>
                    <div><strong><?= e($h['title']) ?></strong><p><?= e($h['detail']) ?></p></div>
                </li>
            <?php endforeach; ?>
        </ul>
    </div>
</div>
