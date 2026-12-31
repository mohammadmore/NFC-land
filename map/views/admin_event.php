<?php
/**
 * NFC Event Tag Scoring - Admin Single Event Management (Tabs 1 to 6)
 */
if (!defined('APP_INIT')) {
    die('دسترسی مستقیم مجاز نیست.');
}
$active_nav = 'events';
$extra_scripts = ['/assets/admin.js', '/assets/jdate.js'];
$theme_palette = event_brand_palette($event);
$currentTab = isset($_GET['tab']) ? $_GET['tab'] : 'leaderboard';
$validTabs = ['setup', 'tasks', 'settings', 'colors', 'teams', 'tags', 'leaderboard', 'export'];
if (!in_array($currentTab, $validTabs, true)) {
    $currentTab = 'leaderboard';
}
$positionsCount = (int)$event['positions_count'];
?>

<div class="event-mgmt-header">
    <div class="breadcrumb">
        <a href="<?= e(path_url('/admin/events')) ?>">رویدادها</a>
        <span class="separator">/</span>
        <span class="current"><?= e($event['name']) ?></span>
    </div>

    <div class="event-title-row">
        <h1 class="page-title"><?= e($event['name']) ?></h1>
        <div class="event-status-badges">
            <?= event_phase_badge($event) ?>
            <?php if (!empty($event['client_name'])): ?><span class="badge badge-info">مشتری: <?= e($event['client_name']) ?></span><?php endif; ?>
            <?php if ((int)$event['is_template'] === 1): ?><span class="badge badge-info">الگو</span><?php endif; ?>
            <span class="badge badge-info"><?= fa_num($positionsCount) ?> جایگاه امتیاز در هر تگ</span>
        </div>
    </div>
</div>

<?php $nav_here = $currentTab; $nav_todo = $readiness_sum['fail']; include __DIR__ . '/partials_event_nav.php'; ?>

<?php
$placedOnly = !empty($event['venue_id']) && (int)$event['only_placed_tags'] === 1;
$notPlaced = 0;
foreach ($tags as $tg) {
    $notPlaced += ($tg['status'] === 'new') ? 1 : 0;
}
$pinOn = (int)$event['require_team_pin'] === 1;
$logoMb = fa_mb(upload_limit(LOGO_MAX_MB));
?>
<?php if ($placedOnly && $notPlaced > 0 && (int)$event['is_active'] === 1): ?>
    <div class="alert alert-warning" role="status">
        <div class="alert-content">
            <span class="alert-icon"><?= ic('warn') ?></span>
            <span><?= fa_num($notPlaced) ?> تگ هنوز «نصب‌شده» ثبت نشده‌اند و فعلاً امتیاز نمی‌دهند.
                <a href="<?= e(path_url('/admin/field/event/' . (int)$event['id'])) ?>">ثبت نصب</a> یا
                <a href="?tab=settings">خاموش کردن این شرط در تنظیمات</a></span>
        </div>
    </div>
<?php endif; ?>

<div class="tab-content">
    <?php if ($currentTab === 'setup'): ?>
        <div class="card">
            <div class="card-header"><h2 class="card-title"><?= $readiness_sum['fail'] === 0 ? 'رویداد آماده شروع است' : fa_num($readiness_sum['fail']) . ' کار لازم مانده است' ?></h2></div>
            <div class="card-body">
                <progress class="ready-progress" max="100" value="<?= (int)$readiness_sum['percent'] ?>"></progress>
                <?php $checks = $readiness; $link_checks = true; include __DIR__ . '/partials_readiness.php'; ?>
            </div>
        </div>
        <?php if ((int)$event['is_template'] !== 1): ?>
        <div class="card mt-4">
            <div class="card-header"><h2 class="card-title">صفحه شروع شرکت‌کنندگان</h2></div>
            <div class="card-body">
                <p>این لینک یا QR را در ورودی بگذارید. بازیکن قوانین را می‌خواند، تیمش را انتخاب می‌کند و صفحه «تیم من» را می‌بیند.</p>
                <div class="live-actions">
                    <a class="btn btn-secondary" target="_blank" rel="noopener" href="<?= e(start_url($event)) ?>">دیدن صفحه</a>
                    <a class="btn btn-secondary" target="_blank" rel="noopener" href="<?= e(start_url($event, '/qr')) ?>">چاپ QR ورودی</a>
                    <button type="button" class="btn btn-outline-primary btn-copy" data-text="<?= e(url('/start/' . $event['start_token'])) ?>">کپی لینک</button>
                </div>
            </div>
        </div>
        <?php endif; ?>
        <?php if ($is_admin && (int)$event['is_template'] !== 1): ?>
        <div class="card mt-4">
            <div class="card-header"><h2 class="card-title">ذخیره به‌عنوان الگو</h2></div>
            <div class="card-body">
                <p class="text-muted">رنگ‌ها، امتیازها، تگ‌ها، مأموریت‌ها و ظاهر این رویداد برای رویدادهای بعدی نگه داشته می‌شود. تیم‌ها و ثبت‌ها کپی نمی‌شوند.</p>
                <form method="POST" action="<?= e(path_url('/admin/events/' . $event['id'] . '/save-template')) ?>" class="live-actions">
                    <?= csrf_field() ?>
                    <input type="text" name="name" class="form-control" required maxlength="150" aria-label="نام الگو" placeholder="نام الگو" value="<?= e('الگو: ' . $event['name']) ?>">
                    <button type="submit" class="btn btn-primary">ذخیره الگو</button>
                </form>
            </div>
        </div>
        <?php endif; ?>

    <?php elseif ($currentTab === 'tasks'): ?>
        <div class="card">
            <div class="card-header"><h2 class="card-title">سرنخ، سؤال و عکس هر تگ</h2></div>
            <p class="task-help text-muted">همه اختیاری است. سرنخ در صفحه «تیم من» دیده می‌شود. سؤال و عکس پیش از ثبت تگ از بازیکن خواسته می‌شود. چند جواب درست را با | جدا کنید.
                <?= (int)$event['ordered_route'] === 1 ? 'بازی مرحله‌ای روشن است و ترتیب اهمیت دارد.' : 'ترتیب فقط وقتی اثر دارد که «بازی مرحله‌ای» در تنظیمات روشن باشد.' ?></p>
            <form id="tasksBulkForm" class="dirty-track-form" data-bulk="tags" method="POST" action="<?= e(path_url('/admin/events/' . $event['id'] . '/tags/challenges')) ?>">
                <?= csrf_field() ?>
                <?php if (count($tags) > 5): ?>
                <div class="task-tools">
                    <input type="search" class="form-control js-task-search" placeholder="جستجوی نام تگ یا متن" aria-label="جستجو در تگ‌ها">
                    <select class="form-control form-select js-task-filter" aria-label="نمایش">
                        <option value="">همه تگ‌ها</option>
                        <option value="hint">بدون سرنخ</option>
                        <option value="question">بدون سؤال</option>
                        <option value="photo_task">بدون مأموریت عکس</option>
                    </select>
                </div>
                <?php endif; ?>
                <div class="task-rows">
                    <?php if (!$tags): ?><p class="text-center text-muted p-4">اول در بخش تگ‌ها چند تگ بسازید.</p><?php endif; ?>
                    <?php $sorted = $tags; usort($sorted, function ($a, $b) {
                        return [(int)$a['route_order'], (int)$a['id']] <=> [(int)$b['route_order'], (int)$b['id']];
                    }); foreach ($sorted as $tg): $tid = (int)$tg['id'];
                        $has = array_keys(array_filter(['سرنخ' => $tg['hint'], 'سؤال' => $tg['question'], 'عکس' => $tg['photo_task']])); ?>
                        <details class="task-row tag-row js-task" data-name="<?= e($tg['name']) ?>"<?= count($tags) <= 5 ? ' open' : '' ?>>
                            <summary><strong><?= e($tg['name']) ?></strong><span class="task-has"><?= $has ? e(implode('، ', $has)) : 'خالی' ?></span></summary>
                            <div class="task-fields">
                                <label>ترتیب<input type="number" min="0" max="9999" name="tags[<?= $tid ?>][route_order]" value="<?= (int)$tg['route_order'] ?>" class="form-control form-control-sm"></label>
                                <label class="wide">سرنخ پیدا کردن این تگ<input type="text" maxlength="500" name="tags[<?= $tid ?>][hint]" value="<?= e($tg['hint']) ?>" class="form-control form-control-sm"></label>
                                <label class="wide">سؤال<input type="text" maxlength="500" name="tags[<?= $tid ?>][question]" value="<?= e($tg['question']) ?>" class="form-control form-control-sm"></label>
                                <label>جواب درست<input type="text" maxlength="255" name="tags[<?= $tid ?>][answer]" value="<?= e($tg['answer']) ?>" class="form-control form-control-sm"></label>
                                <label class="wide">مأموریت عکس<input type="text" maxlength="255" name="tags[<?= $tid ?>][photo_task]" value="<?= e($tg['photo_task']) ?>" class="form-control form-control-sm" placeholder="مثال: عکس دسته‌جمعی کنار مجسمه"></label>
                            </div>
                        </details>
                    <?php endforeach; ?>
                    <p class="text-center text-muted p-4 js-task-none" hidden>تگی با این مشخصات پیدا نشد.</p>
                </div>
                <input type="hidden" name="form_end" value="1">
                <?php if ($tags): ?><div class="card-footer d-flex-between p-3 sticky-save-bar"><span class="dirty-indicator text-muted">تغییری ذخیره‌نشده وجود ندارد.</span><button type="submit" class="btn btn-primary btn-save-all">ذخیره سرنخ‌ها و مأموریت‌ها</button></div><?php endif; ?>
            </form>
        </div>

    <?php elseif ($currentTab === 'leaderboard'): ?>
        <!-- ==================== تب ۵: لیدربورد ==================== -->
        <div class="leaderboard-tab">
            <div class="card mb-4">
                <div class="card-header d-flex-between">
                    <div>
                        <h2 class="card-title">جدول رده‌بندی تیم‌ها</h2>
                        <small class="text-muted">مرتب‌سازی: ۱. مجموع امتیاز، ۲. تعداد تگ بیشتر، ۳. ثبت زودتر</small>
                        <small class="text-muted d-block">
                            لیدربورد عمومی:
                            <?php if (!empty($event['public_board']) && (int)$event['public_board'] === 1 && !empty($event['board_token'])): ?>
                                <a href="<?= e(path_url('/board/' . $event['board_token'])) ?>" target="_blank" rel="noopener">فعال (مشاهده)</a>
                            <?php else: ?>
                                غیرفعال (قابل فعال‌سازی از تب تنظیمات)
                            <?php endif; ?>
                        </small>
                    </div>
                    <div class="leaderboard-controls row-wrap">
                        <label class="auto-refresh-toggle">
                            <input type="checkbox" id="autoRefreshCheckbox" checked>
                            <span>به‌روزرسانی خودکار (۲۰ ثانیه)</span>
                            <small class="text-muted" id="leaderboardUpdated"></small>
                        </label>
                        <button type="button" id="btnManualRefresh" class="btn btn-sm btn-primary">
                            <?= ic('refresh') ?> به‌روزرسانی
                        </button>
                        <form method="POST" action="<?= e(path_url('/admin/events/' . $event['id'] . '/reset-claims')) ?>" class="inline-form" data-confirm="همه ثبت‌های این مسابقه پاک، امتیازها صفر و قفل گوشی‌ها آزاد شود؟ یک نسخه پشتیبان ساخته می‌شود و از تب «خروجی و پشتیبان» می‌توانید آن را برگردانید.">
                            <?= csrf_field() ?>
                            <button type="submit" class="btn btn-sm btn-danger" title="صفر کردن تمام امتیازات">
                                <?= ic('trash') ?> پاکسازی ثبت‌ها
                            </button>
                        </form>
                    </div>
                </div>
                <div class="card-body p-0">
                    <div class="table-responsive">
                        <table class="table table-hover leaderboard-table">
                            <thead>
                                <tr>
                                    <th class="w-sm">رتبه</th>
                                    <th>نام تیم</th>
                                    <th>مجموع امتیاز</th>
                                    <th>تعداد تگ‌های ثبت‌شده</th>
                                    <th>جزئیات</th>
                                </tr>
                            </thead>
                            <tbody id="leaderboardTbody">
                                <?php if (empty($leaderboard)): ?>
                                    <tr>
                                        <td colspan="5" class="text-center text-muted p-4">هنوز تیمی ثبت‌نام نکرده یا امتیازی ثبت نشده است.</td>
                                    </tr>
                                <?php else: ?>
                                    <?php $rank = 1; foreach ($leaderboard as $row): ?>
                                        <tr class="leaderboard-row" data-team-id="<?= (int)$row['team_id'] ?>" data-team-name="<?= e($row['team_name']) ?>">
                                            <td class="font-bold text-center">
                                                <?= rank_badge($rank, $row['total_points'], fa_num($rank)) ?>
                                            </td>
                                            <td class="font-bold"><?= e($row['team_name']) ?></td>
                                            <td><span class="points-badge"><?= fa_num($row['total_points']) ?></span></td>
                                            <td><?= fa_num($row['tag_count']) ?> تگ<?= $row['late_count'] ? ' و ' . fa_num($row['late_count']) . ' رسیدن دیرهنگام' : '' ?><?php if ($row['adjust_points']): ?><small class="d-block text-muted">امتیاز داور: <bdi><?= $row['adjust_points'] > 0 ? '+' : '−' ?><?= fa_num(abs($row['adjust_points'])) ?></bdi></small><?php endif; ?></td>
                                            <td>
                                                <button type="button" class="btn btn-sm btn-outline-primary btn-view-team-claims" data-team-id="<?= (int)$row['team_id'] ?>" data-team-name="<?= e($row['team_name']) ?>">
                                                    مشاهده ثبت‌ها
                                                </button>
                                            </td>
                                        </tr>
                                    <?php $rank++; endforeach; ?>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>

            <!-- بخش ثبت‌ها به تفکیک تگ -->
            <div class="card">
                <div class="card-header">
                    <h2 class="card-title">ثبت‌ها به تفکیک تگ و مدیریت ترتیب رتبه‌ها</h2>
                    <small class="text-muted">در صورت حذف هر ثبت، رتبه‌های بعدی به طور خودکار بازشماری و امتیازات تصحیح می‌شوند.</small>
                </div>
                <div class="card-body" id="claimsByTagBody">
                    <?php if (empty($claims_by_tag)): ?>
                        <p class="text-muted text-center p-3">هیچ تگی وجود ندارد یا ثبتی انجام نشده است.</p>
                    <?php else: ?>
                        <div class="tags-claims-accordion">
                            <?php foreach ($claims_by_tag as $item): 
                                $tg = $item['tag'];
                                $cList = $item['claims'];
                                $tColorHex = !empty($tg['color_hex']) ? $tg['color_hex'] : '#94a3b8';
                            ?>
                                <div class="tag-claims-block">
                                    <div class="tag-claims-header">
                                        <span class="color-dot" style="background-color: <?= e($tColorHex) ?>;"></span>
                                        <strong class="tag-title"><?= e($tg['name']) ?></strong>
                                        <span class="badge badge-secondary"><?= fa_num(count($cList)) ?> از <?= fa_num($positionsCount) ?> ثبت</span>
                                    </div>
                                    <div class="tag-claims-body">
                                        <?php if (empty($cList)): ?>
                                            <span class="text-muted small">هنوز تیمی این تگ را اسکن نکرده است.</span>
                                        <?php else: ?>
                                            <div class="claims-chips">
                                                <?php foreach ($cList as $cl): ?>
                                                    <div class="claim-chip">
                                                        <span class="claim-rank"><?= rank_to_words_fa($cl['rank']) ?>:</span>
                                                        <span class="claim-team font-bold"><?= e($cl['team_name']) ?></span>
                                                        <span class="claim-pts">(<?= fa_num($cl['points']) ?> امتیاز)</span>
                                                        <span class="claim-time"><?= format_jalali($cl['created_at'], true, true) ?></span>
                                                        <form method="POST" action="<?= e(path_url('/admin/events/' . $event['id'] . '/claims/' . $cl['claim_id'] . '/delete')) ?>" class="inline-form" data-confirm="آیا از حذف این ثبت اطمینان دارید؟ رتبه‌های بعدی بازشماری خواهند شد.">
                                                            <?= csrf_field() ?>
                                                            <button type="submit" class="btn-delete-chip" title="حذف ثبت" aria-label="حذف ثبت <?= e($cl['team_name']) ?>">×</button>
                                                        </form>
                                                    </div>
                                                <?php endforeach; ?>
                                            </div>
                                        <?php endif; ?>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>

    <?php elseif ($currentTab === 'tags'): ?>
        <!-- ==================== تب ۴: تگ‌ها ==================== -->
        <div class="tags-tab">
            <details class="card fold"<?= empty($tags) ? ' open' : '' ?>>
                <summary>افزودن تگ</summary>
            <div class="dashboard-grid mb-4">
                <!-- ساخت چند تگ گروهی -->
                <div class="card">
                    <div class="card-header"><h3 class="card-title">ساخت تگ گروهی</h3></div>
                    <div class="card-body">
                        <form method="POST" action="<?= e(path_url('/admin/events/' . $event['id'] . '/tags/create-bulk')) ?>">
                            <?= csrf_field() ?>
                            <div class="form-group">
                                <label for="f_count_1" class="form-label">تعداد تگ برای ایجاد (۱ تا ۵۰)</label>
                                <input id="f_count_1" type="number" name="count" class="form-control" min="1" max="50" value="5" required>
                            </div>
                            <div class="form-group">
                                <label for="f_prefix_2" class="form-label">پیشوند نام تگ‌ها (اختیاری)</label>
                                <input id="f_prefix_2" type="text" name="prefix" class="form-control" placeholder="مثال: تگ سالن A-">
                            </div>
                            <div class="form-group">
                                <label for="f_color_id_3" class="form-label">رنگ پیش‌فرض</label>
                                <select id="f_color_id_3" name="color_id" class="form-control form-select">
                                    <option value="">بدون رنگ</option>
                                    <?php foreach ($colors as $col): ?>
                                        <option value="<?= (int)$col['id'] ?>"><?= e($col['name']) ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <button type="submit" class="btn btn-primary btn-block">تولید خودکار تگ‌ها</button>
                        </form>
                    </div>
                </div>

                <!-- افزودن یک تگ تکی -->
                <div class="card">
                    <div class="card-header"><h3 class="card-title">افزودن تگ تکی</h3></div>
                    <div class="card-body">
                        <form method="POST" action="<?= e(path_url('/admin/events/' . $event['id'] . '/tags/create-single')) ?>">
                            <?= csrf_field() ?>
                            <div class="form-group">
                                <label for="f_name_4" class="form-label">نام تگ *</label>
                                <input id="f_name_4" type="text" name="name" class="form-control" required placeholder="مثال: ورودی کتابخانه">
                            </div>
                            <div class="form-group">
                                <label for="f_color_id_5" class="form-label">رنگ تگ</label>
                                <select id="f_color_id_5" name="color_id" class="form-control form-select">
                                    <option value="">بدون رنگ</option>
                                    <?php foreach ($colors as $col): ?>
                                        <option value="<?= (int)$col['id'] ?>"><?= e($col['name']) ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <button type="submit" class="btn btn-primary btn-block">افزودن تگ</button>
                        </form>
                    </div>
                </div>
            </div>
            </details>

            <!-- جدول تگ‌ها (ویرایش گروهی با یک دکمه ذخیره) -->
            <div class="card">
                <div class="card-header d-flex-between wrap gap-sm">
                    <div>
                        <h3 class="card-title">لیست تگ‌های تعریف‌شده (<?= fa_num(count($tags)) ?> تگ)</h3>
                        <small class="text-muted">نام و رنگ چند تگ را تغییر دهید و یک‌جا ذخیره کنید. دکمه «کپی» پس از کپی، تگ بعدی را آماده می‌کند.</small>
                    </div>
                    <?php if (!empty($tags)): ?>
                    <div class="row-wrap">
                        <a href="<?= e(path_url('/admin/events/' . $event['id'] . '/tags/print')) ?>" target="_blank" rel="noopener" class="btn btn-sm btn-secondary"><?= ic('print') ?> چاپ برچسب و QR</a>
                        <button type="button" id="btnWriteSequence" class="btn btn-sm btn-primary nfc-write-only"><?= ic('nfc') ?> رایت پشت‌سرهم روی NFC</button>
                    </div>
                    <?php endif; ?>
                </div>
                <div id="nfcWriteStatus" class="nfc-write-status" style="display: none;" role="status" aria-live="polite"></div>
                <div class="card-body p-0">
                    <form id="tagsBulkForm" class="dirty-track-form" data-bulk="tags" method="POST" action="<?= e(path_url('/admin/events/' . $event['id'] . '/tags/update-bulk')) ?>">
                            <?php /* دکمه پیش‌فرض: Enter در خانه‌های جدول «ذخیره» کند، نه «حذف» ردیف اول */ ?>
                            <button type="submit" class="default-submit" tabindex="-1" aria-hidden="true"></button>
                        <?= csrf_field() ?>
                        <!-- دکمه پیش‌فرض فرم: Enter در کادرها «ذخیره» را اجرا می‌کند، نه حذف ردیف اول -->
                        <button type="submit" class="default-submit-hidden" tabindex="-1" aria-hidden="true">ذخیره</button>
                        <div class="table-responsive">
                            <table class="table tags-table">
                                <thead>
                                    <tr>
                                        <th>نام تگ</th>
                                        <th>رنگ</th>
                                        <th>لینک کامل جهت رایت روی NFC</th>
                                        <th>وضعیت ثبت‌ها</th>
                                        <th>عملیات</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php if (empty($tags)): ?>
                                        <tr><td colspan="5" class="text-center text-muted p-4">هنوز تگی برای این رویداد ساخته نشده است.</td></tr>
                                    <?php else: ?>
                                        <?php foreach ($tags as $tg):
                                            $tid = (int)$tg['id'];
                                            $fullUrl = url('/' . $tg['code']);
                                        ?>
                                            <tr class="tag-row" data-url="<?= e($fullUrl) ?>" data-name="<?= e($tg['name']) ?>">
                                                <td>
                                                    <input type="text" aria-label="نام تگ" name="tags[<?= $tid ?>][name]" value="<?= e($tg['name']) ?>" class="form-control form-control-sm" required maxlength="100">
                                                </td>
                                                <td>
                                                    <select aria-label="رنگ تگ" name="tags[<?= $tid ?>][color_id]" class="form-control form-control-sm form-select">
                                                        <option value="">بدون رنگ</option>
                                                        <?php foreach ($colors as $col): ?>
                                                            <option value="<?= (int)$col['id'] ?>" <?= ((int)$tg['color_id'] === (int)$col['id']) ? 'selected' : '' ?>><?= e($col['name']) ?></option>
                                                        <?php endforeach; ?>
                                                    </select>
                                                </td>
                                                <td class="link-cell">
                                                    <div class="copy-url-group">
                                                        <input type="text" readonly aria-label="لینک تگ" value="<?= e($fullUrl) ?>" class="form-control form-control-sm dir-ltr url-input" tabindex="-1">
                                                        <button type="button" class="btn btn-sm btn-secondary btn-copy btn-copy-tag" data-text="<?= e($fullUrl) ?>">کپی</button>
                                                        <button type="button" class="btn btn-sm btn-outline-primary btn-nfc-write nfc-write-only" title="رایت مستقیم روی تگ NFC با همین گوشی"><?= ic('nfc') ?> رایت</button>
                                                    </div>
                                                </td>
                                                <td>
                                                    <span class="badge <?= ((int)$tg['claims_count'] >= $positionsCount) ? 'badge-danger' : 'badge-info' ?>">
                                                        <?= fa_num($tg['claims_count']) ?> از <?= fa_num($positionsCount) ?> پر
                                                    </span>
                                                </td>
                                                <td>
                                                    <button type="submit" class="btn btn-sm btn-danger" formnovalidate
                                                            formaction="<?= e(path_url('/admin/events/' . $event['id'] . '/tags/' . $tid . '/delete')) ?>"
                                                            data-confirm="<?= (int)$tg['claims_count'] > 0 ? 'هشدار: ' . fa_num($tg['claims_count']) . ' تیم این تگ را ثبت کرده‌اند. با حذف تگ «' . e($tg['name']) . '» امتیاز آن از همه این تیم‌ها کم می‌شود و قابل بازگردانی نیست. ادامه می‌دهید؟' : 'آیا از حذف تگ «' . e($tg['name']) . '» اطمینان دارید؟ لینک این تگ فوراً باطل می‌شود.' ?>">حذف</button>
                                                </td>
                                            </tr>
                                        <?php endforeach; ?>
                                    <?php endif; ?>
                                </tbody>
                            </table>
                        </div>
                        <input type="hidden" name="form_end" value="1">
                        <?php if (!empty($tags)): ?>
                            <div class="card-footer d-flex-between p-3 sticky-save-bar">
                                <span class="dirty-indicator text-muted">تغییری ذخیره‌نشده وجود ندارد.</span>
                                <button type="submit" class="btn btn-primary btn-save-all">ذخیره همه تغییرات تگ‌ها</button>
                            </div>
                        <?php endif; ?>
                    </form>
                </div>
            </div>
        </div>

    <?php elseif ($currentTab === 'teams'): ?>
        <!-- ==================== تب ۳: تیم‌ها ==================== -->
        <div class="teams-tab">
            <details class="card fold"<?= empty($teams) ? ' open' : '' ?>>
                <summary>افزودن تیم</summary>
            <div class="dashboard-grid mb-4">
                <!-- افزودن گروهی تیم‌ها -->
                <div class="card">
                    <div class="card-header"><h3 class="card-title">افزودن گروهی تیم‌ها</h3></div>
                    <div class="card-body">
                        <form method="POST" action="<?= e(path_url('/admin/events/' . $event['id'] . '/teams/create-bulk')) ?>">
                            <?= csrf_field() ?>
                            <div class="form-group">
                                <label for="f_teams_text_6" class="form-label">نام هر تیم را در یک خط وارد نمایید:</label>
                                <textarea id="f_teams_text_6" name="teams_text" rows="5" class="form-control" placeholder="تیم شاهین&#10;تیم عقاب&#10;تیم سیمرغ" required></textarea>
                                <small class="text-muted">فاصله‌های اضافه و خطوط تکراری به طور خودکار پالایش می‌شوند.</small>
                            </div>
                            <button type="submit" class="btn btn-primary btn-block">افزودن تیم‌ها</button>
                        </form>
                    </div>
                </div>

                <!-- افزودن یک تیم تکی -->
                <div class="card">
                    <div class="card-header"><h3 class="card-title">افزودن یک تیم</h3></div>
                    <div class="card-body">
                        <form method="POST" action="<?= e(path_url('/admin/events/' . $event['id'] . '/teams/create-single')) ?>">
                            <?= csrf_field() ?>
                            <div class="form-group">
                                <label for="f_name_7" class="form-label">نام تیم *</label>
                                <input id="f_name_7" type="text" name="name" class="form-control" required placeholder="مثال: تیم کهکشان">
                            </div>
                            <button type="submit" class="btn btn-primary btn-block">افزودن تیم</button>
                        </form>
                    </div>
                </div>
            </div>
            </details>

            <!-- جدول تیم‌ها (ویرایش گروهی با یک دکمه ذخیره) -->
            <div class="card">
                <div class="card-header d-flex-between">
                    <div>
                        <h3 class="card-title">لیست تیم‌های این رویداد (<?= fa_num(count($teams)) ?> تیم)</h3>
                        <small class="text-muted">قفل گوشی روی تیم: <?= (!empty($event['lock_device_team']) && (int)$event['lock_device_team'] === 1) ? 'فعال' : 'غیرفعال (قابل فعال‌سازی از تب تنظیمات)' ?> · رمز تیم: <?= $pinOn ? 'فعال' : 'غیرفعال' ?></small>
                    </div>
                    <?php if ($pinOn && !empty($teams)): ?>
                        <a href="<?= e(path_url('/admin/events/' . $event['id'] . '/export/teams')) ?>" class="btn btn-sm btn-secondary"><?= ic('key') ?> دانلود رمز تیم‌ها (CSV)</a>
                    <?php endif; ?>
                    <form method="POST" action="<?= e(path_url('/admin/events/' . $event['id'] . '/devices/reset')) ?>" class="inline-form" data-confirm="قفل تمام گوشی‌های این رویداد آزاد شود؟">
                        <?= csrf_field() ?>
                        <button type="submit" class="btn btn-sm btn-secondary"><?= ic('unlock') ?> آزادسازی همه گوشی‌ها</button>
                    </form>
                </div>
                <div class="card-body p-0">
                    <form id="teamsBulkForm" class="dirty-track-form" data-bulk="teams" method="POST" action="<?= e(path_url('/admin/events/' . $event['id'] . '/teams/update-bulk')) ?>">
                            <?php /* دکمه پیش‌فرض: Enter در خانه‌های جدول «ذخیره» کند، نه «حذف» ردیف اول */ ?>
                            <button type="submit" class="default-submit" tabindex="-1" aria-hidden="true"></button>
                        <?= csrf_field() ?>
                        <!-- دکمه پیش‌فرض فرم: Enter در کادرها «ذخیره» را اجرا می‌کند، نه حذف ردیف اول -->
                        <button type="submit" class="default-submit-hidden" tabindex="-1" aria-hidden="true">ذخیره</button>
                        <div class="table-responsive">
                            <table class="table">
                                <thead>
                                    <tr>
                                        <th>شناسه</th>
                                        <th>نام تیم</th>
                                        <?php if ($pinOn): ?><th>رمز تیم</th><?php endif; ?>
                                        <th>تعداد ثبت‌ها</th>
                                        <th>گوشی‌های قفل‌شده</th>
                                        <th>عملیات</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php if (empty($teams)): ?>
                                        <tr><td colspan="6" class="text-center text-muted p-4">هنوز تیمی تعریف نشده است.</td></tr>
                                    <?php else: ?>
                                        <?php foreach ($teams as $tm): $tmId = (int)$tm['id']; ?>
                                            <tr>
                                                <td><?= fa_num($tmId) ?></td>
                                                <td>
                                                    <input type="text" aria-label="نام تیم" name="teams[<?= $tmId ?>][name]" value="<?= e($tm['name']) ?>" class="form-control form-control-sm" required maxlength="100">
                                                </td>
                                                <?php if ($pinOn): ?>
                                                    <td>
                                                        <code class="team-pin dir-ltr"><?= e($tm['pin']) ?></code>
                                                        <button type="submit" class="btn btn-sm btn-outline-primary" formnovalidate
                                                                formaction="<?= e(path_url('/admin/events/' . $event['id'] . '/teams/' . $tmId . '/new-pin')) ?>"
                                                                data-confirm="برای تیم «<?= e($tm['name']) ?>» رمز جدید ساخته شود؟ رمز قبلی دیگر کار نمی‌کند و گوشی‌های این تیم باید رمز جدید را وارد کنند.">رمز جدید</button>
                                                    </td>
                                                <?php endif; ?>
                                                <td><?= fa_num($tm['claims_count']) ?> ثبت</td>
                                                <td>
                                                    <?= fa_num($tm['devices_count']) ?> گوشی
                                                    <?php if ((int)$tm['devices_count'] > 0): ?>
                                                        <button type="submit" class="btn btn-sm btn-outline-primary" formnovalidate
                                                                formaction="<?= e(path_url('/admin/events/' . $event['id'] . '/teams/' . $tmId . '/reset-devices')) ?>"
                                                                data-confirm="گوشی‌های تیم «<?= e($tm['name']) ?>» آزاد شوند تا بتوانند برای هر تیمی ثبت کنند؟"><?= ic('unlock') ?> آزادسازی</button>
                                                    <?php endif; ?>
                                                </td>
                                                <td>
                                                    <button type="submit" class="btn btn-sm btn-danger" formnovalidate
                                                            formaction="<?= e(path_url('/admin/events/' . $event['id'] . '/teams/' . $tmId . '/delete')) ?>"
                                                            data-confirm="<?= ((int)$tm['claims_count'] > 0) ? 'هشدار: تیم «' . e($tm['name']) . '» ثبت‌هایی دارد. با حذف تیم، تمام ثبت‌های آن پاک شده و رتبه تگ‌ها بازشماری می‌شود. ادامه می‌دهید؟' : 'آیا از حذف تیم «' . e($tm['name']) . '» اطمینان دارید؟' ?>">حذف</button>
                                                </td>
                                            </tr>
                                        <?php endforeach; ?>
                                    <?php endif; ?>
                                </tbody>
                            </table>
                        </div>
                        <input type="hidden" name="form_end" value="1">
                        <?php if (!empty($teams)): ?>
                            <div class="card-footer d-flex-between p-3 sticky-save-bar">
                                <span class="dirty-indicator text-muted">تغییری ذخیره‌نشده وجود ندارد.</span>
                                <button type="submit" class="btn btn-primary btn-save-all">ذخیره همه تغییرات تیم‌ها</button>
                            </div>
                        <?php endif; ?>
                    </form>
                </div>
            </div>
        </div>

    <?php elseif ($currentTab === 'colors'): ?>
        <!-- ==================== تب ۲: رنگ‌ها و امتیازات ==================== -->
        <div class="colors-tab">
            <details class="card fold"<?= empty($colors) ? ' open' : '' ?>>
                <summary>افزودن رنگ</summary>
                <div class="card-body">
                    <form method="POST" action="<?= e(path_url('/admin/events/' . $event['id'] . '/colors/create')) ?>" class="form-inline-grid">
                        <?= csrf_field() ?>
                        <div class="form-group">
                            <label for="f_name_8" class="form-label">نام رنگ *</label>
                            <input id="f_name_8" type="text" name="name" class="form-control" required placeholder="مثال: طلایی، قرمز">
                        </div>
                        <div class="form-group">
                            <label for="f_hex_9" class="form-label">کد رنگ</label>
                            <div class="color-picker-group">
                                <input id="f_hex_9" type="color" name="hex" value="#ef4444" class="form-control form-control-color">
                            </div>
                        </div>
                        <div class="form-group">
                            <label for="f_sort_order_10" class="form-label">ترتیب نمایش</label>
                            <input id="f_sort_order_10" type="number" name="sort_order" class="form-control" value="0">
                        </div>
                        <div class="form-group d-flex-end">
                            <button type="submit" class="btn btn-primary">افزودن رنگ</button>
                        </div>
                    </form>
                </div>
            </details>

            <!-- جدول ماتریس امتیازات بر اساس رنگ و جایگاه -->
            <div class="card">
                <div class="card-header d-flex-between">
                    <div>
                        <h3 class="card-title">جدول امتیازدهی (رنگ‌ها × جایگاه‌ها)</h3>
                        <small class="text-muted">امتیاز هر جایگاه برای هر رنگ را وارد کنید. امتیازها بلافاصله در لیدربورد اعمال می‌شوند.</small>
                    </div>
                </div>
                <div class="card-body p-0">
                    <?php
                    $colorClaims = [];
                    $colorTags = [];
                    foreach ($tags as $tg) {
                        $k = (int)$tg['color_id'];
                        $colorTags[$k] = (isset($colorTags[$k]) ? $colorTags[$k] : 0) + 1;
                        $colorClaims[$k] = (isset($colorClaims[$k]) ? $colorClaims[$k] : 0) + (int)$tg['claims_count'];
                    }
                    ?>
                    <?php if (empty($colors)): ?>
                        <p class="text-center text-muted p-4">هیچ رنگی تعریف نشده است. ابتدا یک رنگ اضافه کنید.</p>
                    <?php else: ?>
                        <form class="dirty-track-form" method="POST" action="<?= e(path_url('/admin/events/' . $event['id'] . '/colors/update-points')) ?>">
                            <?php /* دکمه پیش‌فرض: Enter در خانه‌های جدول «ذخیره» کند، نه «حذف» ردیف اول */ ?>
                            <button type="submit" class="default-submit" tabindex="-1" aria-hidden="true"></button>
                            <?= csrf_field() ?>
                            <div class="table-responsive">
                                <table class="table points-matrix-table">
                                    <thead>
                                        <tr>
                                            <th>رنگ</th>
                                            <th>کد و نمونه</th>
                                            <th>ترتیب</th>
                                            <?php for ($r = 1; $r <= $positionsCount; $r++): ?>
                                                <th class="text-center">جایگاه <?= rank_to_words_fa($r) ?></th>
                                            <?php endfor; ?>
                                            <th>عملیات</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php foreach ($colors as $col): 
                                            $cid = (int)$col['id'];
                                            $cTags = isset($colorTags[$cid]) ? $colorTags[$cid] : 0;
                                            $cClaims = isset($colorClaims[$cid]) ? $colorClaims[$cid] : 0;
                                        ?>
                                            <tr>
                                                <td>
                                                    <input type="text" aria-label="نام رنگ" name="colors[<?= $cid ?>][name]" value="<?= e($col['name']) ?>" class="form-control form-control-sm" required>
                                                </td>
                                                <td>
                                                    <div class="color-edit-cell">
                                                        <input type="color" aria-label="کد رنگ" name="colors[<?= $cid ?>][hex]" value="<?= e(normalize_hex($col['hex'])) ?>" class="form-control form-control-color">
                                                        <span class="color-hex-label dir-ltr"><?= e(normalize_hex($col['hex'])) ?></span>
                                                    </div>
                                                </td>
                                                <td>
                                                    <input type="number" aria-label="ترتیب نمایش" name="colors[<?= $cid ?>][sort_order]" value="<?= (int)$col['sort_order'] ?>" class="form-control form-control-sm w-sm">
                                                </td>
                                                <?php for ($r = 1; $r <= $positionsCount; $r++): 
                                                    $ptsVal = isset($points_matrix[$cid][$r]) ? $points_matrix[$cid][$r] : 0;
                                                ?>
                                                    <td class="text-center">
                                                        <input type="number" aria-label="امتیاز جایگاه <?= rank_to_words_fa($r) ?>" name="points[<?= $cid ?>][<?= $r ?>]" value="<?= (int)$ptsVal ?>" class="form-control form-control-sm text-center point-input">
                                                    </td>
                                                <?php endfor; ?>
                                                <td>
                                                    <button type="submit"
                                                       formaction="<?= e(path_url('/admin/events/' . $event['id'] . '/colors/' . $cid . '/delete')) ?>"
                                                       formnovalidate
                                                       class="btn btn-sm btn-danger"
                                                       data-confirm="<?= $cClaims > 0
                                                           ? 'هشدار: ' . fa_num($cClaims) . ' ثبت روی ' . fa_num($cTags) . ' تگ با رنگ «' . e($col['name']) . '» انجام شده است. با حذف این رنگ، امتیاز همه این ثبت‌ها صفر می‌شود. ادامه می‌دهید؟'
                                                           : 'رنگ «' . e($col['name']) . '» حذف شود؟' . ($cTags > 0 ? ' ' . fa_num($cTags) . ' تگ بدون رنگ می‌شوند و امتیازی نخواهند داشت.' : '') ?>">
                                                        حذف
                                                    </button>
                                                </td>
                                            </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </div>
                            <input type="hidden" name="form_end" value="1">
                            <div class="card-footer d-flex-between p-3">
                                <span class="dirty-indicator text-muted">تغییری ذخیره‌نشده وجود ندارد.</span>
                                <button type="submit" class="btn btn-primary btn-lg btn-save-all">
                                    ذخیره کل جدول امتیازات و رنگ‌ها
                                </button>
                            </div>
                        </form>
                    <?php endif; ?>
                </div>
            </div>
        </div>

    <?php elseif ($currentTab === 'settings'): ?>
        <!-- ==================== تب ۱: تنظیمات ==================== -->
        <div class="settings-tab max-w-700">
            <?php list($sd, $st) = utc_to_jalali_input($event['starts_at']); list($xd, $xt) = utc_to_jalali_input($event['ends_at']); ?>
            <form method="POST" action="<?= e(path_url('/admin/events/' . $event['id'] . '/settings/update')) ?>" enctype="multipart/form-data" class="dirty-track-form">
                <?= csrf_field() ?>
                <input type="hidden" name="all_parts" value="1">
                <details class="card fold set-sec" id="basics" open>
                    <summary>رویداد و قوانین بازی</summary>
                    <div class="card-body">
                        <div class="form-group">
                            <label for="event_name_edit" class="form-label">نام رویداد *</label>
                            <input type="text" id="event_name_edit" name="name" class="form-control" value="<?= e($event['name']) ?>" required>
                        </div>

                        <div class="form-group"><label class="form-label" for="gClient">نام مشتری</label><input id="gClient" name="client_name" maxlength="100" class="form-control" value="<?= e($event['client_name']) ?>"></div>
                        <div class="form-group">
                            <label for="positions_count_edit" class="form-label">تعداد جایگاه‌های مجاز برای هر تگ (۱ تا ۱۰)</label>
                            <input type="number" id="positions_count_edit" name="positions_count" class="form-control" min="1" max="10" value="<?= $positionsCount ?>" required>
                            <small class="text-muted">توجه: کاهش این عدد به مقداری کمتر از بیشترین جایگاه ثبت‌شده فعلی در مسابقه مجاز نمی‌باشد.</small>
                        </div>

                        <div class="form-group">
                            <label class="custom-control-label">
                                <input type="checkbox" name="is_active" value="1" <?= ((int)$event['is_active'] === 1) ? 'checked' : '' ?> class="custom-checkbox">
                                رویداد فعال باشد (در صورت غیرفعال بودن، پیام «رویداد غیرفعال است» نمایش داده می‌شود)
                            </label>
                        </div>
                        <div class="form-group">
                            <label class="custom-control-label">
                                <input type="checkbox" name="show_result_to_scanner" value="1" <?= ((int)$event['show_result_to_scanner'] === 1) ? 'checked' : '' ?> class="custom-checkbox">
                                نمایش رتبه و امتیاز به اسکن‌کننده تگ
                            </label>
                        </div>
                        <div class="form-group">
                            <label class="custom-control-label">
                                <input type="checkbox" name="public_board" value="1" <?= (!empty($event['public_board']) && (int)$event['public_board'] === 1) ? 'checked' : '' ?> class="custom-checkbox">
                                نمایش عمومی لیدربورد (صفحه جدول رده‌بندی زنده برای شرکت‌کنندگان و نمایش روی پروژکتور، همراه با لینک آن در صفحه اسکن تگ‌ها)
                            </label>
                            <small class="text-muted d-block">در صورت خاموش بودن، جدول رده‌بندی فقط در پنل مدیریت دیده می‌شود.</small>
                        </div>
                        <div class="form-group"><label class="custom-control-label"><input type="checkbox" class="custom-checkbox" name="ordered_route" value="1" <?= (int)$event['ordered_route'] === 1 ? 'checked' : '' ?>> بازی مرحله‌ای: هر تیم باید تگ‌ها را به ترتیب پیدا کند</label></div>
                        <div class="form-group"><label class="form-label" for="gLate">امتیاز تیمی که پس از پر شدن ظرفیت به تگ می‌رسد</label><input id="gLate" type="number" min="0" max="100000" name="late_points" class="form-control" value="<?= (int)$event['late_points'] ?>"><small class="text-muted">صفر = امتیازی ندارد. تغییر این عدد روی ثبت‌های قبلی هم اثر می‌گذارد.</small></div>
                    </div>
                </details>
                <details class="card fold set-sec" id="schedule">
                    <summary>زمان شروع و پایان</summary>
                    <div class="card-body">
                        <p class="text-muted">به وقت ایران. تگ‌ها فقط بین این دو زمان امتیاز می‌دهند و شمارش معکوس خودکار نمایش داده می‌شود. اگر خالی بگذارید، شروع یا پایان را خودتان در «روز مسابقه» می‌زنید.</p>
                        <div class="form-group form-pair">
                            <div><label class="form-label" for="sd">تاریخ شروع (شمسی)</label><input id="sd" name="starts_date" class="form-control dir-ltr fa-digits js-jdate" value="<?= e(fa_num($sd)) ?>" placeholder="۱۴۰۵/۱۱/۲۰" autocomplete="off"></div>
                            <div><label class="form-label" for="st">ساعت شروع</label><input id="st" name="starts_time" class="form-control dir-ltr fa-digits" value="<?= e(fa_num($st)) ?>" placeholder="۱۸:۳۰" maxlength="5" autocomplete="off"></div>
                        </div>
                        <div class="form-group form-pair">
                            <div><label class="form-label" for="xd">تاریخ پایان (شمسی)</label><input id="xd" name="ends_date" class="form-control dir-ltr fa-digits js-jdate" value="<?= e(fa_num($xd)) ?>" placeholder="۱۴۰۵/۱۱/۲۰" autocomplete="off"></div>
                            <div><label class="form-label" for="xt">ساعت پایان</label><input id="xt" name="ends_time" class="form-control dir-ltr fa-digits" value="<?= e(fa_num($xt)) ?>" placeholder="۱۸:۳۰" maxlength="5" autocomplete="off"></div>
                        </div>
                    </div>
                </details>
                <details class="card fold set-sec" id="security">
                    <summary>جلوگیری از تقلب</summary>
                    <div class="card-body">
                        <div class="form-group">
                            <label class="custom-control-label">
                                <input type="checkbox" name="require_team_pin" value="1" <?= $pinOn ? 'checked' : '' ?> class="custom-checkbox">
                                رمز تیم لازم باشد (هر گوشی اولین بار رمز ۶ رقمی تیم خود را وارد می‌کند)
                            </label>
                            <small class="text-muted d-block">مطمئن‌ترین راه جلوگیری از ثبت به نام تیم‌های دیگر. رمزها خودکار ساخته می‌شوند و در تب «تیم‌ها» دیده می‌شوند؛ پیش از شروع مسابقه رمز هر تیم را به خودش بدهید.</small>
                        </div>
                        <div class="form-group">
                            <label class="custom-control-label">
                                <input type="checkbox" name="lock_device_team" value="1" <?= (!empty($event['lock_device_team']) && (int)$event['lock_device_team'] === 1) ? 'checked' : '' ?> class="custom-checkbox">
                                قفل گوشی روی تیم (هر گوشی پس از اولین ثبت، فقط برای همان تیم می‌تواند ثبت کند)
                            </label>
                            <small class="text-muted d-block">جلوی ثبت تگ به نام تیم‌های دیگر برای پر کردن ظرفیت تگ را می‌گیرد. در صورت اشتباه، از تب تیم‌ها می‌توانید قفل گوشی‌ها را آزاد کنید. «پاکسازی ثبت‌ها» قفل گوشی‌ها را هم آزاد می‌کند.</small>
                        </div>
                        <div class="set-box js-geo-box">
                            <label class="custom-control-label"><input type="checkbox" class="custom-checkbox" name="geo_on" value="1" <?= (int)$event['geo_radius'] > 0 ? 'checked' : '' ?>> ثبت تگ فقط در محل مسابقه</label>
                            <small class="text-muted d-block">لینک هر تگ را می‌شود برای دیگری فرستاد. با این گزینه، گوشی هنگام ثبت باید در شعاع محل باشد. به https و اجازه مکان‌یاب بازیکن نیاز دارد، داخل ساختمان دقیق نیست و فرد وارد می‌تواند مکان گوشی را جعل کند. اگر روشنش می‌کنید، پیش از مسابقه در خود محل امتحان کنید. برای تگ‌های مهم «سؤال» یا «مأموریت عکس» هم بگذارید.</small>
                            <div class="form-trio mt-2">
                                <div><label class="form-label" for="geoLat">عرض جغرافیایی</label><input id="geoLat" name="geo_lat" class="form-control dir-ltr" value="<?= e((string)$event['geo_lat']) ?>" placeholder="35.6892" autocomplete="off"></div>
                                <div><label class="form-label" for="geoLng">طول جغرافیایی</label><input id="geoLng" name="geo_lng" class="form-control dir-ltr" value="<?= e((string)$event['geo_lng']) ?>" placeholder="51.3890" autocomplete="off"></div>
                                <div><label class="form-label" for="geoR">شعاع مجاز (متر)</label><input id="geoR" type="number" min="100" max="20000" name="geo_radius" class="form-control" value="<?= (int)$event['geo_radius'] ?: 300 ?>"></div>
                            </div>
                            <button type="button" class="btn btn-sm btn-secondary mt-2 js-geo-here"><?= ic('pin') ?> همین‌جا که هستم</button>
                            <span class="small-note text-muted js-geo-status" role="status"></span>
                            <input type="hidden" name="geo_sent" value="1">
                        </div>
                    </div>
                </details>
                <details class="card fold set-sec" id="look">
                    <summary>لوگو، رنگ و فونت</summary>
                    <div class="card-body">
                        <div class="set-box">
                            <h3 class="h-sm">لوگوی سازمان یا رویداد</h3>
                            <p class="small-note text-muted">
                                این لوگو در بالای صفحه اسکن نمایش داده می‌شود و به‌صورت پویا با رنگ تگ اسکن‌شده (مانند هاله طلایی برای تگ طلایی) جلوه و درخشش گلسمورفیسم پیدا می‌کند.
                            </p>

                            <?php if (!empty($event['logo_path']) && file_exists(__DIR__ . '/../' . $event['logo_path'])): ?>
                                <div class="current-logo-preview mb-3">
                                    <div class="logo-thumb">
                                        <img src="<?= e(path_url('/' . $event['logo_path'])) ?>" alt="لوگوی فعلی">
                                    </div>
                                    <div>
                                        <span class="badge badge-info">لوگوی اختصاصی بارگذاری شده</span>
                                        <label class="custom-control-label text-danger">
                                            <input type="checkbox" name="delete_logo" value="1" class="custom-checkbox">
                                            حذف لوگوی فعلی
                                        </label>
                                    </div>
                                </div>
                            <?php else: ?>
                                <p class="text-muted small-note">هنوز لوگویی بارگذاری نشده است (نماد استاندارد با ترکیب رنگ تگ‌ها نمایش داده می‌شود).</p>
                            <?php endif; ?>

                            <div class="form-group mb-3">
                                <label for="event_logo_input" class="form-label small-note">انتخاب فایل جدید لوگو (PNG, JPG, WEBP - حداکثر <?= $logoMb ?> مگابایت):</label>
                                <input type="file" id="event_logo_input" name="logo" class="form-control" accept=".png,.jpg,.jpeg,.webp,image/png,image/jpeg,image/webp">
                                <small class="text-muted">پیشنهاد: تصاویر PNG با پس‌زمینه شفاف زیباترین هماهنگی را با طراحی شیشه‌ای (Glassmorphism) ایجاد می‌کنند. (فایل SVG به دلایل امنیتی پذیرفته نمی‌شود.)</small>
                            </div>

                            <div class="form-group mb-0">
                                <label class="custom-control-label small-note">
                                    <input type="checkbox" name="logo_tint_mode" value="1" <?= (!isset($event['logo_tint_mode']) || (int)$event['logo_tint_mode'] === 1) ? 'checked' : '' ?> class="custom-checkbox">
                                    انطباق هوشمند رنگ و هاله نوری لوگو با رنگ تگ اسکن‌شده
                                </label>
                            </div>
                        </div>

                        <div class="set-box palette-editor js-palette-editor">
                            <h3 class="h-sm">رنگ‌های برند</h3>
                            <p class="small-note text-muted">
                                سه رنگ هویت برند؛ گرادیان‌های سیال پس‌زمینه و جلوه‌های شیشه‌ای صفحه اسکن تگ‌ها، لیدربورد عمومی و پنل‌های مدیریتی همین رویداد با این رنگ‌ها ساخته می‌شوند. تغییرات بلافاصله روی همین صفحه پیش‌نمایش داده می‌شود.
                            </p>
                            <?php $curPal = event_brand_palette($event); ?>
                            <div class="palette-preview js-palette-preview" aria-hidden="true">
                                <span class="liquid-blob liquid-blob-1"></span><span class="liquid-blob liquid-blob-2"></span><span class="liquid-blob liquid-blob-3"></span>
                                <div class="palette-preview-glass"><span><?= e($event['name']) ?></span></div>
                            </div>
                            <div class="palette-inputs">
                                <?php foreach (['رنگ اول', 'رنگ دوم', 'رنگ سوم'] as $pi => $pl): ?>
                                    <label class="palette-input">
                                        <input type="color" name="brand_<?= $pi + 1 ?>" value="<?= e($curPal[$pi]) ?>" class="js-brand-input" data-index="<?= $pi + 1 ?>">
                                        <span><?= e($pl) ?></span>
                                    </label>
                                <?php endforeach; ?>
                            </div>
                            <div class="palette-presets">
                                <?php foreach (brand_palette_presets() as $pn => $pc): ?>
                                    <button type="button" class="palette-preset js-palette-preset" data-colors="<?= e(implode(',', $pc)) ?>">
                                        <span class="palette-swatch"><?php foreach ($pc as $c): ?><i style="background: <?= e($c) ?>;"></i><?php endforeach; ?></span>
                                        <?= e($pn) ?>
                                    </button>
                                <?php endforeach; ?>
                                <?php if (!empty($event['logo_path']) && strpos($event['logo_path'], 'assets/uploads/') === 0): ?>
                                    <button type="button" class="palette-preset js-palette-from-logo" data-logo="<?= e(path_url('/' . $event['logo_path'])) ?>"><?= ic('wand') ?> استخراج از لوگو</button>
                                <?php endif; ?>
                            </div>
                            <input type="hidden" name="brand_reset" value="" class="js-brand-reset">
                            <small class="text-muted js-palette-status" aria-live="polite"><?= event_has_custom_palette($event) ? 'این رویداد پالت اختصاصی دارد.' : 'پالت پیش‌فرض سامانه (صورتی، آبی، بنفش) استفاده می‌شود.' ?></small>
                        </div>

                        <div class="form-group"><label class="form-label" for="gFont">فونت اختصاصی (WOFF2، تا ۱ مگابایت)</label><input id="gFont" type="file" name="font" accept=".woff2" class="form-control">
                            <?php if (!empty($event['font_path'])): ?><label class="custom-control-label mt-2"><input type="checkbox" class="custom-checkbox" name="delete_font" value="1"> فونت فعلی حذف شود</label><?php endif; ?></div>
                    </div>
                </details>
                <details class="card fold set-sec" id="game">
                    <summary>متن‌ها و زبان</summary>
                    <div class="card-body">
                        <div class="form-group"><label class="form-label" for="gIntro">خوش‌آمد و قوانین (بالای صفحه شروع)</label><textarea id="gIntro" name="intro_text" rows="4" maxlength="4000" class="form-control"><?= e($event['intro_text']) ?></textarea></div>
                        <div class="form-group"><label class="form-label" for="gMsg">پیام‌های پس از ثبت تگ، هر کدام در یک خط</label><textarea id="gMsg" name="messages_text" rows="4" maxlength="8000" class="form-control" placeholder="خالی = پیام‌های آماده سامانه"><?= e($event['messages_text']) ?></textarea></div>
                        <div class="form-group"><label class="custom-control-label"><input type="checkbox" class="custom-checkbox" name="multi_lang" value="1" <?= (int)$event['multi_lang'] === 1 ? 'checked' : '' ?>> انتخاب زبان انگلیسی و عربی برای شرکت‌کنندگان</label><small class="text-muted d-block">متن‌هایی که خودتان می‌نویسید (قوانین، سرنخ، سؤال) ترجمه نمی‌شوند.</small></div>
                        <div class="form-group"><label class="form-label" for="gFoot">نوشته پایین صفحه‌های شرکت‌کنندگان</label><input id="gFoot" name="footer_text" maxlength="150" class="form-control" value="<?= e($event['footer_text']) ?>"></div>
                        <div class="form-group"><label class="custom-control-label"><input type="checkbox" class="custom-checkbox" name="show_credit" value="1" <?= (int)$event['show_credit'] === 1 ? 'checked' : '' ?>> نمایش «Powered by Asva Studio»</label></div>
                    </div>
                </details>
                <details class="card fold set-sec" id="venue">
                    <summary>محل برگزاری</summary>
                    <div class="card-body">
                        <div class="form-group"<?= $is_admin ? '' : ' hidden' ?>>
                            <label for="venue_select" class="form-label">محل برگزاری (هتل/ساختمان)</label>
                            <select id="venue_select" name="venue_id" class="form-control form-select">
                                <option value="">— تعیین نشده —</option>
                                <?php foreach ($venues as $vn): ?>
                                    <option value="<?= (int)$vn['id'] ?>" <?= (!empty($event['venue_id']) && (int)$event['venue_id'] === (int)$vn['id']) ? 'selected' : '' ?>><?= e($vn['name']) ?></option>
                                <?php endforeach; ?>
                            </select>
                            <small class="text-muted d-block">
                                طبقات، بخش‌ها، نقطه‌ها و عکس‌های نصب متعلق به محل هستند و در رویدادهای بعدی همان محل دوباره استفاده می‌شوند.
                                <a href="<?= e(path_url('/admin/venues')) ?>">مدیریت محل‌ها</a>
                                <?php if (!empty($event['venue_id'])): ?> · <a href="<?= e(path_url('/admin/venues/' . (int)$event['venue_id'])) ?>">طبقات و نقطه‌های این محل</a><?php endif; ?>
                            </small>
                            <?php if (!empty($event['venue_id'])): ?>
                                <small class="text-danger d-block">توجه: تغییر محل، محل نصب تگ‌های فعلی و تقسیم کار نصاب‌ها را پاک می‌کند.</small>
                            <?php endif; ?>
                            <label class="custom-control-label mt-2">
                                <input type="checkbox" name="only_placed_tags" value="1" <?= (int)$event['only_placed_tags'] === 1 ? 'checked' : '' ?> class="custom-checkbox">
                                فقط تگ‌هایی که نصب آن‌ها ثبت شده امتیاز بدهند
                            </label>
                            <small class="text-muted d-block">فقط وقتی محل برگزاری انتخاب شده باشد اثر دارد. تگ «جمع‌آوری‌شده» و «گم‌شده» در هر حال امتیاز نمی‌دهد.</small>
                        </div>
                    </div>
                </details>
                <input type="hidden" name="form_end" value="1">
                <div class="card settings-save sticky-save-bar">
                    <span class="dirty-indicator text-muted">تغییری ذخیره‌نشده وجود ندارد.</span>
                    <button type="submit" class="btn btn-primary btn-lg btn-save-all">ذخیره تنظیمات</button>
                </div>
            </form>

            <?php if ($is_admin && empty($event['venue_id'])): ?>
            <div class="card mt-4">
                <div class="card-header"><h3 class="card-title">ساخت محل برگزاری جدید برای این رویداد</h3></div>
                <div class="card-body">
                    <form method="POST" action="<?= e(path_url('/admin/venues/create')) ?>" class="inline-form wrap">
                        <?= csrf_field() ?>
                        <input type="hidden" name="for_event" value="<?= (int)$event['id'] ?>">
                        <input type="text" name="name" class="form-control grow" placeholder="مثال: هتل اسپیناس پالاس" required maxlength="150">
                        <button type="submit" class="btn btn-primary">ساخت و اتصال به رویداد</button>
                    </form>
                </div>
            </div>
            <?php endif; ?>

            <?php if (!empty($event['board_token'])):
                $boardFullUrl = url('/board/' . $event['board_token']);
                $boardOn = (int)$event['public_board'] === 1;
            ?>
            <div class="card mt-4">
                <div class="card-header"><h3 class="card-title">لیدربورد عمومی</h3></div>
                <div class="card-body">
                    <p class="mb-3">
                        وضعیت:
                        <?php if ($boardOn): ?>
                            <span class="badge badge-success">فعال - برای همه قابل مشاهده است</span>
                        <?php else: ?>
                            <span class="badge badge-secondary">غیرفعال - لینک زیر صفحه ۴۰۴ نشان می‌دهد</span>
                        <?php endif; ?>
                    </p>
                    <div class="form-group">
                        <p class="form-label">لینک صفحه لیدربورد عمومی:</p>
                        <div class="row-wrap">
                            <code class="dir-ltr break-url"><?= e($boardFullUrl) ?></code>
                            <button type="button" class="btn btn-sm btn-outline-primary btn-copy" data-text="<?= e($boardFullUrl) ?>">کپی</button>
                            <?php if ($boardOn): ?>
                                <a href="<?= e($boardFullUrl . '/display') ?>" target="_blank" rel="noopener" class="btn btn-sm btn-primary">نمایشگر و پروژکتور</a>
                                <a href="<?= e($boardFullUrl) ?>" target="_blank" rel="noopener" class="btn btn-sm btn-secondary">مشاهده</a>
                            <?php endif; ?>
                        </div>
                    </div>
                    <form method="POST" action="<?= e(path_url('/admin/events/' . $event['id'] . '/board/regenerate')) ?>" class="inline-form" data-confirm="لینک فعلی لیدربورد عمومی باطل می‌شود. ادامه می‌دهید؟">
                        <?= csrf_field() ?>
                        <button type="submit" class="btn btn-sm btn-danger"><?= ic('refresh') ?> ساخت لینک جدید (ابطال لینک فعلی)</button>
                    </form>
                </div>
            </div>
            <?php endif; ?>
        </div>

    <?php elseif ($currentTab === 'export'): ?>
        <!-- ==================== تب ۶: خروجی ==================== -->
        <div class="export-tab">
            <div class="card max-w-700">
                <div class="card-header"><h3 class="card-title">خروجی اکسل و گزارش‌ها</h3></div>
                <div class="card-body">
                    <p class="mb-4">
                        فایل‌های خروجی با فرمت استاندارد CSV با یونیکد UTF-8 و BOM به همراه هدرهای فارسی تولید می‌شوند و مستقیماً بدون بهم‌ریختگی در نرم‌افزار اکسل (Microsoft Excel) باز می‌شوند.
                    </p>

                    <div class="export-buttons-grid">
                        <div class="export-box">
                            <div class="export-icon"><?= ic('file') ?></div>
                            <h4 class="export-title">گزارش پایانی</h4>
                            <p class="export-desc">برندگان، نمودار فعالیت، تگ‌های محبوب و عکس‌ها؛ آماده چاپ یا PDF</p>
                            <a href="<?= e(path_url('/admin/events/' . $event['id'] . '/report')) ?>" class="btn btn-primary btn-block">باز کردن گزارش</a>
                        </div>
                        <div class="export-box">
                            <div class="export-icon"><?= ic('chart') ?></div>
                            <h4 class="export-title">خروجی لیدربورد</h4>
                            <p class="export-desc">شامل رتبه نهایی، نام تیم، مجموع امتیاز و تعداد تگ‌های ثبت‌شده</p>
                            <a href="<?= e(path_url('/admin/events/' . $event['id'] . '/export/leaderboard')) ?>" class="btn btn-primary btn-block">
                                <?= ic('download') ?> دانلود لیدربورد (CSV)
                            </a>
                        </div>

                        <div class="export-box">
                            <div class="export-icon"><?= ic('file') ?></div>
                            <h4 class="export-title">خروجی ریز ثبت‌ها</h4>
                            <p class="export-desc">شامل تمام لاگ‌های ثبت: نام تیم، تگ، رنگ، رتبه، امتیاز، تاریخ و ساعت دقیق</p>
                            <a href="<?= e(path_url('/admin/events/' . $event['id'] . '/export/claims')) ?>" class="btn btn-primary btn-block">
                                <?= ic('download') ?> دانلود ریز ثبت‌ها (CSV)
                            </a>
                        </div>

                        <div class="export-box">
                            <div class="export-icon"><?= ic('tag') ?></div>
                            <h4 class="export-title">خروجی لینک‌های تگ‌ها</h4>
                            <p class="export-desc">شامل لینک کامل و کد تمام تگ‌ها برای رایت سریع روی چیپ‌های NFC</p>
                            <a href="<?= e(path_url('/admin/events/' . $event['id'] . '/export/tags')) ?>" class="btn btn-primary btn-block">
                                <?= ic('download') ?> دانلود لیست تگ‌ها (CSV)
                            </a>
                        </div>
                    </div>
                </div>
            </div>

            <div class="card max-w-700 mt-4">
                <div class="card-header">
                    <h3 class="card-title">نسخه‌های پشتیبان ثبت‌ها</h3>
                    <small class="text-muted">پیش از هر «پاکسازی ثبت‌ها» و هر بازگردانی، یک نسخه خودکار ساخته می‌شود (<?= fa_num(CLAIM_BACKUPS_KEEP) ?> نسخه آخر نگه داشته می‌شود).</small>
                </div>
                <div class="card-body p-0">
                    <?php if (empty($claim_backups)): ?>
                        <p class="text-muted text-center p-4">هنوز نسخه پشتیبانی وجود ندارد.</p>
                    <?php else: ?>
                        <div class="table-responsive">
                            <table class="table">
                                <thead><tr><th>زمان</th><th>علت</th><th>تعداد ثبت</th><th>کاربر</th><th></th></tr></thead>
                                <tbody>
                                    <?php foreach ($claim_backups as $bk): ?>
                                        <tr>
                                            <td><?= format_jalali($bk['created_at'], true, true) ?></td>
                                            <td><?= $bk['reason'] === 'reset' ? 'پاکسازی ثبت‌ها' : 'پیش از بازگردانی' ?></td>
                                            <td><?= fa_num($bk['claims_count']) ?></td>
                                            <td><?= e($bk['display_name'] ?: ($bk['username'] ?: '—')) ?></td>
                                            <td>
                                                <form method="POST" action="<?= e(path_url('/admin/events/' . $event['id'] . '/backups/' . (int)$bk['id'] . '/restore')) ?>" class="inline-form" data-confirm="ثبت‌های فعلی با این نسخه (<?= fa_num($bk['claims_count']) ?> ثبت) جایگزین شوند؟ از ثبت‌های فعلی هم پیش از جایگزینی نسخه پشتیبان گرفته می‌شود.">
                                                    <?= csrf_field() ?>
                                                    <button type="submit" class="btn btn-sm btn-outline-primary"><?= ic('undo') ?> بازگردانی</button>
                                                </form>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    <?php endif; ?>
</div>

<!-- پنجره مودال نمایش جزئیات ثبت‌های تیم -->
<div id="teamClaimsModal" class="modal-backdrop" role="dialog" aria-modal="true">
    <div class="modal-box modal-lg">
        <div class="modal-header d-flex-between">
            <h3 class="modal-title">ثبت‌های تیم <span id="teamModalTitle" class="text-primary font-bold"></span></h3>
            <button type="button" id="btnCloseTeamModal" class="close-btn" aria-label="بستن">&times;</button>
        </div>
        <div class="modal-body">
            <div id="teamClaimsLoading" class="text-center p-3">در حال دریافت اطلاعات...</div>
            <div id="teamClaimsContent">
                <div class="table-responsive">
                    <table class="table">
                        <thead>
                            <tr>
                                <th>نام تگ</th>
                                <th>رنگ</th>
                                <th>جایگاه</th>
                                <th>امتیاز</th>
                                <th>زمان ثبت</th>
                            </tr>
                        </thead>
                        <tbody id="teamClaimsTbody"></tbody>
                    </table>
                </div>
            </div>
        </div>
        <div class="modal-footer">
            <button type="button" id="btnDismissTeamModal" class="btn btn-secondary">بستن</button>
        </div>
    </div>
</div>
