<?php
/**
 * مرحله دوم ورود: کد برنامه تأیید هویت یا کد بازیابی
 */
if (!defined('APP_INIT')) {
    die('دسترسی مستقیم مجاز نیست.');
}
?>
<div class="auth-card-wrapper">
    <div class="card auth-card">
        <div class="card-header text-center">
            <h1 class="card-title">تأیید دومرحله‌ای</h1>
            <p class="card-subtitle">کد ۶ رقمی برنامه تأیید هویت گوشی خود را وارد کنید</p>
        </div>
        <div class="card-body">
            <?php if ($code_error !== ''): ?>
                <div class="alert alert-error" role="alert"><div class="alert-content"><span class="alert-icon"><?= ic('x') ?></span><span><?= e($code_error) ?></span></div></div>
            <?php endif; ?>
            <form method="POST" action="<?= e(path_url('/admin/login/code')) ?>">
                <?= csrf_field() ?>
                <div class="form-group">
                    <label for="tfaCode" class="form-label">کد تأیید</label>
                    <input type="text" id="tfaCode" name="code" class="form-control dir-ltr code-input" autocomplete="one-time-code" maxlength="20" required autofocus>
                </div>
                <button type="submit" class="btn btn-primary btn-block btn-lg">ورود به پنل</button>
            </form>
            <p class="small-note text-muted mt-3">گوشی همراهتان نیست؟ یکی از کدهای بازیابی را وارد کنید. اگر آن‌ها را هم ندارید، مدیر سامانه می‌تواند از صفحه «کاربران» تأیید دومرحله‌ای شما را بردارد.</p>
            <p class="small-note"><a href="<?= e(path_url('/admin/login')) ?>">بازگشت به صفحه ورود</a></p>
        </div>
    </div>
</div>
