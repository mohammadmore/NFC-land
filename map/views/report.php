<?php
/**
 * گزارش پایانی رویداد؛ قابل چاپ و ذخیره به PDF از خود مرورگر
 */
if (!defined('APP_INIT')) {
    die('دسترسی مستقیم مجاز نیست.');
}
$active_nav = isset($_SESSION['admin_role']) && $_SESSION['admin_role'] === 'client' ? 'client' : 'events';
$theme_palette = event_brand_palette($event);
$logo = event_logo_url($event);
$winners = array_slice(array_values(array_filter($board, function ($b) {
    return (int)$b['total_points'] > 0;
})), 0, 3);
$maxAct = max(1, $activity ? max(array_column($activity, 'count')) : 1);
$top = array_slice(array_values(array_filter($tags, function ($t) {
    return (int)$t['n'] > 0;
})), 0, 10);
$maxTag = max(1, $top ? (int)$top[0]['n'] : 1);
$notFound = array_values(array_filter($tags, function ($t) {
    return (int)$t['n'] === 0;
}));
?>
<div class="report">
    <header class="report-head">
        <?php if ($logo): ?><img src="<?= e($logo) ?>" alt=""><?php endif; ?>
        <div>
            <h1><?= e($event['name']) ?></h1>
            <p class="text-muted">گزارش <?= event_phase($event) === 'after' ? 'پایانی' : 'تا این لحظه' ?><?= $event['client_name'] ? ' · ' . e($event['client_name']) : '' ?><?= $venue ? ' · ' . e($venue) : '' ?><?= $event['starts_at'] ? ' · ' . e(format_jalali($event['starts_at'], true, false)) : '' ?></p>
        </div>
        <button type="button" class="btn btn-primary no-print" data-print>چاپ یا ذخیره PDF</button>
    </header>

    <?php if ($winners): ?>
    <section class="report-winners" aria-label="برندگان">
        <?php foreach ($winners as $i => $w): ?>
            <div class="report-winner report-winner-<?= $i + 1 ?>"><span><?= ['مقام اول', 'مقام دوم', 'مقام سوم'][$i] ?></span><strong><?= e($w['team_name']) ?></strong><small><?= fa_num($w['total_points']) ?> امتیاز</small></div>
        <?php endforeach; ?>
    </section>
    <?php endif; ?>

    <dl class="report-stats">
        <div><dt>تیم شرکت‌کننده</dt><dd><?= fa_num($active_teams) ?> از <?= fa_num(count($board)) ?></dd></div>
        <div><dt>تگ پیداشده</dt><dd><?= fa_num($found_tags) ?> از <?= fa_num(count($tags)) ?></dd></div>
        <div><dt>همه ثبت‌ها</dt><dd><?= fa_num($claims) ?></dd></div>
        <div><dt>میانگین هر تیم</dt><dd><?= fa_num($active_teams ? rtrim(rtrim(number_format($claims / $active_teams, 1, '٫', ''), '0'), '٫') : 0) ?> تگ</dd></div>
    </dl>

    <?php if ($activity): ?>
    <section class="card report-card"><div class="card-body">
        <h2>ثبت‌ها در طول مسابقه</h2>
        <div class="col-chart" role="img" aria-label="تعداد ثبت در هر بازه زمانی؛ بیشترین <?= fa_num($maxAct) ?> ثبت">
            <?php $n = count($activity); $every = max(1, (int)ceil($n / 6)); foreach ($activity as $i => $a): ?>
                <div class="col-slot" tabindex="0" data-tip="<?= e(fa_num($a['label']) . ' — ' . fa_num($a['count']) . ' ثبت') ?>">
                    <span class="col-value"><?= $a['count'] === $maxAct ? fa_num($a['count']) : '' ?></span>
                    <i style="height: <?= round(100 * $a['count'] / $maxAct, 1) ?>%"></i>
                    <span class="col-label"><?= $i % $every === 0 ? '<bdi>' . fa_num($a['label']) . '</bdi>' : '' ?></span>
                </div>
            <?php endforeach; ?>
        </div>
        <details class="no-print"><summary>دیدن عددها</summary><table class="table"><thead><tr><th>زمان</th><th>ثبت</th></tr></thead><tbody><?php foreach ($activity as $a): ?><tr><td><bdi><?= fa_num($a['label']) ?></bdi></td><td><?= fa_num($a['count']) ?></td></tr><?php endforeach; ?></tbody></table></details>
    </div></section>
    <?php endif; ?>

    <?php if ($top): ?>
    <section class="card report-card"><div class="card-body">
        <h2>پربازدیدترین تگ‌ها</h2>
        <ul class="bar-chart">
            <?php foreach ($top as $t): ?><li><span class="bar-name"><?= e($t['name']) ?></span><span class="bar-track"><i style="width: <?= round(100 * $t['n'] / $maxTag, 1) ?>%"></i></span><span class="bar-value"><?= fa_num($t['n']) ?></span></li><?php endforeach; ?>
        </ul>
        <?php if ($notFound): ?><p class="text-muted">تگ‌هایی که هیچ تیمی پیدا نکرد: <?= e(implode('، ', array_slice(array_column($notFound, 'name'), 0, 15))) ?><?= count($notFound) > 15 ? ' و ' . fa_num(count($notFound) - 15) . ' تگ دیگر' : '' ?></p><?php endif; ?>
    </div></section>
    <?php endif; ?>

    <section class="card report-card"><div class="card-body">
        <h2>رده‌بندی نهایی</h2>
        <div class="table-responsive"><table class="table"><thead><tr><th>رتبه</th><th>تیم</th><th>امتیاز</th><th>تگ</th></tr></thead><tbody>
            <?php foreach ($board as $i => $b): ?><tr><td><?= fa_num($i + 1) ?></td><td><?= e($b['team_name']) ?></td><td><?= fa_num($b['total_points']) ?></td><td><?= fa_num($b['tag_count'] + $b['late_count']) ?></td></tr><?php endforeach; ?>
        </tbody></table></div>
    </div></section>

    <?php if ($photos): ?>
    <section class="card report-card"><div class="card-body">
        <h2>عکس‌های تیم‌ها</h2>
        <div class="photo-grid"><?php foreach (array_slice($photos, 0, 60) as $p): ?><figure><a href="<?= e(path_url('/admin/claim-photo/' . (int)$p['id'])) ?>" target="_blank" rel="noopener"><img loading="lazy" src="<?= e(path_url('/admin/claim-photo/' . (int)$p['id'])) ?>" alt="<?= e($p['tag_name']) ?>"></a><figcaption><?= e($p['team_name']) ?> · <?= e($p['tag_name']) ?></figcaption></figure><?php endforeach; ?></div>
    </div></section>
    <?php endif; ?>
</div>
