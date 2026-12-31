<?php
/**
 * NFC Event Tag Scoring - Global Helper Functions
 */

if (!defined('APP_INIT')) {
    die('دسترسی مستقیم مجاز نیست.');
}

/**
 * یک‌دست‌سازی ورودی‌های درخواست (یک بار در ابتدای برنامه)
 *
 * هر فیلد فقط شکل مورد انتظار خود را می‌پذیرد: فیلدهای جدولی آرایه و بقیه رشته هستند.
 * بدون این کار ورودی‌هایی مثل username[]=x باعث خطای ۵۰۰ می‌شدند.
 */
function normalize_request_input() {
    $arrayFields = ['teams', 'tags', 'colors', 'points', 'floors', 'zones', 'events'];
    $clean = function ($value) use (&$clean) {
        if (is_array($value)) {
            return array_map($clean, $value);
        }
        $value = str_replace("\0", '', (string)$value);
        // نویسه‌های خراب UTF-8 حذف می‌شوند (MySQL در غیر این صورت خطا می‌دهد)
        return (function_exists('mb_check_encoding') && !mb_check_encoding($value, 'UTF-8'))
            ? mb_convert_encoding($value, 'UTF-8', 'UTF-8')
            : $value;
    };
    foreach ($_POST as $k => $v) {
        $wantsArray = in_array($k, $arrayFields, true);
        if ($wantsArray) {
            $_POST[$k] = is_array($v) ? $clean($v) : [];
        } else {
            $_POST[$k] = is_array($v) ? '' : $clean($v);
        }
    }
    foreach ($_GET as $k => $v) {
        if (is_array($v)) {
            unset($_GET[$k]);
        } else {
            $_GET[$k] = $clean($v);
        }
    }
    foreach ($_COOKIE as $k => $v) {
        if (is_array($v)) {
            unset($_COOKIE[$k]);
        }
    }
    // آپلود چندتایی (photo[]) پشتیبانی نمی‌شود
    foreach ($_FILES as $k => $f) {
        if (!isset($f['error']) || is_array($f['error'])) {
            unset($_FILES[$k]);
        }
    }
}

/**
 * پاک‌سازی رشته برای جلوگیری از XSS
 */
function e($value) {
    if ($value === null) {
        return '';
    }
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

/**
 * تبدیل ارقام انگلیسی به فارسی برای نمایش در رابط کاربری
 */
function fa_num($input) {
    if ($input === null) {
        return '';
    }
    $en = ['0', '1', '2', '3', '4', '5', '6', '7', '8', '9'];
    $fa = ['۰', '۱', '۲', '۳', '۴', '۵', '۶', '۷', '۸', '۹'];
    return str_replace($en, $fa, (string)$input);
}

/**
 * کدگذاری Base64 سازگار با URL بدون کاراکترهای پدینگ (=)
 */
function base64url_encode($data) {
    return rtrim(strtr(base64_encode($data), '+/', '-_'), '=');
}

/**
 * ساخت کد تصادفی ۲۲ کاراکتری غیرقابل‌حدس برای تگ NFC
 * (با خط تیره شروع نمی‌شود، چون اکسل چنین مقداری را فرمول تلقی می‌کند)
 */
function generate_tag_code() {
    do {
        $code = base64url_encode(random_bytes(16));
    } while ($code[0] === '-');
    return $code;
}

/**
 * ساخت کد تگ یکتا در دیتابیس با تضمین عدم تکرار
 */
function generate_unique_tag_code($pdo) {
    $maxTries = 10;
    for ($i = 0; $i < $maxTries; $i++) {
        $code = generate_tag_code();
        $stmt = $pdo->prepare('SELECT id FROM tags WHERE code = :code LIMIT 1');
        $stmt->execute(['code' => $code]);
        $exists = $stmt->fetch();
        $stmt->closeCursor();
        if (!$exists) {
            return $code;
        }
    }
    throw new RuntimeException('خطا در تولید کد تصادفی یکتا برای تگ.');
}

/**
 * تشخیص پروتکل امن HTTPS
 */
function is_ssl() {
    if (!empty($_SERVER['HTTPS']) && strtolower($_SERVER['HTTPS']) !== 'off') {
        return true;
    }
    if (isset($_SERVER['SERVER_PORT']) && (int)$_SERVER['SERVER_PORT'] === 443) {
        return true;
    }
    if (!empty($_SERVER['HTTP_X_FORWARDED_PROTO']) && strtolower($_SERVER['HTTP_X_FORWARDED_PROTO']) === 'https') {
        return true;
    }
    return false;
}

/**
 * ساخت آدرس کامل با نام دامنه و BASE_PATH
 */
function url($path = '') {
    $base = rtrim(defined('BASE_URL') ? BASE_URL : '', '/');
    if ($base === '') {
        $base = trusted_origin();
    }
    if ($base === '' && !empty($_SERVER['HTTP_HOST'])) {
        $host = preg_replace('/[^A-Za-z0-9.\-:\[\]]/', '', $_SERVER['HTTP_HOST']);
        $base = (is_ssl() ? 'https' : 'http') . '://' . $host;
    }
    $sub = trim(defined('BASE_PATH') ? BASE_PATH : '', '/');
    $subPart = $sub !== '' ? '/' . $sub : '';
    $cleanPath = ltrim($path, '/');
    return $base . $subPart . ($cleanPath !== '' ? '/' . $cleanPath : '');
}

/**
 * ساخت مسیر نسبی داخلی برای پیوندها
 */
function path_url($subpath = '') {
    $basePath = rtrim(defined('BASE_PATH') ? BASE_PATH : '/map', '/');
    $cleanSub = ltrim($subpath, '/');
    return $basePath . ($cleanSub !== '' ? '/' . $cleanSub : '');
}

/**
 * دریافت آی‌پی کلاینت
 */
function get_client_ip() {
    $ip = isset($_SERVER['REMOTE_ADDR']) ? $_SERVER['REMOTE_ADDR'] : '127.0.0.1';
    return preg_replace('/[^0-9a-fA-F:.]/', '', $ip);
}

/**
 * تبدیل جایگاه عددی به کلمات ترتیبی فارسی
 */
function rank_to_words_fa($rank) {
    $words = [
        1 => 'اولین',
        2 => 'دومین',
        3 => 'سومین',
        4 => 'چهارمین',
        5 => 'پنجمین',
        6 => 'ششمین',
        7 => 'هفتمین',
        8 => 'هشتمین',
        9 => 'نهمین',
        10 => 'دهمین',
    ];
    $rank = (int)$rank;
    return isset($words[$rank]) ? $words[$rank] : (fa_num($rank) . '-مین');
}

/**
 * مدیریت پیام‌های موقت نشست (Flash messages)
 */
function flash_set($key, $message, $type = 'info') {
    if (session_status() === PHP_SESSION_NONE) {
        session_start();
    }
    if (is_array($message)) {
        // پیام ساختاریافته (مانند نتیجه اسکن: type/message/motivation_quote) همان‌طور ذخیره می‌شود
        if (!isset($message['type'])) {
            $message['type'] = $type;
        }
        $_SESSION['flash'][$key] = $message;
        return;
    }
    $_SESSION['flash'][$key] = [
        'message' => $message,
        'type' => $type, // 'success', 'error', 'warning', 'info'
    ];
}

function flash_get($key) {
    if (session_status() === PHP_SESSION_NONE) {
        session_start();
    }
    if (isset($_SESSION['flash'][$key])) {
        $val = $_SESSION['flash'][$key];
        unset($_SESSION['flash'][$key]);
        return $val;
    }
    return null;
}

function flash_has($key) {
    if (session_status() === PHP_SESSION_NONE) {
        session_start();
    }
    return isset($_SESSION['flash'][$key]);
}

/**
 * انتقال به آدرس دیگر و پایان درخواست.
 *
 * فرم‌های دارای عکس با fetch ارسال می‌شوند. fetch خودش ریدایرکت را دنبال می‌کند و پیام نتیجه
 * (flash) در همان درخواست پنهان مصرف می‌شد؛ برای همین در این حالت آدرس مقصد به‌صورت JSON
 * برمی‌گردد تا خود مرورگر آن را باز کند و پیام دیده شود.
 */
function redirect_to($location) {
    if (function_exists('audit_from_flash')) {
        audit_from_flash();
    }
    if (function_exists('offline_op_id') && offline_op_id() !== null) {
        // بار اول که اینترنت هست، پیام نتیجه مثل همیشه در صفحه بعد دیده می‌شود
        if (isset($_SERVER['HTTP_X_OFFLINE_FIRST'])) {
            offline_op_record();
        } else {
            offline_op_finish($location);
        }
    }
    if (is_fetch_request()) {
        json_response(['redirect' => $location]);
    }
    header('Location: ' . $location);
    exit;
}

function is_fetch_request() {
    return isset($_SERVER['HTTP_X_REQUESTED_WITH']) && $_SERVER['HTTP_X_REQUESTED_WITH'] === 'fetch';
}

/**
 * ارسال هدرهای امنیتی و جلوگیری از کش
 */
function send_security_headers() {
    header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
    header('Pragma: no-cache');
    header('X-Robots-Tag: noindex, nofollow');
    header('X-Content-Type-Options: nosniff');
    header('Referrer-Policy: no-referrer');
    header('X-Frame-Options: DENY');
    header('Permissions-Policy: geolocation=(self), microphone=(), payment=(), usb=()');
    // فقط اسکریپت‌های فایل‌های خود سامانه اجرا می‌شوند؛ کد تزریق‌شده در متن صفحه اجرا نمی‌شود
    header("Content-Security-Policy: default-src 'self'; script-src 'self'; style-src 'self' 'unsafe-inline'; img-src 'self' data: blob:; font-src 'self'; connect-src 'self'; object-src 'none'; base-uri 'none'; form-action 'self'; frame-ancestors 'none'");
}

/**
 * پاسخ JSON استاندارد
 */
function json_response($data, $statusCode = 200) {
    send_security_headers();
    http_response_code($statusCode);
    header('Content-Type: application/json; charset=UTF-8');
    echo json_encode($data, JSON_UNESCAPED_UNICODE);
    exit;
}

/**
 * رندر قالب با Layout
 */
function render_view($viewName, $data = [], $layout = 'layout') {
    extract($data);
    $viewFile = __DIR__ . '/../views/' . $viewName . '.php';
    if (!file_exists($viewFile)) {
        die('قالب پیدا نشد: ' . e($viewName));
    }

    ob_start();
    include $viewFile;
    $content = ob_get_clean();

    if ($layout) {
        $layoutFile = __DIR__ . '/../views/' . $layout . '.php';
        if (file_exists($layoutFile)) {
            include $layoutFile;
            return;
        }
    }

    echo $content;
}

/**
 * پاکسازی دوره‌ای رکوردهای تاریخ‌گذشته rate_limits
 */
function clean_old_rate_limits($pdo) {
    // اجرای تصادفی با شانس ۵٪
    if (mt_rand(1, 100) <= 5) {
        try {
            // حذف رکوردهای قدیمی‌تر از ۲۴ ساعت
            $cutoff = gmdate('Y-m-d H:i:s', time() - 86400);
            $stmt = $pdo->prepare('DELETE FROM rate_limits WHERE created_at < :cutoff');
            $stmt->execute(['cutoff' => $cutoff]);
        } catch (Exception $e) {
            // نادیده گرفتن خطا در پاکسازی پیش‌زمینه
        }
    }
}

/**
 * بررسی محدودیت نرخ (Rate Limiting)
 */
function check_rate_limit($pdo, $kind, $key, $maxAttempts, $windowSeconds) {
    clean_old_rate_limits($pdo);
    $keyHash = hash('sha256', (string)$key);
    $since = gmdate('Y-m-d H:i:s', time() - $windowSeconds);

    $stmt = $pdo->prepare('
        SELECT COUNT(*) as cnt 
        FROM rate_limits 
        WHERE kind = :kind AND key_hash = :hash AND created_at >= :since
    ');
    $stmt->execute([
        'kind' => $kind,
        'hash' => $keyHash,
        'since' => $since,
    ]);
    $row = $stmt->fetch();
    // بستن صریح کرسر: در SQLite کرسر باز، تراکنش خواندن را باز نگه می‌دارد و نوشتن بعدی را با خطای قفل مواجه می‌کند
    $stmt->closeCursor();
    return ((int)$row['cnt'] < (int)$maxAttempts);
}

/**
 * ثبت یک تلاش در جدول rate_limits
 */
function record_rate_limit($pdo, $kind, $key) {
    $keyHash = hash('sha256', (string)$key);
    $now = gmdate('Y-m-d H:i:s');
    $stmt = $pdo->prepare('
        INSERT INTO rate_limits (kind, key_hash, created_at) 
        VALUES (:kind, :hash, :created_at)
    ');
    $stmt->execute([
        'kind' => $kind,
        'hash' => $keyHash,
        'created_at' => $now,
    ]);
}

/**
 * نمایش صفحه پیام کاربرپسند (به جای متن خام die) و توقف اجرا
 */
function show_message_page($statusCode, $title, $text, $icon = 'info', $link = null, $linkText = null) {
    send_security_headers();
    http_response_code($statusCode);
    if (is_fetch_request()) {
        json_response(['error' => $text], $statusCode);
    }
    render_view('message', [
        'page_title' => $title,
        'message_title' => $title,
        'message_text' => $text,
        'message_icon' => $icon,
        'message_link' => $link,
        'message_link_text' => $linkText,
    ]);
    exit;
}

/**
 * نمایش صفحه ۴۰۴ همسان و امن
 */
function show_404() {
    send_security_headers();
    http_response_code(404);
    if (is_fetch_request()) {
        json_response(['error' => 'مورد درخواستی پیدا نشد یا حذف شده است.'], 404);
    }
    render_view('404', [
        'page_title' => 'صفحه پیدا نشد - ۴۰۴',
    ]);
    exit;
}

/**
 * تبدیل کد رنگ هگزادسیمال به گرادیانت، هاله نوری و پالت گلسمورفیسم اختصاصی
 */
function get_tag_color_palette($hex) {
    $hex = trim((string)$hex);
    if (!preg_match('/^#?([0-9a-fA-F]{3}|[0-9a-fA-F]{6})$/', $hex)) {
        $hex = '#94a3b8'; // تگ بدون رنگ: خاکستری خنثی
    }
    if (strpos($hex, '#') !== 0) {
        $hex = '#' . $hex;
    }
    if (strlen($hex) === 4) {
        $hex = '#' . $hex[1] . $hex[1] . $hex[2] . $hex[2] . $hex[3] . $hex[3];
    }

    $r = hexdec(substr($hex, 1, 2));
    $g = hexdec(substr($hex, 3, 2));
    $b = hexdec(substr($hex, 5, 2));

    // رنگ روشن‌تر برای های‌لایت گرادیانت
    $rLight = min(255, (int)round($r + (255 - $r) * 0.42));
    $gLight = min(255, (int)round($g + (255 - $g) * 0.42));
    $bLight = min(255, (int)round($b + (255 - $b) * 0.42));
    $lightHex = sprintf("#%02x%02x%02x", $rLight, $gLight, $bLight);

    // محاسبه رنگ تیره‌تر برای سایه و عمق گرادیانت
    $rDark = max(0, (int)round($r * 0.62));
    $gDark = max(0, (int)round($g * 0.62));
    $bDark = max(0, (int)round($b * 0.62));
    $darkHex = sprintf("#%02x%02x%02x", $rDark, $gDark, $bDark);

    return [
        'hex' => $hex,
        'r' => $r,
        'g' => $g,
        'b' => $b,
        'light' => $lightHex,
        'dark' => $darkHex,
        'glow' => "rgba({$r}, {$g}, {$b}, 0.55)",
        'glow_soft' => "rgba({$r}, {$g}, {$b}, 0.28)",
        'subtle' => "rgba({$r}, {$g}, {$b}, 0.12)",
        'border' => "rgba({$r}, {$g}, {$b}, 0.45)",
        'gradient' => "linear-gradient(135deg, {$lightHex} 0%, {$hex} 50%, {$darkHex} 100%)",
        'ambient' => "radial-gradient(ellipse 90% 60% at 50% -10%, rgba({$r}, {$g}, {$b}, 0.38) 0%, rgba({$r}, {$g}, {$b}, 0.1) 45%, transparent 75%)",
    ];
}

/**
 * اعتبارسنجی و یکسان‌سازی کد رنگ هگز (#rrggbb)؛ در صورت نامعتبر بودن مقدار پیش‌فرض برمی‌گردد
 */
function normalize_hex($hex, $default = '#94a3b8') {
    $hex = is_array($hex) ? '' : strtolower(trim((string)$hex));
    if (preg_match('/^#?([0-9a-f]{3})$/', $hex, $m)) {
        $h = $m[1];
        return '#' . $h[0] . $h[0] . $h[1] . $h[1] . $h[2] . $h[2];
    }
    if (preg_match('/^#?([0-9a-f]{6})$/', $hex, $m)) {
        return '#' . $m[1];
    }
    return $default;
}

/**
 * طول رشته یونیکد (با پشتیبانی از نبود mbstring)
 */
function str_len_u($str) {
    return function_exists('mb_strlen') ? mb_strlen((string)$str, 'UTF-8') : strlen((string)$str);
}

/**
 * کوتاه‌سازی رشته یونیکد به حداکثر طول مجاز ستون پایگاه‌داده
 */
function str_limit_u($str, $max) {
    $str = is_array($str) ? '' : trim((string)$str);
    if (function_exists('mb_substr')) {
        return mb_substr($str, 0, $max, 'UTF-8');
    }
    return substr($str, 0, $max);
}

/**
 * آیا درایور پایگاه‌داده MySQL/MariaDB است؟
 */
function db_is_mysql($pdo) {
    return strpos($pdo->getAttribute(PDO::ATTR_DRIVER_NAME), 'mysql') !== false;
}

/**
 * شروع تراکنشی که از همان ابتدا قفل نوشتن را در اختیار دارد.
 *
 * در SQLite تراکنشی که اول می‌خواند و بعد می‌نویسد، زیر بار همزمان با خطای
 * «database is locked» شکست می‌خورد (ارتقای قفل خواندن به نوشتن منتظر نمی‌ماند).
 * یک نوشتن بی‌اثر در ابتدای تراکنش باعث می‌شود درخواست در صف بماند.
 */
function begin_write($pdo) {
    $pdo->beginTransaction();
    if (!db_is_mysql($pdo)) {
        $pdo->exec("UPDATE app_meta SET value = value WHERE name = 'schema_version'");
    }
}

/**
 * گرفتن قفل نوشتن روی ردیف تگ داخل تراکنش جاری.
 *
 * MySQL: با SELECT ... FOR UPDATE ردیف قفل می‌شود.
 * SQLite: یک UPDATE بی‌اثر به عنوان اولین دستور تراکنش، قفل نوشتن پایگاه‌داده را فوراً می‌گیرد
 * تا تراکنش‌های همزمان به جای خطای SQLITE_BUSY (ارتقای قفل خواندن به نوشتن) منتظر بمانند (busy_timeout).
 */
function lock_tag_row($pdo, $tagId) {
    if (db_is_mysql($pdo)) {
        $stmt = $pdo->prepare('SELECT id, color_id, status FROM tags WHERE id = :id FOR UPDATE');
        $stmt->execute(['id' => (int)$tagId]);
        $row = $stmt->fetch();
        $stmt->closeCursor();
        return $row;
    }
    $pdo->prepare('UPDATE tags SET id = id WHERE id = :id')->execute(['id' => (int)$tagId]);
    $stmt = $pdo->prepare('SELECT id, color_id, status FROM tags WHERE id = :id');
    $stmt->execute(['id' => (int)$tagId]);
    $row = $stmt->fetch();
    $stmt->closeCursor();
    return $row;
}

/**
 * بازشماری رتبه‌های ثبت‌های یک تگ به ترتیب زمان ثبت (۱، ۲، ۳، ...)
 *
 * برای جلوگیری از نقض قید یکتای (tag_id, rank) در حین به‌روزرسانی، ابتدا رتبه‌ها
 * به مقادیر منفی موقت منتقل و سپس مقدار نهایی نوشته می‌شود.
 */
function renumber_tag_claims($pdo, $tagId) {
    $remStmt = $pdo->prepare('SELECT id FROM claims WHERE tag_id = :tag_id ORDER BY created_at ASC, id ASC');
    $remStmt->execute(['tag_id' => (int)$tagId]);
    $ids = $remStmt->fetchAll(PDO::FETCH_COLUMN);

    $upStmt = $pdo->prepare('UPDATE claims SET `rank` = :rank WHERE id = :id');
    $k = 1;
    foreach ($ids as $id) {
        $upStmt->execute(['rank' => -$k, 'id' => $id]);
        $k++;
    }
    $k = 1;
    foreach ($ids as $id) {
        $upStmt->execute(['rank' => $k, 'id' => $id]);
        $k++;
    }
}

/**
 * ساخت ردیف‌های امتیاز صفر برای جایگاه‌هایی که هنوز در جدول امتیاز رنگ‌های رویداد وجود ندارند
 */
function seed_color_points($pdo, $eventId, $positionsCount) {
    $ins = db_is_mysql($pdo)
        ? $pdo->prepare('INSERT IGNORE INTO color_points (color_id, `rank`, points) VALUES (:cid, :rank, 0)')
        : $pdo->prepare('INSERT OR IGNORE INTO color_points (color_id, `rank`, points) VALUES (:cid, :rank, 0)');
    $colStmt = $pdo->prepare('SELECT id FROM colors WHERE event_id = :eid');
    $colStmt->execute(['eid' => (int)$eventId]);
    foreach ($colStmt->fetchAll(PDO::FETCH_COLUMN) as $cid) {
        for ($r = 1; $r <= (int)$positionsCount; $r++) {
            $ins->execute(['cid' => (int)$cid, 'rank' => $r]);
        }
    }
}

/**
 * بررسی تعلق رنگ به رویداد؛ در غیر این صورت null (بدون رنگ) برمی‌گردد
 */
function valid_event_color_id($pdo, $eventId, $colorId) {
    if (empty($colorId)) {
        return null;
    }
    $stmt = $pdo->prepare('SELECT id FROM colors WHERE id = :id AND event_id = :eid LIMIT 1');
    $stmt->execute(['id' => (int)$colorId, 'eid' => (int)$eventId]);
    return $stmt->fetch() ? (int)$colorId : null;
}

/**
 * توکن تصادفی برای لینک عمومی لیدربورد
 */
function generate_board_token() {
    return base64url_encode(random_bytes(16));
}

/* ==========================================================================
   رمز تیم (اختیاری): جلوی ثبت تگ به نام تیم‌های دیگر را می‌گیرد
   ========================================================================== */

/**
 * رمز ۶ رقمی تیم
 */
function generate_team_pin() {
    return (string)random_int(100000, 999999);
}

/**
 * ساخت رمز برای تیم‌هایی از رویداد که هنوز رمز ندارند
 */
function ensure_team_pins($pdo, $eventId) {
    $up = $pdo->prepare('UPDATE teams SET pin = :p WHERE id = :id');
    foreach (db_all($pdo, "SELECT id FROM teams WHERE event_id = :e AND (pin IS NULL OR pin = '')", ['e' => (int)$eventId]) as $tm) {
        $up->execute(['p' => generate_team_pin(), 'id' => (int)$tm['id']]);
    }
}

/**
 * تبدیل ارقام فارسی و عربی به انگلیسی (normalize_digits هر چیز غیر از رقم را هم حذف می‌کند)
 */
function latin_digits($str) {
    $str = str_replace(['۰', '۱', '۲', '۳', '۴', '۵', '۶', '۷', '۸', '۹'], ['0', '1', '2', '3', '4', '5', '6', '7', '8', '9'], (string)$str);
    return str_replace(['٠', '١', '٢', '٣', '٤', '٥', '٦', '٧', '٨', '٩'], ['0', '1', '2', '3', '4', '5', '6', '7', '8', '9'], $str);
}

function normalize_digits($str) {
    return preg_replace('/\D+/', '', latin_digits($str));
}

function team_pass_signature($pdo, $eventId, $team) {
    return hash_hmac('sha256', 'team-pin|' . (int)$eventId . '|' . (int)$team['id'] . '|' . $team['pin'], app_secret($pdo));
}

/**
 * تیمی که این گوشی رمز آن را قبلاً درست وارد کرده است (کوکی امضاشده؛ با تغییر رمز تیم باطل می‌شود)
 *
 * @return array|null ردیف تیم
 */
function get_pin_passed_team($pdo, $eventId) {
    $name = 'nfc_team_' . (int)$eventId;
    if (empty($_COOKIE[$name]) || !preg_match('/^(\d+)\.([0-9a-f]{64})$/', $_COOKIE[$name], $m)) {
        return null;
    }
    $team = db_one($pdo, 'SELECT id, name, pin FROM teams WHERE id = :id AND event_id = :e', ['id' => (int)$m[1], 'e' => (int)$eventId]);
    return ($team && $team['pin'] !== null && hash_equals(team_pass_signature($pdo, $eventId, $team), $m[2])) ? $team : null;
}

function set_pin_passed_team($pdo, $eventId, $team) {
    set_app_cookie('nfc_team_' . (int)$eventId, (int)$team['id'] . '.' . team_pass_signature($pdo, $eventId, $team), time() + 30 * 86400);
}

/**
 * تنظیم کوکی HttpOnly محدود به مسیر برنامه
 */
function set_app_cookie($name, $value, $expires) {
    $path = defined('BASE_PATH') && BASE_PATH !== '' ? BASE_PATH : '/';
    if (PHP_VERSION_ID >= 70300) {
        setcookie($name, $value, [
            'expires' => $expires,
            'path' => $path,
            'secure' => is_ssl(),
            'httponly' => true,
            'samesite' => 'Lax',
        ]);
    } else {
        setcookie($name, $value, $expires, $path . '; samesite=Lax', '', is_ssl(), true);
    }
    $_COOKIE[$name] = $value;
}

/**
 * شناسه ماندگار دستگاه (گوشی) برای قابلیت «قفل گوشی روی تیم»
 *
 * در کوکی HttpOnly با عمر ۱۸۰ روز نگهداری می‌شود. اگر $createIfMissing فعال باشد
 * و کوکی وجود نداشته باشد، شناسه جدید ساخته و کوکی تنظیم می‌شود.
 *
 * @return string|null
 */
function get_device_id($createIfMissing = false) {
    $name = 'nfc_device';
    if (isset($_COOKIE[$name]) && is_string($_COOKIE[$name]) && preg_match('/^[A-Za-z0-9_-]{22}$/', $_COOKIE[$name])) {
        return $_COOKIE[$name];
    }
    if (!$createIfMissing) {
        return null;
    }
    $id = base64url_encode(random_bytes(16));
    set_app_cookie($name, $id, time() + 180 * 86400);
    return $id;
}

/**
 * هش شناسه دستگاه برای ذخیره در پایگاه‌داده (شناسه خام ذخیره نمی‌شود)
 */
function device_hash($deviceId) {
    return hash('sha256', 'nfc-device|' . (string)$deviceId);
}

/**
 * تیمی که این دستگاه در رویداد به آن قفل شده است (یا null)
 *
 * @return array|null ['team_id' => int, 'team_name' => string]
 */
function get_device_lock($pdo, $eventId, $deviceId) {
    if (empty($deviceId)) {
        return null;
    }
    $stmt = $pdo->prepare('
        SELECT dl.team_id, tm.name AS team_name
        FROM device_locks dl
        INNER JOIN teams tm ON tm.id = dl.team_id
        WHERE dl.event_id = :eid AND dl.device_hash = :h
        LIMIT 1
    ');
    $stmt->execute(['eid' => (int)$eventId, 'h' => device_hash($deviceId)]);
    $row = $stmt->fetch();
    $stmt->closeCursor();
    return $row ?: null;
}

/* ==========================================================================
   فرم‌های جدولی بزرگ
   PHP فیلدهای بیشتر از max_input_vars (پیش‌فرض ۱۰۰۰) را بی‌صدا دور می‌ریزد. برای همین
   مرورگر فقط ردیف‌های تغییرکرده را در یک فیلد JSON می‌فرستد، و آخرین فیلد فرم (form_end)
   نشان می‌دهد که فرم کامل رسیده است.
   ========================================================================== */

/**
 * اگر فرم ناقص رسیده باشد، چیزی ذخیره نمی‌شود و کاربر باخبر می‌شود
 */
function require_complete_form($backUrl) {
    if (empty($_POST['form_end'])) {
        flash_set('error', 'فرم کامل به سرور نرسید (تعداد ردیف‌ها از سقف max_input_vars هاست بیشتر است) و چیزی ذخیره نشد. صفحه را تازه کنید و دوباره تلاش کنید.', 'error');
        redirect_to($backUrl);
    }
}

/**
 * ردیف‌های ارسالی یک جدول: [شناسه => [فیلد => مقدار]]
 */
function bulk_rows($field, $backUrl) {
    if (isset($_POST['rows_json']) && $_POST['rows_json'] !== '') {
        $rows = json_decode($_POST['rows_json'], true);
        return is_array($rows) ? $rows : [];
    }
    require_complete_form($backUrl);
    return isset($_POST[$field]) ? $_POST[$field] : [];
}

/* ==========================================================================
   محدودیت واقعی حجم آپلود (کمترین مقدار بین سقف برنامه و تنظیمات PHP سرور)
   ========================================================================== */

function ini_bytes($name) {
    $v = trim((string)ini_get($name));
    $n = (float)$v;
    switch (strtolower(substr($v, -1))) {
        case 'g': $n *= 1024;
            // no break
        case 'm': $n *= 1024;
            // no break
        case 'k': $n *= 1024;
    }
    return (int)$n;
}

/**
 * سقف واقعی حجم یک فایل بر حسب بایت
 */
function upload_limit($appMaxMb) {
    $limits = [$appMaxMb * 1024 * 1024];
    foreach (['upload_max_filesize', 'post_max_size'] as $k) {
        $b = ini_bytes($k);
        if ($b > 0) {
            $limits[] = $b;
        }
    }
    return min($limits);
}

/**
 * نمایش حجم به مگابایت با ارقام فارسی
 */
function fa_mb($bytes) {
    $mb = $bytes / 1048576;
    return fa_num($mb >= 10 || abs($mb - round($mb)) < 0.05 ? (string)round($mb) : number_format($mb, 1, '٫', ''));
}

/**
 * پیام قابل فهم برای خطاهای آپلود PHP
 */
function upload_error_text($code, $what, $limitBytes) {
    if (in_array((int)$code, [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true)) {
        return 'حجم ' . $what . ' بیش از حد مجاز است (حداکثر ' . fa_mb($limitBytes) . ' مگابایت).';
    }
    if ((int)$code === UPLOAD_ERR_PARTIAL) {
        return 'ارسال ' . $what . ' نیمه‌کاره ماند؛ اتصال اینترنت را بررسی و دوباره تلاش کنید.';
    }
    if ((int)$code === UPLOAD_ERR_NO_FILE) {
        return $what . ' انتخاب نشده است.';
    }
    return 'سرور نتوانست ' . $what . ' را ذخیره کند (کد ' . (int)$code . '). با پشتیبانی هاست تماس بگیرید.';
}

/**
 * تیمی که این گوشی (نشست) آخرین بار در رویداد برای آن ثبت کرده است
 */
function get_session_team($eventId) {
    return isset($_SESSION['my_team'][(int)$eventId]) ? (int)$_SESSION['my_team'][(int)$eventId] : 0;
}

/** آیا همین گوشی (نشست) واقعاً برای این تیم تگی ثبت کرده است؟ انتخاب نام تیم در صفحه شروع کافی نیست. */
function session_claimed_for($eventId, $teamId) {
    return isset($_SESSION['claimed_team'][(int)$eventId]) && (int)$_SESSION['claimed_team'][(int)$eventId] === (int)$teamId;
}

function set_session_team($eventId, $teamId) {
    $_SESSION['my_team'][(int)$eventId] = (int)$teamId;
}

/**
 * آدرس فایل‌های استاتیک همراه با نسخه (زمان تغییر فایل) برای جلوگیری از نمایش نسخه قدیمی از کش مرورگر
 */
function asset_url($path) {
    $path = '/' . ltrim($path, '/');
    $abs = dirname(__DIR__) . $path;
    $v = is_file($abs) ? filemtime($abs) : 0;
    return path_url($path) . ($v ? '?v=' . $v : '');
}

/* ==========================================================================
   پالت رنگ برند (گرادیان‌های سیال پس‌زمینه و شیشه‌ها)
   ========================================================================== */

/**
 * پالت پیش‌فرض سامانه: صورتی، آبی، بنفش
 */
function default_brand_palette() {
    return ['#ec4899', '#3b82f6', '#8b5cf6'];
}

/**
 * پالت‌های آماده برای انتخاب سریع در تنظیمات رویداد
 */
function brand_palette_presets() {
    return [
        'پیش‌فرض' => ['#ec4899', '#3b82f6', '#8b5cf6'],
        'اقیانوسی' => ['#06b6d4', '#3b82f6', '#6366f1'],
        'غروب' => ['#f97316', '#ec4899', '#a855f7'],
        'جنگلی' => ['#22c55e', '#14b8a6', '#0ea5e9'],
        'طلایی شب' => ['#f59e0b', '#ef4444', '#7c3aed'],
        'یاسی' => ['#d946ef', '#a78bfa', '#818cf8'],
        'مرجانی' => ['#fb7185', '#f472b6', '#38bdf8'],
    ];
}

/**
 * پالت یک رویداد (ستون‌های brand_1..3) با جایگزینی مقادیر خالی/نامعتبر از پالت پیش‌فرض
 */
function event_brand_palette($row) {
    $def = default_brand_palette();
    $out = [];
    for ($i = 1; $i <= 3; $i++) {
        $v = is_array($row) && isset($row['brand_' . $i]) ? $row['brand_' . $i] : '';
        $out[] = ($v !== '' && $v !== null) ? normalize_hex($v, $def[$i - 1]) : $def[$i - 1];
    }
    return $out;
}

/**
 * آیا رویداد پالت اختصاصی دارد؟
 */
function event_has_custom_palette($row) {
    return is_array($row) && (!empty($row['brand_1']) || !empty($row['brand_2']) || !empty($row['brand_3']));
}

/**
 * متغیرهای CSS پالت برای تزریق در <style>
 */
function brand_css_vars($palette) {
    $css = ':root{';
    foreach (array_values($palette) as $i => $hex) {
        $hex = normalize_hex($hex, default_brand_palette()[$i]);
        $n = $i + 1;
        $css .= '--brand-' . $n . ':' . $hex . ';--brand-' . $n . '-rgb:' . hexdec(substr($hex, 1, 2)) . ',' . hexdec(substr($hex, 3, 2)) . ',' . hexdec(substr($hex, 5, 2)) . ';--brand-' . $n . '-dark:' . readable_brand($hex) . ';';
    }
    return $css . '}';
}

/** همان رنگ، آن‌قدر تیره که با سفید کنتراست دست‌کم ۵ داشته باشد (نسخه مرورگر: readable در admin.js) */
function readable_brand($hex) {
    $rgb = [hexdec(substr($hex, 1, 2)), hexdec(substr($hex, 3, 2)), hexdec(substr($hex, 5, 2))];
    for ($k = 1.0; $k > 0; $k -= 0.02) {
        $lum = 0;
        foreach ([0.2126, 0.7152, 0.0722] as $i => $w) {
            $v = round($rgb[$i] * $k) / 255;
            $lum += $w * ($v <= 0.03928 ? $v / 12.92 : pow(($v + 0.055) / 1.055, 2.4));
        }
        if (1.05 / ($lum + 0.05) >= 5.0) {
            break;
        }
    }
    return sprintf('#%02x%02x%02x', round($rgb[0] * $k), round($rgb[1] * $k), round($rgb[2] * $k));
}

/**
 * فونت اختصاصی رویداد (WOFF2 بارگذاری‌شده) برای صفحه‌های شرکت‌کنندگان
 */
function brand_font_css($event) {
    if (empty($event['font_path']) || !preg_match('#^assets/uploads/font_\d+_[0-9a-f]{16}\.woff2$#', $event['font_path'])) {
        return '';
    }
    return '@font-face{font-family:EventFont;src:url("' . path_url('/' . $event['font_path']) . '") format("woff2");font-weight:100 900;font-display:swap}'
        . ':root,html[lang=fa]{--font:' . (current_lang() === 'fa' ? 'FaDigits,' : '') . 'EventFont,Vazirmatn,Tahoma,sans-serif}';
}

/** لوگوی رویداد (اگر فایل آن روی سرور باشد) */
function event_logo_url($event) {
    return (!empty($event['logo_path']) && strpos($event['logo_path'], 'assets/uploads/') === 0 && is_file(dirname(__DIR__) . '/' . $event['logo_path']))
        ? path_url('/' . $event['logo_path']) : null;
}

/**
 * لایه پس‌زمینه مایع (لکه‌های گرادیانی متحرک)
 */
function liquid_background_html() {
    return '<div class="liquid-bg" aria-hidden="true"><span class="liquid-blob liquid-blob-1"></span><span class="liquid-blob liquid-blob-2"></span><span class="liquid-blob liquid-blob-3"></span><span class="liquid-blob liquid-blob-4"></span></div>';
}
