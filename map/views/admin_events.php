<?php
/**
 * NFC Event Tag Scoring - Admin Events List View
 */
if (!defined('APP_INIT')) {
    die('دسترسی مستقیم مجاز نیست.');
}
$active_nav = 'events';
$extra_scripts = ['/assets/admin.js'];
?>

<div class="page-header">
    <div class="page-title-group">
        <h1 class="page-title">مدیریت رویدادها</h1>
        <p class="page-subtitle">مشاهده، ایجاد و مدیریت رویدادهای مسابقه</p>
    </div>
    <?php if ($is_admin): ?><a href="<?= e(path_url('/admin/health')) ?>" class="btn btn-secondary"><?= ic('activity') ?> بررسی هاست</a><?php endif; ?>
</div>
<?php if ($is_admin): ?>
<details class="card fold">
    <summary><?= ic('save') ?> دانلود پشتیبان کامل</summary>
    <div class="card-body">
        <p>یک فایل zip شامل <?= $is_mysql ? 'همه عکس‌ها، نقشه‌ها و لوگوها. پایگاه‌داده این نصب MySQL است و باید جداگانه از phpMyAdmin گرفته شود.' : 'پایگاه‌داده، عکس‌ها، نقشه‌ها و لوگوها.' ?> این فایل اطلاعات تیم‌ها و رمز درهم‌شده کاربران را هم دارد؛ برایش رمز بگذارید.</p>
        <form method="POST" action="<?= e(path_url('/admin/backup')) ?>" class="row-wrap">
            <?= csrf_field() ?>
            <input type="password" name="backup_password" class="form-control grow" minlength="8" autocomplete="new-password" placeholder="رمز فایل (اختیاری، حداقل ۸ کاراکتر)" aria-label="رمز فایل پشتیبان">
            <button type="submit" class="btn btn-primary">دانلود</button>
        </form>
        <p class="small-note text-muted mt-2 mb-0">فایل رمزدار با 7-Zip یا WinRAR باز می‌شود. اگر رمز را فراموش کنید، راهی برای باز کردن فایل نیست.</p>
    </div>
</details>
<?php endif; ?>

<!-- اگر وب‌سرور پوشه data را نبندد (مثلاً nginx بدون تنظیم)، مدیر باخبر می‌شود -->
<div id="dataExposedWarning" class="alert alert-error" role="alert" data-probe="<?= e(path_url('/data/.htaccess')) ?>" hidden>
    <div class="alert-content">
        <span class="alert-icon"><?= ic('x') ?></span>
        <span>خطر امنیتی: پوشه <code class="dir-ltr">data</code> روی این سرور از وب قابل دانلود است و هر کسی می‌تواند پایگاه‌داده را بگیرد. تنظیم مربوط به nginx را از فایل README (بخش «سرور nginx») اعمال کنید.</span>
    </div>
</div>

<div class="dashboard-grid">
    <!-- بخش لیست رویدادها -->
    <div class="card events-list-card">
        <div class="card-header">
            <h2 class="card-title">لیست رویدادها (<?= fa_num(count($events)) ?> رویداد)</h2>
        </div>
        <div class="card-body p-0">
            <?php if (count($events) > 6): ?>
                <input type="search" class="form-control js-event-search" placeholder="جستجوی نام رویداد یا مشتری" aria-label="جستجوی رویداد">
            <?php endif; ?>
            <?php if (empty($events)): ?>
                <div class="empty-state p-4 text-center">
                    <p class="text-muted">هنوز هیچ رویدادی ایجاد نشده است. از فرم همین صفحه برای ساخت اولین رویداد استفاده کنید.</p>
                </div>
            <?php else: ?>
                <div class="table-responsive">
                    <table class="table events-table">
                        <thead>
                            <tr>
                                <th>نام رویداد</th>
                                <th>وضعیت</th>
                                <th>تعداد تیم‌ها</th>
                                <th>تعداد تگ‌ها</th>
                                <th>عملیات</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($events as $ev): ?>
                                <tr class="js-event-row" data-search="<?= e($ev['name'] . ' ' . $ev['client_name']) ?>">
                                    <td class="font-bold">
                                        <a href="<?= e(path_url('/admin/events/' . $ev['id'])) ?>" class="event-name-link">
                                            <?= e($ev['name']) ?>
                                        </a>
                                        <span class="event-palette-dots" title="پالت رنگ رویداد"><?php foreach (event_brand_palette($ev) as $pc): ?><i style="background: <?= e($pc) ?>;"></i><?php endforeach; ?></span>
                                        <?php if (!empty($ev['client_name'])): ?><small class="d-block text-muted"><?= e($ev['client_name']) ?></small><?php endif; ?>
                                    </td>
                                    <td>
                                        <?= event_phase_badge($ev) ?>
                                        <?php if ($ev['approval_status'] === 'changes'): ?><span class="badge badge-danger">اصلاح مشتری</span><?php endif; ?>
                                    </td>
                                    <td><?= fa_num($ev['teams_count']) ?> تیم</td>
                                    <td><?= fa_num($ev['tags_count']) ?> تگ</td>
                                    <td class="actions-cell">
                                        <div class="action-buttons">
                                            <a href="<?= e(path_url('/admin/events/' . $ev['id'])) ?>" class="btn btn-sm btn-primary">
                                                مدیریت
                                            </a>

                                            <a href="<?= e(path_url('/admin/events/' . $ev['id'] . '/live')) ?>" class="btn btn-sm btn-secondary">روز مسابقه</a>
                                            <?php if ($is_admin): ?>
                                            <!-- فرم کپی رویداد -->
                                            <form method="POST" action="<?= e(path_url('/admin/events/' . $ev['id'] . '/duplicate')) ?>" class="inline-form" data-confirm="آیا از ایجاد یک کپی کامل از این رویداد اطمینان دارید؟ تگ‌های رویداد جدید کدهای جدید خواهند داشت.">
                                                <?= csrf_field() ?>
                                                <button type="submit" class="btn btn-sm btn-outline-secondary">
                                                    کپی
                                                </button>
                                            </form>

                                            <!-- دکمه حذف رویداد با تایپ نام -->
                                            <button type="button" class="btn btn-sm btn-danger btn-delete-event" 
                                                    data-id="<?= (int)$ev['id'] ?>" 
                                                    data-name="<?= e($ev['name']) ?>">
                                                حذف
                                            </button>
                                            <?php endif; ?>
                                        </div>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </div>
    </div>

    <?php if ($is_admin): ?>
    <!-- فرم ایجاد رویداد جدید -->
    <div class="card create-event-card">
        <div class="card-header">
            <h2 class="card-title">ایجاد رویداد جدید</h2>
        </div>
        <div class="card-body">
            <form method="POST" action="<?= e(path_url('/admin/events/create')) ?>">
                <?= csrf_field() ?>

                <div class="form-group">
                    <label for="event_name" class="form-label">نام رویداد *</label>
                    <input type="text" id="event_name" name="name" class="form-control" required placeholder="مثال: مسابقه بهاری ۱۴۰۵">
                </div>

                <div class="form-group">
                    <label for="event_client" class="form-label">نام مشتری</label>
                    <input type="text" id="event_client" name="client_name" class="form-control" maxlength="100">
                </div>

                <div class="form-group">
                    <label for="event_template" class="form-label">شروع از</label>
                    <select id="event_template" name="template" class="form-control form-select">
                        <option value="">خالی</option>
                        <optgroup label="الگوهای آماده">
                            <?php foreach (builtin_templates() as $tk => $tv): ?><option value="<?= e($tk) ?>"><?= e($tv['label']) ?></option><?php endforeach; ?>
                        </optgroup>
                        <?php if ($templates): ?><optgroup label="الگوهای شما"><?php foreach ($templates as $tp): ?><option value="event-<?= (int)$tp['id'] ?>"><?= e($tp['name']) ?></option><?php endforeach; ?></optgroup><?php endif; ?>
                    </select>
                    <small class="form-text text-muted">الگو رنگ‌ها، امتیازها و تعداد جایگاه را خودش پر می‌کند.</small>
                </div>

                <div class="form-group">
                    <label for="positions_count" class="form-label">تعداد جایگاه‌های قابل ثبت در هر تگ (۱ تا ۱۰)</label>
                    <input type="number" id="positions_count" name="positions_count" class="form-control" min="1" max="10" value="4" required>
                    <small class="form-text text-muted">حداکثر چند تیم می‌توانند هر تگ را اسکن و امتیاز دریافت کنند (پیش‌فرض ۴).</small>
                </div>

                <div class="form-group">
                    <label class="custom-control-label">
                        <input type="checkbox" name="show_result_to_scanner" value="1" checked class="custom-checkbox">
                        نمایش جایگاه و امتیاز کسب‌شده به اسکن‌کننده
                    </label>
                </div>

                <div class="form-group">
                    <label class="custom-control-label">
                        <input type="checkbox" name="is_active" value="1" checked class="custom-checkbox">
                        رویداد فعال باشد
                    </label>
                </div>

                <div class="form-group">
                    <label class="custom-control-label">
                        <input type="checkbox" name="lock_device_team" value="1" checked class="custom-checkbox">
                        قفل گوشی روی تیم (هر گوشی فقط برای یک تیم ثبت کند)
                    </label>
                </div>

                <div class="form-group">
                    <label class="custom-control-label">
                        <input type="checkbox" name="require_team_pin" value="1" checked class="custom-checkbox">
                        رمز تیم لازم باشد
                    </label>
                    <small class="form-text text-muted d-block">برای هر تیم یک رمز ۶ رقمی ساخته می‌شود و هر گوشی فقط اولین بار آن را وارد می‌کند. مطمئن‌ترین راه جلوگیری از ثبت به نام تیم‌های دیگر است.</small>
                </div>

                <div class="form-actions mt-4">
                    <button type="submit" class="btn btn-primary btn-block btn-lg">
                        ایجاد رویداد
                    </button>
                </div>
            </form>
        </div>
    </div>
    <?php endif; ?>
</div>
<?php if ($is_admin && $templates): ?>
<div class="card mt-4"><div class="card-header"><h2 class="card-title">الگوهای شما</h2></div><div class="card-body p-0"><table class="table"><tbody>
    <?php foreach ($templates as $tp): ?><tr><td><?= e($tp['name']) ?></td><td><?= fa_num($tp['tags_count']) ?> تگ</td><td class="actions-cell"><div class="action-buttons">
        <a class="btn btn-sm btn-secondary" href="<?= e(path_url('/admin/events/' . (int)$tp['id'])) ?>">ویرایش</a>
        <form method="POST" action="<?= e(path_url('/admin/events/' . (int)$tp['id'] . '/delete')) ?>" class="inline-form" data-confirm="الگوی «<?= e($tp['name']) ?>» حذف شود؟ رویدادهایی که با آن ساخته‌اید تغییری نمی‌کنند."><?= csrf_field() ?><button type="submit" class="btn btn-sm btn-danger">حذف</button></form>
    </div></td></tr><?php endforeach; ?>
</tbody></table></div></div>
<?php endif; ?>

<!-- پنجره تایید حذف رویداد با تایپ نام -->
<div id="deleteEventModal" class="modal-backdrop" role="dialog" aria-modal="true">
    <div class="modal-box">
        <div class="modal-header">
            <h3 class="modal-title text-danger">تأیید حذف رویداد</h3>
        </div>
        <form id="deleteEventForm" method="POST" action="">
            <?= csrf_field() ?>
            <div class="modal-body">
                <p>
                    آیا از حذف کامل رویداد <strong id="deleteEventTargetName" class="text-danger"></strong> اطمینان دارید؟
                </p>
                <p class="text-danger small">
                    <?= ic('warn') ?> هشدار: با حذف رویداد، تمام تگ‌ها، تیم‌ها، رنگ‌ها و امتیازات ثبت‌شده به طور برگشت‌ناپذیر پاک خواهند شد.
                </p>
                <div class="form-group mt-3">
                    <label for="confirmDeleteNameInput" class="form-label">
                        برای تأیید، نام دقیق رویداد را در کادر زیر بنویسید:
                    </label>
                    <input type="text" id="confirmDeleteNameInput" class="form-control" required placeholder="نام رویداد">
                </div>
            </div>
            <div class="modal-footer">
                <button type="submit" id="btnConfirmDeleteEvent" class="btn btn-danger btn-lg" disabled>
                    حذف قطعی رویداد
                </button>
                <button type="button" id="btnCancelDeleteEvent" class="btn btn-secondary btn-lg">
                    انصراف
                </button>
            </div>
        </form>
    </div>
</div>
