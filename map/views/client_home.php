<?php
if (!defined('APP_INIT')) {
    die('دسترسی مستقیم مجاز نیست.');
}
$active_nav = 'client';
?>
<div class="page-header"><h1 class="page-title">رویدادهای من</h1></div>
<?php if (!$events): ?><div class="card"><div class="card-body"><p>هنوز رویدادی به حساب شما وصل نشده است. به برگزارکننده بگویید رویداد را برایتان انتخاب کند.</p></div></div><?php endif; ?>
<div class="client-events">
    <?php foreach ($events as $ev): ?>
        <a class="card client-event" href="<?= e(path_url('/admin/client/' . (int)$ev['id'])) ?>"><strong><?= e($ev['name']) ?></strong><?= event_phase_badge($ev) ?></a>
    <?php endforeach; ?>
</div>
