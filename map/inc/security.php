<?php
/**
 * NFC Event Tag Scoring - تأیید دومرحله‌ای، قوت رمز، آدرس ثابت سایت و بررسی موقعیت
 */

if (!defined('APP_INIT')) {
    die('دسترسی مستقیم مجاز نیست.');
}

/* ==========================================================================
   تأیید دومرحله‌ای (TOTP، سازگار با Google Authenticator و برنامه‌های مشابه)
   ========================================================================== */

define('TFA_PENDING_SECONDS', 600);

function base32_encode_bin($bin) {
    $abc = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';
    $bits = '';
    foreach (str_split($bin) as $c) {
        $bits .= str_pad(decbin(ord($c)), 8, '0', STR_PAD_LEFT);
    }
    $out = '';
    foreach (str_split($bits, 5) as $chunk) {
        $out .= $abc[bindec(str_pad($chunk, 5, '0'))];
    }
    return $out;
}

function base32_decode_bin($text) {
    $abc = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';
    $bits = '';
    foreach (str_split(strtoupper($text)) as $c) {
        $p = strpos($abc, $c);
        if ($p !== false) {
            $bits .= str_pad(decbin($p), 5, '0', STR_PAD_LEFT);
        }
    }
    $out = '';
    foreach (str_split($bits, 8) as $chunk) {
        if (strlen($chunk) === 8) {
            $out .= chr(bindec($chunk));
        }
    }
    return $out;
}

function totp_code($secret, $step) {
    $hash = hash_hmac('sha1', pack('N2', 0, (int)$step), base32_decode_bin($secret), true);
    $o = ord($hash[19]) & 15;
    $n = (unpack('N', substr($hash, $o, 4))[1] & 0x7fffffff) % 1000000;
    return str_pad((string)$n, 6, '0', STR_PAD_LEFT);
}

/**
 * گام زمانی کد درست، یا 0. کدی که یک بار استفاده شده دوباره پذیرفته نمی‌شود.
 */
function totp_match($secret, $code, $lastStep = 0) {
    $code = preg_replace('/\D/', '', normalize_digits($code));
    $now = (int)floor(time() / 30);
    for ($s = $now - 1; $s <= $now + 1; $s++) {
        if ($s > (int)$lastStep && strlen($code) === 6 && hash_equals(totp_code($secret, $s), $code)) {
            return $s;
        }
    }
    return 0;
}

function new_recovery_codes() {
    $abc = 'abcdefghjkmnpqrstuvwxyz23456789';
    $codes = [];
    for ($i = 0; $i < 8; $i++) {
        $c = '';
        for ($j = 0; $j < 10; $j++) {
            $c .= $abc[random_int(0, strlen($abc) - 1)];
        }
        $codes[] = substr($c, 0, 5) . '-' . substr($c, 5);
    }
    return $codes;
}

function recovery_hash($code) {
    return hash('sha256', 'recovery|' . preg_replace('/[^a-z0-9]/', '', strtolower($code)));
}

/**
 * بررسی کد برنامه یا یکی از کدهای بازیابی (هر کد بازیابی فقط یک بار کار می‌کند)
 */
function tfa_verify($pdo, $userId, $code) {
    $u = db_one($pdo, 'SELECT totp_secret, totp_last, totp_recovery FROM admins WHERE id = :id', ['id' => (int)$userId]);
    if (!$u || empty($u['totp_secret'])) {
        return false;
    }
    $step = totp_match($u['totp_secret'], $code, $u['totp_last']);
    if ($step > 0) {
        // شرط totp_last جلوی استفاده هم‌زمان از یک کد را می‌گیرد
        return db_run($pdo, 'UPDATE admins SET totp_last = :s WHERE id = :id AND totp_last < :s2', ['s' => $step, 's2' => $step, 'id' => (int)$userId]) > 0;
    }
    $list = json_decode((string)$u['totp_recovery'], true);
    $hash = recovery_hash($code);
    if (!is_array($list) || !in_array($hash, $list, true)) {
        return false;
    }
    $rest = json_encode(array_values(array_diff($list, [$hash])));
    return db_run($pdo, 'UPDATE admins SET totp_recovery = :r WHERE id = :id AND totp_recovery = :old', ['r' => $rest, 'id' => (int)$userId, 'old' => $u['totp_recovery']]) > 0;
}

function tfa_disable($pdo, $userId) {
    db_run($pdo, 'UPDATE admins SET totp_secret = NULL, totp_recovery = NULL, totp_last = 0 WHERE id = :id', ['id' => (int)$userId]);
}

/**
 * راه نجات صاحب هاست: اگر گوشی و کدهای بازیابی گم شده باشند، ساختن فایل خالی
 * data/reset-2fa.txt تأیید دومرحله‌ای همان کاربری را که با رمز درست وارد شود خاموش می‌کند.
 */
function tfa_reset_by_file($pdo, $userId) {
    $file = dirname(__DIR__) . '/data/reset-2fa.txt';
    if (!is_file($file) || !@unlink($file)) {
        return false;
    }
    tfa_disable($pdo, $userId);
    return true;
}

/** کاربری که رمزش درست بوده و باید کد دوم را وارد کند */
function tfa_pending_user($pdo) {
    $p = isset($_SESSION['tfa_pending']) ? $_SESSION['tfa_pending'] : null;
    if (!is_array($p) || time() - (int)$p['at'] > TFA_PENDING_SECONDS) {
        unset($_SESSION['tfa_pending']);
        return null;
    }
    $u = db_one($pdo, 'SELECT id, username, display_name, role, is_active, password_hash, must_change_password, totp_secret FROM admins WHERE id = :id', ['id' => (int)$p['id']]);
    if (!$u || (int)$u['is_active'] !== 1 || empty($u['totp_secret']) || !hash_equals(password_signature($u['password_hash']), (string)$p['sig'])) {
        unset($_SESSION['tfa_pending']);
        return null;
    }
    return $u;
}

/** صفحه کد دوم: /admin/login/code */
function handle_tfa_login($pdo) {
    $u = tfa_pending_user($pdo);
    if (!$u) {
        redirect_to(path_url('/admin/login'));
    }
    $error = '';
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        require_csrf();
        $key = (string)$u['id'];
        if (!check_rate_limit($pdo, 'totp_fail', $key, 8, 900)) {
            $error = 'تعداد کدهای اشتباه زیاد بوده است. لطفاً ۱۵ دقیقه دیگر تلاش کنید.';
        } elseif (tfa_verify($pdo, $u['id'], isset($_POST['code']) ? $_POST['code'] : '')) {
            unset($_SESSION['tfa_pending']);
            complete_login($pdo, $u);
            redirect_to(staff_home_url());
        } else {
            record_rate_limit($pdo, 'totp_fail', $key);
            audit_login($pdo, $u, 'کد تأیید دومرحله‌ای اشتباه بود.');
            $error = 'کد درست نیست. کد تازه برنامه را وارد کنید و ساعت گوشی را هم بررسی کنید.';
        }
    }
    render_view('admin_login_code', ['page_title' => 'تأیید دومرحله‌ای', 'code_error' => $error]);
    exit;
}

/** روشن و خاموش کردن تأیید دومرحله‌ای توسط خود کاربر: /admin/password/2fa/... */
function handle_tfa_settings($pdo, $action, $me) {
    $back = path_url('/admin/password');
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        redirect_to($back);
    }
    require_csrf();
    $uid = (int)$me['id'];
    $code = isset($_POST['code']) ? $_POST['code'] : '';
    if (!check_rate_limit($pdo, 'totp_set', $uid, 10, 900)) {
        flash_set('error', 'تعداد تلاش‌های ناموفق زیاد بوده است. لطفاً ۱۵ دقیقه دیگر تلاش کنید.', 'error');
        redirect_to($back);
    }
    $has = db_val($pdo, 'SELECT totp_secret FROM admins WHERE id = :id', ['id' => $uid]);
    if ($action === 'start' && empty($has)) {
        $_SESSION['tfa_new'] = base32_encode_bin(random_bytes(20));
    } elseif ($action === 'cancel') {
        unset($_SESSION['tfa_new']);
    } elseif ($action === 'enable' && empty($has) && !empty($_SESSION['tfa_new'])) {
        $step = totp_match($_SESSION['tfa_new'], $code);
        if ($step === 0) {
            record_rate_limit($pdo, 'totp_set', $uid);
            flash_set('error', 'کد درست نیست. کدی را که همین حالا در برنامه می‌بینید وارد کنید و ساعت گوشی را بررسی کنید.', 'error');
        } else {
            $codes = new_recovery_codes();
            db_run($pdo, 'UPDATE admins SET totp_secret = :s, totp_last = :l, totp_recovery = :r WHERE id = :id', [
                's' => $_SESSION['tfa_new'], 'l' => $step, 'r' => json_encode(array_map('recovery_hash', $codes)), 'id' => $uid,
            ]);
            unset($_SESSION['tfa_new']);
            $_SESSION['tfa_codes'] = $codes;
            audit_add($pdo, 'تأیید دومرحله‌ای را روشن کرد.');
            flash_set('success', 'تأیید دومرحله‌ای روشن شد. کدهای بازیابی زیر را همین حالا یادداشت کنید.', 'success');
        }
    } elseif ($action === 'disable' && !empty($has)) {
        if (tfa_verify($pdo, $uid, $code)) {
            tfa_disable($pdo, $uid);
            audit_add($pdo, 'تأیید دومرحله‌ای را خاموش کرد.');
            flash_set('success', 'تأیید دومرحله‌ای خاموش شد.', 'success');
        } else {
            record_rate_limit($pdo, 'totp_set', $uid);
            flash_set('error', 'کد درست نیست و تأیید دومرحله‌ای روشن ماند.', 'error');
        }
    }
    redirect_to($back);
}

/** ثبت ورود موفق و ناموفق در تاریخچه. نام ناشناخته ذخیره نمی‌شود، چون ممکن است رمزِ اشتباه تایپ‌شده باشد. */
function audit_login($pdo, $user, $text) {
    audit_add($pdo, $text . ' (آی‌پی ' . get_client_ip() . ')', null, $user ? $user : ['id' => null, 'username' => 'نام کاربری ناشناخته']);
}

/* ==========================================================================
   قوت رمز عبور
   ========================================================================== */

define('PASSWORD_MIN', 10);

/** @return string|null مشکل رمز، یا null اگر قابل قبول باشد */
function password_problem($password, $username = '') {
    $len = function_exists('mb_strlen') ? mb_strlen($password, 'UTF-8') : strlen($password);
    if ($len < PASSWORD_MIN) {
        return 'رمز عبور جدید باید حداقل ' . fa_num(PASSWORD_MIN) . ' کاراکتر باشد.';
    }
    $low = strtolower(latin_digits($password));
    if ($username !== '' && strlen($username) >= 3 && strpos($low, strtolower($username)) !== false) {
        return 'رمز عبور نباید نام کاربری شما را در خود داشته باشد.';
    }
    // کلمه‌های رایج پس از حذف عدد و نشانه‌های اطرافشان
    $core = trim($low, "0123456789 .,!@#$%^&*()_+-=?~");
    $common = ['', 'password', 'passw0rd', 'p@ssw0rd', 'p@ssword', 'qwerty', 'qwertyuiop', 'asdfghjkl', 'admin', 'administrator', 'iloveyou', 'welcome', 'letmein', 'abc', 'test', 'user', 'manager', 'iran', 'tehran'];
    if (in_array($core, $common, true) || count(array_unique(str_split($low))) < 5
        || strpos('01234567890123456789', $low) !== false || strpos('98765432109876543210', $low) !== false) {
        return 'این رمز ساده است و زود حدس زده می‌شود. چند کلمه نامربوط را کنار هم بگذارید، مثلاً «چتر-آبی-قطار-۴۷».';
    }
    return null;
}

/* ==========================================================================
   آدرس ثابت سایت
   بازدیدکننده می‌تواند هدر Host را دستکاری کند؛ برای همین لینک‌ها و QRها در صفحه‌های
   عمومی با آدرسی ساخته می‌شوند که کادر واردشده آخرین بار با آن پنل را باز کرده است.
   ========================================================================== */

function remember_site_origin($pdo) {
    $host = request_host();
    $origin = (is_ssl() ? 'https' : 'http') . '://' . $host;
    if ($host !== '' && strlen($origin) < 250 && app_meta_get($pdo, 'site_origin') !== $origin) {
        app_meta_set($pdo, 'site_origin', $origin);
    }
}

/** آدرس ثابت برای بازدیدکننده‌های عمومی یا رشته خالی */
function trusted_origin() {
    if (is_admin_logged_in()) {
        return '';
    }
    return (string)app_meta_get(get_db(), 'site_origin', '');
}

/** مرورگر تا ۳۰ روز فقط با https وصل شود (پس از آنکه یک ورود موفق با https انجام شده باشد) */
function send_hsts($pdo) {
    $mode = defined('FORCE_HTTPS') ? FORCE_HTTPS : 'auto';
    if (is_ssl() && $mode !== false && ($mode === true || app_meta_get($pdo, 'https_host') === request_host())) {
        header('Strict-Transport-Security: max-age=2592000');
    }
}

/* ==========================================================================
   بررسی حضور در محل (اختیاری)
   مکان‌یاب گوشی قابل دستکاری است، ولی فرستادن ساده لینک تگ به هم‌تیمی را بی‌اثر می‌کند.
   ========================================================================== */

function geo_required($event) {
    return !empty($event['geo_radius']) && isset($event['geo_lat'], $event['geo_lng']);
}

function geo_distance($lat1, $lng1, $lat2, $lng2) {
    $r = M_PI / 180;
    $a = pow(sin(($lat2 - $lat1) * $r / 2), 2) + cos($lat1 * $r) * cos($lat2 * $r) * pow(sin(($lng2 - $lng1) * $r / 2), 2);
    return 12742000 * asin(min(1, sqrt($a)));
}

/** @return string|null متن خطا یا null اگر گوشی در محل باشد */
function geo_problem($event, $geo) {
    if (!geo_required($event)) {
        return null;
    }
    if (!preg_match('/^(-?\d{1,3}(?:\.\d+)?),(-?\d{1,3}(?:\.\d+)?),(\d+(?:\.\d+)?)$/', (string)$geo, $m) || abs((float)$m[1]) > 90 || abs((float)$m[2]) > 180) {
        return t('برای ثبت این تگ، اجازه دسترسی به موقعیت مکانی را به مرورگر بدهید و دوباره تلاش کنید.');
    }
    // خطای مکان‌یاب به نفع بازیکن حساب می‌شود، ولی نه بیشتر از ۲۰۰ متر
    $far = geo_distance((float)$m[1], (float)$m[2], (float)$event['geo_lat'], (float)$event['geo_lng']) - min(200, (float)$m[3]);
    return $far > (int)$event['geo_radius'] ? t('به نظر می‌رسد در محل مسابقه نیستید. اگر در محل هستید، کنار پنجره یا فضای باز دوباره تلاش کنید یا به برگزارکننده بگویید.') : null;
}

/** عددهای موقعیت از فرم تنظیمات: [lat, lng, radius] */
function geo_from_post() {
    $num = function ($k) {
        $v = str_replace(['٫', '،', '−'], ['.', '.', '-'], latin_digits(isset($_POST[$k]) ? trim($_POST[$k]) : ''));
        return is_numeric($v) ? round((float)$v, 6) : null;
    };
    $lat = $num('geo_lat');
    $lng = $num('geo_lng');
    if ($lat === null || $lng === null || abs($lat) > 90 || abs($lng) > 180) {
        return [null, null, 0];
    }
    $r = (int)normalize_digits(isset($_POST['geo_radius']) ? $_POST['geo_radius'] : '');
    return [$lat, $lng, empty($_POST['geo_on']) ? 0 : max(100, min(20000, $r))];
}
