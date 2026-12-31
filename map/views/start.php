<?php
/**
 * صفحه شروع مسابقه: قوانین، شمارش معکوس و انتخاب تیم
 */
if (!defined('APP_INIT')) {
    die('دسترسی مستقیم مجاز نیست.');
}
$extra_scripts = ['/assets/play.js'];
$theme_palette = event_brand_palette($event);
$body_class = 'is-scan-view';
$brand_event = $event;
$logo = event_logo_url($event);
$change = !empty($_GET['change']) || $error !== '';
$pin = (int)$event['require_team_pin'] === 1;
?>
<div class="scan-page-wrapper play-page">
    <div class="scan-container">
        <div class="scan-glass-card">
            <div class="play-head">
                <?php if ($logo): ?><img src="<?= e($logo) ?>" alt="" class="play-logo"><?php endif; ?>
                <h1 class="play-title"><?= e($event['name']) ?></h1>
                <?php if ($phase === 'before'): ?>
                    <p class="play-sub"><?= e(t('تا شروع مسابقه:')) ?></p>
                    <div class="countdown" data-countdown="<?= (int)utc_ts($event['starts_at']) ?>" role="timer"></div>
                <?php elseif ($phase === 'running'): ?>
                    <?php if (!empty($event['ends_at'])): ?>
                        <p class="play-sub"><?= e(t('تا پایان مسابقه:')) ?></p>
                        <div class="countdown" data-countdown="<?= (int)utc_ts($event['ends_at']) ?>" role="timer"></div>
                    <?php else: ?>
                        <p class="play-sub"><?= e(t('مسابقه در جریان است.')) ?></p>
                    <?php endif; ?>
                <?php else: ?>
                    <p class="play-sub"><?= e(phase_message($phase)) ?></p>
                <?php endif; ?>
            </div>
            <div class="scan-card-body">
                <?php if ($error !== ''): ?>
                    <div class="status-box status-error glass-status-box" role="alert"><div class="status-icon"><?= ic('x') ?></div><div class="status-text"><?= e($error) ?></div></div>
                <?php endif; ?>

                <section class="play-section">
                    <h2><?= e(t('چطور بازی کنیم؟')) ?></h2>
                    <?php if (!empty($event['intro_text'])): ?>
                        <div class="play-intro" dir="auto"><?= nl2br(e($event['intro_text'])) ?></div>
                    <?php endif; ?>
                    <ul class="play-rules">
                        <li><?= e(t('{n} تگ در محل پخش شده است. پشت گوشی را به تگ نزدیک کنید تا صفحه آن باز شود.', ['n' => num_l($tags_count)])) ?></li>
                        <li><?= e(t('اگر گوشی شما NFC ندارد، با دوربین از کد QR کنار تگ عکس بگیرید.')) ?></li>
                        <li><?= e((int)$event['ordered_route'] === 1 ? t('تگ‌ها را باید به ترتیب پیدا کنید؛ سرنخ تگ بعدی در صفحه تیم شماست.') : t('هر تگ به چند تیم اول امتیاز می‌دهد؛ هر چه زودتر برسید، امتیاز بیشتری می‌گیرید.')) ?></li>
                        <li><?= e(t('هر تیم هر تگ را یک بار ثبت می‌کند.')) ?></li>
                    </ul>
                </section>

                <section class="play-section">
                    <?php if ($my_team && !$change): ?>
                        <h2><?= e(t('تیم شما')) ?></h2>
                        <a href="<?= e(start_url($event, '/team')) ?>" class="btn btn-tag-gradient btn-lg btn-block"><?= e(t('رفتن به صفحه «{team}»', ['team' => $my_team['name']])) ?></a>
                        <?php if (!$my_team['locked']): ?>
                            <a href="<?= e(start_url($event)) ?>?change=1" class="btn btn-glass-secondary btn-block mt-2"><?= e(t('تیم من این نیست')) ?></a>
                        <?php endif; ?>
                    <?php elseif (!$teams): ?>
                        <p class="play-sub"><?= e(t('هنوز تیمی برای این رویداد تعریف نشده است. لطفاً به برگزارکننده اطلاع دهید.')) ?></p>
                    <?php else: ?>
                        <h2><?= e(t('تیم خود را انتخاب کنید:')) ?></h2>
                        <form method="POST" action="<?= e(start_url($event)) ?>">
                            <?= csrf_field() ?>
                            <select name="team_id" class="form-control glass-input" required aria-label="<?= e(t('تیم')) ?>">
                                <option value=""><?= e(t('نام تیم')) ?></option>
                                <?php foreach ($teams as $tm): ?>
                                    <option value="<?= (int)$tm['id'] ?>"<?= isset($_POST['team_id']) && (int)$_POST['team_id'] === (int)$tm['id'] ? ' selected' : '' ?>><?= e($tm['name']) ?></option>
                                <?php endforeach; ?>
                            </select>
                            <?php if ($pin): ?>
                                <label for="startPin" class="play-label"><?= e(t('رمز تیم')) ?></label>
                                <input type="text" id="startPin" name="team_pin" class="form-control glass-input dir-ltr" inputmode="numeric" autocomplete="off" maxlength="12" required>
                            <?php endif; ?>
                            <button type="submit" class="btn btn-tag-gradient btn-lg btn-block"><?= e(t('ورود به مسابقه')) ?></button>
                        </form>
                    <?php endif; ?>
                </section>
                <?php if ((int)$event['public_board'] === 1 && !empty($event['board_token'])): ?>
                    <a href="<?= e(path_url('/board/' . $event['board_token'])) ?>" class="btn btn-glass-secondary btn-block mt-2"><?= ic('trophy') ?> <?= e(t('مشاهده جدول رده‌بندی زنده')) ?></a>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>
<?= play_data_html($event, $my_team ? $my_team['id'] : 0, $my_team ? $my_team['name'] : '') ?>
