<?php
/**
 * NFC Event Tag Scoring - صفحه‌های شرکت‌کننده (شروع، تیم من)، صفحه مشتری، صفحه زنده روز مسابقه و گزارش پایانی
 */

if (!defined('APP_INIT')) {
    die('دسترسی مستقیم مجاز نیست.');
}

/* ==========================================================================
   مسیرهای عمومی
   ========================================================================== */

function handle_public_routes($pdo, $uri) {
    // سرویس‌ورکر باید از ریشه برنامه سرو شود تا همه لینک‌های تگ را پوشش دهد
    if ($uri === 'sw.js') {
        $file = dirname(__DIR__) . '/assets/sw.js';
        header('Content-Type: application/javascript; charset=UTF-8');
        header('Cache-Control: no-cache');
        header('X-Content-Type-Options: nosniff');
        readfile($file);
        exit;
    }
    if ($uri === 'offline') {
        render_view('offline', ['page_title' => 'اینترنت وصل نیست', 'body_class' => 'is-scan-view', 'extra_scripts' => ['/assets/play.js']]);
        exit;
    }
    // توکن فرم برای ارسال صف پس از وصل شدن اینترنت
    if ($uri === 'sync-token') {
        json_response(['csrf' => csrf_token(), 'user' => is_admin_logged_in() ? (int)$_SESSION['admin_id'] : 0]);
    }
    if (preg_match('#^start/([A-Za-z0-9_-]{22})(/team|/qr)?$#', $uri, $m)) {
        $event = db_one($pdo, 'SELECT * FROM events WHERE start_token = :t AND is_template = 0', ['t' => $m[1]]);
        if (!$event || !hash_equals((string)$event['start_token'], $m[1])) {
            show_404();
        }
        use_event_language($event);
        if (isset($m[2]) && $m[2] === '/team') {
            render_team_page($pdo, $event);
        }
        if (isset($m[2]) && $m[2] === '/qr') {
            render_view('start_qr', ['page_title' => t('ورود به مسابقه'), 'event' => $event], null);
            exit;
        }
        handle_start_page($pdo, $event);
    }
}

/** تیم این گوشی در رویداد: قفل دستگاه، رمز تیم یا انتخاب همین نشست */
function current_phone_team($pdo, $event) {
    $eid = (int)$event['id'];
    if ((int)$event['lock_device_team'] === 1) {
        $lock = get_device_lock($pdo, $eid, get_device_id(false));
        if ($lock) {
            return ['id' => (int)$lock['team_id'], 'name' => $lock['team_name'], 'locked' => true];
        }
    }
    if ((int)$event['require_team_pin'] === 1) {
        $p = get_pin_passed_team($pdo, $eid);
        return $p ? ['id' => (int)$p['id'], 'name' => $p['name'], 'locked' => false] : null;
    }
    $row = db_one($pdo, 'SELECT id, name FROM teams WHERE id = :id AND event_id = :e', ['id' => get_session_team($eid), 'e' => $eid]);
    return $row ? ['id' => (int)$row['id'], 'name' => $row['name'], 'locked' => false] : null;
}

function start_url($event, $sub = '') {
    return path_url('/start/' . $event['start_token'] . $sub);
}

function handle_start_page($pdo, $event) {
    $eid = (int)$event['id'];
    $error = '';
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        require_csrf();
        $team = db_one($pdo, 'SELECT id, name, pin FROM teams WHERE id = :id AND event_id = :e', ['id' => isset($_POST['team_id']) ? (int)$_POST['team_id'] : 0, 'e' => $eid]);
        $mine = current_phone_team($pdo, $event);
        if (!$team) {
            $error = t('لطفاً نام تیم خود را انتخاب کنید.');
        } elseif ($mine && $mine['locked'] && $mine['id'] !== (int)$team['id']) {
            $error = t('این گوشی قبلاً برای «{team}» ثبت کرده و فقط برای همان تیم می‌تواند ثبت کند. در صورت اشتباه به برگزارکننده مراجعه کنید.', ['team' => $mine['name']]);
        } elseif ((int)$event['require_team_pin'] === 1 && !($mine && $mine['id'] === (int)$team['id'])) {
            $key = get_client_ip() . '|' . (int)$team['id'];
            $pin = normalize_digits(isset($_POST['team_pin']) ? $_POST['team_pin'] : '');
            if (!check_rate_limit($pdo, 'pin_fail', $key, 30, 600)) {
                $error = t('رمز این تیم چند بار اشتباه وارد شده است. چند دقیقه دیگر دوباره تلاش کنید یا به برگزارکننده مراجعه کنید.');
            } elseif ($pin === '') {
                $error = t('رمز تیم «{team}» را وارد کنید. رمز را از برگزارکننده بگیرید.', ['team' => $team['name']]);
            } elseif ((string)$team['pin'] === '' || !hash_equals((string)$team['pin'], $pin)) {
                record_rate_limit($pdo, 'pin_fail', $key);
                $error = t('رمز تیم «{team}» اشتباه است.', ['team' => $team['name']]);
            } else {
                set_pin_passed_team($pdo, $eid, $team);
            }
        }
        if ($error === '') {
            set_session_team($eid, (int)$team['id']);
            redirect_to(start_url($event, '/team'));
        }
    }
    get_device_id(true);
    render_view('start', [
        'page_title' => $event['name'],
        'event' => $event,
        'teams' => db_all($pdo, 'SELECT id, name FROM teams WHERE event_id = :e ORDER BY name', ['e' => $eid]),
        'my_team' => current_phone_team($pdo, $event),
        'error' => $error,
        'phase' => event_phase($event),
        'tags_count' => count(active_event_tags($pdo, $event)),
    ]);
    exit;
}

function render_team_page($pdo, $event) {
    $team = current_phone_team($pdo, $event);
    if (!$team) {
        redirect_to(start_url($event));
    }
    $eid = (int)$event['id'];
    // بدون رمز تیم، انتخاب یک نام چیزی را ثابت نمی‌کند؛ جزئیات فقط برای گوشی‌ای است که برای همین تیم ثبت کرده
    $verified = $team['locked'] || (int)$event['require_team_pin'] === 1 || session_claimed_for($eid, $team['id']);
    $show = $verified && (int)$event['show_result_to_scanner'] === 1;
    $rank = 0;
    $mine = null;
    $board = get_event_leaderboard($pdo, $eid);
    foreach ($board as $i => $r) {
        if ((int)$r['team_id'] === $team['id']) {
            $rank = $i + 1;
            $mine = $r;
        }
    }
    $found = team_found_tags($pdo, $team['id']);
    $tags = active_event_tags($pdo, $event);
    $left = array_values(array_filter($tags, function ($t) use ($found) {
        return !isset($found[(int)$t['id']]);
    }));
    // در بازی مرحله‌ای فقط سرنخ تگ بعدی دیده می‌شود
    $hintTags = (int)$event['ordered_route'] === 1 ? array_slice($left, 0, 1) : $left;
    $hints = array_values(array_filter(array_column($hintTags, 'hint')));
    render_view('team', [
        'page_title' => $team['name'],
        'event' => $event,
        'team' => $team,
        'verified' => $verified,
        'claims' => !$verified ? [] : array_reverse(get_team_claims_detail($pdo, $team['id'], $eid)),
        'late' => !$verified ? [] : db_all($pdo, 'SELECT v.created_at, tg.name AS tag_name FROM late_visits v INNER JOIN tags tg ON tg.id = v.tag_id WHERE v.team_id = :m ORDER BY v.id DESC', ['m' => $team['id']]),
        'adjustments' => db_all($pdo, 'SELECT points, reason FROM score_adjustments WHERE team_id = :m ORDER BY id DESC', ['m' => $team['id']]),
        'show_result' => $show,
        'points' => $mine ? (int)$mine['total_points'] : 0,
        // رتبه فقط وقتی جدول عمومی روشن است
        'rank' => ((int)$event['public_board'] === 1) ? $rank : 0,
        'teams_count' => count($board),
        'found_count' => count($found),
        'left_count' => count($left),
        'hints' => $hints,
        'phase' => event_phase($event),
    ]);
    exit;
}

/** داده‌هایی که اسکریپت شرکت‌کننده لازم دارد (تیم این گوشی، متن‌ها، شمارش معکوس) */
function play_data_html($event, $teamId, $teamName) {
    $txt = [];
    foreach ([
        'title' => 'اینترنت وصل نیست', 'saved' => 'ثبت شما روی همین گوشی ذخیره شد و با وصل شدن اینترنت خودکار فرستاده می‌شود. رتبه شما از لحظه رسیدن به سرور حساب می‌شود.',
        'save' => 'ذخیره این تگ برای «{team}»', 'noteam' => 'برای ثبت بدون اینترنت، اول باید تیم خود را در صفحه شروع انتخاب کرده باشید. وقتی اینترنت وصل شد دوباره تگ را اسکن کنید.',
        'waiting' => '{n} ثبت در صف ارسال است.', 'sent' => 'نتیجه ثبت‌های ذخیره‌شده', 'photo' => 'اینترنت وصل نیست و این تگ عکس لازم دارد. پس از وصل شدن اینترنت دوباره دکمه ثبت را بزنید.',
        'retry' => 'تلاش دوباره', 'close' => 'بستن', 'd' => 'روز', 'sending' => 'در حال ثبت...', 'yes' => 'بله، ثبت کن', 'answer' => 'اول جواب سؤال را بنویسید.', 'needphoto' => 'اول عکس مأموریت را انتخاب کنید.', 'geo' => 'برای ثبت این تگ، اجازه دسترسی به موقعیت مکانی را به مرورگر بدهید و دوباره تلاش کنید.',
    ] as $k => $fa) {
        $txt[$k] = t($fa);
    }
    return '<div id="playData" hidden' . (geo_required($event) ? ' data-geo="1"' : '') . ' data-now="' . time() . '" data-lang="' . e(current_lang()) . '" data-base="' . e(path_url('')) . '" data-team-id="' . (int)$teamId . '" data-team-name="' . e($teamName) . '" data-i18n="' . e(json_encode($txt, JSON_UNESCAPED_UNICODE)) . '"></div>';
}

/* ==========================================================================
   صفحه مشتری
   ========================================================================== */

function handle_client_routes($pdo, $adminPath, $me) {
    if ($adminPath !== 'client' && strpos($adminPath, 'client/') !== 0) {
        return;
    }
    $ids = accessible_event_ids($pdo, $me);
    if ($me['role'] === 'placer') {
        redirect_to(staff_home_url());
    }
    if ($adminPath === 'client') {
        $events = array_values(array_filter(db_all($pdo, 'SELECT * FROM events WHERE is_template = 0 ORDER BY id DESC'), function ($ev) use ($ids) {
            return $ids === null || in_array((int)$ev['id'], $ids, true);
        }));
        // مشتری معمولاً یک رویداد دارد؛ مستقیم باز می‌شود
        if (count($events) === 1 && $me['role'] === 'client') {
            redirect_to(path_url('/admin/client/' . (int)$events[0]['id']));
        }
        render_view('client_home', ['page_title' => 'رویدادهای من', 'events' => $events]);
        exit;
    }
    if (!preg_match('#^client/(\d+)(?:/(teams|teams/\d+/delete|approve|report))?$#', $adminPath, $m) || !can_access_event($pdo, $me, $m[1])) {
        show_404();
    }
    $event = db_one($pdo, 'SELECT * FROM events WHERE id = :id AND is_template = 0', ['id' => (int)$m[1]]);
    if (!$event) {
        show_404();
    }
    $eid = (int)$event['id'];
    $sub = isset($m[2]) ? $m[2] : '';
    $GLOBALS['audit_event'] = $event;
    $back = path_url('/admin/client/' . $eid);
    if ($sub === 'report') {
        render_event_report($pdo, $event);
    }
    // پس از شروع مسابقه یا اولین ثبت، فهرست تیم‌ها برای مشتری قفل می‌شود
    $claims = (int)db_val($pdo, 'SELECT COUNT(*) FROM claims cl INNER JOIN tags t ON t.id = cl.tag_id WHERE t.event_id = :e', ['e' => $eid]);
    $teamsOpen = $claims === 0 && (event_phase($event) !== 'running' || empty($event['starts_at'])) && event_phase($event) !== 'after';

    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        require_csrf();
        if ($sub === 'teams' || strpos($sub, 'teams/') === 0) {
            if (!$teamsOpen) {
                flash_set('error', 'مسابقه شروع شده است و فهرست تیم‌ها دیگر از این صفحه تغییر نمی‌کند. با برگزارکننده هماهنگ کنید.', 'error');
            } elseif ($sub === 'teams') {
                add_teams_from_text($pdo, $eid, isset($_POST['teams_text']) ? $_POST['teams_text'] : '');
            } elseif (preg_match('#^teams/(\d+)/delete$#', $sub, $tm) && delete_team_and_reorder($pdo, (int)$tm[1], $eid)) {
                flash_set('success', 'تیم حذف شد.', 'success');
            }
        } elseif ($sub === 'approve') {
            $ok = isset($_POST['decision']) && $_POST['decision'] === 'approved';
            $note = isset($_POST['note']) ? str_limit_u($_POST['note'], 500) : '';
            if (!$ok && $note === '') {
                flash_set('error', 'بنویسید چه چیزی باید اصلاح شود.', 'error');
            } else {
                db_run($pdo, 'UPDATE events SET approval_status = :s, approval_note = :n, approval_at = :a, approval_by = :b WHERE id = :id', [
                    's' => $ok ? 'approved' : 'changes', 'n' => $note !== '' ? $note : null, 'a' => gmdate('Y-m-d H:i:s'), 'b' => (int)$me['id'], 'id' => $eid,
                ]);
                flash_set('success', $ok ? 'ظاهر رویداد تأیید شد. سپاسگزاریم!' : 'درخواست اصلاح برای برگزارکننده ثبت شد.', 'success');
            }
        }
        redirect_to($back);
    }
    if ($sub !== '') {
        show_404();
    }
    $checks = array_values(array_filter(event_readiness($pdo, $event), function ($c) {
        return $c['title'] !== 'تأیید مشتری';
    }));
    render_view('client_event', [
        'page_title' => $event['name'],
        'event' => $event,
        'checks' => $checks,
        'summary' => readiness_summary($checks),
        'teams' => db_all($pdo, 'SELECT id, name FROM teams WHERE event_id = :e ORDER BY name', ['e' => $eid]),
        'teams_open' => $teamsOpen,
        'claims' => $claims,
    ]);
    exit;
}

/** افزودن تیم‌ها از متن چندخطی و ساخت پیام نتیجه */
function add_teams_from_text($pdo, $eventId, $text) {
    $added = 0;
    $skipped = 0;
    $ins = $pdo->prepare('INSERT ' . (db_is_mysql($pdo) ? 'IGNORE' : 'OR IGNORE') . ' INTO teams (event_id, name, pin) VALUES (:eid, :name, :pin)');
    begin_write($pdo);
    try {
        foreach (explode("\n", str_replace("\r", '', $text)) as $line) {
            $name = str_limit_u($line, 100);
            if ($name !== '') {
                $ins->execute(['eid' => (int)$eventId, 'name' => $name, 'pin' => generate_team_pin()]);
                $ins->rowCount() > 0 ? $added++ : $skipped++;
            }
        }
        $pdo->commit();
    } catch (Exception $ex) {
        $pdo->rollBack();
        throw $ex;
    }
    $type = $added > 0 ? 'success' : 'warning';
    flash_set($type, ($added > 0 ? fa_num($added) . ' تیم با موفقیت اضافه شد.' : 'تیم جدیدی اضافه نشد.') . ($skipped > 0 ? ' ' . fa_num($skipped) . ' نام تکراری اضافه نشد.' : ''), $type);
}

/* ==========================================================================
   گزارش پایانی
   ========================================================================== */

function render_event_report($pdo, $event) {
    $eid = (int)$event['id'];
    $board = get_event_leaderboard($pdo, $eid);
    $tags = db_all($pdo, "SELECT t.name, (SELECT COUNT(*) FROM claims c WHERE c.tag_id = t.id) + (SELECT COUNT(*) FROM late_visits v WHERE v.tag_id = t.id) AS n FROM tags t WHERE t.event_id = :e ORDER BY n DESC, t.id ASC", ['e' => $eid]);
    $claims = 0;
    $active = 0;
    foreach ($board as $b) {
        $claims += (int)$b['tag_count'] + (int)$b['late_count'];
        $active += ((int)$b['tag_count'] + (int)$b['late_count']) > 0 ? 1 : 0;
    }
    render_view('report', [
        'page_title' => 'گزارش ' . $event['name'],
        'event' => $event,
        'board' => $board,
        'tags' => $tags,
        'claims' => $claims,
        'active_teams' => $active,
        'found_tags' => count(array_filter($tags, function ($t) {
            return (int)$t['n'] > 0;
        })),
        'activity' => event_activity($pdo, $eid),
        'photos' => db_all($pdo, 'SELECT cl.id, tm.name AS team_name, t.name AS tag_name FROM claims cl INNER JOIN tags t ON t.id = cl.tag_id INNER JOIN teams tm ON tm.id = cl.team_id WHERE t.event_id = :e AND cl.photo IS NOT NULL ORDER BY cl.id DESC', ['e' => $eid]),
        'venue' => !empty($event['venue_id']) ? db_val($pdo, 'SELECT name FROM venues WHERE id = :v', ['v' => (int)$event['venue_id']]) : null,
    ]);
    exit;
}

/* ==========================================================================
   روز مسابقه
   ========================================================================== */

function render_live_page($pdo, $event) {
    $eid = (int)$event['id'];
    $since = gmdate('Y-m-d H:i:s', time() - 600);
    $board = get_event_leaderboard($pdo, $eid);
    $tags = db_all($pdo, "SELECT t.id, t.name, t.status, (SELECT COUNT(*) FROM claims c WHERE c.tag_id = t.id) AS n, (SELECT MAX(c.created_at) FROM claims c WHERE c.tag_id = t.id) AS last FROM tags t WHERE t.event_id = :e ORDER BY t.route_order, t.id", ['e' => $eid]);
    $recent = db_all($pdo, 'SELECT cl.id, cl.`rank` AS claim_rank, cl.created_at, cl.photo, tm.name AS team_name, t.name AS tag_name FROM claims cl INNER JOIN tags t ON t.id = cl.tag_id INNER JOIN teams tm ON tm.id = cl.team_id WHERE t.event_id = :e ORDER BY cl.id DESC LIMIT 15', ['e' => $eid]);
    $problems = [];
    foreach ($tags as $t) {
        if ($t['status'] === 'missing') {
            $problems[] = ['«' . $t['name'] . '» گم‌شده است.', path_url('/admin/field/tag/' . (int)$t['id'])];
        }
    }
    // تگی که با وجود گرم شدن بازی هیچ ثبتی ندارد احتمالاً خراب است یا پیدا نمی‌شود
    $total = array_sum(array_column($tags, 'n'));
    if ($total >= count($tags)) {
        foreach ($tags as $t) {
            if ((int)$t['n'] === 0 && !in_array($t['status'], ['missing', 'collected'], true)) {
                $problems[] = ['«' . $t['name'] . '» هنوز هیچ ثبتی ندارد؛ سالم بودن آن را بررسی کنید.', path_url('/admin/field/tag/' . (int)$t['id'])];
            }
        }
    }
    $data = [
        'page_title' => 'روز مسابقه - ' . $event['name'],
        'event' => $event,
        'phase' => event_phase($event),
        'board' => $board,
        'tags' => $tags,
        'recent' => $recent,
        'recent_count' => (int)db_val($pdo, 'SELECT COUNT(*) FROM claims cl INNER JOIN tags t ON t.id = cl.tag_id WHERE t.event_id = :e AND cl.created_at >= :s', ['e' => $eid, 's' => $since]),
        'total_claims' => $total,
        'problems' => $problems,
        'suspicious' => array_slice(suspicious_claims($pdo, $eid), 0, 10),
        'adjustments' => event_adjustments($pdo, $eid),
    ];
    if (isset($_GET['part'])) {
        render_view('live_part', $data, null);
    } else {
        render_view('live', $data);
    }
    exit;
}

/** ذخیره زمان شروع و پایان؛ متن خطا یا null */
function save_event_schedule($pdo, $event) {
    $eid = (int)$event['id'];
    $p = function ($k) {
        return isset($_POST[$k]) ? $_POST[$k] : '';
    };
    $s = jalali_input_to_utc($p('starts_date'), $p('starts_time'));
    $x = jalali_input_to_utc($p('ends_date'), $p('ends_time'));
    if ($s === false || $x === false) {
        return 'تاریخ یا ساعت درست نیست و زمان‌بندی تغییر نکرد. نمونه درست: تاریخ ۱۴۰۵/۱۱/۲۰ و ساعت ۱۸:۳۰';
    }
    if ($s !== null && $x !== null && $x <= $s) {
        return 'زمان پایان باید بعد از زمان شروع باشد.';
    }
    db_run($pdo, 'UPDATE events SET starts_at = :s, ends_at = :x WHERE id = :id', ['s' => $s, 'x' => $x, 'id' => $eid]);
    return null;
}

/** ذخیره متن‌ها، قوانین و فونت بازی */
function save_event_game($pdo, $event) {
    $eid = (int)$event['id'];
    $txt = function ($k, $max) {
        $v = isset($_POST[$k]) ? trim(str_replace("\r", '', $_POST[$k])) : '';
        return $v === '' ? null : str_limit_u($v, $max);
    };
    $font = $event['font_path'];
    if (!empty($_POST['delete_font'])) {
        $font = null;
    }
    if (isset($_FILES['font']) && $_FILES['font']['error'] !== UPLOAD_ERR_NO_FILE) {
        $f = $_FILES['font'];
        // فقط WOFF2 واقعی؛ مرورگر آن را فقط به‌عنوان فونت می‌خواند
        if ($f['error'] !== UPLOAD_ERR_OK || $f['size'] > 1048576 || !is_uploaded_file($f['tmp_name']) || file_get_contents($f['tmp_name'], false, null, 0, 4) !== 'wOF2') {
            flash_set('warning', 'فونت ذخیره نشد؛ فقط فایل WOFF2 تا ۱ مگابایت پذیرفته می‌شود.', 'warning');
        } else {
            $new = 'assets/uploads/font_' . $eid . '_' . bin2hex(random_bytes(8)) . '.woff2';
            if (move_uploaded_file($f['tmp_name'], dirname(__DIR__) . '/' . $new)) {
                @chmod(dirname(__DIR__) . '/' . $new, 0644);
                $font = $new;
            }
        }
    }
    db_run($pdo, 'UPDATE events SET intro_text = :i, messages_text = :m, footer_text = :f, show_credit = :sc, multi_lang = :ml, ordered_route = :o, late_points = :lp, client_name = :cn, font_path = :fp WHERE id = :id', [
        'i' => $txt('intro_text', 4000), 'm' => $txt('messages_text', 8000), 'f' => $txt('footer_text', 150), 'sc' => !empty($_POST['show_credit']) ? 1 : 0,
        'ml' => !empty($_POST['multi_lang']) ? 1 : 0, 'o' => !empty($_POST['ordered_route']) ? 1 : 0,
        'lp' => max(0, min(100000, (int)(isset($_POST['late_points']) ? $_POST['late_points'] : 0))), 'cn' => $txt('client_name', 100), 'fp' => $font, 'id' => $eid,
    ]);
    if ($font !== $event['font_path']) {
        delete_logo_file($event['font_path']);
    }
}

/**
 * عملیات جدید روی یک رویداد (مدیر و مدیر رویداد). اگر مسیر مال این بخش نباشد false برمی‌گردد.
 */
function handle_event_extra_routes($pdo, $event, $sub, $me) {
    $eid = (int)$event['id'];
    $E = path_url('/admin/events/' . $eid);
    if ($sub === 'live') {
        render_live_page($pdo, $event);
    }
    if ($sub === 'report') {
        render_event_report($pdo, $event);
    }
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        return false;
    }
    $backLive = (isset($_POST['return']) && $_POST['return'] === 'settings') ? $E . '?tab=settings' : $E . '/live';

    // شروع، پایان و تمدید با یک دکمه
    if (preg_match('#^time/(start|end|extend)$#', $sub, $m)) {
        require_csrf();
        $now = gmdate('Y-m-d H:i:s');
        if ($m[1] === 'start') {
            // زمان پایان گذشته نباید بلافاصله مسابقه تازه شروع‌شده را ببندد
            $end = !empty($event['ends_at']) && utc_ts($event['ends_at']) > time() ? $event['ends_at'] : null;
            db_run($pdo, 'UPDATE events SET is_active = 1, starts_at = :s, ends_at = :x WHERE id = :id', ['s' => $now, 'x' => $end, 'id' => $eid]);
            flash_set('success', 'مسابقه از همین حالا شروع شد.' . ($end === null && !empty($event['ends_at']) ? ' زمان پایان قبلی گذشته بود و برداشته شد.' : ''), 'success');
        } elseif ($m[1] === 'end') {
            db_run($pdo, 'UPDATE events SET ends_at = :x WHERE id = :id', ['x' => $now, 'id' => $eid]);
            flash_set('success', 'مسابقه پایان یافت و تگ‌ها دیگر امتیاز نمی‌دهند.', 'success');
        } else {
            $from = !empty($event['ends_at']) ? max(time(), utc_ts($event['ends_at'])) : time();
            db_run($pdo, 'UPDATE events SET ends_at = :x WHERE id = :id', ['x' => gmdate('Y-m-d H:i:s', $from + 600), 'id' => $eid]);
            flash_set('success', 'پایان مسابقه: ساعت ' . fa_num(utc_to_jalali_input(gmdate('Y-m-d H:i:s', $from + 600))[1]) . ' (۱۰ دقیقه تمدید).', 'success');
        }
        redirect_to($backLive);
    }
    if ($sub === 'schedule/update') {
        require_csrf();
        $err = save_event_schedule($pdo, $event);
        flash_set($err === null ? 'success' : 'error', $err === null ? 'زمان‌بندی ذخیره شد.' : $err, $err === null ? 'success' : 'error');
        redirect_to($E . '?tab=settings');
    }
    if ($sub === 'game/update') {
        require_csrf();
        save_event_game($pdo, $event);
        flash_set('success', 'تجربه بازی و برند ذخیره شد.', 'success');
        redirect_to($E . '?tab=settings');
    }
    if ($sub === 'claims/manual') {
        require_csrf();
        $tagId = isset($_POST['tag_id']) ? (int)$_POST['tag_id'] : 0;
        $teamId = isset($_POST['team_id']) ? (int)$_POST['team_id'] : 0;
        $err = manual_claim($pdo, $event, $tagId, $teamId);
        if ($err !== null) {
            flash_set('error', $err, 'error');
        } else {
            flash_set('success', 'ثبت دستی انجام شد: تگ «' . db_val($pdo, 'SELECT name FROM tags WHERE id = :id', ['id' => $tagId]) . '» برای تیم «' . db_val($pdo, 'SELECT name FROM teams WHERE id = :id', ['id' => $teamId]) . '».', 'success');
        }
        redirect_to($E . '/live');
    }
    if ($sub === 'adjust/create') {
        require_csrf();
        $team = db_one($pdo, 'SELECT id, name FROM teams WHERE id = :id AND event_id = :e', ['id' => isset($_POST['team_id']) ? (int)$_POST['team_id'] : 0, 'e' => $eid]);
        $pts = (int)normalize_digits(isset($_POST['amount']) ? $_POST['amount'] : '');
        $pts = min(1000000, $pts) * (isset($_POST['kind']) && $_POST['kind'] === 'penalty' ? -1 : 1);
        $reason = isset($_POST['reason']) ? str_limit_u($_POST['reason'], 200) : '';
        if (!$team || $pts === 0 || $reason === '') {
            flash_set('error', 'تیم، مقدار امتیاز و دلیل را کامل کنید.', 'error');
        } else {
            db_run($pdo, 'INSERT INTO score_adjustments (event_id, team_id, points, reason, created_by, created_at) VALUES (:e, :m, :p, :r, :u, :c)', [
                'e' => $eid, 'm' => (int)$team['id'], 'p' => $pts, 'r' => $reason, 'u' => (int)$me['id'], 'c' => gmdate('Y-m-d H:i:s'),
            ]);
            flash_set('success', fa_num(abs($pts)) . ' امتیاز ' . ($pts > 0 ? 'اضافه' : 'جریمه') . ' برای تیم «' . $team['name'] . '» ثبت شد: ' . $reason, 'success');
        }
        redirect_to($E . '/live');
    }
    if (preg_match('#^adjust/(\d+)/delete$#', $sub, $m)) {
        require_csrf();
        $n = db_run($pdo, 'DELETE FROM score_adjustments WHERE id = :id AND event_id = :e', ['id' => (int)$m[1], 'e' => $eid]);
        flash_set($n ? 'success' : 'error', $n ? 'امتیاز داور حذف شد.' : 'این مورد پیدا نشد.', $n ? 'success' : 'error');
        redirect_to($E . '/live');
    }
    // سؤال، سرنخ، عکس و ترتیب تگ‌ها
    if ($sub === 'tags/challenges') {
        require_csrf();
        $rows = bulk_rows('tags', $E . '?tab=tasks');
        $up = $pdo->prepare('UPDATE tags SET route_order = :o, hint = :h, question = :q, answer = :a, photo_task = :p WHERE id = :id AND event_id = :e');
        $clean = function ($row, $k, $max) {
            $v = isset($row[$k]) && is_string($row[$k]) ? trim($row[$k]) : '';
            return $v === '' ? null : str_limit_u($v, $max);
        };
        $missing = 0;
        begin_write($pdo);
        try {
            foreach ($rows as $id => $row) {
                if (!is_array($row)) {
                    continue;
                }
                $q = $clean($row, 'question', 500);
                $a = $clean($row, 'answer', 255);
                $missing += ($q !== null && $a === null) ? 1 : 0;
                $up->execute(['o' => isset($row['route_order']) ? max(0, min(9999, (int)normalize_digits($row['route_order']))) : 0, 'h' => $clean($row, 'hint', 500), 'q' => $q, 'a' => $a, 'p' => $clean($row, 'photo_task', 255), 'id' => (int)$id, 'e' => $eid]);
            }
            $pdo->commit();
        } catch (Exception $ex) {
            $pdo->rollBack();
            throw $ex;
        }
        flash_set('success', 'سرنخ‌ها و مأموریت‌ها ذخیره شد.', 'success');
        if ($missing > 0) {
            flash_set('warning', 'سؤال ' . fa_num($missing) . ' تگ جواب ندارد؛ تا جواب ننویسید، سؤال از بازیکن پرسیده نمی‌شود.', 'warning');
        }
        redirect_to($E . '?tab=tasks');
    }
    return false;
}
