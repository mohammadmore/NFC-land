<?php
/**
 * NFC Event Tag Scoring - Front Controller & Router
 */

define('APP_INIT', true);

// اصلاح و تنظیم خودکار دسترسی پوشه‌ها (755) و فایل‌ها (644) به صورت سیستمی در اولین اجرا
if (!file_exists(__DIR__ . '/data/.perms_fixed')) {
    if (!is_dir(__DIR__ . '/data')) {
        @mkdir(__DIR__ . '/data', 0755, true);
    }
    @chmod(__DIR__, 0755);
    // پوشه data فقط در صورت نیاز (هاست‌های mod_php) دسترسی نوشتن بازتر می‌گیرد
    if (!is_writable(__DIR__ . '/data')) {
        @chmod(__DIR__ . '/data', 0775);
        clearstatcache();
        if (!is_writable(__DIR__ . '/data')) {
            @chmod(__DIR__ . '/data', 0777);
        }
    }
    @chmod(__DIR__ . '/inc', 0755);
    @chmod(__DIR__ . '/views', 0755);
    @chmod(__DIR__ . '/assets', 0755);
    @chmod(__DIR__ . '/assets/fonts', 0755);
    if (!is_dir(__DIR__ . '/assets/uploads')) {
        @mkdir(__DIR__ . '/assets/uploads', 0755, true);
    }
    @chmod(__DIR__ . '/assets/uploads', 0755);

    $foldersToFix = [__DIR__, __DIR__ . '/inc', __DIR__ . '/views', __DIR__ . '/assets', __DIR__ . '/assets/fonts', __DIR__ . '/assets/uploads'];
    foreach ($foldersToFix as $fDir) {
        $filesInDir = @glob($fDir . '/*.*');
        if (is_array($filesInDir)) {
            foreach ($filesInDir as $f) {
                @chmod($f, 0644);
            }
        }
    }
    @file_put_contents(__DIR__ . '/data/.perms_fixed', '1');
}

// بارگذاری خودکار فایل تنظیمات (در صورت نبودن، از روی نمونه ساخته می‌شود)
$configFile = __DIR__ . '/inc/config.php';
if (!file_exists($configFile)) {
    $sampleFile = __DIR__ . '/inc/config.sample.php';
    if (file_exists($sampleFile)) {
        @copy($sampleFile, $configFile);
    }
}

if (file_exists($configFile)) {
    require_once $configFile;
} elseif (file_exists(__DIR__ . '/inc/config.sample.php')) {
    require_once __DIR__ . '/inc/config.sample.php';
}

// اگر هاست پیش‌نیازی کم داشته باشد، به جای صفحه سفید راهنمای ساده نمایش داده می‌شود
require_once __DIR__ . '/inc/preflight.php';
preflight_check();

// تنظیمات گزارش خطا و مدیریت خطاهای پیش‌بینی‌نشده
if (defined('APP_DEBUG') && APP_DEBUG) {
    error_reporting(E_ALL);
    ini_set('display_errors', '1');
} else {
    error_reporting(E_ALL);
    ini_set('display_errors', '0');
    ini_set('log_errors', '1');
}

// جلوگیری از نمایش صفحه خطای خام HTTP 500 آپاچی
set_exception_handler(function($e) {
    error_log('Application Exception: ' . $e->getMessage() . ' in ' . $e->getFile() . ':' . $e->getLine());
    if (!headers_sent()) {
        http_response_code(500);
    }
    if (function_exists('is_fetch_request') && is_fetch_request()) {
        json_response(['error' => 'خطایی در سرور رخ داد و تغییرات ذخیره نشد. دوباره تلاش کنید.'], 500);
    }
    // پس از خطای یک فرم، لینک به صفحه خود فرم برمی‌گردد (آدرس فرم با GET باز نمی‌شود)
    $retryUrl = $_SERVER['REQUEST_METHOD'] === 'POST' && function_exists('form_page_url') ? form_page_url() : $_SERVER['REQUEST_URI'];
    ?>
    <!DOCTYPE html>
    <html lang="fa" dir="rtl">
    <head>
        <meta charset="UTF-8">
        <meta name="viewport" content="width=device-width, initial-scale=1.0">
        <title>خطا در پردازش اطلاعات</title>
        <style>
            body { font-family: Tahoma, Vazirmatn, sans-serif; background: #f8fafc; color: #0f172a; padding: 2rem; direction: rtl; text-align: right; }
            .box { max-width: 650px; margin: 3rem auto; background: #fff; padding: 2rem; border-radius: 12px; border: 1px solid #e2e8f0; box-shadow: 0 10px 15px -3px rgba(0,0,0,0.1); }
            h2 { color: #dc2626; margin-top: 0; font-size: 1.3rem; }
            p { line-height: 1.7; margin-bottom: 1rem; }
            .details { background: #fef2f2; border: 1px solid #fecaca; color: #991b1b; padding: 1rem; border-radius: 8px; font-family: monospace; direction: ltr; text-align: left; margin: 1rem 0; word-break: break-all; }
            .btn { display: inline-block; background: #2563eb; color: #fff; padding: 0.6rem 1.25rem; border-radius: 6px; text-decoration: none; font-weight: bold; margin-top: 1rem; }
            .btn:hover { background: #1d4ed8; }
        </style>
    </head>
    <body>
        <div class="box">
            <h2>⚠️ خطایی در پردازش اطلاعات رخ داد</h2>
            <p>درخواست شما انجام نشد. چند لحظه دیگر دوباره تلاش کنید؛ اگر خطا تکرار شد به برگزارکننده خبر دهید (جزئیات در گزارش خطای هاست ثبت شده است).</p>
            <?php if (defined('APP_DEBUG') && APP_DEBUG): ?>
                <div class="details"><?= htmlspecialchars($e->getMessage(), ENT_QUOTES, 'UTF-8') ?></div>
            <?php endif; ?>
            <a href="<?= htmlspecialchars($retryUrl, ENT_QUOTES, 'UTF-8') ?>" class="btn">تلاش دوباره</a>
        </div>
    </body>
    </html>
    <?php
    exit;
});

// بارگذاری ماژول‌های اصلی
require_once __DIR__ . '/inc/db.php';
require_once __DIR__ . '/inc/helpers.php';
require_once __DIR__ . '/inc/jalali.php';
require_once __DIR__ . '/inc/csrf.php';
require_once __DIR__ . '/inc/security.php';
require_once __DIR__ . '/inc/icons.php';
require_once __DIR__ . '/inc/auth.php';
require_once __DIR__ . '/inc/scan.php';
require_once __DIR__ . '/inc/admin.php';
require_once __DIR__ . '/inc/export.php';
require_once __DIR__ . '/inc/quotes.php';
require_once __DIR__ . '/inc/users.php';
require_once __DIR__ . '/inc/images.php';
require_once __DIR__ . '/inc/venues.php';
require_once __DIR__ . '/inc/field.php';
require_once __DIR__ . '/inc/lang.php';
require_once __DIR__ . '/inc/game.php';
require_once __DIR__ . '/inc/portal.php';

// ارسال هدرهای امنیتی برای تمام پاسخ‌ها
send_security_headers();

// هر فیلد ورودی فقط شکل مورد انتظار خود را دارد (رشته یا آرایه)
normalize_request_input();

// راه‌اندازی نشست امن
init_session();

// دریافت اتصال پایگاه‌داده
$pdo = get_db();

// انتقال به HTTPS (در صورت فعال بودن گواهی روی دامنه)
enforce_https($pdo);
send_hsts($pdo);

// استخراج مسیر درخواستی (Path) متناسب با BASE_PATH
$requestUri = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
$basePath = defined('BASE_PATH') ? trim(BASE_PATH, '/') : 'map';

// حذف BASE_PATH از ابتدای مسیر درخواستی (فقط اگر دقیقاً یک بخش کامل از مسیر باشد)
$uri = trim((string)$requestUri, '/');
if ($basePath !== '' && ($uri === $basePath || strpos($uri, $basePath . '/') === 0)) {
    $uri = trim(substr($uri, strlen($basePath)), '/');
}

// مسیر خالی: /map/ بدون کد -> ورود به پنل
if ($uri === '') {
    redirect_to(path_url('/admin/login'));
}

// صفحه شروع، تیم من و حالت بدون اینترنت
handle_public_routes($pdo, $uri);

// ==============================================================================
// لیدربورد عمومی (/board/<token>) - فقط در صورت فعال بودن توسط ادمین
// ==============================================================================
if (preg_match('#^board/([A-Za-z0-9_-]{22})(/data|/display)?$#', $uri, $bMatch)) {
    $bStmt = $pdo->prepare('SELECT * FROM events WHERE board_token = :t LIMIT 1');
    $bStmt->execute(['t' => $bMatch[1]]);
    $bEvent = $bStmt->fetch();
    $bStmt->closeCursor();
    if (!$bEvent || (int)$bEvent['public_board'] !== 1 || !hash_equals((string)$bEvent['board_token'], $bMatch[1])) {
        show_404();
    }
    use_event_language($bEvent);
    $board = get_public_leaderboard($pdo, (int)$bEvent['id']);
    $bSub = isset($bMatch[2]) ? $bMatch[2] : '';
    if ($bSub === '/display') {
        render_view('display', ['page_title' => $bEvent['name'], 'event' => $bEvent], null);
        exit;
    }
    if ($bSub === '/data') {
        $out = [];
        foreach ($board as $row) {
            $out[] = [
                'rank' => $row['rank'],
                'rank_fa' => num_l($row['rank']),
                'points' => $row['points'],
                'team' => $row['team'],
                'points_fa' => num_l($row['points']),
                'tags_fa' => num_l($row['tags']),
                'medal' => $row['medal'],
            ];
        }
        list($jd, $jt) = get_jalali_date_time_parts(gmdate('Y-m-d H:i:s'));
        json_response(['success' => true, 'rows' => $out, 'updated_fa' => num_l($jt), 'phase' => event_phase($bEvent), 'now' => time(),
            'starts' => utc_ts($bEvent['starts_at']), 'ends' => utc_ts($bEvent['ends_at'])]);
    }
    render_view('board', [
        'page_title' => t('جدول رده‌بندی') . ' - ' . $bEvent['name'],
        'board_event' => $bEvent,
        'board' => $board,
    ]);
    exit;
}

// ==============================================================================
// مسیرهای پنل مدیریت (/admin/...)
// ==============================================================================
if ($uri === 'admin' || strpos($uri, 'admin/') === 0) {
    $adminPath = trim(substr($uri, 5), '/'); // پس از 'admin'

    // ۱. صفحه ورود (/admin/login)
    if ($adminPath === 'login') {
        if (is_admin_logged_in()) {
            current_user($pdo);
            redirect_to(staff_home_url());
        }

        $loginError = '';
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            require_csrf();
            $username = isset($_POST['username']) ? trim($_POST['username']) : '';
            $password = isset($_POST['password']) ? $_POST['password'] : '';
            $loginRes = admin_login($pdo, $username, $password);
            if ($loginRes['success']) {
                redirect_to($loginRes['next']);
            } else {
                $loginError = $loginRes['message'];
            }
        }

        render_view('admin_login', [
            'page_title' => 'ورود به پنل مدیریت',
            'login_error' => $loginError,
            'username' => isset($_POST['username']) ? $_POST['username'] : '',
            // مسیر رمز اولیه فقط تا پیش از اولین ورود نمایش داده می‌شود (خود رمز هرگز)
            'initial_password_pending' => is_file(initial_password_file()),
        ]);
        exit;
    }

    if ($adminPath === 'login/code') {
        handle_tfa_login($pdo);
    }

    // ۲. خروج (/admin/logout)
    // فقط با دکمه خروج (POST): وگرنه یک لینک یا تصویر در سایت دیگر می‌توانست کاربر را خارج کند
    if ($adminPath === 'logout') {
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            require_csrf();
            admin_logout();
        }
        redirect_to(path_url('/admin/login'));
    }

    // از اینجا به بعد تمام بخش‌ها نیازمند لاگین کادر برگزاری (مدیر یا نصاب) هستند
    // (صفحه تغییر رمز حتی در حالت «تغییر رمز اجباری» قابل دسترسی است)
    $me = require_staff($pdo, $adminPath === 'password');
    // کارهای روی تگ تاریخچه جداگانه خود را دارند
    $GLOBALS['audit_on'] = strpos($adminPath, 'field/tag/') !== 0 && $adminPath !== 'field/mode' && strpos($adminPath, 'password') !== 0;
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        offline_op_begin($pdo);
    }

    // ریدایرکت /admin به صفحه شروع نقش کاربر
    if ($adminPath === '') {
        redirect_to(staff_home_url());
    }

    // ۳. تغییر رمز عبور (/admin/password)
    if ($adminPath === 'password') {
        $pwdError = '';
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            require_csrf();
            $current = isset($_POST['current_password']) ? $_POST['current_password'] : '';
            $new = isset($_POST['new_password']) ? $_POST['new_password'] : '';
            $confirm = isset($_POST['confirm_password']) ? $_POST['confirm_password'] : '';

            if ($new !== $confirm) {
                $pwdError = 'رمز عبور جدید با تکرار آن یکسان نیست.';
            } else {
                $res = admin_change_password($pdo, $_SESSION['admin_id'], $current, $new);
                if ($res['success']) {
                    flash_set('success', $res['message'], 'success');
                    redirect_to(staff_home_url());
                } else {
                    $pwdError = $res['message'];
                }
            }
        }

        render_view('admin_password', [
            'page_title' => 'تغییر رمز عبور',
            'pwd_error' => $pwdError,
            'tfa_on' => !empty(db_val($pdo, 'SELECT totp_secret FROM admins WHERE id = :id', ['id' => (int)$me['id']])),
            'username' => $me['username'],
        ]);
        exit;
    }

    if (preg_match('#^password/2fa/(start|cancel|enable|disable)$#', $adminPath, $tfm)) {
        handle_tfa_settings($pdo, $tfm[1], $me);
    }

    if (preg_match('#^claim-photo/(\d+)$#', $adminPath, $cpm)) {
        serve_claim_photo($pdo, (int)$cpm[1], $me);
    }
    handle_client_routes($pdo, $adminPath, $me);

    // مسیرهای میدانی مشترک مدیر و نصاب (نصب، تأیید، جمع‌آوری)
    if (handle_field_routes($pdo, $adminPath, $me)) {
        exit;
    }

    // مدیر رویداد فقط فهرست و صفحه‌های رویدادهای خودش را می‌بیند؛ بقیه بخش‌ها فقط برای مدیر است
    $managerPath = $me['role'] === 'manager' && ($adminPath === 'events'
        || (preg_match('#^events/(\d+)(?:/(.*))?$#', $adminPath, $mp) && can_access_event($pdo, $me, $mp[1])
            && !in_array(isset($mp[2]) ? $mp[2] : '', ['delete', 'duplicate', 'save-template'], true)));
    if (!$managerPath) {
        require_admin();
    }

    // تاریخچه تغییرات
    if ($adminPath === 'audit') {
        $page = max(1, isset($_GET['page']) ? (int)$_GET['page'] : 1);
        render_view('admin_audit', [
            'page_title' => 'تاریخچه تغییرات',
            'rows' => db_all($pdo, 'SELECT * FROM audit_log ORDER BY id DESC LIMIT 101 OFFSET ' . (($page - 1) * 100)),
            'page' => $page,
        ]);
        exit;
    }

    // مدیریت کاربران و نصاب‌ها (/admin/users)
    if (handle_user_routes($pdo, $adminPath, $me)) {
        exit;
    }

    // مدیریت محل‌های برگزاری، طبقات، بخش‌ها و نقطه‌ها (/admin/venues)
    if (handle_venue_routes($pdo, $adminPath, $me)) {
        exit;
    }

    // دانلود نسخه پشتیبان کل پایگاه‌داده
    if ($adminPath === 'backup' && $_SERVER['REQUEST_METHOD'] === 'POST') {
        require_csrf();
        download_full_backup($pdo, isset($_POST['backup_password']) ? $_POST['backup_password'] : '');
    }

    // وضعیت هاست، برای کسی که برنامه را نصب می‌کند
    if ($adminPath === 'health') {
        render_view('admin_health', ['page_title' => 'بررسی هاست', 'health' => host_health_report($pdo)]);
        exit;
    }

    // ۴. لیست رویدادها (/admin/events)
    if ($adminPath === 'events') {
        $sql = '
            SELECT 
                e.*,
                (SELECT COUNT(*) FROM teams WHERE event_id = e.id) AS teams_count,
                (SELECT COUNT(*) FROM tags WHERE event_id = e.id) AS tags_count
            FROM events e
            ORDER BY e.id DESC
        ';
        $stmt = $pdo->query($sql);
        $events = [];
        $templates = [];
        foreach ($stmt->fetchAll() as $evRow) {
            if (!can_access_event($pdo, $me, $evRow['id'])) {
                continue;
            }
            if ((int)$evRow['is_template'] === 1) {
                $templates[] = $evRow;
            } else {
                $events[] = $evRow;
            }
        }

        render_view('admin_events', [
            'page_title' => 'مدیریت رویدادها',
            'events' => $events,
            'templates' => $templates,
            'is_admin' => $me['role'] === 'admin',
            'is_mysql' => db_is_mysql($pdo),
        ]);
        exit;
    }

    // ۵. ایجاد رویداد جدید (/admin/events/create)
    if ($adminPath === 'events/create' && $_SERVER['REQUEST_METHOD'] === 'POST') {
        require_csrf();
        $name = isset($_POST['name']) ? str_limit_u($_POST['name'], 150) : '';
        $positionsCount = isset($_POST['positions_count']) ? (int)$_POST['positions_count'] : 4;
        if ($positionsCount < 1) $positionsCount = 1;
        if ($positionsCount > 10) $positionsCount = 10;
        $showResult = !empty($_POST['show_result_to_scanner']) ? 1 : 0;
        $isActive = !empty($_POST['is_active']) ? 1 : 0;
        $lockDeviceTeam = !empty($_POST['lock_device_team']) ? 1 : 0;
        $requireTeamPin = !empty($_POST['require_team_pin']) ? 1 : 0;

        if ($name === '') {
            flash_set('error', 'نام رویداد نمی‌تواند خالی باشد.', 'error');
            redirect_to(path_url('/admin/events'));
        }
        $clientName = isset($_POST['client_name']) ? str_limit_u($_POST['client_name'], 100) : '';
        $template = isset($_POST['template']) ? $_POST['template'] : '';

        // ساخت از روی الگوی ذخیره‌شده خود استودیو
        if (preg_match('/^event-(\d+)$/', $template, $tm) && db_val($pdo, 'SELECT id FROM events WHERE id = :id AND is_template = 1', ['id' => (int)$tm[1]]) !== null) {
            $newEventId = duplicate_event($pdo, (int)$tm[1], $name, false);
            if (!$newEventId) {
                flash_set('error', 'ساخت رویداد از روی الگو انجام نشد.', 'error');
                redirect_to(path_url('/admin/events'));
            }
            db_run($pdo, 'UPDATE events SET is_active = :a, client_name = :c, lock_device_team = :l, require_team_pin = :p WHERE id = :id', ['a' => $isActive, 'c' => $clientName !== '' ? $clientName : null, 'l' => $lockDeviceTeam, 'p' => $requireTeamPin, 'id' => $newEventId]);
            flash_set('success', 'رویداد «' . $name . '» از روی الگو ساخته شد. لینک تگ‌ها جدید است و باید روی تگ‌ها نوشته شود.', 'success');
            redirect_to(path_url('/admin/events/' . $newEventId . '?tab=setup'));
        }

        $stmt = $pdo->prepare('
            INSERT INTO events (name, positions_count, show_result_to_scanner, is_active, public_board, board_token, lock_device_team, require_team_pin, only_placed_tags, created_at, start_token, client_name)
            VALUES (:name, :positions, :show_res, :active, 0, :token, :lock_device, :team_pin, 1, :created, :start_token, :client)
        ');
        $stmt->execute([
            'start_token' => generate_board_token(),
            'client' => $clientName !== '' ? $clientName : null,
            'lock_device' => $lockDeviceTeam,
            'team_pin' => $requireTeamPin,
            'token' => generate_board_token(),
            'name' => $name,
            'positions' => $positionsCount,
            'show_res' => $showResult,
            'active' => $isActive,
            'created' => gmdate('Y-m-d H:i:s'),
        ]);
        $newEventId = (int)$pdo->lastInsertId();

        apply_builtin_template($pdo, $newEventId, $template);

        flash_set('success', 'رویداد «' . $name . '» با موفقیت ایجاد شد. مرحله‌های زیر را به ترتیب کامل کنید.', 'success');
        redirect_to(path_url('/admin/events/' . $newEventId . '?tab=setup'));
    }

    // ۶. عملیات روی یک رویداد خاص (/admin/events/{id}/...)
    if (preg_match('#^events/(\d+)(/.*)?$#', $adminPath, $matches)) {
        $eventId = (int)$matches[1];
        $subAction = isset($matches[2]) ? trim($matches[2], '/') : '';

        // دریافت اطلاعات رویداد
        $evStmt = $pdo->prepare('SELECT * FROM events WHERE id = :id LIMIT 1');
        $evStmt->execute(['id' => $eventId]);
        $event = $evStmt->fetch();
        $evStmt->closeCursor();
        if (!$event) {
            show_404();
        }
        $GLOBALS['audit_event'] = $event;
        handle_event_extra_routes($pdo, $event, $subAction, $me);

        // ذخیره تنظیمات، رنگ‌ها و تگ‌های این رویداد به‌عنوان الگو (بدون تیم‌ها)
        if ($subAction === 'save-template' && $_SERVER['REQUEST_METHOD'] === 'POST') {
            require_csrf();
            $tplName = isset($_POST['name']) ? str_limit_u($_POST['name'], 150) : '';
            $tplId = duplicate_event($pdo, $eventId, $tplName !== '' ? $tplName : 'الگو: ' . $event['name'], false);
            if ($tplId) {
                db_run($pdo, 'UPDATE events SET is_template = 1, is_active = 0, client_name = NULL WHERE id = :id', ['id' => $tplId]);
                flash_set('success', 'الگو ذخیره شد و هنگام ساخت رویداد جدید قابل انتخاب است.', 'success');
            } else {
                flash_set('error', 'ذخیره الگو انجام نشد.', 'error');
            }
            redirect_to(path_url('/admin/events'));
        }

        // ۶.۱. کپی رویداد (/admin/events/{id}/duplicate)
        if ($subAction === 'duplicate' && $_SERVER['REQUEST_METHOD'] === 'POST') {
            require_csrf();
            $newId = duplicate_event($pdo, $eventId);
            if ($newId) {
                flash_set('success', 'رویداد کپی شد! توجه: تگ‌های رویداد جدید دارای کدهای کاملاً جدید هستند و باید مجدداً روی تگ‌های فیزیکی NFC نوشته شوند.', 'success');
                redirect_to(path_url('/admin/events/' . $newId));
            } else {
                flash_set('error', 'خطا در کپی رویداد.', 'error');
                redirect_to(path_url('/admin/events'));
            }
        }

        // ۶.۲. حذف رویداد (/admin/events/{id}/delete)
        if ($subAction === 'delete' && $_SERVER['REQUEST_METHOD'] === 'POST') {
            require_csrf();
            $delStmt = $pdo->prepare('DELETE FROM events WHERE id = :id');
            $delStmt->execute(['id' => $eventId]);
            delete_logo_file($event['logo_path']);
            delete_logo_file($event['font_path']);
            delete_event_claim_photos($eventId);
            flash_set('success', 'رویداد و کلیه اطلاعات مربوطه حذف شدند.', 'success');
            redirect_to(path_url('/admin/events'));
        }

        // ۶.۲.۱. پاکسازی تمام ثبت‌ها و صفر کردن جدول امتیازات (جهت شروع مسابقه واقعی پس از تست)
        if ($subAction === 'reset-claims' && $_SERVER['REQUEST_METHOD'] === 'POST') {
            require_csrf();
            $removed = reset_event_claims($pdo, $eventId, $me['id']);
            if ($removed > 0) {
                flash_set('success', fa_num($removed) . ' ثبت پاک شد و جدول امتیازات صفر گردید؛ قفل گوشی‌ها هم آزاد شد. نسخه پشتیبان این ثبت‌ها در تب «خروجی و پشتیبان» قابل بازگردانی است.', 'success');
            } else {
                clear_event_claims($pdo, $eventId);
                flash_set('info', 'ثبتی برای پاکسازی وجود نداشت؛ قفل گوشی‌ها آزاد شد.', 'info');
            }
            redirect_to(path_url('/admin/events/' . $eventId . '?tab=leaderboard'));
        }

        // ۶.۲.۲. بازگردانی نسخه پشتیبان ثبت‌ها
        if (preg_match('#^backups/(\d+)/restore$#', $subAction, $bkMatch) && $_SERVER['REQUEST_METHOD'] === 'POST') {
            require_csrf();
            $res = restore_event_claims($pdo, $eventId, (int)$bkMatch[1], $me['id']);
            if ($res === null) {
                flash_set('error', 'این نسخه پشتیبان پیدا نشد.', 'error');
            } else {
                flash_set('success', fa_num($res['restored']) . ' ثبت بازگردانده شد.'
                    . ($res['skipped'] > 0 ? ' ' . fa_num($res['skipped']) . ' ثبت مربوط به تگ یا تیم حذف‌شده بود و بازنگشت.' : ''), 'success');
            }
            redirect_to(path_url('/admin/events/' . $eventId . '?tab=export'));
        }

        // ۶.۳. به‌روزرسانی تنظیمات رویداد
        if ($subAction === 'settings/update' && $_SERVER['REQUEST_METHOD'] === 'POST') {
            require_csrf();
            if (!empty($_POST['all_parts'])) {
                require_complete_form(path_url('/admin/events/' . $eventId . '?tab=settings'));
            }
            $name = isset($_POST['name']) ? str_limit_u($_POST['name'], 150) : '';
            $newPositions = isset($_POST['positions_count']) ? (int)$_POST['positions_count'] : 4;
            if ($newPositions < 1) $newPositions = 1;
            if ($newPositions > 10) $newPositions = 10;
            $showResult = !empty($_POST['show_result_to_scanner']) ? 1 : 0;
            $isActive = !empty($_POST['is_active']) ? 1 : 0;
            $logoTintMode = !empty($_POST['logo_tint_mode']) ? 1 : 0;
            $publicBoard = !empty($_POST['public_board']) ? 1 : 0;
            $lockDeviceTeam = !empty($_POST['lock_device_team']) ? 1 : 0;
            $requireTeamPin = !empty($_POST['require_team_pin']) ? 1 : 0;
            $onlyPlacedTags = !empty($_POST['only_placed_tags']) ? 1 : 0;
            // پالت رنگ برند رویداد (اگر برابر پالت پیش‌فرض باشد، خالی ذخیره می‌شود تا از پیش‌فرض پیروی کند)
            $brand = [null, null, null];
            if (empty($_POST['brand_reset'])) {
                $defPal = default_brand_palette();
                $picked = [];
                for ($bi = 1; $bi <= 3; $bi++) {
                    $picked[] = normalize_hex(isset($_POST['brand_' . $bi]) ? $_POST['brand_' . $bi] : '', $defPal[$bi - 1]);
                }
                if ($picked !== $defPal) {
                    $brand = $picked;
                }
            }
            $venueId = isset($_POST['venue_id']) && (int)$_POST['venue_id'] > 0 ? (int)$_POST['venue_id'] : null;
            if ($venueId !== null) {
                $vChk = $pdo->prepare('SELECT id FROM venues WHERE id = :id');
                $vChk->execute(['id' => $venueId]);
                if (!$vChk->fetch()) {
                    $venueId = null;
                }
                $vChk->closeCursor();
            }

            // مدیر رویداد محل‌های مشتریان دیگر را نمی‌بیند و محل را عوض نمی‌کند
            if ($me['role'] !== 'admin') {
                $venueId = !empty($event['venue_id']) ? (int)$event['venue_id'] : null;
            }

            if ($name === '') {
                flash_set('error', 'نام رویداد نمی‌تواند خالی باشد.', 'error');
                redirect_to(path_url('/admin/events/' . $eventId . '?tab=settings'));
            }

            // اعتبارسنجی: کاهش به عددی کمتر از بیشترین rank ثبت‌شده مجاز نیست
            $maxRankStmt = $pdo->prepare('
                SELECT COALESCE(MAX(cl.`rank`), 0) AS max_rank 
                FROM claims cl 
                INNER JOIN tags tg ON tg.id = cl.tag_id 
                WHERE tg.event_id = :event_id
            ');
            $maxRankStmt->execute(['event_id' => $eventId]);
            $maxRank = (int)$maxRankStmt->fetch()['max_rank'];
            $maxRankStmt->closeCursor();

            if ($newPositions < $maxRank) {
                flash_set('error', 'امکان کاهش تعداد جایگاه‌ها به کمتر از ' . fa_num($maxRank) . ' وجود ندارد، زیرا قبلاً ثبتی در این رتبه انجام شده است.', 'error');
                redirect_to(path_url('/admin/events/' . $eventId . '?tab=settings'));
            }

            $currentLogo = $event['logo_path'];
            $newLogoPath = $currentLogo;

            // پردازش آپلود لوگوی جدید
            $upload = isset($_FILES['logo']) ? store_uploaded_logo($_FILES['logo'], $eventId) : ['ok' => false, 'error' => null];
            if ($upload['ok']) {
                $newLogoPath = $upload['path'];
            } elseif (!empty($upload['error'])) {
                flash_set('warning', $upload['error'], 'warning');
            } elseif (!empty($_POST['delete_logo'])) {
                // حذف لوگوی قبلی در صورت درخواست (و نبود لوگوی جدید)
                $newLogoPath = null;
            }

            $boardToken = !empty($event['board_token']) ? $event['board_token'] : generate_board_token();

            $oldVenue = !empty($event['venue_id']) ? (int)$event['venue_id'] : null;
            begin_write($pdo);
            try {
                $upStmt = $pdo->prepare('
                    UPDATE events 
                    SET name = :name, positions_count = :positions, show_result_to_scanner = :show_res, is_active = :active,
                        logo_path = :logo_path, logo_tint_mode = :tint_mode, public_board = :public_board, board_token = :board_token,
                        lock_device_team = :lock_device, require_team_pin = :team_pin, only_placed_tags = :only_placed, venue_id = :venue_id,
                        brand_1 = :b1, brand_2 = :b2, brand_3 = :b3
                    WHERE id = :id
                ');
                $upStmt->execute([
                    'name' => $name,
                    'positions' => $newPositions,
                    'show_res' => $showResult,
                    'active' => $isActive,
                    'logo_path' => $newLogoPath,
                    'tint_mode' => $logoTintMode,
                    'public_board' => $publicBoard,
                    'board_token' => $boardToken,
                    'lock_device' => $lockDeviceTeam,
                    'team_pin' => $requireTeamPin,
                    'only_placed' => $onlyPlacedTags,
                    'venue_id' => $venueId,
                    'b1' => $brand[0],
                    'b2' => $brand[1],
                    'b3' => $brand[2],
                    'id' => $eventId,
                ]);

                // تأیید مشتری مال ظاهر قبلی بود؛ با تغییر لوگو یا رنگ دوباره لازم است
                if ($event['approval_status'] !== null && ($newLogoPath !== $currentLogo || $brand !== [$event['brand_1'], $event['brand_2'], $event['brand_3']])) {
                    db_run($pdo, 'UPDATE events SET approval_status = NULL, approval_note = NULL WHERE id = :id', ['id' => $eventId]);
                }

                // تغییر محل برگزاری: اتصال تگ‌ها به نقطه‌های محل قبلی و تقسیم کار آن برداشته می‌شود
                $detached = ($oldVenue !== null && $oldVenue !== $venueId) ? detach_event_from_venue($pdo, $eventId, $me['id']) : 0;

                // ساخت ردیف‌های امتیاز برای جایگاه‌های تازه اضافه‌شده
                if ($newPositions > (int)$event['positions_count']) {
                    seed_color_points($pdo, $eventId, $newPositions);
                }
                if ($requireTeamPin === 1) {
                    ensure_team_pins($pdo, $eventId);
                }
                $pdo->commit();
            } catch (Exception $ex) {
                $pdo->rollBack();
                if ($newLogoPath !== $currentLogo) {
                    delete_logo_file($newLogoPath);
                }
                throw $ex;
            }

            if ($newLogoPath !== $currentLogo) {
                delete_logo_file($currentLogo);
            }
            $notes = [];
            if ($detached > 0) {
                $notes[] = 'محل برگزاری تغییر کرد و محل نصب ' . fa_num($detached) . ' تگ پاک شد؛ این تگ‌ها باید دوباره نصب شوند.';
            }
            if ($requireTeamPin === 1 && (int)$event['require_team_pin'] !== 1) {
                $notes[] = 'رمز تیم فعال شد. رمز هر تیم را از تب «تیم‌ها» بردارید و پیش از شروع مسابقه به خود تیم بدهید.';
            }
            if (!empty($notes)) {
                flash_set('warning', trim((!empty($upload['error']) ? $upload['error'] . ' ' : '') . implode(' ', $notes)), 'warning');
            }

            if (isset($_POST['geo_sent'])) {
                list($gLat, $gLng, $gRad) = geo_from_post();
                db_run($pdo, 'UPDATE events SET geo_lat = :a, geo_lng = :b, geo_radius = :r WHERE id = :id', ['a' => $gLat, 'b' => $gLng, 'r' => $gRad, 'id' => $eventId]);
                if (!empty($_POST['geo_on']) && $gRad === 0) {
                    flash_set('error', 'مختصات محل کامل نیست؛ «ثبت تگ فقط در محل مسابقه» خاموش ماند.', 'error');
                }
            }
            // همه بخش‌های صفحه تنظیمات یک دکمه ذخیره دارند
            if (!empty($_POST['all_parts'])) {
                save_event_game($pdo, $event);
                $schedErr = save_event_schedule($pdo, $event);
                if ($schedErr !== null) {
                    flash_set('error', $schedErr . ' بقیه تنظیمات ذخیره شد.', 'error');
                }
            }

            flash_set('success', 'تنظیمات رویداد با موفقیت ذخیره شد.', 'success');
            redirect_to(path_url('/admin/events/' . $eventId . '?tab=settings'));
        }

        // ۶.۳.۱. ساخت لینک جدید برای لیدربورد عمومی (لینک قبلی باطل می‌شود)
        if ($subAction === 'board/regenerate' && $_SERVER['REQUEST_METHOD'] === 'POST') {
            require_csrf();
            $pdo->prepare('UPDATE events SET board_token = :t WHERE id = :id')->execute(['t' => generate_board_token(), 'id' => $eventId]);
            flash_set('success', 'لینک جدید لیدربورد عمومی ساخته شد و لینک قبلی دیگر کار نمی‌کند.', 'success');
            redirect_to(path_url('/admin/events/' . $eventId . '?tab=settings'));
        }

        // ۶.۴. افزودن رنگ جدید
        if ($subAction === 'colors/create' && $_SERVER['REQUEST_METHOD'] === 'POST') {
            require_csrf();
            $cName = isset($_POST['name']) ? str_limit_u($_POST['name'], 50) : '';
            $cHex = normalize_hex(isset($_POST['hex']) ? $_POST['hex'] : '', '#ef4444');
            $sortOrder = isset($_POST['sort_order']) ? (int)$_POST['sort_order'] : 0;

            if ($cName !== '') {
                $insCol = $pdo->prepare('INSERT INTO colors (event_id, name, hex, sort_order) VALUES (:eid, :name, :hex, :order)');
                $insCol->execute([
                    'eid' => $eventId,
                    'name' => $cName,
                    'hex' => $cHex,
                    'order' => $sortOrder,
                ]);
                $newColorId = (int)$pdo->lastInsertId();

                // افزودن پیش‌فرض ردیف‌های امتیاز صفر
                $insPt = $pdo->prepare('INSERT INTO color_points (color_id, `rank`, points) VALUES (:cid, :rank, 0)');
                for ($r = 1; $r <= (int)$event['positions_count']; $r++) {
                    $insPt->execute(['cid' => $newColorId, 'rank' => $r]);
                }

                flash_set('success', 'رنگ جدید اضافه شد.', 'success');
            } else {
                flash_set('error', 'نام رنگ نمی‌تواند خالی باشد.', 'error');
            }
            redirect_to(path_url('/admin/events/' . $eventId . '?tab=colors'));
        }

        // ۶.۵. حذف رنگ
        if (preg_match('#^colors/(\d+)/delete$#', $subAction, $cMatch) && $_SERVER['REQUEST_METHOD'] === 'POST') {
            require_csrf();
            $delColorId = (int)$cMatch[1];

            // امتیازهایی که با حذف این رنگ از بین می‌روند، در پیام نتیجه گفته می‌شود
            $lostClaims = (int)db_val($pdo, 'SELECT COUNT(*) FROM claims cl INNER JOIN tags tg ON tg.id = cl.tag_id WHERE tg.color_id = :c AND tg.event_id = :e', ['c' => $delColorId, 'e' => $eventId]);

            // رنگ حذف شود (کلید خارجی تگ‌ها ON DELETE SET NULL است)
            $delStmt = $pdo->prepare('DELETE FROM colors WHERE id = :id AND event_id = :eid');
            $delStmt->execute(['id' => $delColorId, 'eid' => $eventId]);

            if ($delStmt->rowCount() > 0) {
                flash_set('warning', 'رنگ حذف شد و تگ‌های آن بدون رنگ شدند.' . ($lostClaims > 0 ? ' ' . fa_num($lostClaims) . ' ثبت روی این تگ‌ها دیگر امتیازی ندارد؛ برای برگشت امتیازها، به تگ‌ها رنگ بدهید.' : ''), 'warning');
            } else {
                flash_set('error', 'رنگ موردنظر پیدا نشد.', 'error');
            }
            redirect_to(path_url('/admin/events/' . $eventId . '?tab=colors'));
        }

        // ۶.۶. ذخیره کل جدول ماتریس رنگ‌ها و امتیازات
        if ($subAction === 'colors/update-points' && $_SERVER['REQUEST_METHOD'] === 'POST') {
            require_csrf();
            require_complete_form(path_url('/admin/events/' . $eventId . '?tab=colors'));
            $colorsData = (isset($_POST['colors']) && is_array($_POST['colors'])) ? $_POST['colors'] : [];
            $pointsData = (isset($_POST['points']) && is_array($_POST['points'])) ? $_POST['points'] : [];
            $maxPositions = (int)$event['positions_count'];

            // فقط رنگ‌های متعلق به همین رویداد قابل ویرایش هستند
            $ownStmt = $pdo->prepare('SELECT id FROM colors WHERE event_id = :eid');
            $ownStmt->execute(['eid' => $eventId]);
            $ownColorIds = array_map('intval', $ownStmt->fetchAll(PDO::FETCH_COLUMN));

            $upCol = $pdo->prepare('UPDATE colors SET name = :name, hex = :hex, sort_order = :order WHERE id = :id AND event_id = :eid');
            if (db_is_mysql($pdo)) {
                $insOrUpPt = $pdo->prepare('
                    INSERT INTO color_points (color_id, `rank`, points) 
                    VALUES (:cid, :rank, :pts)
                    ON DUPLICATE KEY UPDATE points = VALUES(points)
                ');
            } else {
                $insOrUpPt = $pdo->prepare('INSERT OR REPLACE INTO color_points (color_id, `rank`, points) VALUES (:cid, :rank, :pts)');
            }

            begin_write($pdo);
            try {
                foreach ($colorsData as $cid => $cItem) {
                    $cid = (int)$cid;
                    if (!in_array($cid, $ownColorIds, true) || !is_array($cItem)) {
                        continue;
                    }
                    $cName = isset($cItem['name']) ? str_limit_u($cItem['name'], 50) : '';
                    if ($cName === '') {
                        continue;
                    }
                    $upCol->execute([
                        'name' => $cName,
                        'hex' => normalize_hex(isset($cItem['hex']) ? $cItem['hex'] : ''),
                        'order' => isset($cItem['sort_order']) ? (int)$cItem['sort_order'] : 0,
                        'id' => $cid,
                        'eid' => $eventId,
                    ]);
                }

                foreach ($pointsData as $cid => $ranks) {
                    $cid = (int)$cid;
                    if (!in_array($cid, $ownColorIds, true) || !is_array($ranks)) {
                        continue;
                    }
                    foreach ($ranks as $rankNum => $ptsVal) {
                        $rankNum = (int)$rankNum;
                        if ($rankNum < 1 || $rankNum > $maxPositions) {
                            continue;
                        }
                        $pts = max(-1000000, min(1000000, (int)$ptsVal));
                        $insOrUpPt->execute(['cid' => $cid, 'rank' => $rankNum, 'pts' => $pts]);
                    }
                }
                $pdo->commit();
            } catch (Exception $ex) {
                $pdo->rollBack();
                throw $ex;
            }

            flash_set('success', 'جدول رنگ‌ها و امتیازات با موفقیت به‌روزرسانی شد.', 'success');
            redirect_to(path_url('/admin/events/' . $eventId . '?tab=colors'));
        }

        // ۶.۷. افزودن گروهی تیم‌ها
        if ($subAction === 'teams/create-bulk' && $_SERVER['REQUEST_METHOD'] === 'POST') {
            require_csrf();
            add_teams_from_text($pdo, $eventId, isset($_POST['teams_text']) ? $_POST['teams_text'] : '');
            redirect_to(path_url('/admin/events/' . $eventId . '?tab=teams'));
        }

        // ۶.۸. افزودن تک تیم
        if ($subAction === 'teams/create-single' && $_SERVER['REQUEST_METHOD'] === 'POST') {
            require_csrf();
            $tName = isset($_POST['name']) ? str_limit_u($_POST['name'], 100) : '';
            if ($tName !== '') {
                try {
                    $insTm = $pdo->prepare('INSERT INTO teams (event_id, name, pin) VALUES (:eid, :name, :pin)');
                    $insTm->execute(['eid' => $eventId, 'name' => $tName, 'pin' => generate_team_pin()]);
                    flash_set('success', 'تیم با موفقیت اضافه شد.', 'success');
                } catch (PDOException $e) {
                    if (db_val($pdo, 'SELECT id FROM teams WHERE event_id = :e AND name = :n', ['e' => $eventId, 'n' => $tName]) === null) {
                        throw $e;
                    }
                    flash_set('error', 'تیمی با این نام در این رویداد قبلاً ثبت شده است.', 'error');
                }
            }
            redirect_to(path_url('/admin/events/' . $eventId . '?tab=teams'));
        }

        // ۶.۹.۱. ویرایش گروهی نام تیم‌ها (یک دکمه ذخیره برای کل جدول)
        if ($subAction === 'teams/update-bulk' && $_SERVER['REQUEST_METHOD'] === 'POST') {
            require_csrf();
            $rows = bulk_rows('teams', path_url('/admin/events/' . $eventId . '?tab=teams'));
            $upTm = $pdo->prepare('UPDATE teams SET name = :name WHERE id = :id AND event_id = :eid AND name <> :name2');
            $changed = 0;
            $failed = [];
            foreach ($rows as $tmId => $row) {
                if (!is_array($row)) continue;
                $tName = isset($row['name']) ? str_limit_u($row['name'], 100) : '';
                if ($tName === '') continue;
                if (db_val($pdo, 'SELECT id FROM teams WHERE event_id = :e AND name = :n AND id <> :id', ['e' => $eventId, 'n' => $tName, 'id' => (int)$tmId]) !== null) {
                    $failed[] = $tName;
                    continue;
                }
                try {
                    $upTm->execute(['name' => $tName, 'name2' => $tName, 'id' => (int)$tmId, 'eid' => $eventId]);
                    $changed += $upTm->rowCount();
                } catch (PDOException $e) {
                    $failed[] = $tName;
                }
            }
            if (!empty($failed)) {
                flash_set('error', 'این نام‌ها تکراری هستند و ذخیره نشدند: ' . implode('، ', $failed), 'error');
            }
            flash_set('success', $changed > 0 ? fa_num($changed) . ' نام تیم به‌روزرسانی شد.' : 'تغییر دیگری برای ذخیره وجود نداشت.', $changed > 0 ? 'success' : 'info');
            redirect_to(path_url('/admin/events/' . $eventId . '?tab=teams'));
        }

        // ۶.۱۰. حذف تیم
        if (preg_match('#^teams/(\d+)/delete$#', $subAction, $tMatch) && $_SERVER['REQUEST_METHOD'] === 'POST') {
            require_csrf();
            $teamId = (int)$tMatch[1];
            if (delete_team_and_reorder($pdo, $teamId, $eventId)) {
                flash_set('success', 'تیم با موفقیت حذف شد و رتبه‌های متأثر بازشماری شدند.', 'success');
            } else {
                flash_set('error', 'حذف تیم انجام نشد. تیم پیدا نشد یا خطایی رخ داد.', 'error');
            }
            redirect_to(path_url('/admin/events/' . $eventId . '?tab=teams'));
        }

        // رمز جدید برای یک تیم (رمز قبلی و گوشی‌هایی که با آن وارد شده‌اند از کار می‌افتند)
        if (preg_match('#^teams/(\d+)/new-pin$#', $subAction, $tMatch) && $_SERVER['REQUEST_METHOD'] === 'POST') {
            require_csrf();
            $newPin = generate_team_pin();
            $tmName = db_val($pdo, 'SELECT name FROM teams WHERE id = :id AND event_id = :e', ['id' => (int)$tMatch[1], 'e' => $eventId]);
            if ($tmName === null) {
                flash_set('error', 'تیم پیدا نشد.', 'error');
            } else {
                db_run($pdo, 'UPDATE teams SET pin = :p WHERE id = :id', ['p' => $newPin, 'id' => (int)$tMatch[1]]);
                flash_set('success', 'رمز جدید تیم «' . $tmName . '»: ' . $newPin . ' — رمز قبلی دیگر کار نمی‌کند.', 'success');
            }
            redirect_to(path_url('/admin/events/' . $eventId . '?tab=teams'));
        }

        // ۶.۱۰.۱. آزادسازی گوشی‌های قفل‌شده روی یک تیم (مثلاً اگر گوشی اشتباهی برای تیم دیگری ثبت کرده باشد)
        if (preg_match('#^teams/(\d+)/reset-devices$#', $subAction, $tMatch) && $_SERVER['REQUEST_METHOD'] === 'POST') {
            require_csrf();
            $rd = $pdo->prepare('DELETE FROM device_locks WHERE team_id = :tid AND event_id = :eid');
            $rd->execute(['tid' => (int)$tMatch[1], 'eid' => $eventId]);
            flash_set('success', fa_num($rd->rowCount()) . ' گوشی از قفل این تیم آزاد شد.', 'success');
            redirect_to(path_url('/admin/events/' . $eventId . '?tab=teams'));
        }

        // ۶.۱۰.۲. آزادسازی قفل تمام گوشی‌های رویداد
        if ($subAction === 'devices/reset' && $_SERVER['REQUEST_METHOD'] === 'POST') {
            require_csrf();
            $rd = $pdo->prepare('DELETE FROM device_locks WHERE event_id = :eid');
            $rd->execute(['eid' => $eventId]);
            flash_set('success', 'قفل ' . fa_num($rd->rowCount()) . ' گوشی آزاد شد.', 'success');
            redirect_to(path_url('/admin/events/' . $eventId . '?tab=teams'));
        }

        // ۶.۱۱. درخواست AJAX جزئیات ثبت‌های یک تیم
        if (preg_match('#^teams/(\d+)/claims-json$#', $subAction, $tMatch)) {
            $teamId = (int)$tMatch[1];
            $claims = get_team_claims_detail($pdo, $teamId, $eventId);
            $formatted = [];
            foreach ($claims as $c) {
                $formatted[] = [
                    'tag_name' => $c['tag_name'],
                    'color_name' => $c['color_name'],
                    'color_hex' => $c['color_hex'],
                    'claim_rank_fa' => rank_to_words_fa($c['claim_rank']),
                    'points_fa' => fa_num($c['points']),
                    'claim_time_fa' => format_jalali($c['claim_time'], true, true),
                ];
            }
            json_response(['success' => true, 'claims' => $formatted]);
        }

        // ۶.۱۲. ساخت چند تگ گروهی
        if ($subAction === 'tags/create-bulk' && $_SERVER['REQUEST_METHOD'] === 'POST') {
            require_csrf();
            $count = isset($_POST['count']) ? (int)$_POST['count'] : 5;
            if ($count < 1) $count = 1;
            if ($count > 50) $count = 50;
            $prefix = isset($_POST['prefix']) ? str_limit_u($_POST['prefix'], 80) : '';
            $colorId = valid_event_color_id($pdo, $eventId, isset($_POST['color_id']) ? $_POST['color_id'] : null);

            // نام‌های موجود برای جلوگیری از ساخت نام تکراری (حتی پس از حذف تگ‌ها)
            $namesStmt = $pdo->prepare('SELECT name FROM tags WHERE event_id = :eid');
            $namesStmt->execute(['eid' => $eventId]);
            $existingNames = array_flip($namesStmt->fetchAll(PDO::FETCH_COLUMN));
            $baseName = ($prefix !== '') ? $prefix : 'تگ';

            $nowUtc = gmdate('Y-m-d H:i:s');
            $insTag = $pdo->prepare('
                INSERT INTO tags (event_id, name, color_id, code, created_at)
                VALUES (:eid, :name, :cid, :code, :created)
            ');

            $num = 0;
            for ($i = 0; $i < $count; $i++) {
                do {
                    $num++;
                    $tName = $baseName . ' ' . fa_num($num);
                } while (isset($existingNames[$tName]));
                $existingNames[$tName] = true;
                $code = generate_unique_tag_code($pdo);
                $insTag->execute([
                    'eid' => $eventId,
                    'name' => $tName,
                    'cid' => $colorId,
                    'code' => $code,
                    'created' => $nowUtc,
                ]);
            }

            flash_set('success', fa_num($count) . ' تگ با موفقیت ساخته شد.', 'success');
            redirect_to(path_url('/admin/events/' . $eventId . '?tab=tags'));
        }

        // ۶.۱۳. افزودن تگ تکی
        if ($subAction === 'tags/create-single' && $_SERVER['REQUEST_METHOD'] === 'POST') {
            require_csrf();
            $tName = isset($_POST['name']) ? str_limit_u($_POST['name'], 100) : '';
            $colorId = valid_event_color_id($pdo, $eventId, isset($_POST['color_id']) ? $_POST['color_id'] : null);

            if ($tName !== '') {
                $code = generate_unique_tag_code($pdo);
                $insTag = $pdo->prepare('
                    INSERT INTO tags (event_id, name, color_id, code, created_at)
                    VALUES (:eid, :name, :cid, :code, :created)
                ');
                $insTag->execute([
                    'eid' => $eventId,
                    'name' => $tName,
                    'cid' => $colorId,
                    'code' => $code,
                    'created' => gmdate('Y-m-d H:i:s'),
                ]);
                flash_set('success', 'تگ با موفقیت اضافه شد.', 'success');
            }
            redirect_to(path_url('/admin/events/' . $eventId . '?tab=tags'));
        }

        // ۶.۱۳.۱. ویرایش گروهی نام و رنگ تگ‌ها (یک دکمه ذخیره برای کل جدول)
        if ($subAction === 'tags/update-bulk' && $_SERVER['REQUEST_METHOD'] === 'POST') {
            require_csrf();
            $rows = bulk_rows('tags', path_url('/admin/events/' . $eventId . '?tab=tags'));
            $colStmt = $pdo->prepare('SELECT id FROM colors WHERE event_id = :eid');
            $colStmt->execute(['eid' => $eventId]);
            $validColors = array_map('intval', $colStmt->fetchAll(PDO::FETCH_COLUMN));

            $upTag = $pdo->prepare('UPDATE tags SET name = :name, color_id = :cid WHERE id = :id AND event_id = :eid AND (name <> :name2 OR COALESCE(color_id, 0) <> COALESCE(:cid2, 0))');
            $changed = 0;
            begin_write($pdo);
            try {
                foreach ($rows as $tid => $row) {
                    if (!is_array($row)) continue;
                    $tName = isset($row['name']) ? str_limit_u($row['name'], 100) : '';
                    if ($tName === '') continue;
                    $cid = (isset($row['color_id']) && in_array((int)$row['color_id'], $validColors, true)) ? (int)$row['color_id'] : null;
                    $upTag->execute(['name' => $tName, 'name2' => $tName, 'cid' => $cid, 'cid2' => $cid, 'id' => (int)$tid, 'eid' => $eventId]);
                    $changed += $upTag->rowCount();
                }
                $pdo->commit();
            } catch (Exception $ex) {
                $pdo->rollBack();
                throw $ex;
            }
            flash_set('success', $changed > 0 ? fa_num($changed) . ' تگ به‌روزرسانی شد.' : 'تغییری برای ذخیره وجود نداشت.', $changed > 0 ? 'success' : 'info');
            redirect_to(path_url('/admin/events/' . $eventId . '?tab=tags'));
        }

        // ۶.۱۳.۲. صفحه چاپ برچسب‌ها و QR کد تگ‌ها
        if ($subAction === 'tags/print') {
            $prStmt = $pdo->prepare('
                SELECT tg.id, tg.name, tg.code, c.name AS color_name, c.hex AS color_hex
                FROM tags tg
                LEFT JOIN colors c ON c.id = tg.color_id
                WHERE tg.event_id = :eid
                ORDER BY tg.id ASC
            ');
            $prStmt->execute(['eid' => $eventId]);
            render_view('tags_print', [
                'page_title' => 'چاپ تگ‌های ' . $event['name'],
                'event' => $event,
                'print_tags' => $prStmt->fetchAll(),
            ], null);
            exit;
        }

        // ۶.۱۵. حذف تگ
        if (preg_match('#^tags/(\d+)/delete$#', $subAction, $tgMatch) && $_SERVER['REQUEST_METHOD'] === 'POST') {
            require_csrf();
            $tagId = (int)$tgMatch[1];
            $lostClaims = (int)db_val($pdo, 'SELECT COUNT(*) FROM claims WHERE tag_id = :t', ['t' => $tagId]);
            $delTag = $pdo->prepare('DELETE FROM tags WHERE id = :id AND event_id = :eid');
            $delTag->execute(['id' => $tagId, 'eid' => $eventId]);
            if ($delTag->rowCount() > 0) {
                flash_set('success', 'تگ با موفقیت حذف شد و پیوند آن باطل گردید.' . ($lostClaims > 0 ? ' ' . fa_num($lostClaims) . ' ثبت آن هم حذف شد و از امتیاز تیم‌ها کم شد.' : ''), 'success');
            } else {
                flash_set('error', 'تگ موردنظر پیدا نشد.', 'error');
            }
            redirect_to(path_url('/admin/events/' . $eventId . '?tab=tags'));
        }

        // ۶.۱۶. حذف ثبت تگ و بازشماری رتبه‌ها
        if (preg_match('#^claims/(\d+)/delete$#', $subAction, $cMatch) && $_SERVER['REQUEST_METHOD'] === 'POST') {
            require_csrf();
            $claimId = (int)$cMatch[1];
            if (delete_claim_and_reorder($pdo, $claimId, $eventId)) {
                flash_set('success', 'ثبت با موفقیت حذف شد و رتبه‌های بعدی بازشماری گردیدند.', 'success');
            } else {
                flash_set('error', 'حذف ثبت انجام نشد. ثبت پیدا نشد یا خطایی رخ داد.', 'error');
            }
            redirect_to(path_url('/admin/events/' . $eventId . '?tab=leaderboard'));
        }

        // ۶.۱۷. خروجی اکسل لیدربورد
        if ($subAction === 'export/leaderboard') {
            export_leaderboard_csv($pdo, $eventId);
            exit;
        }

        // ۶.۱۸. خروجی اکسل ریز ثبت‌ها
        if ($subAction === 'export/claims') {
            export_claims_csv($pdo, $eventId);
            exit;
        }

        // ۶.۱۸.۱. خروجی اکسل پیوندهای تگ‌ها جهت رایت گروهی
        if ($subAction === 'export/tags') {
            export_tags_csv($pdo, $eventId);
            exit;
        }

        // خروجی تیم‌ها همراه با رمز
        if ($subAction === 'export/teams') {
            export_teams_csv($pdo, $event);
            exit;
        }

        // هر زیرمسیر ناشناخته دیگر -> ۴۰۴
        if ($subAction !== '') {
            show_404();
        }

        // ۶.۱۹. نمایش صفحه تب‌های مدیریت رویداد (پیش‌فرض)
        // واکشی رنگ‌ها
        $colStmt = $pdo->prepare('SELECT * FROM colors WHERE event_id = :eid ORDER BY sort_order ASC, id ASC');
        $colStmt->execute(['eid' => $eventId]);
        $colors = $colStmt->fetchAll();

        // واکشی ماتریس امتیازات
        $ptsStmt = $pdo->prepare('
            SELECT cp.color_id, cp.`rank`, cp.points 
            FROM color_points cp
            INNER JOIN colors c ON c.id = cp.color_id
            WHERE c.event_id = :eid
        ');
        $ptsStmt->execute(['eid' => $eventId]);
        $pointsMatrix = [];
        foreach ($ptsStmt->fetchAll() as $pt) {
            $pointsMatrix[$pt['color_id']][$pt['rank']] = (int)$pt['points'];
        }

        // واکشی تیم‌ها
        $tmStmt = $pdo->prepare('
            SELECT tm.*,
                (SELECT COUNT(*) FROM claims WHERE team_id = tm.id) as claims_count,
                (SELECT COUNT(*) FROM device_locks WHERE team_id = tm.id) as devices_count
            FROM teams tm 
            WHERE tm.event_id = :eid 
            ORDER BY tm.name ASC
        ');
        $tmStmt->execute(['eid' => $eventId]);
        $teams = $tmStmt->fetchAll();

        // واکشی تگ‌ها
        $tgStmt = $pdo->prepare('
            SELECT 
                tg.*,
                c.name as color_name,
                c.hex as color_hex,
                (SELECT COUNT(*) FROM claims WHERE tag_id = tg.id) as claims_count
            FROM tags tg
            LEFT JOIN colors c ON c.id = tg.color_id
            WHERE tg.event_id = :eid
            ORDER BY tg.id ASC
        ');
        $tgStmt->execute(['eid' => $eventId]);
        $tags = $tgStmt->fetchAll();

        // واکشی لیدربورد
        $leaderboard = get_event_leaderboard($pdo, $eventId);

        // واکشی ثبت‌ها به تفکیک تگ
        $claimsByTag = get_event_claims_by_tags($pdo, $eventId);

        $venuesList = $me['role'] === 'admin'
            ? $pdo->query('SELECT id, name FROM venues ORDER BY name ASC')->fetchAll()
            : db_all($pdo, 'SELECT id, name FROM venues WHERE id = :v', ['v' => (int)$event['venue_id']]);
        $readiness = event_readiness($pdo, $event);

        render_view('admin_event', [
            'venues' => $venuesList,
            'readiness' => $readiness,
            'readiness_sum' => readiness_summary($readiness),
            'adjustments' => event_adjustments($pdo, $eventId),
            'is_admin' => $me['role'] === 'admin',
            'page_title' => 'مدیریت ' . $event['name'],
            'event' => $event,
            'colors' => $colors,
            'points_matrix' => $pointsMatrix,
            'teams' => $teams,
            'tags' => $tags,
            'leaderboard' => $leaderboard,
            'claims_by_tag' => $claimsByTag,
            'claim_backups' => db_all($pdo, 'SELECT b.id, b.reason, b.claims_count, b.created_at, a.username, a.display_name FROM claim_backups b LEFT JOIN admins a ON a.id = b.created_by WHERE b.event_id = :e ORDER BY b.id DESC', ['e' => $eventId]),
        ]);
        exit;
    }

    // هر مسیر دیگر در ادمین -> ۴۰۴
    show_404();
}

// ==============================================================================
// مسیر اسکن تگ NFC (/map/<code>)
// کد باید دقیقا ۲۲ کاراکتر از [A-Za-z0-9_-] باشد
// ==============================================================================
if (preg_match('/^[A-Za-z0-9_-]{22}$/', $uri)) {
    handle_scan_request($pdo, $uri);
    exit;
}

// هر مسیر ناشناخته یا غیرمعتبر دیگر -> ۴۰۴ همسان
show_404();
