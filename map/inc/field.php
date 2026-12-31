<?php
/**
 * NFC Event Tag Scoring - Field work (کار میدانی): پنل نصب، تأیید و جمع‌آوری تگ‌ها
 *
 * وقتی کادر برگزاری (مدیر یا نصاب) که در همین مرورگر لاگین است تگ را لمس کند،
 * به جای فرم ثبت امتیاز، «پنل تگ» باز می‌شود. این لمس هرگز امتیاز ثبت نمی‌کند.
 */

if (!defined('APP_INIT')) {
    die('دسترسی مستقیم مجاز نیست.');
}

/**
 * حالت‌های کار میدانی
 */
function field_modes() {
    return [
        'install' => ['label' => 'نصب', 'icon' => 'pin'],
        'verify' => ['label' => 'تأیید', 'icon' => 'check'],
        'collect' => ['label' => 'جمع‌آوری', 'icon' => 'box'],
    ];
}

function field_mode() {
    $m = isset($_SESSION['field_mode']) ? $_SESSION['field_mode'] : 'install';
    return array_key_exists($m, field_modes()) ? $m : 'install';
}

/**
 * دریافت تگ همراه با رویداد، رنگ و نقطه
 */
function field_get_tag($pdo, $where, $value) {
    $col = $where === 'code' ? 'tg.code' : 'tg.id';
    $stmt = $pdo->prepare("
        SELECT tg.*, e.name AS event_name, e.venue_id, e.positions_count, e.is_active AS event_active,
               e.brand_1, e.brand_2, e.brand_3,
               c.name AS color_name, c.hex AS color_hex,
               v.name AS venue_name,
               pu.username AS placed_by_name, pu.display_name AS placed_by_display,
               vu.username AS verified_by_name, vu.display_name AS verified_by_display,
               cu.username AS collected_by_name, cu.display_name AS collected_by_display
        FROM tags tg
        INNER JOIN events e ON e.id = tg.event_id
        LEFT JOIN colors c ON c.id = tg.color_id
        LEFT JOIN venues v ON v.id = e.venue_id
        LEFT JOIN admins pu ON pu.id = tg.placed_by
        LEFT JOIN admins vu ON vu.id = tg.verified_by
        LEFT JOIN admins cu ON cu.id = tg.collected_by
        WHERE {$col} = :val LIMIT 1
    ");
    $stmt->execute(['val' => $value]);
    $row = $stmt->fetch();
    $stmt->closeCursor();
    return $row ?: null;
}

/**
 * نمایش پنل تگ برای کادر برگزاری
 *
 * @param string $returnTo 'scan' (باز شده با لمس تگ) یا 'id' (باز شده از فهرست)
 */
function render_tag_panel($pdo, $tag, $me, $returnTo) {
    $isAdmin = has_manage_role($me);
    $spot = !empty($tag['spot_id']) ? get_spot_full($pdo, $tag['spot_id']) : null;
    $structure = !empty($tag['venue_id']) ? get_venue_structure($pdo, $tag['venue_id'], $tag['event_id']) : null;

    $claims = [];
    $lastClaim = null;
    if ($isAdmin) {
        $cs = $pdo->prepare('
            SELECT cl.`rank` AS claim_rank, cl.created_at, tm.name AS team_name
            FROM claims cl INNER JOIN teams tm ON tm.id = cl.team_id
            WHERE cl.tag_id = :t ORDER BY cl.`rank` ASC
        ');
        $cs->execute(['t' => (int)$tag['id']]);
        $claims = $cs->fetchAll();
        foreach ($claims as $c) {
            if ($lastClaim === null || $c['created_at'] > $lastClaim) {
                $lastClaim = $c['created_at'];
            }
        }
    }

    // جایگزینی تگ خراب با تگ رزرو: فهرست تگ‌های نصب‌شده همین رویداد (برای تگ آماده نصب و بدون ثبت)
    $replaceTargets = [];
    if ($tag['status'] === 'new' && empty($tag['spot_id'])) {
        $rc = $pdo->prepare('SELECT COUNT(*) FROM claims WHERE tag_id = :t');
        $rc->execute(['t' => (int)$tag['id']]);
        if ((int)$rc->fetchColumn() === 0) {
            $rt = $pdo->prepare("
                SELECT tg.id, tg.name, tg.status, s.name AS spot_name, z.name AS zone_name, f.name AS floor_name
                FROM tags tg
                INNER JOIN spots s ON s.id = tg.spot_id
                INNER JOIN zones z ON z.id = s.zone_id
                INNER JOIN floors f ON f.id = z.floor_id
                WHERE tg.event_id = :e AND tg.id <> :t AND tg.status IN ('placed', 'verified', 'missing')
                ORDER BY f.sort_order, f.id, z.sort_order, z.id, tg.id
            ");
            $rt->execute(['e' => (int)$tag['event_id'], 't' => (int)$tag['id']]);
            $replaceTargets = $rt->fetchAll();
        }
        $rc->closeCursor();
    }
    $justReplaced = isset($_SESSION['field_replaced_tag']) && (int)$_SESSION['field_replaced_tag'] === (int)$tag['id'];
    unset($_SESSION['field_replaced_tag']);

    $lg = $pdo->prepare('
        SELECT l.action, l.note, l.created_at, a.username, a.display_name
        FROM tag_log l LEFT JOIN admins a ON a.id = l.user_id
        WHERE l.tag_id = :t ORDER BY l.id DESC LIMIT 15
    ');
    $lg->execute(['t' => (int)$tag['id']]);

    render_view('field_tag', [
        'page_title' => 'پنل تگ - ' . $tag['name'],
        'tag' => $tag,
        'spot' => $spot,
        'structure' => $structure,
        'me' => $me,
        'is_admin' => $isAdmin,
        'claims' => $claims,
        'last_claim' => $lastClaim,
        'log' => $lg->fetchAll(),
        'mode' => field_mode(),
        'replace_targets' => $replaceTargets,
        'just_replaced' => $justReplaced,
        'return_to' => $returnTo,
        'panel_url' => $returnTo === 'scan' ? path_url('/' . $tag['code']) : path_url('/admin/field/tag/' . (int)$tag['id']),
    ]);
    exit;
}

/**
 * مسیرهای میدانی (مدیر و نصاب): /admin/field/... و /admin/photo/...
 *
 * @return bool
 */
function handle_field_routes($pdo, $adminPath, $me) {
    // مدیر رویداد و نصاب محدودشده فقط به محل‌های رویدادهای خودشان دسترسی دارند
    $venueGuard = function ($venueId) use ($pdo, $me) {
        if ($venueId === null || $me['role'] === 'client' || !can_access_venue($pdo, $me, $venueId)) {
            show_404();
        }
    };
    $eventGuard = function ($eventId) use ($pdo, $me) {
        if (!can_access_event($pdo, $me, $eventId)) {
            show_404();
        }
    };
    // نمایش عکس محرمانه نقطه‌ها
    if (preg_match('#^photo/(\d+)/(near|wide)(/thumb)?$#', $adminPath, $pm)) {
        $venueGuard(db_val($pdo, 'SELECT f.venue_id FROM spots s INNER JOIN zones z ON z.id = s.zone_id INNER JOIN floors f ON f.id = z.floor_id WHERE s.id = :id', ['id' => (int)$pm[1]]));
        serve_spot_photo($pdo, (int)$pm[1], $pm[2], !empty($pm[3]));
    }
    // نمایش تصویر پلان طبقه (فقط کادر)
    if (preg_match('#^plan/(\d+)$#', $adminPath, $pm)) {
        $venueGuard(db_val($pdo, 'SELECT venue_id FROM floors WHERE id = :id', ['id' => (int)$pm[1]]));
        serve_floor_plan($pdo, (int)$pm[1]);
    }

    if ($adminPath !== 'field' && strpos($adminPath, 'field/') !== 0) {
        return false;
    }
    if ($me['role'] === 'client') {
        redirect_to(staff_home_url());
    }
    if (preg_match('#^field/event/(\d+)#', $adminPath, $gm)) {
        $eventGuard((int)$gm[1]);
    } elseif (preg_match('#^field/tag/(\d+)#', $adminPath, $gm)) {
        $eventGuard((int)db_val($pdo, 'SELECT event_id FROM tags WHERE id = :id', ['id' => (int)$gm[1]]));
    } elseif (preg_match('#^field/venue/(\d+)#', $adminPath, $gm)) {
        $venueGuard((int)$gm[1]);
    }
    $isAdmin = has_manage_role($me);

    // صفحه اصلی کار میدانی
    if ($adminPath === 'field') {
        $events = $pdo->query("
            SELECT e.id, e.name, e.is_active, e.venue_id, v.name AS venue_name,
                (SELECT COUNT(*) FROM tags t WHERE t.event_id = e.id) AS total,
                (SELECT COUNT(*) FROM tags t WHERE t.event_id = e.id AND t.status = 'new') AS st_new,
                (SELECT COUNT(*) FROM tags t WHERE t.event_id = e.id AND t.status = 'placed') AS st_placed,
                (SELECT COUNT(*) FROM tags t WHERE t.event_id = e.id AND t.status = 'verified') AS st_verified,
                (SELECT COUNT(*) FROM tags t WHERE t.event_id = e.id AND t.status = 'collected') AS st_collected,
                (SELECT COUNT(*) FROM tags t WHERE t.event_id = e.id AND t.status = 'missing') AS st_missing
            FROM events e LEFT JOIN venues v ON v.id = e.venue_id
            WHERE e.is_template = 0
            ORDER BY e.is_active DESC, e.id DESC
        ")->fetchAll();
        $events = array_values(array_filter($events, function ($ev) use ($pdo, $me) {
            return can_access_event($pdo, $me, $ev['id']);
        }));
        render_view('field_home', [
            'page_title' => 'کار میدانی',
            'me' => $me,
            'events' => $events,
            'mode' => field_mode(),
        ]);
        exit;
    }

    // انتخاب حالت کار (نصب / تأیید / جمع‌آوری)
    if ($adminPath === 'field/mode' && $_SERVER['REQUEST_METHOD'] === 'POST') {
        require_csrf();
        $m = isset($_POST['mode']) ? $_POST['mode'] : '';
        if (array_key_exists($m, field_modes())) {
            $_SESSION['field_mode'] = $m;
        }
        // فقط مسیر داخلی؛ آدرسی مثل //example.com پذیرفته نمی‌شود
        $ret = isset($_POST['return']) && preg_match('#^/(?!/)[A-Za-z0-9_/\-]*$#', $_POST['return']) ? $_POST['return'] : path_url('/admin/field');
        redirect_to($ret);
    }

    // ساخت سریع طبقه یا بخش حین نصب (پاسخ JSON تا عکس‌های انتخاب‌شده از دست نروند)
    if (preg_match('#^field/venue/(\d+)/(floors|zones)$#', $adminPath, $vm) && $_SERVER['REQUEST_METHOD'] === 'POST') {
        if (!csrf_verify()) {
            json_response(['success' => false, 'message' => 'صفحه منقضی شده است؛ آن را دوباره باز کنید.'], 403);
        }
        $venueId = (int)$vm[1];
        $vChk = $pdo->prepare('SELECT id FROM venues WHERE id = :id');
        $vChk->execute(['id' => $venueId]);
        if (!$vChk->fetch()) {
            json_response(['success' => false, 'message' => 'محل برگزاری پیدا نشد.'], 404);
        }
        $vChk->closeCursor();
        $name = isset($_POST['name']) ? $_POST['name'] : '';
        $newId = $vm[2] === 'floors'
            ? venue_create_floor($pdo, $venueId, $name)
            : venue_create_zone($pdo, $venueId, isset($_POST['floor_id']) ? (int)$_POST['floor_id'] : 0, $name);
        // پیام flash لازم نیست (پاسخ JSON است)
        flash_get('success');
        $err = flash_get('error');
        if (!$newId) {
            json_response(['success' => false, 'message' => $err ? $err['message'] : 'خطا در ثبت.'], 422);
        }
        json_response(['success' => true, 'id' => $newId, 'name' => str_limit_u($name, 100)]);
    }

    // نقشه بخشی و فهرست کار یک رویداد
    if (preg_match('#^field/event/(\d+)$#', $adminPath, $em)) {
        field_render_event_map($pdo, (int)$em[1], $me);
    }

    // پایان جمع‌آوری: ثبت تگ‌های باقی‌مانده به‌عنوان گم‌شده (فقط مدیر)
    if (preg_match('#^field/event/(\d+)/close-collection$#', $adminPath, $em) && $_SERVER['REQUEST_METHOD'] === 'POST') {
        require_csrf();
        if (!$isAdmin) {
            flash_set('error', 'این عملیات فقط برای مدیران مجاز است.', 'error');
        } else {
            $eid = (int)$em[1];
            $left = $pdo->prepare("SELECT id FROM tags WHERE event_id = :e AND status IN ('placed', 'verified')");
            $left->execute(['e' => $eid]);
            $ids = $left->fetchAll(PDO::FETCH_COLUMN);
            begin_write($pdo);
            try {
                foreach ($ids as $lid) {
                    $pdo->prepare("UPDATE tags SET status = 'missing' WHERE id = :id")->execute(['id' => (int)$lid]);
                    tag_log_add($pdo, (int)$lid, $eid, (int)$me['id'], 'missing', 'پایان جمع‌آوری');
                }
                $pdo->commit();
            } catch (Exception $ex) {
                $pdo->rollBack();
                throw $ex;
            }
            flash_set(count($ids) ? 'warning' : 'success', count($ids) ? fa_num(count($ids)) . ' تگ جمع‌آوری‌نشده به‌عنوان «گم‌شده» ثبت شد.' : 'همه تگ‌ها جمع‌آوری شده‌اند.', count($ids) ? 'warning' : 'success');
        }
        redirect_to(path_url('/admin/field/event/' . (int)$em[1] . '?filter=missing'));
    }

    // تقسیم کار بین نصاب‌ها و گزارش فعالیت (فقط مدیر)
    if (preg_match('#^field/event/(\d+)/team(/save)?$#', $adminPath, $em)) {
        if (!$isAdmin) {
            flash_set('warning', 'این بخش فقط برای مدیران در دسترس است.', 'warning');
            redirect_to(path_url('/admin/field'));
        }
        if (!empty($em[2])) {
            if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
                show_404();
            }
            require_csrf();
            field_save_assignment($pdo, (int)$em[1]);
            redirect_to(path_url('/admin/field/event/' . (int)$em[1] . '/team'));
        }
        field_render_team_page($pdo, (int)$em[1]);
    }

    // برگه چاپی طبقات (فهرست نقطه‌ها و تگ‌ها برای کار بدون اینترنت)
    if (preg_match('#^field/event/(\d+)/print$#', $adminPath, $em)) {
        field_render_print_sheets($pdo, (int)$em[1], $me);
    }

    // پنل تگ از طریق فهرست (بدون لمس تگ)
    if (preg_match('#^field/tag/(\d+)$#', $adminPath, $tm)) {
        $tag = field_get_tag($pdo, 'id', (int)$tm[1]);
        if (!$tag) {
            show_404();
        }
        render_tag_panel($pdo, $tag, $me, 'id');
    }

    // عملیات روی تگ
    if (preg_match('#^field/tag/(\d+)/(place|photos|spot-edit|verify|collect|missing|unassign|replace-code|adopt)$#', $adminPath, $am) && $_SERVER['REQUEST_METHOD'] === 'POST') {
        require_csrf();
        $tag = field_get_tag($pdo, 'id', (int)$am[1]);
        if (!$tag) {
            show_404();
        }
        $action = $am[2];
        $back = (isset($_POST['return']) && $_POST['return'] === 'scan') ? path_url('/' . $tag['code']) : path_url('/admin/field/tag/' . (int)$tag['id']);
        $now = gmdate('Y-m-d H:i:s');
        $uid = (int)$me['id'];
        $tagId = (int)$tag['id'];
        $eventId = (int)$tag['event_id'];

        if (in_array($action, ['missing', 'unassign'], true) && !$isAdmin) {
            flash_set('error', 'این عملیات فقط برای مدیران مجاز است.', 'error');
            redirect_to($back);
        }

        if ($action === 'place') {
            field_action_place($pdo, $tag, $me, $now);
        } elseif ($action === 'photos' || $action === 'spot-edit') {
            $spot = !empty($tag['spot_id']) ? get_spot_full($pdo, $tag['spot_id']) : null;
            if (!$spot) {
                flash_set('error', 'این تگ هنوز در نقطه‌ای نصب نشده است.', 'error');
            } elseif ($action === 'photos') {
                $n = field_store_photos($pdo, $spot, true);
                if ($n > 0) {
                    tag_log_add($pdo, $tagId, $eventId, $uid, 'photos');
                    flash_set('success', fa_num($n) . ' عکس ذخیره شد.', 'success');
                } elseif (!flash_has('error')) {
                    flash_set('warning', 'عکسی انتخاب نشده بود.', 'warning');
                }
            } else {
                $name = isset($_POST['spot_name']) ? str_limit_u($_POST['spot_name'], 150) : '';
                if ($name === '') {
                    flash_set('error', 'نام نقطه نمی‌تواند خالی باشد.', 'error');
                } else {
                    $pdo->prepare('UPDATE spots SET name = :n, description = :d WHERE id = :id')->execute([
                        'n' => $name,
                        'd' => isset($_POST['spot_desc']) ? str_limit_u($_POST['spot_desc'], 500) : null,
                        'id' => (int)$spot['id'],
                    ]);
                    tag_log_add($pdo, $tagId, $eventId, $uid, 'spot_edit');
                    flash_set('success', 'اطلاعات نقطه ذخیره شد.', 'success');
                }
            }
        } elseif ($action === 'verify') {
            field_action_verify($pdo, $tag, $uid, $now);
        } elseif ($action === 'collect') {
            if ($tag['status'] === 'collected') {
                flash_set('info', 'این تگ قبلاً جمع‌آوری شده است.', 'info');
            } else {
                $pdo->prepare("UPDATE tags SET status = 'collected', collected_at = :n, collected_by = :u WHERE id = :id")->execute(['n' => $now, 'u' => $uid, 'id' => $tagId]);
                tag_log_add($pdo, $tagId, $eventId, $uid, 'collected');
                flash_set('success', 'تگ «' . $tag['name'] . '» جمع‌آوری شد.', 'success');
            }
        } elseif ($action === 'missing') {
            $pdo->prepare("UPDATE tags SET status = 'missing' WHERE id = :id")->execute(['id' => $tagId]);
            tag_log_add($pdo, $tagId, $eventId, $uid, 'missing', isset($_POST['note']) ? $_POST['note'] : null);
            flash_set('warning', 'تگ «' . $tag['name'] . '» گم‌شده ثبت شد.', 'warning');
        } elseif ($action === 'replace-code') {
            // تگ خراب: کد جدید برای همین تگ (ثبت‌ها و محل حفظ می‌شوند). کد قبلی فوراً باطل می‌شود.
            $newCode = generate_unique_tag_code($pdo);
            begin_write($pdo);
            try {
                field_swap_code($pdo, $tag, $newCode);
                tag_log_add($pdo, $tagId, $eventId, $uid, 'replaced_code');
                $pdo->commit();
            } catch (Exception $ex) {
                $pdo->rollBack();
                throw $ex;
            }
            $_SESSION['field_replaced_tag'] = $tagId;
            flash_set('success', 'کد جدید ساخته شد و تگ قبلی باطل شد. لینک جدید را روی یک تگ نو رایت و در همین نقطه نصب کنید؛ تأیید آن باید دوباره انجام شود.', 'success');
            redirect_to(path_url('/admin/field/tag/' . $tagId));
        } elseif ($action === 'adopt') {
            // تگ رزرو (رایت‌شده و استفاده‌نشده) جایگزین تگ خراب می‌شود: کد تگ رزرو به تگ خراب منتقل می‌شود
            // تا ثبت‌ها، امتیازها و محل تگ خراب حفظ شوند؛ ردیف تگ رزرو حذف می‌شود.
            $target = field_get_tag($pdo, 'id', isset($_POST['target_tag_id']) ? (int)$_POST['target_tag_id'] : 0);
            $reserveClaims = (int)db_val($pdo, 'SELECT COUNT(*) FROM claims WHERE tag_id = :t', ['t' => $tagId]);
            if (!$target || (int)$target['event_id'] !== $eventId || (int)$target['id'] === $tagId) {
                flash_set('error', 'تگ خراب را از فهرست انتخاب کنید.', 'error');
            } elseif ($tag['status'] !== 'new' || !empty($tag['spot_id']) || $reserveClaims > 0) {
                flash_set('error', 'فقط تگی که هنوز نصب نشده و ثبتی ندارد می‌تواند به‌عنوان تگ رزرو جایگزین شود.', 'error');
            } else {
                begin_write($pdo);
                try {
                    $code = $tag['code'];
                    $pdo->prepare('DELETE FROM tags WHERE id = :id')->execute(['id' => $tagId]);
                    field_swap_code($pdo, $target, $code);
                    tag_log_add($pdo, (int)$target['id'], $eventId, $uid, 'replaced_reserve', 'تگ رزرو «' . $tag['name'] . '»');
                    $pdo->commit();
                } catch (Exception $ex) {
                    $pdo->rollBack();
                    throw $ex;
                }
                flash_set('success', 'این تگ اکنون جایگزین «' . $target['name'] . '» است (ثبت‌ها و محل آن حفظ شد). آن را در همان نقطه نصب کنید و تگ خراب را بردارید؛ تأیید نصب باید دوباره انجام شود.', 'success');
                redirect_to(path_url('/' . $code));
            }
        } elseif ($action === 'unassign') {
            $pdo->prepare("UPDATE tags SET spot_id = NULL, status = 'new', placed_at = NULL, placed_by = NULL, verified_at = NULL, verified_by = NULL, collected_at = NULL, collected_by = NULL WHERE id = :id")->execute(['id' => $tagId]);
            tag_log_add($pdo, $tagId, $eventId, $uid, 'unassigned');
            flash_set('success', !empty($tag['spot_id']) ? 'محل تگ حذف شد و تگ به حالت «آماده نصب» برگشت. (نقطه و عکس‌هایش برای استفاده بعدی باقی ماندند.)' : 'تگ به حالت «آماده نصب» برگشت.', 'success');
        }

        redirect_to($back);
    }

    show_404();
    return true;
}

/**
 * تگ فعال دیگری که در همین رویداد روی این نقطه نصب است
 *
 * @return string|null نام تگ
 */
function field_spot_occupant($pdo, $spotId, $eventId, $exceptTagId) {
    return db_val($pdo, "SELECT name FROM tags WHERE spot_id = :s AND event_id = :e AND id <> :t AND status IN ('placed', 'verified') LIMIT 1", ['s' => (int)$spotId, 'e' => (int)$eventId, 't' => (int)$exceptTagId]);
}

/**
 * قفل نقطه داخل تراکنش، تا دو نصاب همزمان دو تگ را در یک نقطه ثبت نکنند (SQLite خودش سریالی است)
 */
function lock_spot_row($pdo, $spotId) {
    if (db_is_mysql($pdo)) {
        db_val($pdo, 'SELECT id FROM spots WHERE id = :s FOR UPDATE', ['s' => (int)$spotId]);
    }
}

/**
 * نوشتن کد جدید روی یک تگ. تگ فیزیکی عوض شده است، پس تأیید قبلی دیگر معتبر نیست.
 */
function field_swap_code($pdo, $tag, $code) {
    $status = $tag['status'];
    $spotId = !empty($tag['spot_id']) ? (int)$tag['spot_id'] : null;
    if (in_array($status, ['verified', 'missing'], true)) {
        // تگ گم‌شده‌ای که جای آن را تگ دیگری گرفته است، به «آماده نصب» برمی‌گردد
        if ($spotId !== null && field_spot_occupant($pdo, $spotId, $tag['event_id'], $tag['id']) !== null) {
            $spotId = null;
        }
        $status = $spotId !== null ? 'placed' : 'new';
    }
    db_run($pdo, 'UPDATE tags SET code = :c, status = :s, spot_id = :sp, verified_at = NULL, verified_by = NULL WHERE id = :id', ['c' => $code, 's' => $status, 'sp' => $spotId, 'id' => (int)$tag['id']]);
}

/**
 * تأیید نصب تگ. تگ گم‌شده‌ای که پیدا شده هم با تأیید به مسابقه برمی‌گردد، اگر جای آن خالی باشد.
 */
function field_action_verify($pdo, $tag, $userId, $now) {
    $tagId = (int)$tag['id'];
    if (empty($tag['spot_id'])) {
        flash_set('error', 'ابتدا محل نصب این تگ را ثبت کنید.', 'error');
        return;
    }
    begin_write($pdo);
    try {
        lock_spot_row($pdo, $tag['spot_id']);
        $status = db_val($pdo, 'SELECT status FROM tags WHERE id = :id', ['id' => $tagId]);
        $other = field_spot_occupant($pdo, $tag['spot_id'], $tag['event_id'], $tagId);
        if (!in_array($status, ['placed', 'verified', 'missing'], true)) {
            $error = 'این تگ در حال حاضر نصب نیست. ابتدا نصب آن را ثبت کنید.';
        } elseif ($other !== null) {
            $error = 'در این نقطه اکنون تگ «' . $other . '» نصب است. ابتدا آن را جمع‌آوری کنید یا این تگ را در نقطه دیگری نصب کنید.';
        } else {
            $error = null;
            db_run($pdo, "UPDATE tags SET status = 'verified', verified_at = :n, verified_by = :u WHERE id = :id", ['n' => $now, 'u' => $userId, 'id' => $tagId]);
            tag_log_add($pdo, $tagId, $tag['event_id'], $userId, 'verified');
        }
        $pdo->commit();
    } catch (Exception $ex) {
        $pdo->rollBack();
        throw $ex;
    }
    if ($error !== null) {
        flash_set('error', $error, 'error');
    } else {
        flash_set('success', 'تگ «' . $tag['name'] . '» تأیید شد.', 'success');
    }
}

/**
 * ذخیره عکس‌های ارسالی (نزدیک و باز) برای یک نقطه
 *
 * @return int تعداد عکس‌های ذخیره‌شده
 */
function field_store_photos($pdo, $spot, $replace) {
    $saved = 0;
    $errors = [];
    foreach (['near' => 'نزدیک', 'wide' => 'باز'] as $kind => $label) {
        $f = isset($_FILES['photo_' . $kind]) ? $_FILES['photo_' . $kind] : null;
        $t = isset($_FILES['photo_' . $kind . '_thumb']) ? $_FILES['photo_' . $kind . '_thumb'] : null;
        if (!$f) {
            continue;
        }
        $res = store_spot_photo($f, $t, (int)$spot['id'], $kind);
        if ($res['ok']) {
            $col = 'photo_' . $kind;
            if ($replace && !empty($spot[$col])) {
                delete_spot_photo_files($spot[$col]);
            }
            $pdo->prepare("UPDATE spots SET {$col} = :f WHERE id = :id")->execute(['f' => $res['file'], 'id' => (int)$spot['id']]);
            $saved++;
        } elseif (!empty($res['error'])) {
            $errors[] = 'عکس ' . $label . ' ذخیره نشد: ' . $res['error'];
        }
    }
    if (!empty($errors)) {
        flash_set('error', implode(' ', $errors), 'error');
    }
    return $saved;
}

/**
 * نقطه انتخاب‌شده برای نصب (موجود یا تازه‌ساخته)؛ باید داخل تراکنش صدا زده شود
 *
 * @return array [int شناسه نقطه، string|null پیام خطا]
 */
function field_resolve_spot($pdo, $tag, $me, $now) {
    $venueId = (int)$tag['venue_id'];
    $spotChoice = isset($_POST['spot_id']) ? $_POST['spot_id'] : '';
    if ($spotChoice === 'new') {
        $zoneId = isset($_POST['zone_id']) ? (int)$_POST['zone_id'] : 0;
        if (!zone_in_venue($pdo, $zoneId, $venueId)) {
            return [0, 'طبقه و بخش محل نصب را انتخاب کنید.'];
        }
        $name = isset($_POST['spot_name']) ? str_limit_u($_POST['spot_name'], 150) : '';
        if ($name === '') {
            $zr = db_one($pdo, 'SELECT z.name, (SELECT COUNT(*) FROM spots s WHERE s.zone_id = z.id) AS c FROM zones z WHERE z.id = :z', ['z' => $zoneId]);
            $name = $zr['name'] . ' - نقطه ' . fa_num((int)$zr['c'] + 1);
        }
        $desc = isset($_POST['spot_desc']) ? str_limit_u($_POST['spot_desc'], 500) : '';
        db_run($pdo, 'INSERT INTO spots (zone_id, name, description, created_by, created_at) VALUES (:z, :n, :d, :u, :c)', [
            'z' => $zoneId,
            'n' => $name,
            'd' => $desc !== '' ? $desc : null,
            'u' => (int)$me['id'],
            'c' => $now,
        ]);
        return [(int)$pdo->lastInsertId(), null];
    }

    $spotId = (int)$spotChoice;
    $sp = $spotId > 0 ? get_spot_full($pdo, $spotId) : null;
    if (!$sp || (int)$sp['venue_id'] !== $venueId) {
        return [0, 'یک نقطه موجود را انتخاب کنید یا «نقطه جدید» را بزنید.'];
    }
    // هر نقطه در یک رویداد فقط یک تگ فعال (نصب‌شده/تأییدشده) دارد
    lock_spot_row($pdo, $spotId);
    $other = field_spot_occupant($pdo, $spotId, $tag['event_id'], $tag['id']);
    if ($other !== null) {
        return [0, 'در این نقطه قبلاً تگ «' . $other . '» نصب شده است. ابتدا آن تگ را جمع‌آوری کنید یا نقطه دیگری انتخاب کنید.'];
    }
    return [$spotId, null];
}

/**
 * ثبت نصب تگ در یک نقطه موجود یا نقطه جدید
 */
function field_action_place($pdo, $tag, $me, $now) {
    $venueId = (int)$tag['venue_id'];
    $tagId = (int)$tag['id'];
    $eventId = (int)$tag['event_id'];
    if ($venueId <= 0) {
        flash_set('error', 'برای این رویداد هنوز محل برگزاری تعیین نشده است. مدیر باید آن را در تنظیمات رویداد انتخاب کند.', 'error');
        return;
    }

    begin_write($pdo);
    try {
        list($spotId, $error) = field_resolve_spot($pdo, $tag, $me, $now);
        if ($error !== null) {
            $pdo->rollBack();
            flash_set('error', $error, 'error');
            return;
        }

        // علامت محل نقطه روی پلان طبقه (اختیاری)
        $pin = parse_plan_pin(isset($_POST['plan_x']) ? $_POST['plan_x'] : null, isset($_POST['plan_y']) ? $_POST['plan_y'] : null);
        if ($pin[0] !== null) {
            db_run($pdo, 'UPDATE spots SET plan_x = :x, plan_y = :y WHERE id = :id', ['x' => $pin[0], 'y' => $pin[1], 'id' => $spotId]);
        }

        $spot = get_spot_full($pdo, $spotId);
        $moved = !empty($tag['spot_id']) && (int)$tag['spot_id'] !== $spotId;
        db_run($pdo, "UPDATE tags SET spot_id = :s, status = 'placed', placed_at = :n, placed_by = :u, verified_at = NULL, verified_by = NULL, collected_at = NULL, collected_by = NULL WHERE id = :id", [
            's' => $spotId,
            'n' => $now,
            'u' => (int)$me['id'],
            'id' => $tagId,
        ]);
        tag_log_add($pdo, $tagId, $eventId, (int)$me['id'], $moved ? 'moved' : 'placed', $spot['floor_name'] . ' › ' . $spot['zone_name'] . ' › ' . $spot['name']);
        $pdo->commit();
    } catch (Exception $ex) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $ex;
    }

    // پردازش عکس‌ها کند است و بیرون از تراکنش انجام می‌شود تا ثبت امتیاز شرکت‌کنندگان منتظر نماند
    field_store_photos($pdo, $spot, true);

    $spot = get_spot_full($pdo, $spotId);
    $msg = 'تگ «' . $tag['name'] . '» در «' . $spot['floor_name'] . ' › ' . $spot['zone_name'] . ' › ' . $spot['name'] . '» نصب شد.';
    if (empty($spot['photo_near']) || empty($spot['photo_wide'])) {
        $msg .= ' پیشنهاد: هر دو عکس (نزدیک و باز) را برای این نقطه ثبت کنید.';
    }
    flash_set('success', $msg, 'success');
}

/**
 * تگ‌های مشکوک: تگ نصب‌شده‌ای که مدتی فعالیتی نداشته در حالی که پس از آن دست‌کم دو ثبت
 * روی تگ‌های دیگر همان بخش انجام شده است (احتمال جابه‌جایی، خرابی یا برداشته شدن در نظافت).
 *
 * @param array $claimTimes tag_id => [زمان هر ثبت]
 * @return array tag_id => true
 */
function field_stale_tags($tags, $claimTimes, $positions, $minutes = 30) {
    $zoneClaims = [];
    foreach ($tags as $t) {
        if (!empty($t['zone_id']) && isset($claimTimes[$t['id']])) {
            foreach ($claimTimes[$t['id']] as $at) {
                $zoneClaims[$t['zone_id']][] = [(int)$t['id'], $at];
            }
        }
    }
    $stale = [];
    foreach ($tags as $t) {
        if (!in_array($t['status'], ['placed', 'verified'], true) || empty($t['zone_id']) || !isset($zoneClaims[$t['zone_id']])) {
            continue;
        }
        $own = isset($claimTimes[$t['id']]) ? $claimTimes[$t['id']] : [];
        $last = max(array_merge([(string)$t['placed_at'], (string)$t['verified_at']], $own));
        if (count($own) >= $positions || $last === '' || time() - strtotime($last . ' UTC') < $minutes * 60) {
            continue;
        }
        $peerClaimsAfter = 0;
        foreach ($zoneClaims[$t['zone_id']] as $c) {
            // فقط ثبت‌هایی که پس از آخرین فعالیت این تگ انجام شده‌اند
            if ($c[0] !== (int)$t['id'] && $c[1] > $last) {
                $peerClaimsAfter++;
            }
        }
        if ($peerClaimsAfter >= 2) {
            $stale[$t['id']] = true;
        }
    }
    return $stale;
}

/**
 * نقشه بخشی رویداد: تگ‌ها بر اساس طبقه و بخش، با وضعیت، عکس و (برای مدیر) ثبت‌ها
 */
function field_render_event_map($pdo, $eventId, $me) {
    $isAdmin = has_manage_role($me);
    $ev = $pdo->prepare('SELECT e.*, v.name AS venue_name FROM events e LEFT JOIN venues v ON v.id = e.venue_id WHERE e.id = :id');
    $ev->execute(['id' => $eventId]);
    $event = $ev->fetch();
    $ev->closeCursor();
    if (!$event) {
        show_404();
    }

    $ts = $pdo->prepare('
        SELECT tg.id, tg.code, tg.name, tg.status, tg.spot_id, tg.placed_at, tg.verified_at, tg.collected_at,
               c.hex AS color_hex, c.name AS color_name,
               s.name AS spot_name, s.description AS spot_desc, s.photo_near, s.photo_wide, s.plan_x, s.plan_y,
               z.id AS zone_id, z.name AS zone_name, z.sort_order AS zone_order,
               f.id AS floor_id, f.name AS floor_name, f.sort_order AS floor_order,
               pu.username AS placed_by_name, pu.display_name AS placed_by_display
        FROM tags tg
        LEFT JOIN colors c ON c.id = tg.color_id
        LEFT JOIN spots s ON s.id = tg.spot_id
        LEFT JOIN zones z ON z.id = s.zone_id
        LEFT JOIN floors f ON f.id = z.floor_id
        LEFT JOIN admins pu ON pu.id = tg.placed_by
        WHERE tg.event_id = :e
        ORDER BY f.sort_order ASC, f.id ASC, z.sort_order ASC, z.id ASC, tg.id ASC
    ');
    $ts->execute(['e' => $eventId]);
    $tags = $ts->fetchAll();

    $claimsByTag = [];
    $claimTimes = [];
    foreach (db_all($pdo, 'SELECT cl.tag_id, cl.created_at FROM claims cl INNER JOIN tags tg ON tg.id = cl.tag_id WHERE tg.event_id = :e ORDER BY cl.created_at ASC', ['e' => $eventId]) as $c) {
        $claimTimes[$c['tag_id']][] = $c['created_at'];
        $claimsByTag[$c['tag_id']] = ['count' => count($claimTimes[$c['tag_id']]), 'last' => $c['created_at']];
    }
    $stale = ((int)$event['is_active'] === 1) ? field_stale_tags($tags, $claimTimes, (int)$event['positions_count']) : [];

    $counts = array_fill_keys(array_keys(tag_statuses()), 0);
    foreach ($tags as $t) {
        if (isset($counts[$t['status']])) {
            $counts[$t['status']]++;
        }
    }

    // نقطه‌های خالی محل (از رویدادهای قبلی) برای فهرست کار نصب
    $emptySpots = [];
    if (!empty($event['venue_id'])) {
        $structure = get_venue_structure($pdo, $event['venue_id'], $eventId);
        $zoneNames = [];
        foreach ($structure['zones'] as $z) {
            $zoneNames[$z['id']] = $z;
        }
        $floorNames = [];
        foreach ($structure['floors'] as $f) {
            $floorNames[$f['id']] = $f['name'];
        }
        $usedInEvent = [];
        foreach ($tags as $t) {
            if (!empty($t['spot_id']) && $t['status'] !== 'new') {
                $usedInEvent[(int)$t['spot_id']] = true;
            }
        }
        foreach ($structure['spots'] as $s) {
            if (!isset($usedInEvent[(int)$s['id']]) && isset($zoneNames[$s['zone_id']])) {
                $z = $zoneNames[$s['zone_id']];
                $s['zone_name'] = $z['name'];
                $s['floor_name'] = isset($floorNames[$z['floor_id']]) ? $floorNames[$z['floor_id']] : '';
                $s['floor_id'] = (int)$z['floor_id'];
                $emptySpots[] = $s;
            }
        }
    }

    $assignment = field_user_assignment($pdo, $eventId, $me['id']);
    $filter = isset($_GET['filter']) ? $_GET['filter'] : ($assignment ? 'mine' : 'all');
    if ($assignment) {
        foreach ($emptySpots as $i => $s) {
            $zoneFloor = 0;
            foreach ($structure['zones'] as $z) {
                if ((int)$z['id'] === (int)$s['zone_id']) {
                    $zoneFloor = (int)$z['floor_id'];
                }
            }
            $emptySpots[$i]['is_mine'] = field_in_assignment($assignment, $zoneFloor, $s['zone_id']);
        }
    }
    $floorsById = [];
    if (!empty($event['venue_id'])) {
        foreach ($structure['floors'] as $f) {
            $floorsById[(int)$f['id']] = $f;
        }
    }
    render_view('field_event', [
        'floors_by_id' => $floorsById,
        'assignment' => $assignment,
        'page_title' => 'نقشه و کار میدانی - ' . $event['name'],
        'event' => $event,
        'tags' => $tags,
        'claims_by_tag' => $claimsByTag,
        'stale' => $stale,
        'counts' => $counts,
        'empty_spots' => $emptySpots,
        'is_admin' => $isAdmin,
        'filter' => in_array($filter, ['all', 'mine', 'todo-install', 'todo-verify', 'todo-collect', 'missing', 'stale'], true) && ($filter !== 'mine' || $assignment) ? $filter : 'all',
        'me' => $me,
    ]);
    exit;
}

/* ==========================================================================
   تقسیم کار نصاب‌ها
   ========================================================================== */

/**
 * طبقات و بخش‌های تخصیص‌یافته به یک کاربر در رویداد
 *
 * @return array|null ['floors' => [id => true], 'zones' => [id => true]] یا null اگر تخصیصی ندارد
 */
function field_user_assignment($pdo, $eventId, $userId) {
    $stmt = $pdo->prepare('SELECT floor_id, zone_id FROM event_assignments WHERE event_id = :e AND user_id = :u');
    $stmt->execute(['e' => (int)$eventId, 'u' => (int)$userId]);
    $rows = $stmt->fetchAll();
    if (empty($rows)) {
        return null;
    }
    $out = ['floors' => [], 'zones' => []];
    foreach ($rows as $r) {
        if (!empty($r['floor_id'])) {
            $out['floors'][(int)$r['floor_id']] = true;
        }
        if (!empty($r['zone_id'])) {
            $out['zones'][(int)$r['zone_id']] = true;
        }
    }
    return $out;
}

function field_in_assignment($assignment, $floorId, $zoneId) {
    if (!$assignment) {
        return false;
    }
    return isset($assignment['floors'][(int)$floorId]) || isset($assignment['zones'][(int)$zoneId]);
}

/**
 * ذخیره تخصیص یک نصاب (جایگزینی کامل تخصیص‌های قبلی او در این رویداد)
 */
function field_save_assignment($pdo, $eventId) {
    $userId = isset($_POST['user_id']) ? (int)$_POST['user_id'] : 0;
    $uChk = $pdo->prepare('SELECT username, role, all_events FROM admins WHERE id = :id AND is_active = 1');
    $uChk->execute(['id' => $userId]);
    $uRow = $uChk->fetch();
    $uname = $uRow ? $uRow['username'] : false;
    $uChk->closeCursor();
    $ev = $pdo->prepare('SELECT venue_id FROM events WHERE id = :id');
    $ev->execute(['id' => $eventId]);
    $venueId = (int)$ev->fetchColumn();
    $ev->closeCursor();
    if ($uname === false || $venueId <= 0) {
        flash_set('error', 'کاربر یا محل برگزاری معتبر نیست.', 'error');
        return;
    }
    $floors = isset($_POST['floors']) && is_array($_POST['floors']) ? array_map('intval', $_POST['floors']) : [];
    $zones = isset($_POST['zones']) && is_array($_POST['zones']) ? array_map('intval', $_POST['zones']) : [];

    $validFloors = $pdo->prepare('SELECT id FROM floors WHERE venue_id = :v');
    $validFloors->execute(['v' => $venueId]);
    $vf = array_map('intval', $validFloors->fetchAll(PDO::FETCH_COLUMN));

    begin_write($pdo);
    try {
        $pdo->prepare('DELETE FROM event_assignments WHERE event_id = :e AND user_id = :u')->execute(['e' => $eventId, 'u' => $userId]);
        $ins = $pdo->prepare('INSERT INTO event_assignments (event_id, user_id, floor_id, zone_id) VALUES (:e, :u, :f, :z)');
        $n = 0;
        foreach (array_unique($floors) as $f) {
            if (in_array($f, $vf, true)) {
                $ins->execute(['e' => $eventId, 'u' => $userId, 'f' => $f, 'z' => null]);
                $n++;
            }
        }
        foreach (array_unique($zones) as $z) {
            if (zone_in_venue($pdo, $z, $venueId)) {
                $ins->execute(['e' => $eventId, 'u' => $userId, 'f' => null, 'z' => $z]);
                $n++;
            }
        }
        // کسی که محدوده کار می‌گیرد باید خود رویداد را هم ببیند
        if ($n > 0 && $uRow['role'] === 'placer' && (int)$uRow['all_events'] !== 1
            && db_val($pdo, 'SELECT user_id FROM event_access WHERE event_id = :e AND user_id = :u', ['e' => $eventId, 'u' => $userId]) === null) {
            db_run($pdo, 'INSERT INTO event_access (event_id, user_id) VALUES (:e, :u)', ['e' => $eventId, 'u' => $userId]);
        }
        $pdo->commit();
    } catch (Exception $ex) {
        $pdo->rollBack();
        throw $ex;
    }
    flash_set('success', $n > 0 ? 'محدوده کار «' . $uname . '» ذخیره شد.' : 'تخصیص «' . $uname . '» پاک شد (به همه محدوده‌ها دسترسی دارد).', 'success');
}

/**
 * صفحه تقسیم کار و گزارش فعالیت کادر در یک رویداد
 */
function field_render_team_page($pdo, $eventId) {
    $ev = $pdo->prepare('SELECT e.*, v.name AS venue_name FROM events e LEFT JOIN venues v ON v.id = e.venue_id WHERE e.id = :id');
    $ev->execute(['id' => $eventId]);
    $event = $ev->fetch();
    $ev->closeCursor();
    if (!$event) {
        show_404();
    }
    $structure = !empty($event['venue_id']) ? get_venue_structure($pdo, $event['venue_id'], $eventId) : ['floors' => [], 'zones' => [], 'spots' => []];
    $staff = $pdo->query("SELECT id, username, display_name, role FROM admins WHERE is_active = 1 AND role <> 'client' ORDER BY role DESC, id ASC")->fetchAll();
    $staff = array_values(array_filter($staff, function ($u) use ($pdo, $eventId) {
        return can_access_event($pdo, $u, $eventId);
    }));

    $assign = [];
    $as = $pdo->prepare('SELECT user_id, floor_id, zone_id FROM event_assignments WHERE event_id = :e');
    $as->execute(['e' => $eventId]);
    foreach ($as->fetchAll() as $r) {
        $uid = (int)$r['user_id'];
        if (!isset($assign[$uid])) {
            $assign[$uid] = ['floors' => [], 'zones' => []];
        }
        if ($r['floor_id']) {
            $assign[$uid]['floors'][(int)$r['floor_id']] = true;
        }
        if ($r['zone_id']) {
            $assign[$uid]['zones'][(int)$r['zone_id']] = true;
        }
    }

    // گزارش فعالیت هر کاربر در این رویداد
    $activity = [];
    $ac = $pdo->prepare("
        SELECT l.user_id,
            SUM(CASE WHEN l.action IN ('placed', 'moved') THEN 1 ELSE 0 END) AS placed,
            SUM(CASE WHEN l.action = 'verified' THEN 1 ELSE 0 END) AS verified,
            SUM(CASE WHEN l.action = 'collected' THEN 1 ELSE 0 END) AS collected,
            SUM(CASE WHEN l.action IN ('replaced_code', 'replaced_reserve') THEN 1 ELSE 0 END) AS replaced,
            MAX(l.created_at) AS last_at
        FROM tag_log l WHERE l.event_id = :e AND l.user_id IS NOT NULL GROUP BY l.user_id
    ");
    $ac->execute(['e' => $eventId]);
    foreach ($ac->fetchAll() as $r) {
        $activity[(int)$r['user_id']] = $r;
    }
    // تگ‌های گم‌شده به تفکیک نصاب
    $ms = $pdo->prepare("SELECT placed_by, COUNT(*) AS c FROM tags WHERE event_id = :e AND status = 'missing' AND placed_by IS NOT NULL GROUP BY placed_by");
    $ms->execute(['e' => $eventId]);
    $missingBy = [];
    foreach ($ms->fetchAll() as $r) {
        $missingBy[(int)$r['placed_by']] = (int)$r['c'];
    }

    render_view('field_team', [
        'page_title' => 'تقسیم کار - ' . $event['name'],
        'event' => $event,
        'structure' => $structure,
        'staff' => $staff,
        'assign' => $assign,
        'activity' => $activity,
        'missing_by' => $missingBy,
    ]);
    exit;
}

/* ==========================================================================
   برگه چاپی طبقات
   ========================================================================== */

function field_render_print_sheets($pdo, $eventId, $me) {
    $ev = $pdo->prepare('SELECT e.*, v.name AS venue_name FROM events e LEFT JOIN venues v ON v.id = e.venue_id WHERE e.id = :id');
    $ev->execute(['id' => $eventId]);
    $event = $ev->fetch();
    $ev->closeCursor();
    if (!$event || empty($event['venue_id'])) {
        show_404();
    }
    $structure = get_venue_structure($pdo, $event['venue_id'], $eventId);
    $tagBySpot = [];
    $ts = $pdo->prepare("SELECT tg.id, tg.name, tg.status, tg.spot_id FROM tags tg WHERE tg.event_id = :e AND tg.spot_id IS NOT NULL ORDER BY tg.id");
    $ts->execute(['e' => $eventId]);
    foreach ($ts->fetchAll() as $t) {
        // آخرین تگ هر نقطه (نصب فعال بر تگ‌های جمع‌آوری‌شده/گم‌شده قدیمی‌تر مقدم است)
        if (!isset($tagBySpot[$t['spot_id']]) || in_array($t['status'], ['placed', 'verified'], true)) {
            $tagBySpot[$t['spot_id']] = $t;
        }
    }
    $assignment = field_user_assignment($pdo, $eventId, $me['id']);
    $onlyMine = isset($_GET['mine']) && $assignment;
    $floorFilter = isset($_GET['floor']) ? (int)$_GET['floor'] : 0;

    render_view('field_print', [
        'page_title' => 'برگه طبقات - ' . $event['name'],
        'event' => $event,
        'structure' => $structure,
        'tag_by_spot' => $tagBySpot,
        'assignment' => $onlyMine ? $assignment : null,
        'floor_filter' => $floorFilter,
    ], null);
    exit;
}
