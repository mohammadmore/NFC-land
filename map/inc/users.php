<?php
/**
 * NFC Event Tag Scoring - Staff user management (admins & placers)
 */

if (!defined('APP_INIT')) {
    die('دسترسی مستقیم مجاز نیست.');
}

/**
 * رمز عبور موقت خوانا (بدون حروف مشابه مثل O/0 و l/1)
 */
function generate_temp_password($length = 10) {
    $alphabet = 'abcdefghjkmnpqrstuvwxyzABCDEFGHJKLMNPQRSTUVWXYZ23456789';
    $out = '';
    $max = strlen($alphabet) - 1;
    for ($i = 0; $i < $length; $i++) {
        $out .= $alphabet[random_int(0, $max)];
    }
    return $out;
}

/**
 * تعداد مدیران فعال (برای جلوگیری از حذف یا غیرفعال‌سازی آخرین مدیر)
 */
function count_active_admins($pdo, $excludeId = 0) {
    $stmt = $pdo->prepare("SELECT COUNT(*) FROM admins WHERE role = 'admin' AND is_active = 1 AND id <> :id");
    $stmt->execute(['id' => (int)$excludeId]);
    $n = (int)$stmt->fetchColumn();
    $stmt->closeCursor();
    return $n;
}

/**
 * ذخیره رویدادهای سپرده‌شده به کاربر (برای مدیر کل معنی ندارد و پاک می‌شود)
 */
function save_event_access($pdo, $userId, $role) {
    db_run($pdo, 'DELETE FROM event_access WHERE user_id = :u', ['u' => (int)$userId]);
    db_run($pdo, 'UPDATE admins SET all_events = :a WHERE id = :u', ['a' => $role === 'placer' && !empty($_POST['all_events']) ? 1 : 0, 'u' => (int)$userId]);
    if ($role === 'admin' || empty($_POST['events'])) {
        return;
    }
    foreach (array_unique(array_map('intval', $_POST['events'])) as $eid) {
        if (db_val($pdo, 'SELECT id FROM events WHERE id = :e', ['e' => $eid]) !== null) {
            db_run($pdo, 'INSERT INTO event_access (event_id, user_id) VALUES (:e, :u)', ['e' => $eid, 'u' => (int)$userId]);
        }
    }
}

/**
 * مسیرهای مدیریت کاربران: /admin/users/...
 *
 * @return bool true اگر مسیر توسط این ماژول پردازش شد
 */
function handle_user_routes($pdo, $adminPath, $me) {
    if ($adminPath !== 'users' && strpos($adminPath, 'users/') !== 0) {
        return false;
    }
    $back = path_url('/admin/users');
    $roles = staff_roles();

    // فهرست کاربران
    if ($adminPath === 'users') {
        $users = $pdo->query('SELECT id, username, display_name, role, is_active, all_events, must_change_password, totp_secret, created_at FROM admins ORDER BY role ASC, id ASC')->fetchAll();
        $access = [];
        foreach (db_all($pdo, 'SELECT user_id, event_id FROM event_access') as $r) {
            $access[(int)$r['user_id']][(int)$r['event_id']] = true;
        }
        render_view('admin_users', [
            'page_title' => 'کاربران و نصاب‌ها',
            'users' => $users,
            'me' => $me,
            'roles' => $roles,
            'events' => db_all($pdo, 'SELECT id, name FROM events WHERE is_template = 0 ORDER BY id DESC'),
            'access' => $access,
        ]);
        exit;
    }

    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        show_404();
    }
    require_csrf();

    // ایجاد کاربر جدید با رمز موقت (تغییر رمز در اولین ورود اجباری است)
    if ($adminPath === 'users/create') {
        $username = isset($_POST['username']) ? strtolower(trim($_POST['username'])) : '';
        $displayName = isset($_POST['display_name']) ? str_limit_u($_POST['display_name'], 100) : '';
        $role = isset($_POST['role']) && isset($roles[$_POST['role']]) ? $_POST['role'] : 'placer';

        if (!preg_match('/^[a-z0-9_.-]{3,50}$/', $username)) {
            flash_set('error', 'نام کاربری باید ۳ تا ۵۰ کاراکتر و فقط شامل حروف انگلیسی کوچک، عدد، نقطه، خط تیره یا زیرخط باشد.', 'error');
            redirect_to($back);
        }
        $temp = generate_temp_password();
        try {
            $ins = $pdo->prepare('INSERT INTO admins (username, password_hash, must_change_password, role, display_name, is_active, created_at) VALUES (:u, :p, 1, :r, :d, 1, :c)');
            $ins->execute([
                'u' => $username,
                'p' => password_hash($temp, PASSWORD_DEFAULT),
                'r' => $role,
                'd' => $displayName !== '' ? $displayName : null,
                'c' => gmdate('Y-m-d H:i:s'),
            ]);
            save_event_access($pdo, (int)$pdo->lastInsertId(), $role);
        } catch (PDOException $e) {
            if (db_val($pdo, 'SELECT id FROM admins WHERE username = :u', ['u' => $username]) === null) {
                throw $e;
            }
            flash_set('error', 'این نام کاربری قبلاً ثبت شده است.', 'error');
            redirect_to($back);
        }
        if ($role !== 'admin' && empty($_POST['events']) && !($role === 'placer' && !empty($_POST['all_events']))) {
            flash_set('warning', 'برای «' . $username . '» هنوز رویدادی انتخاب نشده و پس از ورود چیزی نمی‌بیند. از فهرست کاربران، رویدادش را مشخص کنید.', 'warning');
        }
        flash_set('success', 'کاربر «' . $username . '» (' . $roles[$role] . ') ساخته شد. رمز موقت: ' . $temp . ' — این رمز فقط همین یک بار نمایش داده می‌شود و کاربر باید در اولین ورود آن را تغییر دهد.', 'success');
        redirect_to($back);
    }

    if (!preg_match('#^users/(\d+)/(update|toggle|reset-password|reset-2fa|delete)$#', $adminPath, $m)) {
        show_404();
    }
    $userId = (int)$m[1];
    $action = $m[2];

    $stmt = $pdo->prepare('SELECT id, username, role, is_active FROM admins WHERE id = :id LIMIT 1');
    $stmt->execute(['id' => $userId]);
    $target = $stmt->fetch();
    $stmt->closeCursor();
    if (!$target) {
        flash_set('error', 'کاربر پیدا نشد.', 'error');
        redirect_to($back);
    }
    $isSelf = ((int)$me['id'] === $userId);
    $isLastAdmin = ($target['role'] === 'admin' && (int)$target['is_active'] === 1 && count_active_admins($pdo, $userId) === 0);

    if ($action === 'update') {
        $displayName = isset($_POST['display_name']) ? str_limit_u($_POST['display_name'], 100) : '';
        $role = isset($_POST['role']) && isset($roles[$_POST['role']]) ? $_POST['role'] : $target['role'];
        if ($role !== 'admin' && ($isSelf || $isLastAdmin)) {
            flash_set('error', $isSelf ? 'نمی‌توانید نقش مدیر را از حساب خودتان بگیرید.' : 'حداقل یک مدیر فعال باید باقی بماند.', 'error');
            redirect_to($back);
        }
        $pdo->prepare('UPDATE admins SET display_name = :d, role = :r WHERE id = :id')->execute([
            'd' => $displayName !== '' ? $displayName : null,
            'r' => $role,
            'id' => $userId,
        ]);
        if (!empty($_POST['events_sent'])) {
            save_event_access($pdo, $userId, $role);
        }
        flash_set('success', 'اطلاعات کاربر «' . $target['username'] . '» ذخیره شد.', 'success');
    } elseif ($action === 'toggle') {
        $newActive = (int)$target['is_active'] === 1 ? 0 : 1;
        if ($newActive === 0 && ($isSelf || $isLastAdmin)) {
            flash_set('error', $isSelf ? 'نمی‌توانید حساب خودتان را غیرفعال کنید.' : 'حداقل یک مدیر فعال باید باقی بماند.', 'error');
            redirect_to($back);
        }
        $pdo->prepare('UPDATE admins SET is_active = :a WHERE id = :id')->execute(['a' => $newActive, 'id' => $userId]);
        flash_set('success', 'حساب «' . $target['username'] . '» ' . ($newActive ? 'فعال' : 'غیرفعال') . ' شد.' . ($newActive ? '' : ' اگر این کاربر وارد سامانه باشد، در درخواست بعدی خارج می‌شود.'), 'success');
    } elseif ($action === 'reset-password') {
        if ($isSelf) {
            flash_set('info', 'برای رمز خودتان از «تغییر رمز» در منوی بالا استفاده کنید.', 'info');
            redirect_to($back);
        }
        $temp = generate_temp_password();
        $pdo->prepare('UPDATE admins SET password_hash = :p, must_change_password = 1 WHERE id = :id')->execute([
            'p' => password_hash($temp, PASSWORD_DEFAULT),
            'id' => $userId,
        ]);
        flash_set('success', 'رمز موقت جدید «' . $target['username'] . '»: ' . $temp . ' — این رمز فقط همین یک بار نمایش داده می‌شود. اگر این کاربر وارد سامانه بود، از همه دستگاه‌ها خارج شد.', 'success');
    } elseif ($action === 'reset-2fa') {
        if (!$isSelf) {
            tfa_disable($pdo, $userId);
            flash_set('success', 'تأیید دومرحله‌ای «' . $target['username'] . '» برداشته شد و ورود بعدی فقط با رمز است. از کاربر بخواهید دوباره روشنش کند.', 'success');
        }
    } elseif ($action === 'delete') {
        if ($isSelf || $isLastAdmin) {
            flash_set('error', $isSelf ? 'نمی‌توانید حساب خودتان را حذف کنید.' : 'حداقل یک مدیر فعال باید باقی بماند.', 'error');
            redirect_to($back);
        }
        $pdo->prepare('DELETE FROM admins WHERE id = :id')->execute(['id' => $userId]);
        flash_set('success', 'کاربر «' . $target['username'] . '» حذف شد.', 'success');
    }

    redirect_to($back);
}
