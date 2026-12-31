<?php
/**
 * روز مسابقه: همه چیزهایی که مدیر در طول بازی لازم دارد در یک صفحه
 */
if (!defined('APP_INIT')) {
    die('دسترسی مستقیم مجاز نیست.');
}
$active_nav = 'events';
$extra_scripts = ['/assets/admin.js'];
$theme_palette = event_brand_palette($event);
$E = path_url('/admin/events/' . (int)$event['id']);
?>
<div class="event-mgmt-header">
    <div class="breadcrumb"><a href="<?= e($E) ?>"><?= e($event['name']) ?></a> <span class="separator">/</span> <span class="current">روز مسابقه</span></div>
    <h1 class="page-title"><?= e($event['name']) ?></h1>
</div>
<?php $nav_here = 'live'; include __DIR__ . '/partials_event_nav.php'; ?>
<div class="live-actions">
    <?php if ($phase !== 'running'): ?>
        <form method="POST" action="<?= e($E . '/time/start') ?>" data-confirm="مسابقه از همین حالا شروع شود و تگ‌ها امتیاز بدهند؟"><?= csrf_field() ?><button type="submit" class="btn btn-primary btn-lg">شروع مسابقه</button></form>
    <?php else: ?>
        <form method="POST" action="<?= e($E . '/time/end') ?>" data-confirm="مسابقه همین حالا تمام شود؟ تگ‌ها دیگر امتیاز نمی‌دهند."><?= csrf_field() ?><button type="submit" class="btn btn-danger btn-lg">پایان مسابقه</button></form>
        <form method="POST" action="<?= e($E . '/time/extend') ?>"><?= csrf_field() ?><button type="submit" class="btn btn-secondary btn-lg"><?= empty($event['ends_at']) ? 'پایان در ۱۰ دقیقه دیگر' : '۱۰ دقیقه تمدید' ?></button></form>
    <?php endif; ?>
    <?php if ((int)$event['public_board'] === 1 && !empty($event['board_token'])): ?>
        <a class="btn btn-secondary btn-lg" target="_blank" rel="noopener" href="<?= e(path_url('/board/' . $event['board_token'] . '/display')) ?>">باز کردن نمایشگر</a>
    <?php endif; ?>
</div>

<div class="fold-pair">
    <details class="card fold">
        <summary>امتیاز اضافه یا جریمه</summary>
        <div class="card-body">
            <form method="POST" action="<?= e($E . '/adjust/create') ?>">
                <?= csrf_field() ?>
                <div class="form-group"><label class="form-label" for="adjTeam">تیم</label>
                    <select id="adjTeam" name="team_id" class="form-control form-select" required><option value="">انتخاب کنید</option>
                        <?php foreach ($board as $b): ?><option value="<?= (int)$b['team_id'] ?>"><?= e($b['team_name']) ?></option><?php endforeach; ?></select></div>
                <div class="form-group form-pair">
                    <div><label class="form-label" for="adjKind">نوع</label><select id="adjKind" name="kind" class="form-control form-select"><option value="bonus">امتیاز اضافه</option><option value="penalty">جریمه</option></select></div>
                    <div><label class="form-label" for="adjPts">مقدار</label><input id="adjPts" name="amount" inputmode="numeric" class="form-control" required maxlength="7"></div>
                </div>
                <div class="form-group"><label class="form-label" for="adjReason">دلیل (تیم هم آن را می‌بیند)</label><input id="adjReason" name="reason" class="form-control" required maxlength="200"></div>
                <button type="submit" class="btn btn-primary btn-block">ثبت امتیاز داور</button>
            </form>
        </div>
    </details>
    <details class="card fold">
        <summary>ثبت دستی تگ برای تیم</summary>
        <div class="card-body">
            <p class="text-muted">وقتی گوشی تیم خراب است یا تگ خوانده نمی‌شود. رتبه بعدیِ همان تگ به تیم داده می‌شود.</p>
            <form method="POST" action="<?= e($E . '/claims/manual') ?>" data-confirm="این تگ برای این تیم ثبت شود؟">
                <?= csrf_field() ?>
                <div class="form-group"><label class="form-label" for="mTeam">تیم</label>
                    <select id="mTeam" name="team_id" class="form-control form-select" required><option value="">انتخاب کنید</option>
                        <?php foreach ($board as $b): ?><option value="<?= (int)$b['team_id'] ?>"><?= e($b['team_name']) ?></option><?php endforeach; ?></select></div>
                <div class="form-group"><label class="form-label" for="mTag">تگ</label>
                    <select id="mTag" name="tag_id" class="form-control form-select" required><option value="">انتخاب کنید</option>
                        <?php foreach ($tags as $t): ?><option value="<?= (int)$t['id'] ?>"><?= e($t['name']) ?> (<?= fa_num($t['n']) ?> از <?= fa_num($event['positions_count']) ?>)</option><?php endforeach; ?></select></div>
                <button type="submit" class="btn btn-primary btn-block">ثبت دستی</button>
            </form>
        </div>
    </details>
</div>
<div id="livePart" data-src="<?= e($E . '/live?part=1') ?>"><?php include __DIR__ . '/live_part.php'; ?></div>

<?php if ($adjustments): ?>
<div class="card mt-4"><div class="card-header"><h2 class="card-title">امتیازهای داور</h2></div><div class="card-body p-0"><div class="table-responsive"><table class="table">
    <thead><tr><th>تیم</th><th>امتیاز</th><th>دلیل</th><th>ثبت‌کننده</th><th></th></tr></thead><tbody>
    <?php foreach ($adjustments as $a): ?>
        <tr><td><?= e($a['team_name']) ?></td><td><bdi><?= (int)$a['points'] > 0 ? '+' : '−' ?><?= fa_num(abs((int)$a['points'])) ?></bdi></td><td><?= e($a['reason']) ?></td><td><?= e($a['display_name'] ?: $a['username']) ?></td>
        <td><form method="POST" action="<?= e($E . '/adjust/' . (int)$a['id'] . '/delete') ?>" class="inline-form" data-confirm="این امتیاز داور حذف شود؟"><?= csrf_field() ?><button type="submit" class="btn btn-sm btn-danger">حذف</button></form></td></tr>
    <?php endforeach; ?>
    </tbody></table></div></div></div>
<?php endif; ?>
