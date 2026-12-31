<?php
/**
 * NFC Event Tag Scoring - Staff users management view
 */
if (!defined('APP_INIT')) {
    die('دسترسی مستقیم مجاز نیست.');
}
$active_nav = 'users';
$extra_scripts = ['/assets/admin.js'];
?>

<div class="page-header">
    <div class="page-title-group">
        <h1 class="page-title">کاربران و نصاب‌ها</h1>
        <p class="page-subtitle">مدیر به همه چیز دسترسی دارد. «مدیر رویداد» فقط رویدادهای انتخاب‌شده را مدیریت می‌کند. «مشتری» فقط پیشرفت، تیم‌ها، تأیید ظاهر و گزارش رویداد خودش را می‌بیند. نصاب‌ها فقط می‌توانند تگ‌ها را نصب، تأیید و جمع‌آوری کنند و امتیازها، تیم‌ها و تنظیمات را نمی‌بینند.</p>
    </div>
</div>

<div class="dashboard-grid">
    <div class="card">
        <div class="card-header"><h2 class="card-title">لیست کاربران (<?= fa_num(count($users)) ?>)</h2></div>
        <div class="card-body p-0">
            <div class="table-responsive">
                <table class="table">
                    <thead>
                        <tr>
                            <th>نام کاربری</th>
                            <th>نام نمایشی و نقش</th>
                            <th>وضعیت</th>
                            <th>عملیات</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($users as $u): $uid = (int)$u['id']; $self = $uid === (int)$me['id']; ?>
                            <tr>
                                <td class="dir-ltr font-bold"><?= e($u['username']) ?><?= $self ? ' <span class="badge badge-info">شما</span>' : '' ?></td>
                                <td>
                                    <form method="POST" action="<?= e(path_url('/admin/users/' . $uid . '/update')) ?>" class="inline-form wrap">
                                        <?= csrf_field() ?>
                                        <input type="text" name="display_name" value="<?= e($u['display_name']) ?>" class="form-control form-control-sm w-md" placeholder="نام نمایشی" aria-label="نام نمایشی" maxlength="100">
                                        <select name="role" aria-label="نقش" class="form-control form-control-sm form-select w-md">
                                            <?php foreach ($roles as $rk => $rl): ?>
                                                <option value="<?= e($rk) ?>" <?= $u['role'] === $rk ? 'selected' : '' ?>><?= e($rl) ?></option>
                                            <?php endforeach; ?>
                                        </select>
                                        <button type="submit" class="btn btn-sm btn-outline-primary" >ذخیره</button>
                                        <?php if ($u['role'] !== 'admin'): $acc = isset($access[$uid]) ? $access[$uid] : []; ?>
                                            <input type="hidden" name="events_sent" value="1">
                                            <details class="access-box"><summary><?= (int)$u['all_events'] === 1 && $u['role'] === 'placer' ? 'همه رویدادها' : ($acc ? fa_num(count($acc)) . ' رویداد' : 'هیچ رویدادی انتخاب نشده') ?></summary>
                                                <?php if ($u['role'] === 'placer'): ?><label><input type="checkbox" name="all_events" value="1" <?= (int)$u['all_events'] === 1 ? 'checked' : '' ?>> <strong>همه رویدادها</strong></label><?php endif; ?>
                                                <?php foreach ($events as $ev): ?><label><input type="checkbox" name="events[]" value="<?= (int)$ev['id'] ?>" <?= isset($acc[(int)$ev['id']]) ? 'checked' : '' ?>> <?= e($ev['name']) ?></label><?php endforeach; ?>
                                            </details>
                                        <?php endif; ?>
                                    </form>
                                </td>
                                <td>
                                    <?php if ((int)$u['is_active'] === 1): ?>
                                        <span class="badge badge-success">فعال</span>
                                    <?php else: ?>
                                        <span class="badge badge-secondary">غیرفعال</span>
                                    <?php endif; ?>
                                    <?php if ((int)$u['must_change_password'] === 1): ?>
                                        <span class="badge badge-info" title="در اولین ورود باید رمز را تغییر دهد">رمز موقت</span>
                                    <?php endif; ?>
                                    <?php if (!empty($u['totp_secret'])): ?><span class="badge badge-success">دومرحله‌ای</span><?php endif; ?>
                                </td>
                                <td>
                                    <div class="action-buttons">
                                        <?php if (!$self): ?>
                                            <form method="POST" action="<?= e(path_url('/admin/users/' . $uid . '/toggle')) ?>" class="inline-form">
                                                <?= csrf_field() ?>
                                                <button type="submit" class="btn btn-sm btn-secondary"><?= (int)$u['is_active'] === 1 ? 'غیرفعال‌سازی' : 'فعال‌سازی' ?></button>
                                            </form>
                                        <?php endif; ?>
                                        <?php if (!$self): ?>
                                        <form method="POST" action="<?= e(path_url('/admin/users/' . $uid . '/reset-password')) ?>" class="inline-form" data-confirm="برای این کاربر رمز موقت جدید ساخته شود؟ رمز فعلی دیگر کار نمی‌کند.">
                                            <?= csrf_field() ?>
                                            <button type="submit" class="btn btn-sm btn-outline-primary">رمز موقت جدید</button>
                                        </form>
                                        <?php endif; ?>
                                        <?php if (!$self && !empty($u['totp_secret'])): ?>
                                            <form method="POST" action="<?= e(path_url('/admin/users/' . $uid . '/reset-2fa')) ?>" class="inline-form" data-confirm="تأیید دومرحله‌ای «<?= e($u['username']) ?>» برداشته شود؟ فقط وقتی این کار را بکنید که مطمئنید خود کاربر آن را خواسته است.">
                                                <?= csrf_field() ?>
                                                <button type="submit" class="btn btn-sm btn-secondary">برداشتن دومرحله‌ای</button>
                                            </form>
                                        <?php endif; ?>
                                        <?php if (!$self): ?>
                                            <form method="POST" action="<?= e(path_url('/admin/users/' . $uid . '/delete')) ?>" class="inline-form" data-confirm="کاربر «<?= e($u['username']) ?>» حذف شود؟">
                                                <?= csrf_field() ?>
                                                <button type="submit" class="btn btn-sm btn-danger">حذف</button>
                                            </form>
                                        <?php endif; ?>
                                    </div>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <div class="card">
        <div class="card-header"><h2 class="card-title">افزودن کاربر</h2></div>
        <div class="card-body">
            <form method="POST" action="<?= e(path_url('/admin/users/create')) ?>">
                <?= csrf_field() ?>
                <div class="form-group">
                    <label for="f_username_1" class="form-label">نام کاربری (انگلیسی) *</label>
                    <input id="f_username_1" type="text" name="username" class="form-control dir-ltr" required pattern="[a-zA-Z0-9_.\-]{3,50}" placeholder="مثال: ali.placer" autocomplete="off">
                </div>
                <div class="form-group">
                    <label for="f_display_name_2" class="form-label">نام نمایشی</label>
                    <input id="f_display_name_2" type="text" name="display_name" class="form-control" maxlength="100" placeholder="مثال: علی رضایی">
                </div>
                <div class="form-group">
                    <label for="f_role_3" class="form-label">نقش</label>
                    <select id="f_role_3" name="role" class="form-control form-select">
                        <option value="placer" selected>نصاب (فقط نصب، تأیید و جمع‌آوری)</option>
                        <option value="manager">مدیر رویداد (فقط رویدادهای انتخاب‌شده)</option>
                        <option value="client">مشتری (پیشرفت، تیم‌ها، تأیید و گزارش)</option>
                        <option value="admin">مدیر (دسترسی کامل)</option>
                    </select>
                </div>
                <fieldset class="form-group access-list">
                    <legend class="form-label">رویدادهای این کاربر</legend>
                    <label><input type="checkbox" name="all_events" value="1"> <strong>همه رویدادها</strong> (فقط برای نصاب)</label>
                    <?php foreach ($events as $ev): ?><label><input type="checkbox" name="events[]" value="<?= (int)$ev['id'] ?>"> <?= e($ev['name']) ?></label><?php endforeach; ?>
                    <small class="text-muted d-block">هر کاربر فقط رویدادهایی را می‌بیند که اینجا انتخاب شوند.</small>
                </fieldset>
                <p class="text-muted small-note">یک رمز موقت ساخته و یک بار نمایش داده می‌شود. کاربر باید در اولین ورود آن را تغییر دهد. پیشنهاد: پس از پایان هر رویداد، حساب نصاب‌ها را غیرفعال کنید.</p>
                <button type="submit" class="btn btn-primary btn-block">ساخت کاربر</button>
            </form>
        </div>
    </div>
</div>
