<?php
/**
 * NFC Event Tag Scoring - Admin Login View
 */
if (!defined('APP_INIT')) {
    die('دسترسی مستقیم مجاز نیست.');
}
?>

<div class="auth-card-wrapper">
    <div class="card auth-card">
        <div class="card-header text-center">
            <h1 class="card-title">ورود به پنل مدیریت</h1>
            <p class="card-subtitle">سامانه داوری و امتیازدهی تگ‌های رویداد</p>
        </div>

        <div class="card-body">
            <?php if (!empty($login_error)): ?>
                <div class="alert alert-error" role="alert">
                    <span class="alert-icon"><?= ic('x') ?></span>
                    <span><?= e($login_error) ?></span>
                </div>
            <?php endif; ?>

            <form method="POST" action="<?= e(path_url('/admin/login')) ?>" class="auth-form js-login-form">
                <?= csrf_field() ?>

                <div class="form-group">
                    <label for="username" class="form-label">نام کاربری</label>
                    <input type="text" id="username" name="username" class="form-control" 
                           autocomplete="username" required autofocus 
                           value="<?= isset($username) ? e($username) : '' ?>">
                </div>

                <div class="form-group">
                    <label for="password" class="form-label">رمز عبور</label>
                    <input type="password" id="password" name="password" class="form-control" 
                           autocomplete="current-password" required>
                </div>

                <div class="form-actions mt-4">
                    <button type="submit" class="btn btn-primary btn-block btn-lg">
                        ورود به پنل
                    </button>
                </div>
            </form>

            <div class="auth-footer-note text-center mt-3 text-muted">
                <?php if (!empty($initial_password_pending)): ?>
                    <p class="initial-password-note">
                        <?= ic('key') ?> اولین ورود: نام کاربری <strong>admin</strong> است و رمز اولیه در فایل
                        <code class="dir-ltr">data/initial-password.php</code> روی هاست نوشته شده است (با File Manager هاست بازش کنید).
                        پس از ورود، رمز را عوض می‌کنید و این فایل پاک می‌شود.
                    </p>
                <?php endif; ?>
                <small class="text-muted mt-2 d-block">حداکثر ۵ تلاش ناموفق در ۱۵ دقیقه مجاز است.</small>
            </div>
        </div>
    </div>
</div>
