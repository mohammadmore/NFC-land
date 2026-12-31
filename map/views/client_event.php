<?php
/**
 * صفحه مشتری: پیشرفت، تیم‌ها، تأیید ظاهر و گزارش
 */
if (!defined('APP_INIT')) {
    die('دسترسی مستقیم مجاز نیست.');
}
$active_nav = 'client';
$theme_palette = event_brand_palette($event);
$base = path_url('/admin/client/' . (int)$event['id']);
$logo = event_logo_url($event);
$ap = $event['approval_status'];
?>
<div class="event-mgmt-header">
    <h1 class="page-title"><?= e($event['name']) ?></h1>
    <p><?= event_phase_badge($event) ?> <?= $event['starts_at'] ? 'شروع: ' . e(format_jalali($event['starts_at'])) : 'زمان شروع هنوز تعیین نشده است.' ?></p>
    <div class="live-actions">
        <a class="btn btn-secondary" target="_blank" rel="noopener" href="<?= e(start_url($event)) ?>">صفحه شرکت‌کنندگان</a>
        <?php if ((int)$event['public_board'] === 1 && $event['board_token']): ?><a class="btn btn-secondary" target="_blank" rel="noopener" href="<?= e(path_url('/board/' . $event['board_token'])) ?>">جدول زنده</a><?php endif; ?>
        <?php if ($claims > 0): ?><a class="btn btn-primary" href="<?= e($base . '/report') ?>">گزارش رویداد</a><?php endif; ?>
    </div>
</div>
<div class="dashboard-grid">
    <div class="card">
        <div class="card-header"><h2 class="card-title">ظاهر رویداد</h2></div>
        <div class="card-body">
            <div class="brand-preview"><?php if ($logo): ?><img src="<?= e($logo) ?>" alt="لوگو"><?php else: ?><span>لوگو هنوز بارگذاری نشده است</span><?php endif; ?></div>
            <p class="brand-colors">رنگ‌ها: <?php foreach ($theme_palette as $c): ?><i style="background: <?= e($c) ?>;" title="<?= e($c) ?>"></i><?php endforeach; ?></p>
            <?php if ($ap === 'approved'): ?>
                <p class="alert alert-success">شما این ظاهر را در <?= e(format_jalali($event['approval_at'])) ?> تأیید کرده‌اید.</p>
            <?php else: ?>
                <?php if ($ap === 'changes'): ?><p class="alert alert-warning">درخواست اصلاح شما ثبت شده است: <?= e($event['approval_note']) ?></p><?php endif; ?>
                <p class="text-muted">«صفحه شرکت‌کنندگان» را باز کنید و لوگو، رنگ و متن‌ها را ببینید.</p>
                <form method="POST" action="<?= e($base . '/approve') ?>">
                    <?= csrf_field() ?>
                    <button type="submit" name="decision" value="approved" class="btn btn-success btn-block">تأیید می‌کنم</button>
                    <div class="form-group mt-3"><label class="form-label" for="apNote">یا بنویسید چه چیزی اصلاح شود:</label><textarea id="apNote" name="note" rows="3" class="form-control" maxlength="500"></textarea></div>
                    <button type="submit" name="decision" value="changes" class="btn btn-secondary btn-block">ثبت درخواست اصلاح</button>
                </form>
            <?php endif; ?>
        </div>
    </div>
    <div class="card">
        <div class="card-header"><h2 class="card-title">تیم‌ها (<?= fa_num(count($teams)) ?>)</h2></div>
        <div class="card-body">
            <?php if ($teams_open): ?>
                <form method="POST" action="<?= e($base . '/teams') ?>">
                    <?= csrf_field() ?>
                    <div class="form-group"><label class="form-label" for="ctText">نام هر تیم را در یک خط بنویسید</label><textarea id="ctText" name="teams_text" rows="5" class="form-control" required></textarea></div>
                    <button type="submit" class="btn btn-primary btn-block">افزودن تیم‌ها</button>
                </form>
            <?php else: ?>
                <p class="text-muted">مسابقه شروع شده است؛ برای تغییر تیم‌ها با برگزارکننده هماهنگ کنید.</p>
            <?php endif; ?>
            <ul class="client-teams">
                <?php foreach ($teams as $t): ?><li><span><?= e($t['name']) ?></span><?php if ($teams_open): ?><form method="POST" action="<?= e($base . '/teams/' . (int)$t['id'] . '/delete') ?>" data-confirm="تیم «<?= e($t['name']) ?>» حذف شود؟"><?= csrf_field() ?><button type="submit" class="btn btn-sm btn-secondary">حذف</button></form><?php endif; ?></li><?php endforeach; ?>
            </ul>
        </div>
    </div>
</div>
<div class="card mt-4">
    <div class="card-header"><h2 class="card-title">پیشرفت آماده‌سازی: <?= fa_num($summary['percent']) ?>٪</h2></div>
    <div class="card-body"><progress class="ready-progress" max="100" value="<?= (int)$summary['percent'] ?>"></progress><?php $link_checks = false; include __DIR__ . '/partials_readiness.php'; ?></div>
</div>
