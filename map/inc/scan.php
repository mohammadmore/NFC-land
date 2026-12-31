<?php
/**
 * NFC Event Tag Scoring - Scan Page Logic & Claim Processing
 */

if (!defined('APP_INIT')) {
    die('دسترسی مستقیم مجاز نیست.');
}

/**
 * پردازش درخواست اسکن تگ NFC
 *
 * @param PDO $pdo
 * @param string $code
 */
function handle_scan_request($pdo, $code) {
    // اعتبارسنجی اولیه فرمت کد: دقیقا ۲۲ کاراکتر مجاز base64url
    if (!preg_match('/^[A-Za-z0-9_-]{22}$/', $code)) {
        reject_invalid_code($pdo);
    }

    // بازیابی تگ و رویداد متناظر
    $stmt = $pdo->prepare('
        SELECT 
            t.id AS tag_id,
            t.name AS tag_name,
            t.code,
            t.color_id,
            t.status AS tag_status,
            t.question,
            t.answer,
            t.photo_task,
            c.name AS color_name,
            c.hex AS color_hex,
            e.id AS event_id,
            e.name AS event_name,
            e.positions_count,
            e.show_result_to_scanner,
            e.is_active,
            e.logo_path,
            e.logo_tint_mode,
            e.public_board,
            e.board_token,
            e.lock_device_team,
            e.require_team_pin,
            e.only_placed_tags,
            e.venue_id,
            e.brand_1,
            e.brand_2,
            e.brand_3,
            e.starts_at,
            e.ends_at,
            e.start_token,
            e.messages_text,
            e.footer_text,
            e.show_credit,
            e.font_path,
            e.multi_lang,
            e.ordered_route,
            e.late_points,
            e.geo_lat,
            e.geo_lng,
            e.geo_radius
        FROM tags t
        INNER JOIN events e ON e.id = t.event_id
        LEFT JOIN colors c ON c.id = t.color_id
        WHERE t.code = :code
        LIMIT 1
    ');
    $stmt->execute(['code' => $code]);
    $tag = $stmt->fetch();
    $stmt->closeCursor();

    if (!$tag) {
        reject_invalid_code($pdo);
    }
    use_event_language($tag);

    // کادر برگزاری (مدیر/نصاب) لاگین‌شده: به جای فرم امتیاز، پنل تگ (نصب/تأیید/جمع‌آوری) باز می‌شود
    // و هیچ امتیازی ثبت نمی‌شود. مدیر می‌تواند با ?as=player صفحه را مثل شرکت‌کننده ببیند و تست کند.
    $GLOBALS['scan_as_player'] = false;
    $me = is_admin_logged_in() ? current_user($pdo) : null;
    // مشتری و کادری که به این رویداد دسترسی ندارد، مثل شرکت‌کننده صفحه تگ را می‌بیند
    if ($me && $me['role'] !== 'client' && can_access_event($pdo, $me, $tag['event_id'])) {
        $asPlayer = (has_manage_role($me) && isset($_GET['as']) && $_GET['as'] === 'player');
        if (!$asPlayer) {
            require_staff($pdo); // تغییر رمز اجباری
            if ($_SERVER['REQUEST_METHOD'] === 'POST') {
                flash_set('warning', 'کادر برگزاری نمی‌تواند برای تیم‌ها امتیاز ثبت کند.', 'warning');
                redirect_to(path_url('/' . $code));
            }
            render_tag_panel($pdo, field_get_tag($pdo, 'code', $code), $me, 'scan');
        }
        $GLOBALS['scan_as_player'] = true;
    }

    $colorHex = normalize_hex($tag['color_hex']);
    $boardUrl = ((int)$tag['public_board'] === 1 && !empty($tag['board_token'])) ? path_url('/board/' . $tag['board_token']) : null;
    $palette = get_tag_color_palette($colorHex);

    // نتیجه ثبت همین گوشی (در صورت وجود). ثبت موفق حتی اگر تگ یا رویداد در این فاصله بسته شده باشد نمایش داده می‌شود
    $flashStatus = $_SERVER['REQUEST_METHOD'] === 'POST' ? null : flash_get('scan_status');
    $justClaimed = !empty($flashStatus) && isset($flashStatus['type']) && $flashStatus['type'] === 'success';

    // ۱. بررسی فعال بودن رویداد
    $phase = event_phase($tag);
    if ($phase !== 'running' && !$justClaimed) {
        if ($_SERVER['REQUEST_METHOD'] === 'POST' && is_fetch_request()) {
            json_response(['type' => 'warning', 'message' => phase_message($phase)]);
        }
        render_view('scan', [
            'page_title' => t($phase === 'off' ? 'رویداد غیرفعال است' : ($phase === 'before' ? 'مسابقه هنوز شروع نشده است' : 'مسابقه تمام شده است')),
            'tag' => $tag,
            'palette' => $palette,
            'is_inactive' => true,
            'status_message' => phase_message($phase),
            'countdown_to' => $phase === 'before' ? utc_ts($tag['starts_at']) : null,
            'status_type' => 'warning',
            'can_claim' => false,
            'board_url' => $boardUrl,
        ]);
        exit;
    }

    // ۲. تگی که هنوز نصب نشده، جمع‌آوری شده یا گم شده است امتیاز نمی‌دهد
    $blocked = tag_block_reason($tag, $tag['tag_status']);
    if ($blocked !== null && !$justClaimed) {
        if ($_SERVER['REQUEST_METHOD'] === 'POST' && is_fetch_request()) {
            json_response(['type' => 'warning', 'message' => $blocked]);
        }
        render_view('scan', [
            'page_title' => t('اسکن تگ') . ' - ' . $tag['tag_name'],
            'tag' => $tag,
            'palette' => $palette,
            'is_inactive' => true,
            'status_message' => $blocked,
            'status_type' => 'warning',
            'can_claim' => false,
            'board_url' => $boardUrl,
        ]);
        exit;
    }

    // پردازش ثبت تگ توسط تیم (درخواست POST)
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        handle_claim_submission($pdo, $tag);
        exit;
    }

    // پردازش درخواست نمایش صفحه اسکن (GET)
    // شمارش ثبت‌های فعلی این تگ
    $claimsCount = (int)db_val($pdo, 'SELECT COUNT(*) FROM claims WHERE tag_id = :tag_id', ['tag_id' => $tag['tag_id']]);

    $positionsCount = (int)$tag['positions_count'];
    $isFull = ($claimsCount >= $positionsCount);

    // دریافت لیست تیم‌های رویداد برای انتخاب در منو
    $teamsStmt = $pdo->prepare('
        SELECT id, name 
        FROM teams 
        WHERE event_id = :event_id 
        ORDER BY name ASC
    ');
    $teamsStmt->execute(['event_id' => $tag['event_id']]);
    $teams = $teamsStmt->fetchAll();

    // قفل گوشی روی تیم: اگر این گوشی قبلاً برای تیمی ثبت کرده، فقط همان تیم قابل انتخاب است
    $lockedTeam = null;
    if ((int)$tag['lock_device_team'] === 1) {
        $lockedTeam = get_device_lock($pdo, $tag['event_id'], get_device_id(true));
    }

    // رمز تیم: گوشی‌ای که قبلاً رمز درست وارد کرده، دیگر به رمز نیاز ندارد
    $pinRequired = ((int)$tag['require_team_pin'] === 1);
    $pinTeam = $pinRequired ? get_pin_passed_team($pdo, $tag['event_id']) : null;
    if ($pinTeam && !$lockedTeam) {
        $lockedTeam = ['team_id' => (int)$pinTeam['id'], 'team_name' => $pinTeam['name'], 'can_switch' => true];
    }

    // تیمی که در صفحه شروع انتخاب شده است؛ دکمه بزرگ همان تیم نشان داده می‌شود
    if (!$lockedTeam && !$pinRequired && get_session_team((int)$tag['event_id'])) {
        foreach ($teams as $t) {
            if ((int)$t['id'] === get_session_team((int)$tag['event_id'])) {
                $lockedTeam = ['team_id' => (int)$t['id'], 'team_name' => $t['name'], 'can_switch' => true];
            }
        }
    }

    // تیم این گوشی (قفل‌شده یا آخرین تیمی که از این گوشی ثبت کرده) و ثبت قبلی آن روی همین تگ
    $myTeamId = $lockedTeam ? (int)$lockedTeam['team_id'] : get_session_team((int)$tag['event_id']);
    $myClaim = null;
    if ($myTeamId) {
        $mcStmt = $pdo->prepare('
            SELECT cl.`rank` AS claim_rank, tm.name AS team_name, COALESCE(cp.points, 0) AS points
            FROM claims cl
            INNER JOIN teams tm ON tm.id = cl.team_id
            LEFT JOIN color_points cp ON cp.color_id = :color_id AND cp.`rank` = cl.`rank`
            WHERE cl.tag_id = :tag_id AND cl.team_id = :team_id
            LIMIT 1
        ');
        $mcStmt->execute(['color_id' => (int)$tag['color_id'], 'tag_id' => $tag['tag_id'], 'team_id' => $myTeamId]);
        $myClaim = $mcStmt->fetch() ?: null;
        $mcStmt->closeCursor();
    }

    // تگ پر: اگر امتیاز دیررسیده‌ها یا بازی مرحله‌ای روشن باشد، تیم هنوز می‌تواند «رسیدن» را ثبت کند
    $lateOpen = late_visits_enabled($tag);
    $myLate = $myTeamId && db_val($pdo, 'SELECT id FROM late_visits WHERE tag_id = :t AND team_id = :m', ['t' => (int)$tag['tag_id'], 'm' => $myTeamId]) !== null;

    // پس از ثبت موفق، سرنخ تگ بعدی در بازی مرحله‌ای
    $nextTag = null;
    if ($myTeamId && (int)$tag['ordered_route'] === 1 && ($justClaimed || $myClaim || $myLate)) {
        $nextTag = team_next_tag($pdo, ['id' => $tag['event_id'], 'only_placed_tags' => $tag['only_placed_tags'], 'venue_id' => $tag['venue_id']], $myTeamId);
    }

    render_view('scan', [
        'page_title' => t('اسکن تگ') . ' - ' . $tag['tag_name'],
        'tag' => $tag,
        'palette' => $palette,
        'teams' => $teams,
        'just_claimed' => $justClaimed,
        'my_claim' => $myClaim,
        'claims_count' => $claimsCount,
        'positions_count' => $positionsCount,
        'is_full' => $isFull,
        'can_claim' => ((!$isFull || $lateOpen) && !$myClaim && !$myLate && !$justClaimed),
        'my_late' => $myLate,
        'late_points' => (int)$tag['late_points'],
        'next_tag' => $nextTag,
        'my_team_id' => $myTeamId,
        'my_team_name' => $myTeamId ? (string)db_val($pdo, 'SELECT name FROM teams WHERE id = :id', ['id' => $myTeamId]) : '',
        'flash_status' => $flashStatus,
        'board_url' => $boardUrl,
        'locked_team' => $lockedTeam,
        'device_lock_enabled' => ((int)$tag['lock_device_team'] === 1),
        'pin_required' => $pinRequired,
        'pin_passed_team_id' => $pinTeam ? (int)$pinTeam['id'] : 0,
    ]);
    exit;
}

/**
 * پاسخ به کد ناموجود: ۴۰۴ یکسان، و پس از تکرار زیاد ۴۲۹.
 *
 * این محدودیت فقط روی کدهای نامعتبر اثر دارد. اسکن تگ‌های واقعی هرگز مسدود نمی‌شود،
 * چون در محل مسابقه همه شرکت‌کنندگان معمولاً یک آی‌پی مشترک دارند.
 */
function reject_invalid_code($pdo) {
    $ip = get_client_ip();
    if (!check_rate_limit($pdo, 'invalid_scan', $ip, 60, 600)) {
        header('Retry-After: 600');
        show_message_page(429, 'درخواست‌های بیش از حد', 'این کد تگ معتبر نیست و تعداد کدهای نامعتبر از این شبکه زیاد بوده است. اگر تگ مسابقه را لمس کرده‌اید، دوباره آن را اسکن کنید.', 'clock');
    }
    record_rate_limit($pdo, 'invalid_scan', $ip);
    show_404();
}

/**
 * دلیل امتیاز ندادن تگ بر اساس وضعیت فیزیکی آن (یا null اگر قابل ثبت است)
 *
 * «آماده نصب» فقط وقتی مانع است که رویداد محل برگزاری داشته باشد و گزینه
 * «فقط تگ‌های نصب‌شده امتیاز بدهند» روشن باشد؛ رویدادهایی که از پنل نصب استفاده
 * نمی‌کنند مثل قبل کار می‌کنند.
 */
function tag_block_reason($tag, $status) {
    if ($status === 'collected') {
        return t('این تگ جمع‌آوری شده و دیگر در مسابقه نیست.');
    }
    if ($status === 'missing') {
        return t('این تگ از مسابقه خارج شده است. اگر آن را پیدا کرده‌اید، لطفاً به برگزارکننده تحویل دهید.');
    }
    if ($status === 'new' && (int)$tag['only_placed_tags'] === 1 && !empty($tag['venue_id'])) {
        return t('این تگ هنوز برای مسابقه فعال نشده است.');
    }
    return null;
}

function phase_message($phase) {
    if ($phase === 'before') {
        return t('مسابقه هنوز شروع نشده است. در زمان شروع همین تگ را دوباره اسکن کنید.');
    }
    return $phase === 'after' ? t('زمان مسابقه تمام شده و ثبت تگ بسته است. از شرکت شما سپاسگزاریم!') : t('این رویداد در حال حاضر فعال نیست.');
}

function late_visits_enabled($tag) {
    return (int)$tag['late_points'] !== 0 || (int)$tag['ordered_route'] === 1;
}

/**
 * ذخیره پیام نتیجه و بازگشت به صفحه همین تگ (الگوی Post/Redirect/Get)
 */
function scan_finish($code, $type, $message, $extra = []) {
    // عکس مأموریتِ ثبتی که انجام نشد نگه داشته نمی‌شود
    if ($type !== 'success' && !empty($GLOBALS['claim_photo_pending'])) {
        delete_claim_photo($GLOBALS['claim_photo_pending']);
    }
    // ارسال از صف بدون اینترنت: نتیجه مستقیم برمی‌گردد
    if (isset($_SERVER['HTTP_X_OFFLINE_SYNC'])) {
        json_response(['type' => $type, 'message' => $message, 'retry' => !empty($extra['retry'])]);
    }
    flash_set('scan_status', ['type' => $type, 'message' => $message] + $extra);
    redirect_to(scan_self_url($code));
}

/**
 * پردازش اتمیک ثبت تگ داخل تراکنش دیتابیس
 *
 * @param PDO $pdo
 * @param array $tag
 */
function handle_claim_submission($pdo, $tag) {
    $code = $tag['code'];

    if (!csrf_verify()) {
        // کوکی بسته باشد، نشست و پیام flash هم ذخیره نمی‌شوند؛ باید همین‌جا (بدون انتقال) پیام داده شود
        if (empty($_COOKIE[session_name()])) {
            show_message_page(403, 'ثبت انجام نشد: کوکی مرورگر بسته است',
                'برای ثبت تگ، کوکی‌های مرورگر باید فعال باشند. کوکی را در تنظیمات مرورگر روشن کنید یا تگ را با مرورگر دیگری باز کنید (نه حالت ناشناس) و دوباره ثبت کنید.',
                'info', scan_self_url($code), 'باز کردن دوباره صفحه تگ');
        }
        // فرم منقضی‌شده (باز ماندن طولانی صفحه): بازگشت به صفحه تگ با پیام قابل فهم به جای صفحه خطا
        scan_finish($code, 'warning', t('صفحه مدت زیادی باز مانده بود و ثبت انجام نشد. لطفاً دوباره تیم خود را انتخاب و ثبت کنید.'), ['retry' => true]);
    }

    $tagId = (int)$tag['tag_id'];
    $eventId = (int)$tag['event_id'];
    $positionsCount = (int)$tag['positions_count'];

    $teamId = isset($_POST['team_id']) ? (int)$_POST['team_id'] : 0;
    if ($teamId <= 0) {
        scan_finish($code, 'error', t('لطفاً نام تیم خود را انتخاب کنید.'));
    }

    // اعتبارسنجی تعلق تیم به رویداد جاری
    $team = db_one($pdo, 'SELECT id, name, pin FROM teams WHERE id = :id AND event_id = :event_id LIMIT 1', ['id' => $teamId, 'event_id' => $eventId]);
    if (!$team) {
        scan_finish($code, 'error', t('تیم انتخاب‌شده معتبر نیست یا به این رویداد تعلق ندارد.'));
    }

    // محدودیت نرخ ثبت خودکار: هر گوشی جدا شمرده می‌شود.
    // سقف شبکه فقط ثبت‌های موفق را می‌شمارد و بسیار بالاست، چون همه پشت یک وای‌فای مشترک هستند.
    $ip = get_client_ip();
    $sessKey = session_id();
    if (!check_rate_limit($pdo, 'claim_sess', $sessKey, 30, 600) || !check_rate_limit($pdo, 'claim_ip', $ip, 3000, 600)) {
        scan_finish($code, 'error', t('تعداد ثبت‌های این گوشی در چند دقیقه اخیر بیش از حد مجاز است. لطفاً کمی صبر کنید.'), ['retry' => true]);
    }
    record_rate_limit($pdo, 'claim_sess', $sessKey);

    // رمز تیم (در صورت فعال بودن): فقط اولین بار از هر گوشی پرسیده می‌شود
    if ((int)$tag['require_team_pin'] === 1) {
        $passed = get_pin_passed_team($pdo, $eventId);
        if (!$passed || (int)$passed['id'] !== $teamId) {
            $pinKey = $ip . '|' . $teamId;
            if (!check_rate_limit($pdo, 'pin_fail', $pinKey, 30, 600)) {
                scan_finish($code, 'error', t('رمز این تیم چند بار اشتباه وارد شده است. چند دقیقه دیگر دوباره تلاش کنید یا به برگزارکننده مراجعه کنید.'));
            }
            $pin = normalize_digits(isset($_POST['team_pin']) ? $_POST['team_pin'] : '');
            if ($pin === '') {
                scan_finish($code, 'error', t('رمز تیم «{team}» را وارد کنید. رمز را از برگزارکننده بگیرید.', ['team' => $team['name']]));
            }
            if ((string)$team['pin'] === '' || !hash_equals((string)$team['pin'], $pin)) {
                record_rate_limit($pdo, 'pin_fail', $pinKey);
                scan_finish($code, 'error', t('رمز تیم «{team}» اشتباه است و ثبتی انجام نشد.', ['team' => $team['name']]));
            }
            set_pin_passed_team($pdo, $eventId, $team);
        }
    }

    // حضور در محل (اگر برای رویداد روشن باشد)
    $geoError = geo_problem($tag, isset($_POST['geo']) ? $_POST['geo'] : '');
    if ($geoError !== null) {
        scan_finish($code, 'error', $geoError);
    }

    // قفل گوشی روی تیم: شناسه دستگاه باید از قبل (هنگام باز شدن صفحه اسکن) در کوکی تنظیم شده باشد
    $deviceLockOn = ((int)$tag['lock_device_team'] === 1);
    $deviceId = null;
    if ($deviceLockOn) {
        $deviceId = get_device_id(false);
        if ($deviceId === null) {
            scan_finish($code, 'error', t('برای ثبت، کوکی‌های مرورگر باید فعال باشد. لطفاً صفحه را دوباره باز کنید (از حالت ناشناس/Incognito استفاده نکنید).'));
        }
    }

    // سؤال تگ: فقط با جواب درست ثبت می‌شود
    if (!empty($tag['question']) && !empty($tag['answer'])) {
        $ansKey = $ip . '|' . $teamId . '|' . $tagId;
        if (!check_rate_limit($pdo, 'answer_fail', $ansKey, 5, 60)) {
            scan_finish($code, 'error', t('چند جواب اشتباه پشت‌سرهم فرستاده‌اید. یک دقیقه صبر کنید و دوباره جواب دهید.'));
        }
        $answer = isset($_POST['answer']) ? $_POST['answer'] : '';
        if (trim($answer) === '') {
            scan_finish($code, 'error', t('برای ثبت این تگ، اول به سؤال آن جواب دهید.'));
        }
        if (!answer_is_correct($tag['answer'], $answer)) {
            record_rate_limit($pdo, 'answer_fail', $ansKey);
            scan_finish($code, 'error', t('جواب درست نیست و تگ ثبت نشد. دوباره فکر کنید!'));
        }
    }

    // مأموریت عکس
    $photoFile = null;
    // ثبتی که قطعاً امتیاز نمی‌گیرد عکس لازم ندارد؛ پردازش بی‌دلیل عکس هاست را کند می‌کند
    $already = db_val($pdo, 'SELECT id FROM claims WHERE tag_id = :t AND team_id = :m', ['t' => $tagId, 'm' => $teamId]) !== null;
    $slotsLeft = (int)db_val($pdo, 'SELECT COUNT(*) FROM claims WHERE tag_id = :t', ['t' => $tagId]) < $positionsCount;
    if (!empty($tag['photo_task']) && !$already && $slotsLeft) {
        foreach ([['photo_team', $ip . '|' . $teamId . '|' . $tagId, 6], ['photo_ip', $ip . '|' . $eventId, 600]] as $l) {
            if (!check_rate_limit($pdo, $l[0], $l[1], $l[2], 600)) {
                scan_finish($code, 'error', t('تعداد ثبت‌های این گوشی در چند دقیقه اخیر بیش از حد مجاز است. لطفاً کمی صبر کنید.'), ['retry' => true]);
            }
            record_rate_limit($pdo, $l[0], $l[1]);
        }
        $base = 'e' . $eventId . '_' . bin2hex(random_bytes(8));
        $res = store_clean_image(isset($_FILES['photo']) ? $_FILES['photo'] : null, claim_photos_dir() . '/' . $base, t('عکس مأموریت'), 15, 1600);
        if (!$res['ok']) {
            scan_finish($code, 'error', $res['error'] ?: t('برای ثبت این تگ، عکس مأموریت را هم بفرستید.'));
        }
        $photoFile = $base . '.' . $res['ext'];
        $GLOBALS['claim_photo_pending'] = $photoFile;
    }

    // شروع تراکنش اتمیک
    try {
        $pdo->beginTransaction();

        // ۱. قفل نوشتن روی تگ برای جلوگیری از Race Condition (MySQL: FOR UPDATE / SQLite: قفل نوشتن فوری)
        $lockedTag = lock_tag_row($pdo, $tagId);
        if (!$lockedTag) {
            $pdo->rollBack();
            show_404();
        }
        $colorId = $lockedTag['color_id'];

        // وضعیت تگ ممکن است بین باز شدن صفحه و ثبت تغییر کرده باشد
        $blocked = tag_block_reason($tag, $lockedTag['status']);
        // زمان مسابقه هم ممکن است در این فاصله تمام یا تمدید شده باشد
        $timing = db_one($pdo, 'SELECT is_active, starts_at, ends_at FROM events WHERE id = :e', ['e' => $eventId]);
        if ($blocked === null && event_phase($timing) !== 'running') {
            $blocked = phase_message(event_phase($timing));
        }
        if ($blocked !== null) {
            $pdo->rollBack();
            scan_finish($code, 'warning', $blocked);
        }

        // ۱.۱. قفل گوشی روی تیم: ثبت قفل (در اولین ثبت) و رد ثبت برای تیم دیگر
        if ($deviceLockOn) {
            $dHash = device_hash($deviceId);
            $insLock = db_is_mysql($pdo)
                ? $pdo->prepare('INSERT IGNORE INTO device_locks (event_id, device_hash, team_id, created_at) VALUES (:eid, :h, :tid, :c)')
                : $pdo->prepare('INSERT OR IGNORE INTO device_locks (event_id, device_hash, team_id, created_at) VALUES (:eid, :h, :tid, :c)');
            $insLock->execute(['eid' => $eventId, 'h' => $dHash, 'tid' => $teamId, 'c' => gmdate('Y-m-d H:i:s')]);

            $lock = get_device_lock($pdo, $eventId, $deviceId);
            if ($lock && (int)$lock['team_id'] !== $teamId) {
                $pdo->rollBack();
                scan_finish($code, 'error', t('این گوشی قبلاً برای «{team}» ثبت کرده و فقط برای همان تیم می‌تواند ثبت کند. در صورت اشتباه به برگزارکننده مراجعه کنید.', ['team' => $lock['team_name']]));
            }
        }

        // ۲. بررسی آیا این تیم قبلاً تگ را ثبت کرده است (پیش از ظرفیت، تا پیام «تیم‌های دیگر» درست باشد)
        if (db_val($pdo, 'SELECT id FROM claims WHERE tag_id = :tag_id AND team_id = :team_id LIMIT 1', ['tag_id' => $tagId, 'team_id' => $teamId]) !== null) {
            $pdo->rollBack();
            // تیم این گوشی مشخص شد؛ در اسکن‌های بعدی وضعیت «تیم شما ثبت کرده» نمایش داده می‌شود
            set_session_team($eventId, $teamId);
            scan_finish($code, 'error', t('این تگ قبلاً توسط تیم شما ثبت شده است.'));
        }

        // ۲.۱. بازی مرحله‌ای: فقط تگ بعدی مسیر قابل ثبت است
        if ((int)$tag['ordered_route'] === 1) {
            $next = team_next_tag($pdo, ['id' => $eventId, 'only_placed_tags' => $tag['only_placed_tags'], 'venue_id' => $tag['venue_id']], $teamId);
            if ($next && (int)$next['id'] !== $tagId) {
                $seen = db_val($pdo, 'SELECT id FROM late_visits WHERE tag_id = :t AND team_id = :m', ['t' => $tagId, 'm' => $teamId]) !== null;
                $pdo->rollBack();
                set_session_team($eventId, $teamId);
                scan_finish($code, 'warning', $seen ? t('این تگ قبلاً توسط تیم شما ثبت شده است.')
                    : t('هنوز نوبت این تگ نیست. تگ‌ها را به ترتیب پیدا کنید.') . (!empty($next['hint']) ? ' ' . t('سرنخ تگ بعدی شما:') . ' ' . $next['hint'] : ''));
            }
        }

        // ۳. شمارش ثبت‌های قبلی و بررسی پر بودن ظرفیت تگ
        $currentClaims = (int)db_val($pdo, 'SELECT COUNT(*) FROM claims WHERE tag_id = :tag_id', ['tag_id' => $tagId]);
        if ($currentClaims >= $positionsCount) {
            if (!late_visits_enabled($tag)) {
                $pdo->rollBack();
                scan_finish($code, 'warning', t('این تگ قبلاً توسط {n} تیم دیگر اسکن شده و دیگر امتیازی ندارد.', ['n' => num_l($currentClaims)]));
            }
            if (db_val($pdo, 'SELECT id FROM late_visits WHERE tag_id = :t AND team_id = :m', ['t' => $tagId, 'm' => $teamId]) !== null) {
                $pdo->rollBack();
                set_session_team($eventId, $teamId);
                scan_finish($code, 'error', t('این تگ قبلاً توسط تیم شما ثبت شده است.'));
            }
            db_run($pdo, 'INSERT INTO late_visits (tag_id, team_id, created_at) VALUES (:t, :m, :c)', ['t' => $tagId, 'm' => $teamId, 'c' => gmdate('Y-m-d H:i:s')]);
            $pdo->commit();
            // عکس فقط همراه ثبت امتیازدار نگه داشته می‌شود
            delete_claim_photo($photoFile);
            set_session_team($eventId, $teamId);
            $_SESSION['claimed_team'][$eventId] = $teamId;
            $msg = t('رسیدن تیم شما ثبت شد. ظرفیت امتیاز اصلی این تگ پر شده بود.');
            if ((int)$tag['late_points'] !== 0 && (int)$tag['show_result_to_scanner'] === 1) {
                $msg .= ' ' . t('{n} امتیاز حضور گرفتید.', ['n' => num_l((int)$tag['late_points'])]);
            }
            scan_finish($code, 'success', $msg);
        }

        // ۴. درج رکورد ثبت با رتبه = تعداد فعلی + ۱
        $newRank = $currentClaims + 1;
        $nowUtc = gmdate('Y-m-d H:i:s');

        $insStmt = $pdo->prepare('
            INSERT INTO claims (tag_id, team_id, `rank`, created_at, photo)
            VALUES (:tag_id, :team_id, :rank, :created_at, :photo)
        ');
        $insStmt->execute([
            'tag_id' => $tagId,
            'team_id' => $teamId,
            'rank' => $newRank,
            'created_at' => $nowUtc,
            'photo' => $photoFile,
        ]);
        db_run($pdo, 'DELETE FROM late_visits WHERE tag_id = :t AND team_id = :m', ['t' => $tagId, 'm' => $teamId]);

        $pdo->commit();
    } catch (PDOException $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }

        // در صورت خطای یکتایی (Unique Constraint)، پیام دقیق داده شود
        if (db_val($pdo, 'SELECT id FROM claims WHERE tag_id = :tag_id AND team_id = :team_id LIMIT 1', ['tag_id' => $tagId, 'team_id' => $teamId]) !== null) {
            scan_finish($code, 'error', t('این تگ قبلاً توسط تیم شما ثبت شده است.'));
        }
        $cnt = (int)db_val($pdo, 'SELECT COUNT(*) FROM claims WHERE tag_id = :tag_id', ['tag_id' => $tagId]);
        if ($cnt >= $positionsCount) {
            scan_finish($code, 'warning', t('این تگ قبلاً توسط {n} تیم دیگر اسکن شده و دیگر امتیازی ندارد.', ['n' => num_l($cnt)]));
        }
        error_log('Claim failed: ' . $e->getMessage());
        scan_finish($code, 'error', t('خطایی در ثبت رخ داد. لطفاً مجدداً امتحان کنید.'), ['retry' => true]);
    }

    // از اینجا ثبت قطعی شده است؛ خطای کارهای جانبی نباید نتیجه را «ناموفق» نشان دهد
    try {
        record_rate_limit($pdo, 'claim_ip', $ip);
    } catch (PDOException $e) {
        error_log('Rate limit record failed: ' . $e->getMessage());
    }

    // به خاطر سپردن تیم این گوشی برای نمایش وضعیت «تیم شما این تگ را ثبت کرده» در اسکن‌های بعدی
    set_session_team($eventId, $teamId);
    $_SESSION['claimed_team'][$eventId] = $teamId;

    // ۵. محاسبه امتیاز کسب‌شده برای نمایش به اسکن‌کننده
    $earnedPoints = 0;
    if (!empty($colorId)) {
        $earnedPoints = (int)db_val($pdo, 'SELECT points FROM color_points WHERE color_id = :color_id AND `rank` = :rank LIMIT 1', ['color_id' => $colorId, 'rank' => $newRank]);
    }

    // تنظیم پیام موفقیت همراه با پیام انگیزشی تصادفی
    $succMotivation = get_random_motivation_message($tag['messages_text']);

    if ((int)$tag['show_result_to_scanner'] === 1) {
        $msg = t('ثبت شد! شما {rank} تیمی هستید که این تگ را پیدا کرده‌اید و {n} امتیاز گرفتید.', ['rank' => rank_word($newRank), 'n' => num_l($earnedPoints)]);
    } else {
        $msg = t('ثبت شد ✓ با موفقیت برای تیم شما ذخیره گردید.');
    }

    scan_finish($code, 'success', $msg, ['motivation_quote' => $succMotivation]);
}

/**
 * آدرس همین صفحه اسکن (با حفظ حالت «مشاهده به‌عنوان شرکت‌کننده» برای مدیر)
 */
function scan_self_url($code) {
    return path_url('/' . $code) . (!empty($GLOBALS['scan_as_player']) ? '?as=player' : '');
}
