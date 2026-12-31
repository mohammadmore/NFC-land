<?php
/**
 * NFC Event Tag Scoring - Admin Change Password View
 */
if (!defined('APP_INIT')) {
    die('دسترسی مستقیم مجاز نیست.');
}
$active_nav = 'password';
$extra_scripts = ['/assets/vendor/qrcode.js', '/assets/print.js'];
?>

<div class="page-header">
    <div class="page-title-group">
        <h1 class="page-title">حساب من</h1>
        <p class="page-subtitle">رمز عبور و تأیید دومرحله‌ای</p>
    </div>
</div>

<div class="card max-w-500">
    <div class="card-header"><h2 class="card-title">تغییر رمز عبور</h2></div>
    <div class="card-body">
        <?php if (!empty($pwd_error)): ?>
            <div class="alert alert-error" role="alert">
                <span class="alert-icon"><?= ic('x') ?></span>
                <span><?= e($pwd_error) ?></span>
            </div>
        <?php endif; ?>

        <form method="POST" action="<?= e(path_url('/admin/password')) ?>">
            <?= csrf_field() ?>

            <div class="form-group">
                <label for="current_password" class="form-label">رمز عبور فعلی *</label>
                <input type="password" id="current_password" name="current_password" class="form-control" required autocomplete="current-password">
            </div>

            <div class="form-group">
                <label for="new_password" class="form-label">رمز عبور جدید (حداقل <?= fa_num(PASSWORD_MIN) ?> کاراکتر) *</label>
                <input type="password" id="new_password" name="new_password" class="form-control" required minlength="<?= PASSWORD_MIN ?>" autocomplete="new-password">
            </div>

            <div class="form-group">
                <label for="confirm_password" class="form-label">تکرار رمز عبور جدید *</label>
                <input type="password" id="confirm_password" name="confirm_password" class="form-control" required minlength="<?= PASSWORD_MIN ?>" autocomplete="new-password">
            </div>

            <div class="form-actions mt-4">
                <button type="submit" class="btn btn-primary btn-block btn-lg">
                    به‌روزرسانی رمز عبور
                </button>
            </div>
        </form>
    </div>
</div>

<div class="card max-w-500 mt-4" id="tfa">
    <div class="card-header"><h2 class="card-title">تأیید دومرحله‌ای <span class="badge <?= $tfa_on ? 'badge-success' : 'badge-secondary' ?>"><?= $tfa_on ? 'روشن' : 'خاموش' ?></span></h2></div>
    <div class="card-body">
        <?php if (!empty($_SESSION['tfa_codes'])): $codes = $_SESSION['tfa_codes']; unset($_SESSION['tfa_codes']); ?>
            <p><strong>کدهای بازیابی شما</strong> فقط همین یک بار نمایش داده می‌شوند. آن‌ها را روی کاغذ بنویسید یا چاپ کنید. اگر گوشی گم شود، هر کد یک بار به‌جای کد برنامه کار می‌کند.</p>
            <ul class="recovery-codes dir-ltr"><?php foreach ($codes as $c): ?><li><code><?= e($c) ?></code></li><?php endforeach; ?></ul>
            <button type="button" class="btn btn-secondary btn-block no-print" data-print><?= ic('print') ?> چاپ کدها</button>
        <?php elseif ($tfa_on): ?>
            <p>هنگام ورود، پس از رمز عبور یک کد ۶ رقمی از برنامه گوشی شما خواسته می‌شود.</p>
            <form method="POST" action="<?= e(path_url('/admin/password/2fa/disable')) ?>" data-confirm="تأیید دومرحله‌ای خاموش شود؟ از این پس هر کسی رمز شما را بداند می‌تواند وارد شود.">
                <?= csrf_field() ?>
                <div class="form-group"><label class="form-label" for="tfaOff">کد فعلی برنامه یا یک کد بازیابی</label><input type="text" id="tfaOff" name="code" class="form-control dir-ltr code-input" autocomplete="one-time-code" maxlength="20" required></div>
                <button type="submit" class="btn btn-danger btn-block">خاموش کردن</button>
            </form>
        <?php elseif (!empty($_SESSION['tfa_new'])): $secret = $_SESSION['tfa_new']; ?>
            <ol class="list-pad">
                <li>برنامه Google Authenticator یا Aegis را روی گوشی نصب کنید.</li>
                <li>در برنامه، علامت + را بزنید و این کد را اسکن کنید:
                    <div class="print-qr tfa-qr" data-url="<?= e('otpauth://totp/' . rawurlencode('NFC:' . $username) . '?secret=' . $secret . '&issuer=NFC') ?>"></div>
                    <span class="small-note">اگر با همین گوشی کار می‌کنید، این کلید را دستی وارد کنید: <code class="dir-ltr break-url"><?= e(chunk_split($secret, 4, ' ')) ?></code></span></li>
                <li>کد ۶ رقمی‌ای را که برنامه نشان می‌دهد بنویسید:</li>
            </ol>
            <form method="POST" action="<?= e(path_url('/admin/password/2fa/enable')) ?>">
                <?= csrf_field() ?>
                <div class="form-group"><input type="text" name="code" class="form-control dir-ltr code-input" inputmode="numeric" autocomplete="one-time-code" maxlength="10" required aria-label="کد ۶ رقمی"></div>
                <button type="submit" class="btn btn-primary btn-block">روشن کردن</button>
            </form>
            <form method="POST" action="<?= e(path_url('/admin/password/2fa/cancel')) ?>" class="mt-2"><?= csrf_field() ?><button type="submit" class="btn btn-secondary btn-block">انصراف</button></form>
        <?php else: ?>
            <p>با روشن شدن آن، کسی که فقط رمز شما را بداند نمی‌تواند وارد شود. برای مدیرها توصیه می‌شود.</p>
            <form method="POST" action="<?= e(path_url('/admin/password/2fa/start')) ?>"><?= csrf_field() ?><button type="submit" class="btn btn-primary btn-block">شروع راه‌اندازی</button></form>
        <?php endif; ?>
    </div>
</div>
