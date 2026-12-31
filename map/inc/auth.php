<?php
/**
 * NFC Event Tag Scoring - Admin Authentication & Session Management
 */

if (!defined('APP_INIT')) {
    die('دسترسی مستقیم مجاز نیست.');
}

/**
 * راه‌اندازی ایمن نشست PHP
 */
function init_session() {
    if (session_status() === PHP_SESSION_ACTIVE) {
        return;
    }

    $cookiePath = defined('BASE_PATH') && BASE_PATH !== '' ? BASE_PATH : '/';
    $secure = is_ssl();

    if (defined('SESSION_NAME')) {
        session_name(SESSION_NAME);
    }

    // ذخیره نشست‌ها در پوشه محافظت‌شده data/sessions با عمر ۱۲ ساعت.
    // در بسیاری از هاست‌ها نشست‌های پیش‌فرض PHP پس از ~۲۴ دقیقه بی‌فعالیتی پاک می‌شوند
    // و ادمین یا تیم‌ها وسط مسابقه با «صفحه منقضی شده» مواجه می‌شوند.
    $sessDir = dirname(__DIR__) . '/data/sessions';
    if (!is_dir($sessDir)) {
        @mkdir($sessDir, 0700, true);
    }
    if (is_dir($sessDir) && is_writable($sessDir)) {
        session_save_path($sessDir);
        @ini_set('session.gc_probability', '1');
        @ini_set('session.gc_divisor', '200');
    }
    @ini_set('session.gc_maxlifetime', '43200');
    @ini_set('session.use_strict_mode', '1');

    // تنظیمات امنیتی کوکی نشست
    if (PHP_VERSION_ID >= 70300) {
        session_set_cookie_params([
            'lifetime' => 0,
            'path' => $cookiePath,
            'domain' => '',
            'secure' => $secure,
            'httponly' => true,
            'samesite' => 'Lax',
        ]);
    } else {
        session_set_cookie_params(0, $cookiePath . '; samesite=Lax', '', $secure, true);
    }

    session_start();

    // بررسی انقضای نشست پس از ۸ ساعت بی‌فعالیتی (28800 ثانیه)
    if (!empty($_SESSION['admin_logged_in'])) {
        $timeout = 28800; // 8 hours
        $now = time();
        if (isset($_SESSION['admin_last_activity']) && ($now - $_SESSION['admin_last_activity']) > $timeout) {
            unset($_SESSION['admin_logged_in'], $_SESSION['admin_id'], $_SESSION['admin_username'], $_SESSION['admin_last_activity']);
            flash_set('auth_error', 'نشست شما به دلیل بی‌فعالیتی منقضی شد. لطفاً دوباره وارد شوید.', 'warning');
        } else {
            $_SESSION['admin_last_activity'] = $now;
        }
    }
}

/**
 * بررسی لاگین بودن ادمین
 */
function is_admin_logged_in() {
    return !empty($_SESSION['admin_logged_in']);
}

/**
 * نقش‌های کاربری سامانه
 * admin: دسترسی کامل به همه رویدادها
 * manager: مدیریت کامل فقط رویدادهای سپرده‌شده | client: فقط صفحه مشتری همان رویدادها
 * placer: نصاب (فقط نصب، تأیید و جمع‌آوری تگ‌ها؛ بدون دسترسی به امتیازها و تنظیمات)
 */
function staff_roles() {
    return [
        'admin' => 'مدیر',
        'manager' => 'مدیر رویداد',
        'client' => 'مشتری',
        'placer' => 'نصاب',
    ];
}

/**
 * کاربر لاگین‌شده فعلی (با بررسی زنده فعال بودن حساب و نقش از پایگاه‌داده در هر درخواست)
 *
 * اگر حساب در این فاصله غیرفعال یا حذف شده باشد، کاربر فوراً از سامانه خارج می‌شود.
 *
 * @return array|null
 */
function current_user($pdo) {
    static $cached = false;
    if ($cached !== false) {
        return $cached;
    }
    if (!is_admin_logged_in()) {
        $cached = null;
        return null;
    }
    $user = db_one($pdo, 'SELECT id, username, display_name, role, is_active, all_events, must_change_password, password_hash FROM admins WHERE id = :id LIMIT 1', ['id' => (int)$_SESSION['admin_id']]);

    // با تغییر یا بازنشانی رمز، نشست‌های باز روی بقیه دستگاه‌ها هم از کار می‌افتند
    $sessionSig = isset($_SESSION['admin_pwd_sig']) ? (string)$_SESSION['admin_pwd_sig'] : '';
    $reason = '';
    if (!$user || (int)$user['is_active'] !== 1) {
        $reason = 'حساب کاربری شما غیرفعال شده است.';
    } elseif (!hash_equals(password_signature($user['password_hash']), $sessionSig)) {
        $reason = 'رمز این حساب تغییر کرده یا نشست شما پایان یافته است. لطفاً دوباره وارد شوید.';
    }
    if ($reason !== '') {
        admin_logout();
        init_session();
        flash_set('auth_error', $reason, 'error');
        redirect_to(path_url('/admin/login'));
    }
    $_SESSION['admin_must_change_password'] = ((int)$user['must_change_password'] === 1);
    unset($user['password_hash']);
    if (!array_key_exists($user['role'], staff_roles())) {
        $user['role'] = 'placer';
    }
    $_SESSION['admin_role'] = $user['role'];
    $_SESSION['admin_username'] = $user['display_name'] ?: $user['username'];
    $cached = $user;
    return $user;
}

/**
 * اثر انگشت رمز فعلی برای نگهداری در نشست (خود هش در نشست ذخیره نمی‌شود)
 */
function password_signature($passwordHash) {
    return hash('sha256', 'session|' . $passwordHash);
}

/**
 * آیا کاربر فعلی نقش «مدیر» دارد؟ (بر اساس نقشی که current_user در همین درخواست تازه کرده است)
 */
function is_admin_role() {
    return is_admin_logged_in() && isset($_SESSION['admin_role']) && $_SESSION['admin_role'] === 'admin';
}

/**
 * صفحه شروع هر نقش پس از ورود
 */
function staff_home_url() {
    $role = isset($_SESSION['admin_role']) ? $_SESSION['admin_role'] : '';
    if ($role === 'client') {
        return path_url('/admin/client');
    }
    return in_array($role, ['admin', 'manager'], true) ? path_url('/admin/events') : path_url('/admin/field');
}

/** آیا این کاربر اختیار مدیریتی (سراسری یا فقط روی رویدادهای خودش) دارد؟ */
function has_manage_role($me) {
    return in_array($me['role'], ['admin', 'manager'], true);
}

/**
 * رویدادهایی که کاربر به آن‌ها دسترسی دارد
 *
 * همه رویدادها فقط برای نصابی باز است که مدیر گزینه «همه رویدادها» را برایش روشن کرده باشد.
 *
 * @return array|null فهرست شناسه‌ها، یا null یعنی همه
 */
function accessible_event_ids($pdo, $me) {
    static $cache = [];
    if ($me['role'] === 'admin') {
        return null;
    }
    $uid = (int)$me['id'];
    if (!isset($cache[$uid])) {
        $cache[$uid] = array_map('intval', array_column(db_all($pdo, 'SELECT event_id FROM event_access WHERE user_id = :u', ['u' => $uid]), 'event_id'));
    }
    return ($me['role'] === 'placer' && !empty($me['all_events'])) ? null : $cache[$uid];
}

function can_access_event($pdo, $me, $eventId) {
    $ids = accessible_event_ids($pdo, $me);
    return $ids === null || in_array((int)$eventId, $ids, true);
}

/** محل برگزاری فقط وقتی دیده می‌شود که یکی از رویدادهای در دسترس کاربر در آن باشد */
function can_access_venue($pdo, $me, $venueId) {
    $ids = accessible_event_ids($pdo, $me);
    if ($ids === null) {
        return true;
    }
    foreach (db_all($pdo, 'SELECT id FROM events WHERE venue_id = :v', ['v' => (int)$venueId]) as $ev) {
        if (in_array((int)$ev['id'], $ids, true)) {
            return true;
        }
    }
    return false;
}

/**
 * محافظت از مسیرهای مشترک کادر برگزاری (مدیر و نصاب)
 */
function require_staff($pdo, $allowPendingPasswordChange = false) {
    if (!is_admin_logged_in()) {
        if (is_fetch_request()) {
            json_response(['error' => 'از حساب خود خارج شده‌اید. در یک برگه دیگر وارد شوید، سپس همین‌جا دوباره دکمه ثبت را بزنید تا عکس‌ها از دست نروند.'], 401);
        }
        redirect_to(path_url('/admin/login'));
    }
    $user = current_user($pdo);
    if (!$allowPendingPasswordChange && admin_must_change_password()) {
        flash_set('warning', 'برای امنیت سامانه، ابتدا رمز عبور خود را تغییر دهید.', 'warning');
        redirect_to(path_url('/admin/password'));
    }
    return $user;
}

/**
 * محافظت از مسیرهای ادمین
 */
function require_admin($allowPendingPasswordChange = false) {
    if (!is_admin_logged_in()) {
        redirect_to(path_url('/admin/login'));
    }
    if (!$allowPendingPasswordChange && admin_must_change_password()) {
        flash_set('warning', 'برای امنیت سامانه، ابتدا رمز عبور خود را تغییر دهید.', 'warning');
        redirect_to(path_url('/admin/password'));
    }
    // نصاب‌ها به بخش‌های مدیریتی (امتیازها، تنظیمات، کاربران) دسترسی ندارند
    if (!is_admin_role()) {
        flash_set('warning', 'این بخش فقط برای مدیران در دسترس است.', 'warning');
        redirect_to(staff_home_url());
    }
}

/**
 * آیا ادمین باید پیش از ادامه کار رمز عبور خود را تغییر دهد؟
 */
function admin_must_change_password() {
    return !empty($_SESSION['admin_must_change_password']);
}

/* ==========================================================================
   دستگاه آشنا: مرورگری که قبلاً با همین حساب وارد شده است.
   محدودیت ورود این دستگاه‌ها جدا حساب می‌شود تا کسی روی همان وای‌فای نتواند با
   رمزهای اشتباه عمدی، ورود مدیر را در حین مسابقه قفل کند.
   ========================================================================== */

function known_device_signature($pdo, $userId, $nonce) {
    return hash_hmac('sha256', 'known-device|' . (int)$userId . '|' . $nonce, app_secret($pdo));
}

/**
 * شناسه دستگاه آشنا برای این کاربر یا null
 */
function known_device_nonce($pdo, $userId) {
    if (!$userId || empty($_COOKIE['nfc_known']) || !preg_match('/^([0-9a-f]{32})\.([0-9a-f]{64})$/', $_COOKIE['nfc_known'], $m)) {
        return null;
    }
    return hash_equals(known_device_signature($pdo, $userId, $m[1]), $m[2]) ? $m[1] : null;
}

/**
 * احراز هویت و ورود ادمین با کنترل Rate Limit
 *
 * @param PDO $pdo
 * @param string $username
 * @param string $password
 * @return array [success => bool, message => string]
 */
function admin_login($pdo, $username, $password) {
    $ip = get_client_ip();
    $username = strtolower(trim($username));
    $admin = db_one($pdo, 'SELECT id, username, display_name, role, is_active, password_hash, must_change_password, totp_secret FROM admins WHERE username = :username LIMIT 1', ['username' => $username]);

    // سقف‌ها در ۱۵ دقیقه: [نوع، کلید، حداکثر تلاش ناموفق]
    $nonce = $admin ? known_device_nonce($pdo, (int)$admin['id']) : null;
    $limits = $nonce !== null
        ? [['login_device', $nonce, 10]]
        : [
            ['admin_login', $ip . '|' . $username, 5],
            ['login_ip', $ip, 25],          // امتحان نام‌های کاربری مختلف از یک شبکه
            ['login_user', $username, 100], // حمله به یک حساب از شبکه‌های مختلف
        ];
    foreach ($limits as $l) {
        if (!check_rate_limit($pdo, $l[0], $l[1], $l[2], 900)) {
            return [
                'success' => false,
                'message' => 'تعداد دفعات تلاش ناموفق بیش از حد مجاز است. لطفاً ۱۵ دقیقه دیگر تلاش کنید.',
            ];
        }
    }

    // برای نام کاربری ناموجود هم به همان اندازه زمان صرف می‌شود تا وجود حساب لو نرود
    if ($admin) {
        $ok = password_verify($password, $admin['password_hash']);
    } else {
        password_verify($password, (string)db_val($pdo, 'SELECT password_hash FROM admins ORDER BY id LIMIT 1'));
        $ok = false;
    }

    if (!$ok) {
        foreach ($limits as $l) {
            record_rate_limit($pdo, $l[0], $l[1]);
        }
        audit_login($pdo, $admin, 'ورود ناموفق: رمز یا نام کاربری اشتباه بود.');
        return [
            'success' => false,
            'message' => 'نام کاربری یا رمز عبور اشتباه است.',
        ];
    }
    if ((int)$admin['is_active'] !== 1) {
        return [
            'success' => false,
            'message' => 'حساب کاربری شما غیرفعال است. با مدیر رویداد تماس بگیرید.',
        ];
    }

    if (password_needs_rehash($admin['password_hash'], PASSWORD_DEFAULT)) {
        $admin['password_hash'] = password_hash($password, PASSWORD_DEFAULT);
        db_run($pdo, 'UPDATE admins SET password_hash = :h WHERE id = :id', ['h' => $admin['password_hash'], 'id' => (int)$admin['id']]);
    }
    // رمز پیش‌فرض نسخه‌های قدیمی عمومی شده است؛ تغییر آن اجباری است
    if ($password === 'admin1234' && (int)$admin['must_change_password'] !== 1) {
        db_run($pdo, 'UPDATE admins SET must_change_password = 1 WHERE id = :id', ['id' => (int)$admin['id']]);
        $admin['must_change_password'] = 1;
    }

    // تأیید دومرحله‌ای: تا وارد شدن کد دوم، هیچ دسترسی‌ای داده نمی‌شود
    if (!empty($admin['totp_secret']) && !tfa_reset_by_file($pdo, $admin['id'])) {
        session_regenerate_id(true);
        $_SESSION['tfa_pending'] = ['id' => (int)$admin['id'], 'sig' => password_signature($admin['password_hash']), 'at' => time()];
        return ['success' => true, 'message' => '', 'next' => path_url('/admin/login/code')];
    }
    complete_login($pdo, $admin);
    return ['success' => true, 'message' => 'ورود با موفقیت انجام شد.', 'next' => staff_home_url()];
}

/** پایان موفق ورود: ساخت نشست، به خاطر سپردن دستگاه و آدرس سایت */
function complete_login($pdo, $admin) {
    $nonce = known_device_nonce($pdo, (int)$admin['id']);
    session_regenerate_id(true);
    $_SESSION['admin_logged_in'] = true;
    $_SESSION['admin_id'] = (int)$admin['id'];
    $_SESSION['admin_username'] = $admin['display_name'] ?: $admin['username'];
    $_SESSION['admin_role'] = array_key_exists($admin['role'], staff_roles()) ? $admin['role'] : 'placer';
    $_SESSION['admin_last_activity'] = time();
    $_SESSION['admin_pwd_sig'] = password_signature($admin['password_hash']);
    $_SESSION['admin_must_change_password'] = ((int)$admin['must_change_password'] === 1);

    if ($nonce === null) {
        $nonce = bin2hex(random_bytes(16));
        set_app_cookie('nfc_known', $nonce . '.' . known_device_signature($pdo, (int)$admin['id'], $nonce), time() + 180 * 86400);
    }
    remember_https($pdo);
    remember_site_origin($pdo);
    audit_login($pdo, $admin, 'وارد پنل شد.');
}

/* ==========================================================================
   انتقال خودکار به HTTPS
   حالت auto (پیش‌فرض): پس از اینکه مدیر یک بار با HTTPS وارد شد (یعنی گواهی کار می‌کند)،
   بازدیدهای HTTP همان دامنه به HTTPS منتقل می‌شوند. با FORCE_HTTPS در config.php می‌توان
   آن را همیشه روشن (true) یا خاموش (false) کرد.
   ========================================================================== */

function request_host() {
    return isset($_SERVER['HTTP_HOST']) ? strtolower(preg_replace('/[^A-Za-z0-9.\-:\[\]]/', '', $_SERVER['HTTP_HOST'])) : '';
}

function remember_https($pdo) {
    $host = request_host();
    if (is_ssl() && $host !== '' && app_meta_get($pdo, 'https_host') !== $host) {
        app_meta_set($pdo, 'https_host', $host);
    }
}

function enforce_https($pdo) {
    $mode = defined('FORCE_HTTPS') ? FORCE_HTTPS : 'auto';
    if ($mode === false || is_ssl() || !in_array($_SERVER['REQUEST_METHOD'], ['GET', 'HEAD'], true)) {
        return;
    }
    $host = request_host();
    if ($host === '' || ($mode !== true && app_meta_get($pdo, 'https_host') !== $host)) {
        return;
    }
    header('Location: https://' . $host . $_SERVER['REQUEST_URI'], true, 302);
    exit;
}

/**
 * خروج ادمین
 */
function admin_logout() {
    $_SESSION = [];
    if (ini_get('session.use_cookies')) {
        $params = session_get_cookie_params();
        setcookie(session_name(), '', time() - 42000,
            $params['path'], $params['domain'],
            $params['secure'], $params['httponly']
        );
    }
    session_destroy();
}

/**
 * تغییر رمز عبور ادمین
 */
function admin_change_password($pdo, $adminId, $currentPassword, $newPassword) {
    // جلوی حدس زدن رمز فعلی از روی یک نشست باز
    if (!check_rate_limit($pdo, 'pwd_change', (int)$adminId, 10, 900)) {
        return [
            'success' => false,
            'message' => 'تعداد تلاش‌های ناموفق بیش از حد مجاز است. لطفاً ۱۵ دقیقه دیگر تلاش کنید.',
        ];
    }
    $admin = db_one($pdo, 'SELECT id, username, password_hash FROM admins WHERE id = :id LIMIT 1', ['id' => (int)$adminId]);

    if (!$admin || !password_verify($currentPassword, $admin['password_hash'])) {
        record_rate_limit($pdo, 'pwd_change', (int)$adminId);
        return [
            'success' => false,
            'message' => 'رمز عبور فعلی نادرست است.',
        ];
    }

    if (hash_equals((string)$currentPassword, (string)$newPassword) || $newPassword === 'admin1234') {
        return [
            'success' => false,
            'message' => 'رمز عبور جدید باید با رمز فعلی و رمز پیش‌فرض متفاوت باشد.',
        ];
    }

    $problem = password_problem($newPassword, $admin['username']);
    if ($problem !== null) {
        return ['success' => false, 'message' => $problem];
    }

    $newHash = password_hash($newPassword, PASSWORD_DEFAULT);
    db_run($pdo, 'UPDATE admins SET password_hash = :hash, must_change_password = 0 WHERE id = :id', ['hash' => $newHash, 'id' => (int)$adminId]);
    $_SESSION['admin_must_change_password'] = false;
    $_SESSION['admin_pwd_sig'] = password_signature($newHash);
    session_regenerate_id(true);
    if ($admin['username'] === 'admin' && is_file(initial_password_file())) {
        @unlink(initial_password_file());
    }

    return [
        'success' => true,
        'message' => 'رمز عبور با موفقیت به‌روزرسانی شد. اگر روی دستگاه‌های دیگری وارد شده بودید، باید دوباره با رمز جدید وارد شوید.',
    ];
}
