<?php
/**
 * NFC Event Tag Scoring - CSRF Protection
 */

if (!defined('APP_INIT')) {
    die('دسترسی مستقیم مجاز نیست.');
}

/**
 * دریافت یا ایجاد توکن امن CSRF برای نشست جاری
 */
function csrf_token() {
    if (session_status() === PHP_SESSION_NONE) {
        session_start();
    }
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

/**
 * خروجی تگ اینپوت مخفی برای فرم‌های HTML
 */
function csrf_field() {
    $token = csrf_token();
    return '<input type="hidden" name="csrf_token" value="' . e($token) . '">';
}

/**
 * اعتبارسنجی توکن ارسالی در درخواست‌های POST
 */
function csrf_verify($token = null) {
    if (session_status() === PHP_SESSION_NONE) {
        session_start();
    }
    if ($token === null) {
        $token = isset($_POST['csrf_token']) ? $_POST['csrf_token'] : '';
    }
    if (empty($_SESSION['csrf_token']) || !is_string($token) || $token === '') {
        return false;
    }
    return hash_equals($_SESSION['csrf_token'], $token);
}

/**
 * صفحه‌ای که فرمِ یک آدرس POST روی آن قرار دارد.
 *
 * آدرس‌های عملیات (مثل /admin/events/create) صفحه ندارند و باز کردن آن‌ها ۴۰۴ می‌دهد؛
 * پس از منقضی شدن فرم باید کاربر به صفحه خود فرم برگردد.
 */
function form_page_url() {
    $path = isset($_SERVER['REQUEST_URI']) ? (string)parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH) : '';
    $base = path_url('');
    $sub = ltrim(($base !== '' && strpos($path, $base . '/') === 0) ? substr($path, strlen($base)) : $path, '/');

    $tabs = ['colors' => 'colors', 'teams' => 'teams', 'devices' => 'teams', 'tags' => 'tags', 'claims' => 'leaderboard',
        'reset-claims' => 'leaderboard', 'settings' => 'settings', 'board' => 'settings', 'backups' => 'export', 'schedule' => 'settings', 'game' => 'settings'];
    if (preg_match('#^admin/events/(\d+)(?:/([a-z-]+))?#', $sub, $m)) {
        if (isset($m[2]) && in_array($m[2], ['delete', 'duplicate', 'save-template'], true)) {
            return path_url('/admin/events');
        }
        if (isset($m[2]) && in_array($m[2], ['time', 'adjust', 'live'], true)) {
            return path_url('/admin/events/' . $m[1] . '/live');
        }
        return path_url('/admin/events/' . $m[1]) . (isset($m[2], $tabs[$m[2]]) ? '?tab=' . $tabs[$m[2]] : '');
    }
    if (preg_match('#^(admin/venues/\d+/floors/\d+/plan)#', $sub, $m)
        || preg_match('#^(admin/venues/\d+)#', $sub, $m)
        || preg_match('#^(admin/client/\d+)#', $sub, $m)
        || preg_match('#^(start/[A-Za-z0-9_-]{22})#', $sub, $m)
        || preg_match('#^(admin/field/tag/\d+)#', $sub, $m)
        || preg_match('#^(admin/field/event/\d+/team)#', $sub, $m)
        || preg_match('#^(admin/field/event/\d+)#', $sub, $m)
        || preg_match('#^(admin/(?:login|password|events|venues|users|field))(?:/|$)#', $sub, $m)
        || preg_match('#^([A-Za-z0-9_-]{22})$#', $sub, $m)) {
        return path_url('/' . $m[1]);
    }
    return is_admin_logged_in() ? staff_home_url() : path_url('/admin/login');
}

/**
 * بررسی اجباری توکن CSRF و توقف اجرای اسکریپت در صورت نامعتبر بودن
 */
function require_csrf() {
    if (csrf_verify()) {
        return;
    }
    $back = form_page_url();

    // وقتی حجم ارسال از post_max_size بیشتر باشد، PHP کل فرم (از جمله توکن) را دور می‌ریزد
    $length = isset($_SERVER['CONTENT_LENGTH']) ? (int)$_SERVER['CONTENT_LENGTH'] : 0;
    $postMax = ini_bytes('post_max_size');
    if (empty($_POST) && $postMax > 0 && $length > $postMax) {
        show_message_page(413, 'حجم فایل بیش از حد مجاز است',
            'حجم اطلاعات ارسالی (' . fa_mb($length) . ' مگابایت) از سقف مجاز این سرور (' . fa_mb($postMax) . ' مگابایت) بیشتر است و چیزی ذخیره نشد. فایل کوچک‌تری انتخاب کنید.',
            'image', $back, 'بازگشت به فرم');
    }
    if (empty($_COOKIE[session_name()])) {
        show_message_page(403, 'کوکی مرورگر بسته است',
            'برای کار با این صفحه، کوکی‌های مرورگر باید فعال باشند. کوکی را برای این سایت فعال کنید (یا از مرورگر دیگری استفاده کنید) و دوباره تلاش کنید.',
            'info', $back, 'باز کردن دوباره صفحه');
    }
    if (is_fetch_request()) {
        json_response(['error' => 'این صفحه مدت زیادی باز مانده بود. دوباره دکمه ثبت را بزنید (عکس‌ها هنوز انتخاب‌شده هستند).', 'csrf' => csrf_token()], 403);
    }
    // معمولاً به دلیل باز ماندن طولانی صفحه و منقضی شدن نشست رخ می‌دهد
    show_message_page(403, 'صفحه منقضی شده است',
        'این صفحه مدت زیادی باز مانده بود و اعتبار فرم آن به پایان رسیده است. لطفاً صفحه را دوباره باز کرده و عملیات را تکرار کنید.',
        'clock', $back, 'باز کردن دوباره صفحه');
}
