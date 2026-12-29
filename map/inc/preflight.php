<?php
/**
 * NFC Event Tag Scoring - بررسی هاست
 * پیش‌نیازهای لازم (پیش از اجرای برنامه) و گزارش کامل برای صفحه «بررسی هاست» در پنل.
 * این فایل پیش از بقیه بارگذاری می‌شود و باید در نسخه‌های قدیمی PHP هم بدون خطا اجرا شود.
 */
if (!defined('APP_INIT')) {
    die('دسترسی مستقیم مجاز نیست.');
}

/**
 * صفحه راهنمای راه‌اندازی، به زبان ساده و بدون نیاز به بقیه برنامه
 */
function setup_problem_page($title, $steps) {
    if (!headers_sent()) {
        http_response_code(503);
        header('Content-Type: text/html; charset=UTF-8');
        header('Cache-Control: no-store');
        header('Retry-After: 300');
    }
    echo '<!DOCTYPE html><html lang="fa" dir="rtl"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1"><meta name="robots" content="noindex"><title>راه‌اندازی کامل نشده است</title>'
        . '<style>body{font:16px/1.9 Tahoma,sans-serif;background:#f5f3ff;color:#1e1b3a;margin:0;padding:1rem}main{max-width:620px;margin:2rem auto;background:#fff;border:1px solid #ddd6fe;border-radius:14px;padding:1.5rem}h1{font-size:1.25rem;margin:0 0 .5rem;color:#b91c1c}li{margin:.4rem 0}code{direction:ltr;unicode-bidi:isolate;background:#f1f5f9;padding:0 .3rem;border-radius:4px}</style></head><body><main>'
        . '<h1>' . htmlspecialchars($title, ENT_QUOTES, 'UTF-8') . '</h1><p>برنامه درست آپلود شده، اما هاست یک تنظیم کم دارد:</p><ol>';
    foreach ($steps as $s) {
        // متن مرحله‌ها ثابت است و فقط <code> و <b> دارد
        echo '<li>' . $s . '</li>';
    }
    echo '</ol><p>بعد از انجام مراحل، همین صفحه را دوباره باز کنید.</p></main></body></html>';
    exit;
}

/**
 * پیش‌نیازهایی که برنامه بدون آن‌ها اصلاً اجرا نمی‌شود
 */
function preflight_check() {
    $selectPhp = 'در cPanel بخش <b>Select PHP Version</b> یا <b>MultiPHP Manager</b> را باز کنید.';
    if (version_compare(PHP_VERSION, '7.4.0', '<')) {
        setup_problem_page('نسخه PHP هاست قدیمی است (' . PHP_VERSION . ')', [
            $selectPhp,
            'نسخه <code>8.3</code> (یا هر نسخه از <code>7.4</code> به بالا) را برای این دامنه انتخاب و ذخیره کنید.',
        ]);
    }
    $mysql = defined('DB_DRIVER') && DB_DRIVER === 'mysql';
    $need = [$mysql ? 'pdo_mysql' : 'pdo_sqlite', 'json', 'session', 'ctype'];
    $missing = [];
    foreach ($need as $ext) {
        if (!extension_loaded($ext)) {
            $missing[] = '<code>' . $ext . '</code>';
        }
    }
    if ($missing) {
        setup_problem_page('یک افزونه PHP روی هاست خاموش است', [
            'در cPanel بخش <b>Select PHP Version</b> و زبانه <b>Extensions</b> را باز کنید.',
            'این مورد را تیک بزنید: ' . implode('، ', $missing),
            'اگر چنین بخشی ندارید، همین متن را برای پشتیبانی هاست بفرستید تا فعالش کنند.',
        ]);
    }
}

/**
 * گزارش کامل وضعیت هاست برای مدیر
 * @return array هر مورد: [state => ok|warn|bad, title, detail]
 */
function host_health_report($pdo) {
    $r = [];
    $add = function ($state, $title, $detail) use (&$r) {
        $r[] = ['state' => $state, 'title' => $title, 'detail' => $detail];
    };

    $add(version_compare(PHP_VERSION, '7.4.0', '>=') ? 'ok' : 'bad', 'نسخه PHP', PHP_VERSION);
    $add('ok', 'پایگاه‌داده', db_is_mysql($pdo) ? 'MySQL / MariaDB؛ متصل است.' : 'SQLite؛ متصل است و به تنظیم دستی نیاز ندارد.');

    $https = is_ssl();
    $add($https ? 'ok' : 'bad', 'اتصال امن (HTTPS)', $https
        ? 'این صفحه با https باز شده است.'
        : 'این صفحه با http باز شده است. در cPanel بخش SSL/TLS Status گواهی را فعال کنید و سپس پنل را با https:// باز کنید. تا آن زمان تگ‌ها را رایت نکنید، چون لینک آن‌ها http می‌شود.');

    $link = url('/');
    $add(strpos($link, 'https://') === 0 ? 'ok' : 'warn', 'شروع لینک تگ‌ها', $link . ' — لینک همه تگ‌ها و QRها با همین آدرس ساخته می‌شود. اگر آدرس نهایی سایت نیست، پنل را از آدرس درست باز کنید.');

    $root = dirname(__DIR__);
    foreach (['data' => 'اطلاعات برنامه', 'assets/uploads' => 'لوگوها'] as $dir => $what) {
        $ok = is_dir($root . '/' . $dir) && is_writable($root . '/' . $dir);
        $add($ok ? 'ok' : 'bad', 'ذخیره ' . $what, $ok ? 'پوشه ' . $dir . ' قابل نوشتن است.' : 'برنامه نمی‌تواند در پوشه ' . $dir . ' بنویسد. در File Manager روی این پوشه راست‌کلیک کنید، Change Permissions را بزنید و عدد 755 (و اگر نشد 775) را بگذارید.');
    }

    $gd = function_exists('imagecreatetruecolor');
    $add($gd ? 'ok' : 'warn', 'پردازش عکس', $gd ? 'افزونه gd روشن است.' : 'افزونه gd خاموش است؛ عکس‌ها کوچک نمی‌شوند. در Select PHP Version، زبانه Extensions، آن را تیک بزنید.');

    $limit = upload_limit(PLAN_MAX_MB);
    $enough = $limit >= PLAN_MAX_MB * 1024 * 1024;
    $add($enough ? 'ok' : 'warn', 'سقف حجم آپلود', $enough ? 'کافی است.' : 'هاست فقط تا ' . fa_mb($limit) . ' مگابایت اجازه می‌دهد. اگر تازه نصب کرده‌اید ۵ دقیقه صبر کنید؛ در غیر این صورت در MultiPHP INI Editor مقدار upload_max_filesize را 16M و post_max_size را 40M بگذارید.');

    $add('ok', 'ساعت برنامه', format_jalali(gmdate('Y-m-d H:i:s')) . ' — باید با ساعت فعلی شما یکی باشد.');

    if (is_file(initial_password_file())) {
        $add('warn', 'رمز اولیه', 'فایل رمز اولیه هنوز روی هاست است. رمز حساب admin را عوض کنید تا پاک شود.');
    }
    return $r;
}
