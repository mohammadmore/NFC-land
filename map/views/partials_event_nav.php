<?php
/** ناوبری دوسطحی رویداد: $event و $nav_here (شناسه صفحه فعلی) */
if (!defined('APP_INIT')) {
    die('دسترسی مستقیم مجاز نیست.');
}
$navE = path_url('/admin/events/' . (int)$event['id']);
$navGroups = [
    'prep' => ['آماده‌سازی', [
        'setup' => ['فهرست کارها', $navE . '?tab=setup'],
        'tags' => ['تگ‌ها', $navE . '?tab=tags'],
        'tasks' => ['سرنخ و مأموریت', $navE . '?tab=tasks'],
        'teams' => ['تیم‌ها', $navE . '?tab=teams'],
        'colors' => ['رنگ و امتیاز', $navE . '?tab=colors'],
        'field' => ['نصب و نقشه', path_url('/admin/field/event/' . (int)$event['id'])],
        'settings' => ['تنظیمات', $navE . '?tab=settings'],
    ]],
    'play' => ['روز مسابقه', [
        'live' => ['کنترل زنده', $navE . '/live'],
        'leaderboard' => ['رده‌بندی و ثبت‌ها', $navE . '?tab=leaderboard'],
    ]],
    'after' => ['پس از مسابقه', [
        'report' => ['گزارش پایانی', $navE . '/report'],
        'export' => ['خروجی و پشتیبان', $navE . '?tab=export'],
    ]],
];
$navGroup = 'prep';
foreach ($navGroups as $gk => $g) {
    if (isset($g[1][$nav_here])) {
        $navGroup = $gk;
    }
}
?>
<nav class="event-nav no-print" aria-label="بخش‌های رویداد">
    <div class="event-nav-groups">
        <?php foreach ($navGroups as $gk => $g): ?>
            <a href="<?= e(reset($g[1])[1]) ?>"<?= $gk === $navGroup ? ' class="active" aria-current="true"' : '' ?>><?= e($g[0]) ?></a>
        <?php endforeach; ?>
    </div>
    <div class="event-nav-items">
        <?php foreach ($navGroups[$navGroup][1] as $ik => $it): ?>
            <a href="<?= e($it[1]) ?>" class="tab-item<?= $ik === $nav_here ? ' active' : '' ?>"<?= $ik === $nav_here ? ' aria-current="page"' : '' ?>><?= e($it[0]) ?><?php if ($ik === 'setup' && !empty($nav_todo)): ?> <span class="tab-alert"><?= fa_num($nav_todo) ?></span><?php endif; ?></a>
        <?php endforeach; ?>
    </div>
</nav>
