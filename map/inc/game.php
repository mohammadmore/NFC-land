<?php
/**
 * NFC Event Tag Scoring - زمان‌بندی، امتیاز دستی، آمادگی رویداد، تاریخچه تغییرات و الگوها
 */

if (!defined('APP_INIT')) {
    die('دسترسی مستقیم مجاز نیست.');
}

/* ==========================================================================
   زمان‌بندی: زمان‌ها در پایگاه‌داده UTC و در پنل به تاریخ شمسی و وقت ایران هستند
   ========================================================================== */

function app_timezone() {
    return new DateTimeZone(defined('APP_TIMEZONE') ? APP_TIMEZONE : 'Asia/Tehran');
}

/** ثانیه‌های یونیکس از زمان UTC ذخیره‌شده */
function utc_ts($utc) {
    return empty($utc) ? null : (new DateTime($utc, new DateTimeZone('UTC')))->getTimestamp();
}

/**
 * مرحله رویداد: off (غیرفعال) | before (شروع نشده) | running | after (تمام شده)
 */
function event_phase($ev, $now = null) {
    $now = $now === null ? time() : $now;
    if (empty($ev['is_active'])) {
        return 'off';
    }
    if (!empty($ev['starts_at']) && $now < utc_ts($ev['starts_at'])) {
        return 'before';
    }
    if (!empty($ev['ends_at']) && $now >= utc_ts($ev['ends_at'])) {
        return 'after';
    }
    return 'running';
}

function event_phase_label($phase) {
    $l = ['off' => 'غیرفعال', 'before' => 'هنوز شروع نشده', 'running' => 'در حال برگزاری', 'after' => 'پایان یافته'];
    return $l[$phase];
}

function event_phase_badge($ev) {
    $phase = event_phase($ev);
    $c = ['off' => 'badge-secondary', 'before' => 'badge-info', 'running' => 'badge-success', 'after' => 'badge-secondary'];
    return '<span class="badge ' . $c[$phase] . '">' . e(event_phase_label($phase)) . '</span>';
}

/**
 * تبدیل تاریخ شمسی (۱۴۰۵/۰۲/۱۵) و ساعت (۱۸:۳۰) به UTC
 *
 * @return string|null|false null یعنی خالی، false یعنی نامعتبر
 */
function jalali_input_to_utc($date, $time) {
    $toEn = function ($s) {
        return trim(str_replace(
            ['۰', '۱', '۲', '۳', '۴', '۵', '۶', '۷', '۸', '۹', '٠', '١', '٢', '٣', '٤', '٥', '٦', '٧', '٨', '٩'],
            ['0', '1', '2', '3', '4', '5', '6', '7', '8', '9', '0', '1', '2', '3', '4', '5', '6', '7', '8', '9'], (string)$s));
    };
    $date = $toEn($date);
    $time = $toEn($time);
    if ($date === '' && $time === '') {
        return null;
    }
    if (!preg_match('#^(1[34]\d\d)[/\-.](\d{1,2})[/\-.](\d{1,2})$#', $date, $d) || !preg_match('/^(\d{1,2}):(\d{2})(?::\d{2})?$/', $time, $t)) {
        return false;
    }
    list(, $jy, $jm, $jd) = array_map('intval', $d);
    if ($jm < 1 || $jm > 12 || $jd < 1 || $jd > ($jm <= 6 ? 31 : 30) || (int)$t[1] > 23 || (int)$t[2] > 59) {
        return false;
    }
    // نوروز بین ۱۹ تا ۲۲ مارس است؛ روز معادل با همان تابع تبدیل موجود پیدا می‌شود تا رفت و برگشت همیشه یکسان باشد
    $dayOfYear = $jm <= 7 ? ($jm - 1) * 31 + $jd - 1 : 186 + ($jm - 7) * 30 + $jd - 1;
    $guess = new DateTime(($jy + 621) . '-03-19', new DateTimeZone('UTC'));
    $guess->modify('+' . $dayOfYear . ' days');
    for ($i = 0; $i < 5; $i++) {
        if (array_map('intval', gregorian_to_jalali((int)$guess->format('Y'), (int)$guess->format('n'), (int)$guess->format('j'))) === [$jy, $jm, $jd]) {
            $local = new DateTime($guess->format('Y-m-d') . sprintf(' %02d:%02d:00', $t[1], $t[2]), app_timezone());
            return $local->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:s');
        }
        $guess->modify('+1 day');
    }
    return false; // مثلاً ۳۰ اسفند در سال غیرکبیسه
}

/** @return array [تاریخ شمسی، ساعت] برای پر کردن فرم */
function utc_to_jalali_input($utc) {
    if (empty($utc)) {
        return ['', ''];
    }
    list($d, $t) = get_jalali_date_time_parts($utc);
    return [$d, substr($t, 0, 5)];
}

/* ==========================================================================
   پیدا شدن تگ‌ها توسط تیم (ثبت امتیازدار یا رسیدن پس از پر شدن ظرفیت)
   ========================================================================== */

/** تگ‌های در جریان بازی به ترتیب مسیر */
function active_event_tags($pdo, $event) {
    $sql = "SELECT id, name, status, hint, route_order FROM tags WHERE event_id = :e AND status NOT IN ('collected', 'missing')";
    if (!empty($event['only_placed_tags']) && !empty($event['venue_id'])) {
        $sql .= " AND status <> 'new'";
    }
    return db_all($pdo, $sql . ' ORDER BY route_order ASC, id ASC', ['e' => (int)$event['id']]);
}

/** @return array [شناسه تگ => true] */
function team_found_tags($pdo, $teamId) {
    $found = [];
    foreach (db_all($pdo, 'SELECT tag_id FROM claims WHERE team_id = :a UNION SELECT tag_id FROM late_visits WHERE team_id = :b', ['a' => (int)$teamId, 'b' => (int)$teamId]) as $r) {
        $found[(int)$r['tag_id']] = true;
    }
    return $found;
}

/** تگ بعدی تیم در بازی مرحله‌ای (یا null اگر همه پیدا شده‌اند) */
function team_next_tag($pdo, $event, $teamId) {
    $found = team_found_tags($pdo, $teamId);
    foreach (active_event_tags($pdo, $event) as $t) {
        if (!isset($found[(int)$t['id']])) {
            return $t;
        }
    }
    return null;
}

/** یکسان‌سازی جواب: ی/ک عربی، ارقام فارسی، فاصله و حروف بزرگ مهم نیستند */
function normalize_answer($s) {
    $s = str_replace(['ي', 'ى', 'ك', 'ة', 'أ', 'إ', 'آ', "\u{200c}", 'ـ'], ['ی', 'ی', 'ک', 'ه', 'ا', 'ا', 'ا', ' ', ''], (string)$s);
    $s = str_replace(['۰', '۱', '۲', '۳', '۴', '۵', '۶', '۷', '۸', '۹', '٠', '١', '٢', '٣', '٤', '٥', '٦', '٧', '٨', '٩'],
        ['0', '1', '2', '3', '4', '5', '6', '7', '8', '9', '0', '1', '2', '3', '4', '5', '6', '7', '8', '9'], $s);
    $s = function_exists('mb_strtolower') ? mb_strtolower($s, 'UTF-8') : strtolower($s);
    return trim(preg_replace('/\s+/u', ' ', $s));
}

/** جواب‌های قابل قبول با | یا ویرگول فارسی جدا می‌شوند */
function answer_is_correct($expected, $given) {
    $given = normalize_answer($given);
    foreach (preg_split('/[|،]/u', (string)$expected) as $opt) {
        $opt = normalize_answer($opt);
        if ($opt !== '' && $opt === $given) {
            return true;
        }
    }
    return false;
}

/* ==========================================================================
   عکس مأموریت تیم‌ها
   ========================================================================== */

function claim_photos_dir() {
    $dir = dirname(__DIR__) . '/data/claim_photos';
    if (!is_dir($dir)) {
        @mkdir($dir, 0755, true);
    }
    return $dir;
}

function delete_claim_photo($file) {
    if (!empty($file) && preg_match('/^e\d+_[0-9a-f]{16}\.(jpg|png|webp)$/', $file)) {
        @unlink(claim_photos_dir() . '/' . $file);
    }
}

function delete_event_claim_photos($eventId) {
    foreach (glob(claim_photos_dir() . '/e' . (int)$eventId . '_*') ?: [] as $f) {
        @unlink($f);
    }
}

function serve_claim_photo($pdo, $claimId, $me) {
    $row = db_one($pdo, 'SELECT cl.photo, tg.event_id FROM claims cl INNER JOIN tags tg ON tg.id = cl.tag_id WHERE cl.id = :id', ['id' => (int)$claimId]);
    if (!$row || empty($row['photo']) || $me['role'] === 'placer' || !can_access_event($pdo, $me, $row['event_id'])) {
        show_404();
    }
    $path = claim_photos_dir() . '/' . basename($row['photo']);
    if (!is_file($path)) {
        show_404();
    }
    $types = ['jpg' => 'image/jpeg', 'png' => 'image/png', 'webp' => 'image/webp'];
    header_remove('Pragma');
    header('Cache-Control: private, max-age=86400');
    header('Content-Type: ' . $types[pathinfo($path, PATHINFO_EXTENSION)]);
    header('Content-Length: ' . filesize($path));
    readfile($path);
    exit;
}

/* ==========================================================================
   ثبت دستی و امتیاز داور
   ========================================================================== */

/**
 * ثبت یک تگ برای تیم توسط مدیر (گوشی خراب، تگ معیوب). زمان مسابقه و وضعیت تگ بررسی نمی‌شود؛ ظرفیت چرا.
 *
 * @return string|null متن خطا یا null در صورت موفقیت
 */
function manual_claim($pdo, $event, $tagId, $teamId) {
    $eventId = (int)$event['id'];
    begin_write($pdo);
    try {
        $tag = lock_tag_row($pdo, (int)$tagId);
        $err = null;
        if (!$tag || (int)db_val($pdo, 'SELECT event_id FROM tags WHERE id = :t', ['t' => (int)$tagId]) !== $eventId
            || db_val($pdo, 'SELECT id FROM teams WHERE id = :m AND event_id = :e', ['m' => (int)$teamId, 'e' => $eventId]) === null) {
            $err = 'تیم و تگ را از فهرست انتخاب کنید.';
        } elseif (db_val($pdo, 'SELECT id FROM claims WHERE tag_id = :t AND team_id = :m', ['t' => (int)$tagId, 'm' => (int)$teamId]) !== null) {
            $err = 'این تیم قبلاً همین تگ را ثبت کرده است.';
        } else {
            $n = (int)db_val($pdo, 'SELECT COUNT(*) FROM claims WHERE tag_id = :t', ['t' => (int)$tagId]);
            if ($n >= (int)$event['positions_count']) {
                $err = 'ظرفیت این تگ پر است. در صورت نیاز «امتیاز اضافه» بدهید.';
            }
        }
        if ($err !== null) {
            $pdo->rollBack();
            return $err;
        }
        db_run($pdo, 'INSERT INTO claims (tag_id, team_id, `rank`, created_at) VALUES (:t, :m, :r, :c)', ['t' => (int)$tagId, 'm' => (int)$teamId, 'r' => $n + 1, 'c' => gmdate('Y-m-d H:i:s')]);
        db_run($pdo, 'DELETE FROM late_visits WHERE tag_id = :t AND team_id = :m', ['t' => (int)$tagId, 'm' => (int)$teamId]);
        $pdo->commit();
        return null;
    } catch (Exception $ex) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $ex;
    }
}

function event_adjustments($pdo, $eventId) {
    return db_all($pdo, 'SELECT a.*, tm.name AS team_name, u.username, u.display_name FROM score_adjustments a INNER JOIN teams tm ON tm.id = a.team_id LEFT JOIN admins u ON u.id = a.created_by WHERE a.event_id = :e ORDER BY a.id DESC', ['e' => (int)$eventId]);
}

/* ==========================================================================
   آیا رویداد آماده شروع است؟
   ========================================================================== */

/**
 * @return array فهرست ['state' => ok|warn|fail, 'title', 'detail', 'link']
 */
function event_readiness($pdo, $event) {
    $eid = (int)$event['id'];
    $base = path_url('/admin/events/' . $eid) . '?tab=';
    $val = function ($sql) use ($pdo, $eid) {
        return (int)db_val($pdo, $sql, ['e' => $eid]);
    };
    $out = [];
    $add = function ($state, $title, $detail, $link) use (&$out) {
        $out[] = ['state' => $state, 'title' => $title, 'detail' => $detail, 'link' => $link];
    };

    $colors = $val('SELECT COUNT(*) FROM colors WHERE event_id = :e');
    $zero = $val('SELECT COUNT(*) FROM colors c WHERE c.event_id = :e AND NOT EXISTS (SELECT 1 FROM color_points p WHERE p.color_id = c.id AND p.points <> 0)');
    $add($colors === 0 || $zero > 0 ? 'fail' : 'ok', 'رنگ‌ها و امتیازها',
        $colors === 0 ? 'هنوز رنگی نساخته‌اید؛ تگ بدون رنگ امتیاز نمی‌دهد.' : ($zero > 0 ? 'امتیاز همه جایگاه‌های ' . fa_num($zero) . ' رنگ صفر است.' : fa_num($colors) . ' رنگ با امتیاز آماده است.'), $base . 'colors');

    $teams = $val('SELECT COUNT(*) FROM teams WHERE event_id = :e');
    $add($teams === 0 ? 'fail' : ($teams < 2 ? 'warn' : 'ok'), 'تیم‌ها', $teams === 0 ? 'هنوز تیمی اضافه نشده است.' : fa_num($teams) . ' تیم ثبت شده است.', $base . 'teams');

    $tags = $val('SELECT COUNT(*) FROM tags WHERE event_id = :e');
    $noColor = $val('SELECT COUNT(*) FROM tags WHERE event_id = :e AND color_id IS NULL');
    $badQ = $val("SELECT COUNT(*) FROM tags WHERE event_id = :e AND question IS NOT NULL AND question <> '' AND (answer IS NULL OR answer = '')");
    $add($tags === 0 || $noColor > 0 || $badQ > 0 ? 'fail' : 'ok', 'تگ‌ها',
        $tags === 0 ? 'هنوز تگی ساخته نشده است.' : ($noColor > 0 ? fa_num($noColor) . ' تگ رنگ ندارد و امتیاز نمی‌دهد.' : ($badQ > 0 ? 'سؤال ' . fa_num($badQ) . ' تگ جواب ندارد.' : fa_num($tags) . ' تگ با رنگ مشخص آماده است.')), $base . 'tags');

    if (!empty($event['only_placed_tags']) && !empty($event['venue_id'])) {
        $new = $val("SELECT COUNT(*) FROM tags WHERE event_id = :e AND status = 'new'");
        $unv = $val("SELECT COUNT(*) FROM tags WHERE event_id = :e AND status = 'placed'");
        $add($new > 0 ? 'fail' : ($unv > 0 ? 'warn' : 'ok'), 'نصب تگ‌ها',
            $new > 0 ? fa_num($new) . ' تگ هنوز نصب نشده و امتیاز نمی‌دهد.' : ($unv > 0 ? fa_num($unv) . ' تگ نصب شده ولی یک بار دیگر لمس و تأیید نشده است.' : 'همه تگ‌ها نصب و تأیید شده‌اند.'),
            path_url('/admin/field/event/' . $eid));
    } else {
        $add('warn', 'نصب تگ‌ها', 'نصب تگ‌ها در سامانه پیگیری نمی‌شود. اگر محل برگزاری را در تنظیمات انتخاب کنید، تگ جامانده را همین‌جا می‌بینید.', $base . 'settings');
    }

    $phase = event_phase($event);
    if ($phase === 'off') {
        $add('fail', 'فعال بودن و زمان', 'رویداد غیرفعال است و هیچ تگی امتیاز نمی‌دهد.', $base . 'settings');
    } elseif ($phase === 'after') {
        $add('fail', 'فعال بودن و زمان', 'زمان پایان گذشته است و تگ‌ها امتیاز نمی‌دهند.', $base . 'settings');
    } elseif (empty($event['starts_at']) || empty($event['ends_at'])) {
        $add('warn', 'فعال بودن و زمان', 'زمان ' . (empty($event['starts_at']) ? 'شروع' : 'پایان') . ' تعیین نشده است؛ باید خودتان سر وقت دکمه شروع و پایان را بزنید.', $base . 'settings');
    } else {
        $add('ok', 'فعال بودن و زمان', 'از ' . fa_num(implode(' ساعت ', utc_to_jalali_input($event['starts_at']))) . ' تا ' . fa_num(implode(' ساعت ', utc_to_jalali_input($event['ends_at']))), $base . 'settings');
    }

    $claims = $val('SELECT COUNT(*) FROM claims cl INNER JOIN tags t ON t.id = cl.tag_id WHERE t.event_id = :e');
    if ($phase === 'before' && $claims > 0) {
        $add('fail', 'امتیازهای آزمایشی', fa_num($claims) . ' ثبت از قبل وجود دارد. اگر آزمایشی است، پیش از شروع پاکسازی کنید.', $base . 'leaderboard');
    }
    $add(!empty($event['require_team_pin']) ? 'ok' : 'warn', 'جلوگیری از ثبت به نام تیم دیگر', !empty($event['require_team_pin']) ? 'رمز تیم روشن است. رمز هر تیم را پیش از شروع به خودش بدهید.' : 'رمز تیم خاموش است و هر کسی می‌تواند به نام تیم دیگری ثبت کند؛ قفل گوشی با پاک کردن کوکی دور زده می‌شود. در تنظیمات «رمز تیم لازم باشد» را روشن کنید.', $base . 'settings');

    if ($event['approval_status'] === 'changes') {
        $add('warn', 'تأیید مشتری', 'مشتری اصلاح خواسته است: ' . $event['approval_note'], $base . 'settings');
    } elseif ($event['approval_status'] === 'approved') {
        $add('ok', 'تأیید مشتری', 'مشتری ظاهر رویداد را تأیید کرده است.', $base . 'settings');
    }
    return $out;
}

/** @return array ['fail' => int, 'warn' => int, 'ok' => int, 'percent' => int] */
function readiness_summary($checks) {
    $s = ['fail' => 0, 'warn' => 0, 'ok' => 0];
    foreach ($checks as $c) {
        $s[$c['state']]++;
    }
    $s['percent'] = (int)round(100 * ($s['ok'] + $s['warn'] * 0.5) / max(1, count($checks)));
    return $s;
}

/* ==========================================================================
   تاریخچه تغییرات کادر
   ========================================================================== */

/**
 * پیام موفقیت هر عملیات مدیریتی در تاریخچه ثبت می‌شود (رمزها پیش از ذخیره پوشانده می‌شوند)
 */
function audit_from_flash() {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST' || empty($_SESSION['admin_id']) || empty($GLOBALS['audit_on'])) {
        return;
    }
    $parts = [];
    foreach (['success', 'warning'] as $k) {
        if (isset($_SESSION['flash'][$k]['message'])) {
            $parts[] = $_SESSION['flash'][$k]['message'];
        }
    }
    // پیام خطا یعنی کاری انجام نشده است
    if (!$parts || !isset($_SESSION['flash']['success']) && isset($_SESSION['flash']['error'])) {
        return;
    }
    $text = preg_replace('/(رمز[^:]{0,150}: )\S+/u', '$1•••', implode(' ', $parts));
    $ev = isset($GLOBALS['audit_event']) ? $GLOBALS['audit_event'] : null;
    audit_add(get_db(), $text, $ev);
}

function audit_add($pdo, $text, $event = null, $user = null) {
    if ($user === null) {
        $user = ['id' => isset($_SESSION['admin_id']) ? (int)$_SESSION['admin_id'] : null, 'username' => isset($_SESSION['admin_username']) ? $_SESSION['admin_username'] : null];
    }
    try {
        db_run($pdo, 'INSERT INTO audit_log (user_id, username, event_id, event_name, detail, created_at) VALUES (:u, :n, :e, :en, :d, :c)', [
            'u' => $user['id'] !== null ? (int)$user['id'] : null,
            'n' => $user['username'] !== null ? str_limit_u(!empty($user['display_name']) ? $user['display_name'] : $user['username'], 100) : null,
            'e' => $event ? (int)$event['id'] : null,
            'en' => $event ? str_limit_u($event['name'], 150) : null,
            'd' => str_limit_u($text, 500),
            'c' => gmdate('Y-m-d H:i:s'),
        ]);
        if (mt_rand(1, 50) === 1) {
            db_run($pdo, 'DELETE FROM audit_log WHERE created_at < :c', ['c' => gmdate('Y-m-d H:i:s', time() - 2 * 365 * 86400)]);
        }
    } catch (PDOException $e) {
        // خود عملیات انجام شده است؛ خطای تاریخچه نباید آن را ناموفق نشان دهد
        error_log('Audit log failed: ' . $e->getMessage());
    }
}

/* ==========================================================================
   کارهای ذخیره‌شده در حالت بدون اینترنت (نصاب‌ها)
   ========================================================================== */

function offline_op_id() {
    $h = isset($_SERVER['HTTP_X_OFFLINE_OP']) ? $_SERVER['HTTP_X_OFFLINE_OP'] : '';
    return preg_match('/^[A-Za-z0-9-]{16,64}$/', $h) ? $h : null;
}

/** اگر پاسخ دفعه قبل گم شده باشد، همان کار دوباره انجام نمی‌شود */
function offline_op_begin($pdo) {
    $op = offline_op_id();
    if ($op !== null && db_val($pdo, 'SELECT op_id FROM offline_ops WHERE op_id = :o', ['o' => $op]) !== null) {
        json_response(['ok' => true, 'message' => 'این کار قبلاً ثبت شده بود.']);
    }
}

/** @return bool کار بدون خطا انجام شده است */
function offline_op_record() {
    if (isset($_SESSION['flash']['error'])) {
        return false;
    }
    $pdo = get_db();
    try {
        db_run($pdo, 'INSERT INTO offline_ops (op_id, created_at) VALUES (:o, :c)', ['o' => offline_op_id(), 'c' => gmdate('Y-m-d H:i:s')]);
        db_run($pdo, 'DELETE FROM offline_ops WHERE created_at < :c', ['c' => gmdate('Y-m-d H:i:s', time() - 30 * 86400)]);
    } catch (PDOException $e) {
        error_log('Offline op record failed: ' . $e->getMessage());
    }
    return true;
}

function offline_op_finish($location) {
    $msgs = [];
    $ok = offline_op_record();
    foreach (['error', 'warning', 'success', 'info'] as $k) {
        $f = flash_get($k);
        if ($f) {
            $msgs[] = is_array($f) ? $f['message'] : $f;
        }
    }
    json_response(['ok' => $ok, 'message' => implode(' ', $msgs), 'redirect' => $location]);
}

/* ==========================================================================
   الگوهای آماده رویداد
   ========================================================================== */

function builtin_templates() {
    return [
        'quick' => [
            'label' => 'رقابت سریع (رنگ‌ها با امتیاز متفاوت)',
            'set' => ['positions_count' => 4],
            'colors' => [['طلایی', '#f59e0b', [100, 70, 50, 30]], ['قرمز', '#ef4444', [60, 40, 20, 10]], ['آبی', '#3b82f6', [40, 25, 15, 5]]],
        ],
        'treasure' => [
            'label' => 'شکار گنج مرحله‌ای (تگ‌ها به ترتیب، با سرنخ)',
            'set' => ['positions_count' => 5, 'ordered_route' => 1, 'late_points' => 5],
            'colors' => [['ایستگاه', '#8b5cf6', [50, 40, 30, 20, 10]]],
        ],
        'expo' => [
            'label' => 'نمایشگاه و همایش (همه تیم‌ها امتیاز بگیرند)',
            'set' => ['positions_count' => 10, 'late_points' => 10],
            'colors' => [['غرفه', '#0ea5e9', array_fill(0, 10, 20)], ['غرفه ویژه', '#f59e0b', array_fill(0, 10, 40)]],
        ],
    ];
}

function apply_builtin_template($pdo, $eventId, $key) {
    $tpls = builtin_templates();
    if (!isset($tpls[$key])) {
        return;
    }
    $t = $tpls[$key];
    foreach ($t['set'] as $col => $v) {
        db_run($pdo, "UPDATE events SET {$col} = :v WHERE id = :id", ['v' => $v, 'id' => (int)$eventId]);
    }
    foreach ($t['colors'] as $i => $c) {
        db_run($pdo, 'INSERT INTO colors (event_id, name, hex, sort_order) VALUES (:e, :n, :h, :s)', ['e' => (int)$eventId, 'n' => $c[0], 'h' => $c[1], 's' => $i + 1]);
        $cid = (int)$pdo->lastInsertId();
        foreach ($c[2] as $r => $p) {
            db_run($pdo, 'INSERT INTO color_points (color_id, `rank`, points) VALUES (:c, :r, :p)', ['c' => $cid, 'r' => $r + 1, 'p' => $p]);
        }
    }
}

/* ==========================================================================
   آمار رویداد برای صفحه زنده و گزارش پایانی
   ========================================================================== */

function event_activity($pdo, $eventId) {
    $times = array_column(db_all($pdo, 'SELECT cl.created_at FROM claims cl INNER JOIN tags t ON t.id = cl.tag_id WHERE t.event_id = :e ORDER BY cl.created_at', ['e' => (int)$eventId]), 'created_at');
    if (!$times) {
        return [];
    }
    $ts = array_map('utc_ts', $times);
    $span = max($ts) - min($ts);
    // حداکثر ۲۴ ستون؛ بازه‌ها گرد هستند تا محور خوانا بماند
    $step = max(604800, (int)ceil($span / 23 / 86400) * 86400);
    foreach ([300, 600, 900, 1800, 3600, 7200, 21600, 86400, 172800, 604800] as $c) {
        if ($span / $c <= 23) {
            $step = $c;
            break;
        }
    }
    $off = app_timezone()->getOffset(new DateTime('@' . $ts[0]));
    $bucket = function ($t) use ($step, $off) {
        return (int)floor(($t + $off) / $step) * $step - $off;
    };
    $rows = [];
    for ($b = $bucket($ts[0]); $b <= $bucket(end($ts)); $b += $step) {
        $rows[$b] = 0;
    }
    foreach ($ts as $t) {
        $rows[$bucket($t)]++;
    }
    $out = [];
    foreach ($rows as $b => $n) {
        list($d, $h) = utc_to_jalali_input(gmdate('Y-m-d H:i:s', $b));
        $out[] = ['label' => $step >= 86400 ? substr($d, 5) : ($span > 86400 ? substr($d, 5) . ' ' : '') . $h, 'count' => $n];
    }
    return $out;
}

/** ثبت‌هایی که یک تیم با فاصله غیرعادی کم (زیر ۱۰ ثانیه) انجام داده است */
function suspicious_claims($pdo, $eventId) {
    $last = [];
    $out = [];
    foreach (db_all($pdo, 'SELECT cl.team_id, cl.created_at, tm.name AS team_name, t.name AS tag_name FROM claims cl INNER JOIN tags t ON t.id = cl.tag_id INNER JOIN teams tm ON tm.id = cl.team_id WHERE t.event_id = :e ORDER BY cl.created_at, cl.id', ['e' => (int)$eventId]) as $c) {
        $ts = utc_ts($c['created_at']);
        if (isset($last[$c['team_id']]) && $ts - $last[$c['team_id']]['ts'] < 10) {
            $out[] = ['team' => $c['team_name'], 'tags' => $last[$c['team_id']]['tag'] . ' و ' . $c['tag_name'], 'seconds' => $ts - $last[$c['team_id']]['ts'], 'time' => $c['created_at']];
        }
        $last[$c['team_id']] = ['ts' => $ts, 'tag' => $c['tag_name']];
    }
    return array_reverse($out);
}
