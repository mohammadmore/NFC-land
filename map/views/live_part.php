<?php
/** بخش زنده صفحه روز مسابقه؛ هر ۱۰ ثانیه جداگانه تازه می‌شود تا فرم‌های در حال پر شدن دست نخورند */
if (!defined('APP_INIT')) {
    die('دسترسی مستقیم مجاز نیست.');
}
$idle = array_values(array_filter($board, function ($b) {
    return (int)$b['tag_count'] === 0 && (int)$b['late_count'] === 0;
}));
?>
<div class="live-stats">
    <div><span>وضعیت</span><strong><?= e(event_phase_label($phase)) ?></strong><small><?= $phase === 'running' && !empty($event['ends_at']) ? 'پایان ساعت ' . fa_num(utc_to_jalali_input($event['ends_at'])[1]) : ($phase === 'before' ? 'شروع ' . e(format_jalali($event['starts_at'])) : '') ?></small></div>
    <div><span>همه ثبت‌ها</span><strong><?= fa_num($total_claims) ?></strong><small><?= fa_num($recent_count) ?> ثبت در ۱۰ دقیقه اخیر</small></div>
    <div><span>تیم‌های فعال</span><strong><?= fa_num(count($board) - count($idle)) ?> از <?= fa_num(count($board)) ?></strong><small><?= $idle ? 'بدون ثبت: ' . e(implode('، ', array_slice(array_column($idle, 'team_name'), 0, 4))) . (count($idle) > 4 ? ' و …' : '') : 'همه تیم‌ها فعال‌اند' ?></small></div>
</div>
<?php if ($problems || $suspicious): ?>
<div class="card mb-3 live-problems"><div class="card-header"><h2 class="card-title">نیاز به بررسی</h2></div><div class="card-body"><ul>
    <?php foreach (array_slice($problems, 0, 12) as $p): ?><li><?= ic('warn') ?> <?= e($p[0]) ?> <a href="<?= e($p[1]) ?>">باز کردن تگ</a></li><?php endforeach; ?>
    <?php if (count($problems) > 12): ?><li>و <?= fa_num(count($problems) - 12) ?> تگ دیگر</li><?php endif; ?>
    <?php foreach ($suspicious as $s): ?><li><?= ic('warn') ?> تیم «<?= e($s['team']) ?>» دو تگ (<?= e($s['tags']) ?>) را با <?= fa_num($s['seconds']) ?> ثانیه فاصله ثبت کرده است.</li><?php endforeach; ?>
</ul></div></div>
<?php endif; ?>
<div class="dashboard-grid">
    <div class="card"><div class="card-header"><h2 class="card-title">آخرین ثبت‌ها</h2></div><div class="card-body p-0"><div class="table-responsive"><table class="table keep-table">
        <thead><tr><th>ساعت</th><th>تیم</th><th>تگ</th><th>رتبه</th><th>عکس</th></tr></thead><tbody>
        <?php if (!$recent): ?><tr><td colspan="5" class="text-center text-muted p-4">هنوز ثبتی انجام نشده است.</td></tr><?php endif; ?>
        <?php foreach ($recent as $r): ?><tr><td><?= fa_num(utc_to_jalali_input($r['created_at'])[1]) ?></td><td><?= e($r['team_name']) ?></td><td><?= e($r['tag_name']) ?></td><td><?= fa_num($r['claim_rank']) ?></td>
            <td><?php if ($r['photo']): ?><a href="<?= e(path_url('/admin/claim-photo/' . (int)$r['id'])) ?>" target="_blank" rel="noopener">دیدن</a><?php endif; ?></td></tr><?php endforeach; ?>
        </tbody></table></div></div></div>
    <div class="card"><div class="card-header"><h2 class="card-title">پنج تیم اول</h2></div><div class="card-body p-0"><table class="table"><tbody>
        <?php foreach (array_slice($board, 0, 5) as $i => $b): ?><tr><td><?= fa_num($i + 1) ?></td><td><?= e($b['team_name']) ?></td><td><strong><?= fa_num($b['total_points']) ?></strong></td></tr><?php endforeach; ?>
        </tbody></table></div></div>
</div>
