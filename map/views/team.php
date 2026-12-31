<?php
/**
 * صفحه تیم: امتیاز، تگ‌های پیداشده، باقی‌مانده و سرنخ‌ها
 */
if (!defined('APP_INIT')) {
    die('دسترسی مستقیم مجاز نیست.');
}
$extra_scripts = ['/assets/play.js'];
$theme_palette = event_brand_palette($event);
$body_class = 'is-scan-view';
$brand_event = $event;
$all = $found_count + $left_count;
?>
<div class="scan-page-wrapper play-page">
    <div class="scan-container">
        <div class="scan-glass-card">
            <div class="play-head">
                <div class="scan-event-badge"><?= e($event['name']) ?></div>
                <h1 class="play-title"><?= e($team['name']) ?></h1>
                <?php if ($show_result): ?>
                    <p class="team-score"><strong><?= e(num_l($points)) ?></strong> <?= e(t('امتیاز')) ?></p>
                    <?php if ($rank > 0): ?><p class="play-sub"><?= e(t('رتبه {r} از {n} تیم', ['r' => num_l($rank), 'n' => num_l($teams_count)])) ?></p><?php endif; ?>
                <?php endif; ?>
                <?php if ($phase === 'running' && !empty($event['ends_at'])): ?>
                    <p class="play-sub"><?= e(t('تا پایان مسابقه:')) ?></p>
                    <div class="countdown" data-countdown="<?= (int)utc_ts($event['ends_at']) ?>" role="timer"></div>
                <?php elseif ($phase === 'before'): ?>
                    <p class="play-sub"><?= e(t('تا شروع مسابقه:')) ?></p>
                    <div class="countdown" data-countdown="<?= (int)utc_ts($event['starts_at']) ?>" role="timer"></div>
                <?php elseif ($phase !== 'running'): ?>
                    <p class="play-sub"><?= e(phase_message($phase)) ?></p>
                <?php endif; ?>
            </div>
            <div class="scan-card-body">
                <?php if (!$verified): ?>
                    <p class="play-sub"><?= e(t('امتیاز و تگ‌های پیداشده تیم، پس از اولین ثبت با همین گوشی نمایش داده می‌شود.')) ?></p>
                <?php else: ?>
                <div class="team-progress">
                    <p><?= e($left_count === 0 && $all > 0 ? t('همه تگ‌ها را پیدا کردید!') : t('{f} تگ پیدا شده، {l} تگ مانده', ['f' => num_l($found_count), 'l' => num_l($left_count)])) ?></p>
                    <progress max="<?= max(1, $all) ?>" value="<?= (int)$found_count ?>"></progress>
                </div>
                <?php endif; ?>

                <?php if ($hints && $phase === 'running'): ?>
                    <section class="play-section">
                        <h2><?= e((int)$event['ordered_route'] === 1 ? t('سرنخ تگ بعدی شما:') : t('سرنخ تگ‌های باقی‌مانده')) ?></h2>
                        <ul class="hint-list"><?php foreach ($hints as $h): ?><li dir="auto"><?= e($h) ?></li><?php endforeach; ?></ul>
                    </section>
                <?php endif; ?>

                <?php if ($verified): ?>
                <section class="play-section">
                    <h2><?= e(t('تگ‌هایی که پیدا کرده‌اید')) ?></h2>
                    <?php if (!$claims && !$late): ?>
                        <p class="play-sub"><?= e(t('هنوز تگی ثبت نکرده‌اید. اولین تگ را پیدا و اسکن کنید.')) ?></p>
                    <?php else: ?>
                        <ul class="found-list">
                            <?php foreach ($claims as $c): ?>
                                <li>
                                    <span class="color-dot" style="background: <?= e(normalize_hex($c['color_hex'], '#94a3b8')) ?>;"></span>
                                    <span class="found-name"><?= e($c['tag_name']) ?><small><?= e(num_l(utc_to_jalali_input($c['claim_time'])[1])) ?><?= $show_result ? ' · ' . e(t('{rank} تیم', ['rank' => rank_word($c['claim_rank'])])) : '' ?></small></span>
                                    <?php if ($show_result): ?><bdi class="found-pts"><?= e(num_l($c['points'])) ?></bdi><?php endif; ?>
                                </li>
                            <?php endforeach; ?>
                            <?php foreach ($late as $c): ?>
                                <li>
                                    <span class="color-dot" style="background: #94a3b8;"></span>
                                    <span class="found-name"><?= e($c['tag_name']) ?><small><?= e(t('پس از پر شدن ظرفیت')) ?></small></span>
                                    <?php if ($show_result): ?><bdi class="found-pts"><?= e(num_l((int)$event['late_points'])) ?></bdi><?php endif; ?>
                                </li>
                            <?php endforeach; ?>
                        </ul>
                    <?php endif; ?>
                </section>
                <?php endif; ?>

                <?php if ($show_result && $adjustments): ?>
                    <section class="play-section">
                        <h2><?= e(t('امتیاز داور')) ?></h2>
                        <ul class="found-list">
                            <?php foreach ($adjustments as $a): ?>
                                <li><span class="found-name"><?= e($a['reason']) ?></span><bdi class="found-pts"><?= (int)$a['points'] > 0 ? '+' : '−' ?><?= e(num_l(abs((int)$a['points']))) ?></bdi></li>
                            <?php endforeach; ?>
                        </ul>
                    </section>
                <?php endif; ?>

                <a href="<?= e(start_url($event)) ?>" class="btn btn-glass-secondary btn-block"><?= e(t('راهنما و قوانین مسابقه')) ?></a>
                <?php if ((int)$event['public_board'] === 1 && !empty($event['board_token'])): ?>
                    <a href="<?= e(path_url('/board/' . $event['board_token'])) ?>" class="btn btn-glass-secondary btn-block mt-2"><?= ic('trophy') ?> <?= e(t('مشاهده جدول رده‌بندی زنده')) ?></a>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>
<?= play_data_html($event, $team['id'], $team['name']) ?>
