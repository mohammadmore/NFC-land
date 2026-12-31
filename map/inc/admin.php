<?php
/**
 * NFC Event Tag Scoring - Admin Controller & Operations
 */

if (!defined('APP_INIT')) {
    die('دسترسی مستقیم مجاز نیست.');
}

/**
 * دریافت لیدربورد رویداد با ترتیب دقیق مشخص‌شده
 *
 * مرتب‌سازی:
 * ۱. مجموع امتیاز نزولی
 * ۲. تعداد تگ بیشتر نزولی
 * ۳. زودتر بودن زمان آخرین ثبت صعودی
 */
function get_event_leaderboard($pdo, $eventId) {
    // استخراج تمامی تیم‌های رویداد به همراه ثبتهایش
    $sql = '
        SELECT 
            tm.id AS team_id,
            tm.name AS team_name,
            COUNT(cl.id) AS tag_count,
            COALESCE(SUM(COALESCE(cp.points, 0)), 0) AS total_points,
            MAX(cl.created_at) AS last_claim_time
        FROM teams tm
        LEFT JOIN claims cl ON cl.team_id = tm.id
        LEFT JOIN tags tg ON tg.id = cl.tag_id
        LEFT JOIN color_points cp ON cp.color_id = tg.color_id AND cp.`rank` = cl.`rank`
        WHERE tm.event_id = :event_id
        GROUP BY tm.id, tm.name
    ';

    $stmt = $pdo->prepare($sql);
    $stmt->execute(['event_id' => $eventId]);
    $teams = $stmt->fetchAll();

    // امتیاز داور و امتیاز رسیدن پس از پر شدن ظرفیت
    $adj = [];
    foreach (db_all($pdo, 'SELECT team_id, SUM(points) AS p FROM score_adjustments WHERE event_id = :e GROUP BY team_id', ['e' => (int)$eventId]) as $r) {
        $adj[(int)$r['team_id']] = (int)$r['p'];
    }
    $late = [];
    foreach (db_all($pdo, 'SELECT v.team_id, COUNT(*) AS n FROM late_visits v INNER JOIN tags t ON t.id = v.tag_id WHERE t.event_id = :e GROUP BY v.team_id', ['e' => (int)$eventId]) as $r) {
        $late[(int)$r['team_id']] = (int)$r['n'];
    }
    $latePoints = (int)db_val($pdo, 'SELECT late_points FROM events WHERE id = :e', ['e' => (int)$eventId]);
    foreach ($teams as &$t) {
        $id = (int)$t['team_id'];
        $t['adjust_points'] = isset($adj[$id]) ? $adj[$id] : 0;
        $t['late_count'] = isset($late[$id]) ? $late[$id] : 0;
        $t['total_points'] = (int)$t['total_points'] + $t['adjust_points'] + $t['late_count'] * $latePoints;
    }
    unset($t);

    // مرتب‌سازی در PHP برای سازگاری بدون ابهام با قوانین خاص مرتب‌سازی
    usort($teams, function($a, $b) {
        // ۱. مجموع امتیاز
        if ((int)$a['total_points'] !== (int)$b['total_points']) {
            return (int)$b['total_points'] - (int)$a['total_points'];
        }
        // ۲. تعداد تگ بیشتر
        if ((int)$a['tag_count'] !== (int)$b['tag_count']) {
            return (int)$b['tag_count'] - (int)$a['tag_count'];
        }
        // ۳. زودتر بودن زمان آخرین ثبت (تیمی که زودتر به این امتیاز رسیده بالاتر است)
        if ($a['last_claim_time'] === null && $b['last_claim_time'] !== null) return 1;
        if ($a['last_claim_time'] !== null && $b['last_claim_time'] === null) return -1;
        if ($a['last_claim_time'] !== $b['last_claim_time']) {
            return strcmp((string)$a['last_claim_time'], (string)$b['last_claim_time']);
        }
        // در نهایت بر اساس شناسه تیم
        return (int)$a['team_id'] - (int)$b['team_id'];
    });

    return $teams;
}

/**
 * دریافت ریز ثبت‌های یک تیم در رویداد
 */
function get_team_claims_detail($pdo, $teamId, $eventId) {
    $sql = '
        SELECT 
            cl.id AS claim_id,
            cl.`rank` AS claim_rank,
            cl.created_at AS claim_time,
            tg.name AS tag_name,
            c.name AS color_name,
            c.hex AS color_hex,
            COALESCE(cp.points, 0) AS points
        FROM claims cl
        INNER JOIN tags tg ON tg.id = cl.tag_id
        LEFT JOIN colors c ON c.id = tg.color_id
        LEFT JOIN color_points cp ON cp.color_id = tg.color_id AND cp.`rank` = cl.`rank`
        WHERE cl.team_id = :team_id AND tg.event_id = :event_id
        ORDER BY cl.created_at ASC
    ';
    $stmt = $pdo->prepare($sql);
    $stmt->execute(['team_id' => (int)$teamId, 'event_id' => (int)$eventId]);
    return $stmt->fetchAll();
}

/**
 * دریافت ثبت‌های رویداد به تفکیک تگ
 */
function get_event_claims_by_tags($pdo, $eventId) {
    $tagsStmt = $pdo->prepare('
        SELECT tg.id, tg.name, c.name AS color_name, c.hex AS color_hex
        FROM tags tg
        LEFT JOIN colors c ON c.id = tg.color_id
        WHERE tg.event_id = :event_id
        ORDER BY tg.id ASC
    ');
    $tagsStmt->execute(['event_id' => $eventId]);
    $tags = $tagsStmt->fetchAll();

    $claimsStmt = $pdo->prepare('
        SELECT 
            cl.id AS claim_id,
            cl.tag_id,
            cl.team_id,
            cl.`rank`,
            cl.created_at,
            tm.name AS team_name,
            COALESCE(cp.points, 0) AS points
        FROM claims cl
        INNER JOIN teams tm ON tm.id = cl.team_id
        INNER JOIN tags tg ON tg.id = cl.tag_id
        LEFT JOIN color_points cp ON cp.color_id = tg.color_id AND cp.`rank` = cl.`rank`
        WHERE tg.event_id = :event_id
        ORDER BY cl.tag_id ASC, cl.`rank` ASC
    ');
    $claimsStmt->execute(['event_id' => $eventId]);
    $allClaims = $claimsStmt->fetchAll();

    $claimsByTag = [];
    foreach ($allClaims as $c) {
        $claimsByTag[$c['tag_id']][] = $c;
    }

    $result = [];
    foreach ($tags as $t) {
        $result[] = [
            'tag' => $t,
            'claims' => isset($claimsByTag[$t['id']]) ? $claimsByTag[$t['id']] : [],
        ];
    }
    return $result;
}

/**
 * حذف یک ثبت تگ (فقط اگر متعلق به رویداد داده‌شده باشد) و بازشماری اتمیک رتبه‌های باقی‌مانده آن تگ
 */
function delete_claim_and_reorder($pdo, $claimId, $eventId) {
    try {
        begin_write($pdo);

        // یافتن ثبت و اطمینان از تعلق آن به همین رویداد
        $stmt = $pdo->prepare('
            SELECT cl.id, cl.tag_id, cl.photo
            FROM claims cl
            INNER JOIN tags tg ON tg.id = cl.tag_id
            WHERE cl.id = :id AND tg.event_id = :event_id
            LIMIT 1
        ');
        $stmt->execute(['id' => (int)$claimId, 'event_id' => (int)$eventId]);
        $claim = $stmt->fetch();
        $stmt->closeCursor();
        if (!$claim) {
            $pdo->rollBack();
            return false;
        }

        $tagId = (int)$claim['tag_id'];
        lock_tag_row($pdo, $tagId);

        $delStmt = $pdo->prepare('DELETE FROM claims WHERE id = :id');
        $delStmt->execute(['id' => (int)$claimId]);

        renumber_tag_claims($pdo, $tagId);

        $pdo->commit();
        delete_claim_photo($claim['photo']);
        return true;
    } catch (Exception $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        error_log('Error deleting claim: ' . $e->getMessage());
        return false;
    }
}

/**
 * حذف یک تیم و بازشماری تگ‌های متأثر
 */
function delete_team_and_reorder($pdo, $teamId, $eventId) {
    try {
        begin_write($pdo);

        $chk = $pdo->prepare('SELECT id FROM teams WHERE id = :id AND event_id = :event_id LIMIT 1');
        $chk->execute(['id' => (int)$teamId, 'event_id' => (int)$eventId]);
        $teamRow = $chk->fetch();
        $chk->closeCursor();
        if (!$teamRow) {
            $pdo->rollBack();
            return false;
        }

        // تگ‌های متأثر از ثبت‌های این تیم
        $affStmt = $pdo->prepare('SELECT DISTINCT tag_id FROM claims WHERE team_id = :team_id');
        $affStmt->execute(['team_id' => (int)$teamId]);
        $affectedTags = $affStmt->fetchAll(PDO::FETCH_COLUMN);

        // حذف صریح ثبت‌ها و سپس تیم (مستقل از فعال بودن Cascade)
        $pdo->prepare('DELETE FROM claims WHERE team_id = :team_id')->execute(['team_id' => (int)$teamId]);
        $delStmt = $pdo->prepare('DELETE FROM teams WHERE id = :id AND event_id = :event_id');
        $delStmt->execute(['id' => (int)$teamId, 'event_id' => (int)$eventId]);

        foreach ($affectedTags as $tagId) {
            renumber_tag_claims($pdo, $tagId);
        }

        $pdo->commit();
        return true;
    } catch (Exception $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        error_log('Error deleting team: ' . $e->getMessage());
        return false;
    }
}

/**
 * کپی کامل رویداد با کدهای تگ جدید
 */
function duplicate_event($pdo, $sourceEventId, $newName = null, $withTeams = true) {
    try {
        begin_write($pdo);

        // رویداد مبدا
        $evStmt = $pdo->prepare('SELECT * FROM events WHERE id = :id LIMIT 1');
        $evStmt->execute(['id' => $sourceEventId]);
        $srcEvent = $evStmt->fetch();
        $evStmt->closeCursor();
        if (!$srcEvent) {
            $pdo->rollBack();
            return false;
        }

        // ساخت رویداد جدید
        $newName = $newName !== null ? $newName : 'کپی از ' . $srcEvent['name'];
        $nowUtc = gmdate('Y-m-d H:i:s');
        $insEv = $pdo->prepare('
            INSERT INTO events (name, positions_count, show_result_to_scanner, is_active, logo_tint_mode, public_board, board_token, lock_device_team, require_team_pin, only_placed_tags, venue_id, brand_1, brand_2, brand_3, created_at)
            VALUES (:name, :positions, :show_res, :active, :tint, 0, NULL, :lock_device, :team_pin, :only_placed, :venue_id, :b1, :b2, :b3, :created)
        ');
        $insEv->execute([
            'name' => str_limit_u($newName, 150),
            'positions' => $srcEvent['positions_count'],
            'show_res' => $srcEvent['show_result_to_scanner'],
            'active' => $srcEvent['is_active'],
            'tint' => isset($srcEvent['logo_tint_mode']) ? (int)$srcEvent['logo_tint_mode'] : 1,
            'lock_device' => isset($srcEvent['lock_device_team']) ? (int)$srcEvent['lock_device_team'] : 0,
            'team_pin' => (int)$srcEvent['require_team_pin'],
            'only_placed' => (int)$srcEvent['only_placed_tags'],
            'venue_id' => !empty($srcEvent['venue_id']) ? (int)$srcEvent['venue_id'] : null,
            'b1' => !empty($srcEvent['brand_1']) ? $srcEvent['brand_1'] : null,
            'b2' => !empty($srcEvent['brand_2']) ? $srcEvent['brand_2'] : null,
            'b3' => !empty($srcEvent['brand_3']) ? $srcEvent['brand_3'] : null,
            'created' => $nowUtc,
        ]);
        $newEventId = (int)$pdo->lastInsertId();
        // زمان، تأیید مشتری و وضعیت الگو عمداً کپی نمی‌شوند
        db_run($pdo, 'UPDATE events SET start_token = :st, board_token = :bt, intro_text = :i, messages_text = :m, footer_text = :f, show_credit = :sc, multi_lang = :ml, ordered_route = :o, late_points = :lp, client_name = :cn, geo_lat = :ga, geo_lng = :gb, geo_radius = :gr WHERE id = :id', [
            'ga' => $srcEvent['geo_lat'], 'gb' => $srcEvent['geo_lng'], 'gr' => (int)$srcEvent['geo_radius'],
            'st' => generate_board_token(), 'bt' => generate_board_token(), 'i' => $srcEvent['intro_text'], 'm' => $srcEvent['messages_text'], 'f' => $srcEvent['footer_text'],
            'sc' => (int)$srcEvent['show_credit'], 'ml' => (int)$srcEvent['multi_lang'], 'o' => (int)$srcEvent['ordered_route'], 'lp' => (int)$srcEvent['late_points'],
            'cn' => $srcEvent['client_name'], 'id' => $newEventId,
        ]);
        if (!empty($srcEvent['font_path']) && is_file(dirname(__DIR__) . '/' . $srcEvent['font_path'])) {
            $newFont = 'assets/uploads/font_' . $newEventId . '_' . bin2hex(random_bytes(8)) . '.woff2';
            if (@copy(dirname(__DIR__) . '/' . $srcEvent['font_path'], dirname(__DIR__) . '/' . $newFont)) {
                db_run($pdo, 'UPDATE events SET font_path = :p WHERE id = :id', ['p' => $newFont, 'id' => $newEventId]);
            }
        }

        // کپی فایل لوگو با نام جدید (تا حذف لوگوی یک رویداد روی دیگری اثر نگذارد)
        $copiedLogoAbs = null;
        if (!empty($srcEvent['logo_path'])) {
            $appRoot = dirname(__DIR__);
            $srcAbs = $appRoot . '/' . $srcEvent['logo_path'];
            if (is_file($srcAbs)) {
                $ext = strtolower(pathinfo($srcAbs, PATHINFO_EXTENSION));
                $newRel = 'assets/uploads/logo_' . $newEventId . '_' . bin2hex(random_bytes(8)) . '.' . $ext;
                if (@copy($srcAbs, $appRoot . '/' . $newRel)) {
                    $copiedLogoAbs = $appRoot . '/' . $newRel;
                    @chmod($copiedLogoAbs, 0644);
                    $pdo->prepare('UPDATE events SET logo_path = :p WHERE id = :id')->execute(['p' => $newRel, 'id' => $newEventId]);
                }
            }
        }

        // کپی رنگ‌ها و جدول امتیازات
        $colorMap = []; // old_color_id => new_color_id
        $colStmt = $pdo->prepare('SELECT * FROM colors WHERE event_id = :event_id ORDER BY sort_order ASC, id ASC');
        $colStmt->execute(['event_id' => $sourceEventId]);
        $colors = $colStmt->fetchAll();

        $insCol = $pdo->prepare('INSERT INTO colors (event_id, name, hex, sort_order) VALUES (:eid, :name, :hex, :order)');
        $ptsStmt = $pdo->prepare('SELECT `rank`, points FROM color_points WHERE color_id = :color_id');
        $insPts = $pdo->prepare('INSERT INTO color_points (color_id, `rank`, points) VALUES (:cid, :rank, :pts)');

        foreach ($colors as $col) {
            $insCol->execute([
                'eid' => $newEventId,
                'name' => $col['name'],
                'hex' => $col['hex'],
                'order' => $col['sort_order'],
            ]);
            $newColorId = (int)$pdo->lastInsertId();
            $colorMap[$col['id']] = $newColorId;

            // کپی امتیازات جایگاه‌های این رنگ
            $ptsStmt->execute(['color_id' => $col['id']]);
            $ptsList = $ptsStmt->fetchAll();
            foreach ($ptsList as $pt) {
                $insPts->execute([
                    'cid' => $newColorId,
                    'rank' => $pt['rank'],
                    'pts' => $pt['points'],
                ]);
            }
        }

        // کپی تیم‌ها
        $teamsStmt = $pdo->prepare('SELECT name FROM teams WHERE event_id = :event_id ORDER BY id ASC');
        $teamsStmt->execute(['event_id' => $sourceEventId]);
        $teams = $withTeams ? $teamsStmt->fetchAll() : [];
        $insTeam = $pdo->prepare('INSERT INTO teams (event_id, name, pin) VALUES (:eid, :name, :pin)');
        foreach ($teams as $tm) {
            $insTeam->execute([
                'eid' => $newEventId,
                'name' => $tm['name'],
                'pin' => generate_team_pin(),
            ]);
        }

        // کپی تگ‌ها با کدهای تصادفی جدید
        $tagsStmt = $pdo->prepare('SELECT name, color_id, route_order, hint, question, answer, photo_task FROM tags WHERE event_id = :event_id ORDER BY id ASC');
        $tagsStmt->execute(['event_id' => $sourceEventId]);
        $tags = $tagsStmt->fetchAll();

        $insTag = $pdo->prepare('
            INSERT INTO tags (event_id, name, color_id, code, created_at, route_order, hint, question, answer, photo_task)
            VALUES (:eid, :name, :cid, :code, :created, :ro, :hint, :q, :a, :pt)
        ');
        foreach ($tags as $tg) {
            $newColorId = (!empty($tg['color_id']) && isset($colorMap[$tg['color_id']])) ? $colorMap[$tg['color_id']] : null;
            $newCode = generate_unique_tag_code($pdo);
            $insTag->execute([
                'eid' => $newEventId,
                'name' => $tg['name'],
                'cid' => $newColorId,
                'code' => $newCode,
                'created' => $nowUtc,
                'ro' => (int)$tg['route_order'],
                'hint' => $tg['hint'],
                'q' => $tg['question'],
                'a' => $tg['answer'],
                'pt' => $tg['photo_task'],
            ]);
        }

        $pdo->commit();
        return $newEventId;
    } catch (Exception $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        if (!empty($copiedLogoAbs) && is_file($copiedLogoAbs)) {
            @unlink($copiedLogoAbs);
        }
        error_log('Error duplicating event: ' . $e->getMessage());
        return false;
    }
}

/** سقف حجم فایل لوگو (مگابایت) */
define('LOGO_MAX_MB', 3);

/**
 * پردازش و ذخیره امن فایل لوگوی آپلودشده
 *
 * فقط تصاویر رستری (PNG/JPG/WEBP) با بررسی محتوای واقعی فایل پذیرفته می‌شوند.
 * SVG به دلیل امکان اجرای اسکریپت (XSS ذخیره‌شده) مجاز نیست.
 *
 * @return array ['ok' => bool, 'path' => string|null, 'error' => string|null]
 */
function store_uploaded_logo($file, $eventId) {
    $uploadDir = dirname(__DIR__) . '/assets/uploads';
    if (!is_dir($uploadDir)) {
        @mkdir($uploadDir, 0755, true);
    }
    $base = 'logo_' . (int)$eventId . '_' . bin2hex(random_bytes(8));
    $res = store_clean_image($file, $uploadDir . '/' . $base, 'فایل لوگو', LOGO_MAX_MB, 1600);
    if (!$res['ok']) {
        return ['ok' => false, 'path' => null, 'error' => $res['error']];
    }
    @chmod($uploadDir . '/' . $base . '.' . $res['ext'], 0644);
    return ['ok' => true, 'path' => 'assets/uploads/' . $base . '.' . $res['ext'], 'error' => null];
}

/**
 * حذف امن فایل لوگو (فقط فایل‌های داخل assets/uploads)
 */
function delete_logo_file($relPath) {
    if (empty($relPath) || strpos($relPath, 'assets/uploads/') !== 0 || strpos($relPath, '..') !== false) {
        return;
    }
    $abs = dirname(__DIR__) . '/' . $relPath;
    if (is_file($abs)) {
        @unlink($abs);
    }
}

/**
 * لیدربورد عمومی (بدون شناسه‌های داخلی) برای نمایش در صفحه عمومی
 */
function get_public_leaderboard($pdo, $eventId) {
    $rows = [];
    $rank = 1;
    foreach (get_event_leaderboard($pdo, $eventId) as $row) {
        $rows[] = [
            'rank' => $rank++,
            'team' => $row['team_name'],
            'points' => (int)$row['total_points'],
            'tags' => (int)$row['tag_count'],
            // تیم بدون امتیاز مدال نمی‌گیرد
            'medal' => leaderboard_medal($rank - 1, $row['total_points']),
        ];
    }
    return $rows;
}

/**
 * مدال سه رتبه اول (فقط برای تیم‌هایی که امتیاز گرفته‌اند)
 */
function leaderboard_medal($rank, $points) {
    return ((int)$points > 0 && (int)$rank <= 3) ? (int)$rank : 0;
}

/** شماره رتبه؛ سه رتبه اول با نشان طلایی، نقره‌ای و برنزی */
function rank_badge($rank, $points, $text) {
    $m = leaderboard_medal($rank, $points);
    return '<span class="rank' . ($m ? ' rank-' . $m : '') . '">' . e($text) . '</span>';
}

/* ==========================================================================
   نسخه پشتیبان ثبت‌ها: پیش از پاکسازی ساخته می‌شود و قابل بازگردانی است
   ========================================================================== */

/** تعداد نسخه‌های پشتیبانی که برای هر رویداد نگه داشته می‌شود */
define('CLAIM_BACKUPS_KEEP', 20);

/**
 * ذخیره همه ثبت‌ها و قفل گوشی‌های رویداد (باید داخل تراکنش صدا زده شود)
 *
 * @return int تعداد ثبت‌های ذخیره‌شده؛ برای رویداد بدون ثبت چیزی ساخته نمی‌شود
 */
function backup_event_claims($pdo, $eventId, $userId, $reason) {
    $claims = [];
    foreach (db_all($pdo, 'SELECT cl.tag_id, cl.team_id, cl.`rank` AS claim_rank, cl.created_at, cl.photo FROM claims cl INNER JOIN tags tg ON tg.id = cl.tag_id WHERE tg.event_id = :e ORDER BY cl.tag_id, cl.`rank`', ['e' => (int)$eventId]) as $c) {
        $claims[] = [(int)$c['tag_id'], (int)$c['team_id'], (int)$c['claim_rank'], $c['created_at'], $c['photo']];
    }
    $visits = db_all($pdo, 'SELECT v.tag_id, v.team_id, v.created_at FROM late_visits v INNER JOIN tags t ON t.id = v.tag_id WHERE t.event_id = :e', ['e' => (int)$eventId]);
    $adjust = db_all($pdo, 'SELECT team_id, points, reason, created_by, created_at FROM score_adjustments WHERE event_id = :e ORDER BY id', ['e' => (int)$eventId]);
    if (empty($claims) && empty($visits) && empty($adjust)) {
        return 0;
    }
    $locks = [];
    foreach (db_all($pdo, 'SELECT device_hash, team_id, created_at FROM device_locks WHERE event_id = :e', ['e' => (int)$eventId]) as $l) {
        $locks[] = [$l['device_hash'], (int)$l['team_id'], $l['created_at']];
    }
    db_run($pdo, 'INSERT INTO claim_backups (event_id, reason, claims_count, payload, created_by, created_at) VALUES (:e, :r, :n, :p, :u, :c)', [
        'e' => (int)$eventId,
        'r' => $reason,
        'n' => count($claims),
        'p' => json_encode(['claims' => $claims, 'locks' => $locks, 'visits' => $visits, 'adjust' => $adjust]),
        'u' => $userId ? (int)$userId : null,
        'c' => gmdate('Y-m-d H:i:s'),
    ]);
    // نگه داشتن فقط آخرین نسخه‌ها
    foreach (array_slice(db_all($pdo, 'SELECT id FROM claim_backups WHERE event_id = :e ORDER BY id DESC', ['e' => (int)$eventId]), CLAIM_BACKUPS_KEEP) as $old) {
        db_run($pdo, 'DELETE FROM claim_backups WHERE id = :id', ['id' => (int)$old['id']]);
    }
    return count($claims);
}

function clear_event_claims($pdo, $eventId) {
    db_run($pdo, 'DELETE FROM claims WHERE tag_id IN (SELECT id FROM tags WHERE event_id = :e)', ['e' => (int)$eventId]);
    db_run($pdo, 'DELETE FROM device_locks WHERE event_id = :e', ['e' => (int)$eventId]);
    db_run($pdo, 'DELETE FROM late_visits WHERE tag_id IN (SELECT id FROM tags WHERE event_id = :e)', ['e' => (int)$eventId]);
    db_run($pdo, 'DELETE FROM score_adjustments WHERE event_id = :e', ['e' => (int)$eventId]);
}

/**
 * پاکسازی همه ثبت‌های رویداد پس از ساخت نسخه پشتیبان
 *
 * @return int تعداد ثبت‌های پاک‌شده
 */
function reset_event_claims($pdo, $eventId, $userId) {
    begin_write($pdo);
    try {
        $n = backup_event_claims($pdo, $eventId, $userId, 'reset');
        clear_event_claims($pdo, $eventId);
        $pdo->commit();
    } catch (Exception $ex) {
        $pdo->rollBack();
        throw $ex;
    }
    return $n;
}

/**
 * بازگردانی یک نسخه پشتیبان. وضعیت فعلی هم پیش از جایگزینی پشتیبان گرفته می‌شود تا این کار هم برگشت‌پذیر باشد.
 *
 * @return array|null ['restored' => int, 'skipped' => int] یا null اگر نسخه پیدا نشود
 */
function restore_event_claims($pdo, $eventId, $backupId, $userId) {
    begin_write($pdo);
    try {
        $backup = db_one($pdo, 'SELECT payload FROM claim_backups WHERE id = :id AND event_id = :e', ['id' => (int)$backupId, 'e' => (int)$eventId]);
        $data = $backup ? json_decode($backup['payload'], true) : null;
        if (!is_array($data) || !isset($data['claims'])) {
            $pdo->rollBack();
            return null;
        }
        backup_event_claims($pdo, $eventId, $userId, 'before_restore');
        clear_event_claims($pdo, $eventId);

        $tagIds = array_flip(array_column(db_all($pdo, 'SELECT id FROM tags WHERE event_id = :e', ['e' => (int)$eventId]), 'id'));
        $teamIds = array_flip(array_column(db_all($pdo, 'SELECT id FROM teams WHERE event_id = :e', ['e' => (int)$eventId]), 'id'));
        $ins = $pdo->prepare('INSERT INTO claims (tag_id, team_id, `rank`, created_at, photo) VALUES (:t, :m, :r, :c, :p)');
        $nextRank = [];
        $restored = 0;
        foreach ($data['claims'] as $c) {
            // تگ یا تیمی که در این فاصله حذف شده باشد کنار گذاشته و رتبه‌ها پشت‌سرهم بازسازی می‌شوند
            if (!isset($tagIds[$c[0]], $teamIds[$c[1]])) {
                continue;
            }
            $nextRank[$c[0]] = isset($nextRank[$c[0]]) ? $nextRank[$c[0]] + 1 : 1;
            $ins->execute(['t' => (int)$c[0], 'm' => (int)$c[1], 'r' => $nextRank[$c[0]], 'c' => $c[3], 'p' => isset($c[4]) ? $c[4] : null]);
            $restored++;
        }
        $insLock = $pdo->prepare('INSERT INTO device_locks (event_id, device_hash, team_id, created_at) VALUES (:e, :h, :m, :c)');
        foreach ($data['locks'] as $l) {
            if (isset($teamIds[$l[1]])) {
                $insLock->execute(['e' => (int)$eventId, 'h' => $l[0], 'm' => (int)$l[1], 'c' => $l[2]]);
            }
        }
        foreach (isset($data['visits']) ? $data['visits'] : [] as $v) {
            if (isset($tagIds[$v['tag_id']], $teamIds[$v['team_id']])) {
                db_run($pdo, 'INSERT INTO late_visits (tag_id, team_id, created_at) VALUES (:t, :m, :c)', ['t' => (int)$v['tag_id'], 'm' => (int)$v['team_id'], 'c' => $v['created_at']]);
            }
        }
        foreach (isset($data['adjust']) ? $data['adjust'] : [] as $v) {
            if (isset($teamIds[$v['team_id']])) {
                db_run($pdo, 'INSERT INTO score_adjustments (event_id, team_id, points, reason, created_by, created_at) VALUES (:e, :m, :p, :r, :u, :c)', [
                    'e' => (int)$eventId, 'm' => (int)$v['team_id'], 'p' => (int)$v['points'], 'r' => $v['reason'], 'u' => $v['created_by'], 'c' => $v['created_at'],
                ]);
            }
        }
        // نسخه قدیمی ممکن است جایگاه‌های بیشتری از تنظیم فعلی رویداد داشته باشد
        if (!empty($nextRank)) {
            db_run($pdo, 'UPDATE events SET positions_count = :n WHERE id = :e AND positions_count < :n2', ['n' => max($nextRank), 'n2' => max($nextRank), 'e' => (int)$eventId]);
            seed_color_points($pdo, $eventId, max($nextRank));
        }
        $pdo->commit();
    } catch (Exception $ex) {
        $pdo->rollBack();
        throw $ex;
    }
    return ['restored' => $restored, 'skipped' => count($data['claims']) - $restored];
}

/**
 * دانلود پشتیبان کامل: پایگاه‌داده (SQLite) و همه عکس‌ها، نقشه‌ها، لوگوها و فونت‌ها در یک فایل zip.
 * اگر رمز داده شود، همه فایل‌ها با AES-256 رمزگذاری می‌شوند.
 */
function download_full_backup($pdo, $password) {
    $back = path_url('/admin/events');
    $sqlite = !db_is_mysql($pdo);
    $fail = function ($msg) use ($back) {
        flash_set('error', $msg, 'error');
        redirect_to($back);
    };
    if (!class_exists('ZipArchive')) {
        $fail('افزونه zip روی PHP هاست خاموش است و پشتیبان ساخته نشد. آن را در Select PHP Version، زبانه Extensions، روشن کنید.');
    }
    if ($password !== '' && ((function_exists('mb_strlen') ? mb_strlen($password, 'UTF-8') : strlen($password)) < 8)) {
        $fail('رمز فایل پشتیبان باید حداقل ۸ کاراکتر باشد.');
    }
    if ($password !== '' && !defined('ZipArchive::EM_AES_256')) {
        $fail('این هاست رمزگذاری فایل zip را پشتیبانی نمی‌کند. پشتیبان بدون رمز بگیرید و فایل را جای امنی نگه دارید.');
    }
    @set_time_limit(0);
    $root = dirname(__DIR__);
    $tmpBase = $root . '/data/backup_' . bin2hex(random_bytes(12));
    register_shutdown_function(function () use ($tmpBase) {
        foreach (glob($tmpBase . '*') ?: [] as $f) {
            @unlink($f);
        }
    });
    $zip = new ZipArchive();
    if ($zip->open($tmpBase . '.zip', ZipArchive::CREATE) !== true) {
        $fail('فایل پشتیبان ساخته نشد؛ فضای خالی هاست را بررسی کنید.');
    }
    $files = [];
    if ($sqlite) {
        // کپی سازگار از پایگاه‌داده در حال کار (بدون نیاز به توقف مسابقه)
        $pdo->exec('VACUUM INTO ' . $pdo->quote($tmpBase . '.sqlite'));
        @chmod($tmpBase . '.sqlite', 0600);
        $files['data/' . basename(sqlite_path())] = $tmpBase . '.sqlite';
        if (is_file($root . '/data/db-name.php')) {
            $files['data/db-name.php'] = $root . '/data/db-name.php';
        }
    }
    foreach (['data/photos', 'data/plans', 'data/claim_photos', 'assets/uploads'] as $dir) {
        foreach (glob($root . '/' . $dir . '/*') ?: [] as $f) {
            if (is_file($f)) {
                $files[$dir . '/' . basename($f)] = $f;
            }
        }
    }
    foreach ($files as $name => $path) {
        $zip->addFile($path, $name);
        // عکس‌ها از قبل فشرده‌اند
        if (substr($name, -7) !== '.sqlite') {
            $zip->setCompressionName($name, ZipArchive::CM_STORE);
        }
        if ($password !== '' && !$zip->setEncryptionName($name, ZipArchive::EM_AES_256, $password)) {
            $zip->unchangeAll();
            $fail('رمزگذاری پشتیبان روی این هاست انجام نشد و فایلی ساخته نشد.');
        }
    }
    $zip->addFromString('README.txt', "پشتیبان کامل سامانه امتیازدهی NFC\r\n\r\n"
        . "بازگردانی: محتوای این فایل را روی پوشه برنامه در هاست باز کنید تا پوشه‌های data و assets/uploads جایگزین شوند.\r\n"
        . ($sqlite ? "پیش از آن، فایل‌های ‎-wal و ‎-shm کنار پایگاه‌داده قبلی را پاک کنید.\r\n" : "پایگاه‌داده این نصب MySQL است و داخل این فایل نیست؛ آن را جداگانه از phpMyAdmin (بخش Export) بگیرید.\r\n"));
    if (!$zip->close() || !is_file($tmpBase . '.zip')) {
        $fail('فایل پشتیبان کامل نشد؛ فضای خالی هاست را بررسی کنید.');
    }
    @chmod($tmpBase . '.zip', 0600);
    audit_add($pdo, 'پشتیبان کامل دانلود کرد' . ($password !== '' ? ' (با رمز).' : ' (بدون رمز).'));
    session_write_close();
    header('Content-Type: application/zip');
    header('Content-Disposition: attachment; filename="nfc-backup-' . gmdate('Ymd-His') . '.zip"');
    header('Content-Length: ' . filesize($tmpBase . '.zip'));
    while (ob_get_level() > 0) {
        ob_end_clean();
    }
    // فایل پیش از ارسال از پوشه پاک می‌شود و فقط از روی همین دسته باز خوانده می‌شود؛ قطع دانلود چیزی روی هاست جا نمی‌گذارد
    $fh = fopen($tmpBase . '.zip', 'rb');
    @unlink($tmpBase . '.zip');
    @unlink($tmpBase . '.sqlite');
    fpassthru($fh);
    exit;
}

/**
 * برداشتن اتصال تگ‌ها و تقسیم کارِ یک رویداد از محل قبلی، هنگام تغییر محل برگزاری
 *
 * @return int تعداد تگ‌هایی که باید دوباره نصب شوند
 */
function detach_event_from_venue($pdo, $eventId, $userId) {
    $rows = db_all($pdo, "SELECT id, status FROM tags WHERE event_id = :e AND (spot_id IS NOT NULL OR status IN ('placed', 'verified'))", ['e' => (int)$eventId]);
    $n = 0;
    foreach ($rows as $t) {
        // تگ گم‌شده همچنان گم‌شده می‌ماند؛ فقط نقطه محل قبلی از آن جدا می‌شود
        $status = $t['status'] === 'missing' ? 'missing' : 'new';
        db_run($pdo, 'UPDATE tags SET spot_id = NULL, status = :s, placed_at = NULL, placed_by = NULL, verified_at = NULL, verified_by = NULL, collected_at = NULL, collected_by = NULL WHERE id = :id', ['s' => $status, 'id' => (int)$t['id']]);
        tag_log_add($pdo, (int)$t['id'], $eventId, $userId, 'reset', 'تغییر محل برگزاری رویداد');
        if ($status === 'new') {
            $n++;
        }
    }
    db_run($pdo, 'DELETE FROM event_assignments WHERE event_id = :e', ['e' => (int)$eventId]);
    return $n;
}
