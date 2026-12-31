<?php
/**
 * NFC Event Tag Scoring - Scanner Page View
 * Ultra-Modern Glassmorphism UI with Dynamic Tag Color Gradients & Motivational Quotes
 */
if (!defined('APP_INIT')) {
    die('دسترسی مستقیم مجاز نیست.');
}

$colorHex = normalize_hex(isset($tag['color_hex']) ? $tag['color_hex'] : '');
$colorName = !empty($tag['color_name']) ? $tag['color_name'] : t('بدون رنگ');
$palette = !empty($palette) ? $palette : get_tag_color_palette($colorHex);
$logoPath = !empty($tag['logo_path']) ? $tag['logo_path'] : null;
$logoTintMode = isset($tag['logo_tint_mode']) ? (int)$tag['logo_tint_mode'] : 1;
$hasCustomLogo = !empty($logoPath) && strpos($logoPath, 'assets/uploads/') === 0 && file_exists(__DIR__ . '/../' . $logoPath);

// پیام انگیزشی فقط پس از ثبت موفق نمایش داده می‌شود
$activeQuote = (!empty($just_claimed) && !empty($flash_status['motivation_quote'])) ? $flash_status['motivation_quote'] : '';
$showResult = (int)$tag['show_result_to_scanner'] === 1;

$extra_scripts = ['/assets/play.js', '/assets/scan.js'];
$brand_event = $tag;
$hasQuestion = !empty($tag['question']) && !empty($tag['answer']);
$hasPhotoTask = !empty($tag['photo_task']);
$theme_palette = event_brand_palette($tag);
$body_class = 'is-scan-view';
?>

<div class="scan-page-wrapper" style="
    --tag-color: <?= e($palette['hex']) ?>;
    --tag-color-light: <?= e($palette['light']) ?>;
    --tag-color-dark: <?= e($palette['dark']) ?>;
    --tag-glow: <?= e($palette['glow']) ?>;
    --tag-glow-soft: <?= e($palette['glow_soft']) ?>;
    --tag-subtle: <?= e($palette['subtle']) ?>;
    --tag-border: <?= e($palette['border']) ?>;
">
    <!-- افکت‌های نوری پویا و امبینت در پس‌زمینه بر اساس رنگ تگ -->
    <div class="ambient-glow ambient-glow-top"></div>
    <div class="ambient-glow ambient-glow-bottom"></div>

    <div class="scan-container">
        <div class="scan-glass-card">

            <!-- بخش لوگوی سازمان با اعمال Color Overlay همرنگ با تگ -->
            <div class="scan-logo-section">
                <div class="scan-logo-frame">
                    <?php if ($hasCustomLogo): 
                        $logoFullUrl = path_url('/' . $logoPath);
                    ?>
                        <div class="scan-logo-overlay-wrapper<?= $logoTintMode === 1 ? '' : ' no-tint' ?>" style="--logo-url: url('<?= e($logoFullUrl) ?>');">
                            <!-- تصویر پایه لوگو -->
                            <img src="<?= e($logoFullUrl) ?>" alt="" class="scan-org-logo-img">
                            <!-- لایه Color Overlay دقیق به رنگ تگ اسکن‌شده -->
                            <?php if ($logoTintMode === 1): ?>
                                <div class="scan-logo-color-overlay"></div>
                            <?php endif; ?>
                        </div>
                    <?php else: ?>
                        <!-- نشان پیش‌فرض شکیل مسابقه در صورت عدم آپلود لوگوی اختصاصی -->
                        <svg class="scan-default-logo-svg" viewBox="0 0 24 24" fill="none">
                            <defs>
                                <linearGradient id="crestGrad" x1="0%" y1="0%" x2="100%" y2="100%">
                                    <stop offset="0%" stop-color="<?= e($palette['light']) ?>" />
                                    <stop offset="100%" stop-color="<?= e($palette['hex']) ?>" />
                                </linearGradient>
                            </defs>
                            <path d="M12 2L4 6v6c0 5.25 3.5 10.15 8 11.35 4.5-1.2 8-6.1 8-11.35V6l-8-4z" fill="url(#crestGrad)" fill-opacity="0.18" stroke="url(#crestGrad)" stroke-width="1.8" />
                            <path d="M9 12l2 2 4-4" stroke="<?= e($palette['light']) ?>" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" />
                        </svg>
                    <?php endif; ?>
                </div>
            </div>

            <!-- سربرگ تگ و رویداد -->
            <div class="scan-card-header">
                <div class="scan-event-badge"><?= e($tag['event_name']) ?></div>
                <h1 class="scan-tag-title"><?= e($tag['tag_name']) ?></h1>
                
                <!-- نشانگر رنگی و درخشان تگ -->
                <div class="tag-color-pill">
                    <span class="color-gem-dot"></span>
                    <span class="color-gem-label"><?= e(t('رنگ تگ')) ?>: <strong><?= e($colorName) ?></strong></span>
                </div>
            </div>

            <div class="scan-card-body">
                <?php if (!empty($flash_status) && empty($just_claimed)): ?>
                    <?php
                        $fType = isset($flash_status['type']) && in_array($flash_status['type'], ['error', 'warning', 'info'], true) ? $flash_status['type'] : 'info';
                        $fMsg = isset($flash_status['message']) ? $flash_status['message'] : '';
                    ?>
                    <div class="status-box status-<?= e($fType) ?> glass-status-box" role="alert">
                        <div class="status-icon"><?= ic($fType === 'error' ? 'x' : ($fType === 'warning' ? 'warn' : 'info')) ?></div>
                        <div class="status-text"><?= e($fMsg) ?></div>
                    </div>
                <?php endif; ?>

                <?php if (!empty($is_inactive)): ?>
                    <!-- رویداد غیرفعال است یا این تگ فعلاً در مسابقه نیست -->
                    <div class="status-box status-warning glass-status-box">
                        <div class="status-icon"><?= ic('lock') ?></div>
                        <div class="status-text"><?= e($status_message) ?></div>
                    </div>
                    <?php if (!empty($countdown_to)): ?>
                        <div class="countdown" data-countdown="<?= (int)$countdown_to ?>" role="timer"></div>
                    <?php endif; ?>

                <?php elseif (!empty($just_claimed)): ?>
                    <!-- نتیجه ثبت موفق (بدون نمایش دوباره فرم) -->
                    <div class="scan-result scan-result-success" role="status">
                        <div class="scan-result-icon"><?= ic('trophy') ?></div>
                        <div class="scan-result-text"><?= e($flash_status['message']) ?></div>
                    </div>
                    <?php if ($activeQuote !== ''): ?>
                        <div class="glass-motivation-card">
                            
                            <div class="motivation-body">
                                <p class="motivation-quote-text"><?= e($activeQuote) ?></p>
                            </div>
                        </div>
                    <?php endif; ?>
                    <p class="scan-next-hint"><?= e(t('می‌توانید این صفحه را ببندید و سراغ تگ بعدی بروید.')) ?></p>

                <?php elseif (!empty($my_claim)): ?>
                    <!-- تیم این گوشی قبلاً همین تگ را ثبت کرده است -->
                    <div class="scan-result scan-result-done" role="status">
                        <div class="scan-result-icon"><?= ic('check') ?></div>
                        <div class="scan-result-text">
                            <?= e(t('«{team}» این تگ را قبلاً ثبت کرده است.', ['team' => $my_claim['team_name']])) ?>
                            <?php if ($showResult): ?><br><?= e(t('{rank} تیم، {n} امتیاز', ['rank' => rank_word($my_claim['claim_rank']), 'n' => num_l($my_claim['points'])])) ?><?php endif; ?>
                        </div>
                    </div>
                    <p class="scan-next-hint"><?= e(t('نیازی به ثبت دوباره نیست؛ سراغ تگ بعدی بروید.')) ?></p>

                <?php elseif (!empty($my_late)): ?>
                    <div class="scan-result scan-result-done" role="status">
                        <div class="scan-result-icon"><?= ic('check') ?></div>
                        <div class="scan-result-text"><?= e(t('تیم شما قبلاً به این تگ رسیده است.')) ?></div>
                    </div>

                <?php elseif (!empty($is_full) && empty($can_claim)): ?>
                    <!-- ظرفیت تگ تکمیل است -->
                    <div class="status-box status-warning glass-status-box">
                        <div class="status-icon"><?= ic('stop') ?></div>
                        <div class="status-text">
                            <?= e(t('این تگ قبلاً توسط {n} تیم اسکن شده و ظرفیت امتیازگیری آن تکمیل شده است.', ['n' => num_l($claims_count)])) ?>
                        </div>
                    </div>
                    <p class="scan-next-hint"><?= e(t('ناامید نشوید! تگ‌های دیگر هنوز امتیاز دارند؛ زودتر به بعدی برسید.')) ?></p>

                <?php elseif (!empty($can_claim)): ?>
                    <div class="claim-form-section">
                        <?php if (!empty($is_full)): ?>
                            <p class="claim-note"><?= e(t('ظرفیت امتیاز اصلی این تگ پر شده است، ولی می‌توانید رسیدن تیمتان را ثبت کنید.')) ?>
                                <?php if ((int)$late_points !== 0 && $showResult): ?><?= e(t('{n} امتیاز حضور می‌گیرید.', ['n' => num_l((int)$late_points)])) ?><?php endif; ?></p>
                        <?php endif; ?>
                        <form id="claimForm"<?= $hasPhotoTask ? ' enctype="multipart/form-data"' : '' ?> method="POST" action="<?= e(scan_self_url($tag['code'])) ?>" class="claim-form"<?= geo_required($tag) ? ' data-geo="1"' : '' ?>>
                            <?= csrf_field() ?>

                            <?php if ($hasQuestion): ?>
                                <div class="task-box">
                                    <label for="answerInput" class="task-title"><?= ic('help') ?> <?= e($tag['question']) ?></label>
                                    <input type="text" id="answerInput" name="answer" class="form-control glass-input" maxlength="200" autocomplete="off" placeholder="<?= e(t('جواب شما')) ?>">
                                </div>
                            <?php endif; ?>
                            <?php if ($hasPhotoTask): ?>
                                <div class="task-box">
                                    <label for="photoInput" class="task-title"><?= ic('camera') ?> <?= e($tag['photo_task']) ?></label>
                                    <input type="file" id="photoInput" name="photo" accept="image/*" capture="environment" class="task-file" data-pick="<?= e(t('انتخاب عکس')) ?>" data-none="<?= e(t('عکسی انتخاب نشده')) ?>">
                                    <small class="task-note"><?= e(t('این عکس را برگزارکننده می‌بیند.')) ?></small>
                                </div>
                            <?php endif; ?>
                            <?php
                                $canSwitch = empty($locked_team) || !empty($locked_team['can_switch']);
                                $listHidden = !empty($locked_team);
                            ?>
                            <input type="hidden" name="team_id" id="teamIdInput" value="<?= !empty($locked_team) ? (int)$locked_team['team_id'] : '' ?>">
                            <?php if (!empty($locked_team)): ?>
                                <div id="lockedTeamBox">
                                    <p class="claim-instruction"><?= e(t('این گوشی برای «{team}» ثبت شده است.', ['team' => $locked_team['team_name']])) ?></p>
                                    <button type="button" class="btn btn-tag-gradient btn-block btn-lg team-pick-locked" data-team-id="<?= (int)$locked_team['team_id'] ?>" data-team-name="<?= e($locked_team['team_name']) ?>">
                                        <span class="btn-shine"></span>
                                        <span class="btn-text"><?= e(t('ثبت این تگ برای «{team}»', ['team' => $locked_team['team_name']])) ?></span>
                                    </button>
                                    <?php if ($canSwitch): ?>
                                        <button type="button" id="btnSwitchTeam" class="btn btn-glass-secondary btn-block mt-2"><?= e(t('تیم من این نیست')) ?></button>
                                    <?php endif; ?>
                                </div>
                            <?php endif; ?>
                            <?php if (geo_required($tag)): ?>
                                <input type="hidden" name="geo" id="geoInput" value="">
                                <p class="claim-note"><?= ic('pin') ?> <?= e(t('برای ثبت این تگ، موقعیت مکانی گوشی یک بار بررسی می‌شود و ذخیره نمی‌شود.')) ?></p>
                            <?php endif; ?>
                            <?php if (empty($teams)): ?>
                                <div class="status-box status-info glass-status-box">
                                    <div class="status-icon"><?= ic('info') ?></div>
                                    <div class="status-text"><?= e(t('هنوز تیمی برای این رویداد تعریف نشده است. لطفاً به برگزارکننده اطلاع دهید.')) ?></div>
                                </div>
                            <?php elseif ($canSwitch): ?>
                                <div id="teamPickBox"<?= $listHidden ? ' hidden' : '' ?>>
                                    <p class="claim-instruction"><?= e(t('تیم خود را انتخاب کنید:')) ?></p>
                                    <?php if (!empty($device_lock_enabled)): ?>
                                        <p class="claim-note"><?= ic('warn') ?> <?= e(t('این گوشی پس از اولین ثبت، فقط برای همان تیم می‌تواند ثبت کند.')) ?></p>
                                    <?php endif; ?>
                                    <?php if (count($teams) > 6): ?>
                                        <input type="search" id="teamSearch" class="form-control glass-input" placeholder="<?= e(t('جستجوی نام تیم...')) ?>" autocomplete="off" aria-label="<?= e(t('جستجوی نام تیم...')) ?>">
                                    <?php endif; ?>
                                    <div class="team-pick-list" id="teamPickList" role="list">
                                        <?php foreach ($teams as $t): ?>
                                            <button type="button" class="team-pick" role="listitem" data-team-id="<?= (int)$t['id'] ?>" data-team-name="<?= e($t['name']) ?>">
                                                <span class="team-pick-name"><?= e($t['name']) ?></span>
                                                <span class="team-pick-arrow">←</span>
                                            </button>
                                        <?php endforeach; ?>
                                    </div>
                                    <p id="teamSearchEmpty" class="claim-note" style="display: none;"><?= e(t('تیمی با این نام پیدا نشد.')) ?></p>
                                </div>
                            <?php endif; ?>
                        </form>
                    </div>
                <?php endif; ?>

                <?php if (!empty($next_tag)): ?>
                    <div class="hint-box">
                        <strong><?= ic('compass') ?> <?= e(t('سرنخ تگ بعدی شما:')) ?></strong>
                        <p><?= e(!empty($next_tag['hint']) ? $next_tag['hint'] : t('برای این تگ سرنخی نوشته نشده است؛ دنبالش بگردید!')) ?></p>
                    </div>
                <?php endif; ?>
                <?php if (!empty($tag['start_token'])): ?>
                    <div class="scan-board-link">
                        <a href="<?= e(start_url($tag, !empty($my_team_id) ? '/team' : '')) ?>" class="btn btn-glass-secondary btn-block"><?= !empty($my_team_id) ? '' . e(t('صفحه تیم من')) : '' . e(t('راهنما و قوانین مسابقه')) ?></a>
                    </div>
                <?php endif; ?>
                <?php if (!empty($board_url)): ?>
                    <div class="scan-board-link">
                        <a href="<?= e($board_url) ?>" class="btn btn-glass-secondary btn-block"><?= ic('trophy') ?> <?= e(t('مشاهده جدول رده‌بندی زنده')) ?></a>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>

<!-- پنجره پاپ‌آپ تایید نهایی انتخاب تیم با استایل گلسمورفیسم (Modal Popup) -->
<div id="confirmModal" class="modal-backdrop glass-modal-backdrop" style="
    --tag-color: <?= e($palette['hex']) ?>;
    --tag-color-light: <?= e($palette['light']) ?>;
    --tag-color-dark: <?= e($palette['dark']) ?>;
    --tag-glow: <?= e($palette['glow']) ?>;
    --tag-glow-soft: <?= e($palette['glow_soft']) ?>;
    --tag-subtle: <?= e($palette['subtle']) ?>;
    --tag-border: <?= e($palette['border']) ?>;
" role="dialog" aria-modal="true" aria-labelledby="modalTitle">
    <div class="modal-box glass-modal-box">
        <div class="modal-header">
            <div class="modal-icon-ring"><?= ic('help') ?></div>
            <h3 id="modalTitle" class="modal-title"><?= e(t('تأیید نهایی انتخاب تیم')) ?></h3>
        </div>
        <div class="modal-body">
            <p class="modal-question">
                <?= e(t('این تگ برای این تیم ثبت شود؟')) ?>
            </p>
            <div class="modal-team-highlight">
                <span id="modalTeamName" class="highlight-team-text"></span>
            </div>
            <?php if (!empty($pin_required)): ?>
                <div id="pinGroup" class="modal-pin-group" data-passed-team="<?= (int)$pin_passed_team_id ?>">
                    <label for="teamPinInput" class="modal-pin-label"><?= e(t('رمز تیم')) ?>:</label>
                    <input type="text" id="teamPinInput" name="team_pin" form="claimForm" class="form-control glass-input modal-pin-input dir-ltr"
                           inputmode="numeric" autocomplete="off" maxlength="12" placeholder="••••••" aria-describedby="teamPinHelp">
                    <small id="teamPinHelp" class="modal-pin-help"><?= e(t('رمز را برگزارکننده به هر تیم داده است. فقط اولین بار از هر گوشی پرسیده می‌شود.')) ?></small>
                </div>
            <?php endif; ?>
            <div class="modal-alert-box">
                <span class="modal-alert-icon"><?= ic('warn') ?></span>
                <span><?= e(t('توجه: پس از تأیید، این تگ به نام این تیم ثبت شده و قابل تغییر نخواهد بود.')) ?></span>
            </div>
        </div>
        <div class="modal-footer">
            <button type="button" id="btnConfirmYes" class="btn btn-tag-gradient btn-lg flex-1">
                <?= e(t('بله، ثبت کن')) ?>
            </button>
            <button type="button" id="btnConfirmCancel" class="btn btn-glass-secondary btn-lg btn-nowrap">
                <?= e(t('انصراف')) ?>
            </button>
        </div>
    </div>
</div>
<?= play_data_html($tag, isset($my_team_id) ? $my_team_id : 0, isset($my_team_name) ? $my_team_name : '') ?>
