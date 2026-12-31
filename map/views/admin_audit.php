<?php
if (!defined('APP_INIT')) {
    die('دسترسی مستقیم مجاز نیست.');
}
$active_nav = 'audit';
$more = count($rows) > 100;
?>
<div class="page-header"><div class="page-title-group">
    <h1 class="page-title">تاریخچه تغییرات</h1>
    <p class="page-subtitle">چه کسی، چه زمانی، چه چیزی را عوض کرده است. رمزها هیچ‌وقت اینجا نوشته نمی‌شوند. تاریخچه نصب هر تگ در صفحه خود تگ است.</p>
</div></div>
<div class="card"><div class="card-body p-0"><div class="table-responsive">
    <table class="table">
        <thead><tr><th>زمان</th><th>کاربر</th><th>رویداد</th><th>تغییر</th></tr></thead>
        <tbody>
        <?php if (!$rows): ?><tr><td colspan="4" class="text-center text-muted p-4">هنوز تغییری ثبت نشده است.</td></tr><?php endif; ?>
        <?php foreach (array_slice($rows, 0, 100) as $r): ?>
            <tr><td class="nowrap"><?= e(format_jalali($r['created_at'])) ?></td><td><?= e($r['username']) ?></td><td><?= e($r['event_name'] ?: '—') ?></td><td><?= e($r['detail']) ?></td></tr>
        <?php endforeach; ?>
        </tbody>
    </table>
</div></div></div>
<div class="d-flex-between mt-3">
    <?php if ($page > 1): ?><a class="btn btn-secondary" href="?page=<?= $page - 1 ?>">جدیدترها</a><?php endif; ?>
    <?php if ($more): ?><a class="btn btn-secondary" href="?page=<?= $page + 1 ?>">قدیمی‌ترها</a><?php endif; ?>
</div>
