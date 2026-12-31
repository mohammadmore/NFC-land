<?php
/**
 * NFC Event Tag Scoring - Database Connection (PDO) & Auto-Installer
 */

if (!defined('APP_INIT')) {
    die('دسترسی مستقیم مجاز نیست.');
}

/**
 * نسخه ساختار پایگاه‌داده. با هر تغییر در جدول‌ها، ستون‌ها یا ایندکس‌ها یک واحد افزایش یابد
 * تا مهاجرت خودکار فقط یک بار (و نه در هر درخواست) اجرا شود.
 */
define('DB_SCHEMA_VERSION', 4);

function sqlite_path() {
    static $path = null;
    if ($path !== null) {
        return $path;
    }
    $default = __DIR__ . '/../data/database.sqlite';
    $path = defined('DB_PATH') ? DB_PATH : $default;
    // نصب‌های قبلی یا مسیری که صاحب هاست خودش تعیین کرده است
    if ($path !== $default || is_file($path)) {
        return $path;
    }
    // نصب تازه: نام فایل تصادفی است تا اگر وب‌سرور (مثل nginx) پوشه data را نبندد، کسی نتواند آن را حدس بزند و دانلود کند
    $dir = dirname($path);
    if (!is_dir($dir)) {
        @mkdir($dir, 0755, true);
    }
    $marker = $dir . '/db-name.php';
    $read = function () use ($marker) {
        return is_file($marker) && preg_match('/database-[0-9a-f]{32}\.sqlite/', (string)file_get_contents($marker), $m) ? $m[0] : '';
    };
    $name = $read();
    if ($name === '' && ($fh = @fopen($dir . '/.schema.lock', 'c'))) {
        flock($fh, LOCK_EX);
        $name = $read();
        // اگر فقط فایل نشانه گم شده باشد، پایگاه‌داده موجود پیدا می‌شود و دیتابیس خالی تازه ساخته نمی‌شود
        if ($name === '') {
            $found = glob($dir . '/database-*.sqlite') ?: [];
            $name = $found ? basename($found[0]) : 'database-' . bin2hex(random_bytes(16)) . '.sqlite';
            if (@file_put_contents($marker, "<?php exit; ?>\n" . $name . "\n") === false) {
                $name = '';
            }
        }
        flock($fh, LOCK_UN);
        fclose($fh);
    }
    if ($name !== '') {
        $path = $dir . '/' . $name;
    }
    return $path;
}

/**
 * دریافت اتصال پایگاه داده و ساخت خودکار جداول و داده‌های اولیه
 */
function get_db() {
    static $pdo = null;

    if ($pdo !== null) {
        return $pdo;
    }

    $driver = defined('DB_DRIVER') ? DB_DRIVER : 'sqlite';

    if ($driver === 'sqlite') {
        $dbPath = sqlite_path();
        $dir = dirname($dbPath);
        if (!is_dir($dir)) {
            @mkdir($dir, 0755, true);
        }
        // فقط در صورت عدم امکان نوشتن، دسترسی بازتر داده می‌شود (هاست‌های mod_php)
        if (!is_writable($dir)) {
            @chmod($dir, 0775);
            clearstatcache(true, $dir);
            if (!is_writable($dir)) {
                @chmod($dir, 0777);
            }
        }

        $dsn = 'sqlite:' . $dbPath;
        try {
            $pdo = new PDO($dsn, null, null, [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES => false,
            ]);
            // مهلت انتظار باید پیش از هر دستور دیگری تنظیم شود تا بازدیدهای همزمان با خطای قفل مواجه نشوند
            $pdo->exec('PRAGMA busy_timeout = 10000;');
            $pdo->exec('PRAGMA foreign_keys = ON;');
        } catch (PDOException $e) {
            if (defined('APP_DEBUG') && APP_DEBUG) {
                die('خطای اتصال به SQLite: ' . htmlspecialchars($e->getMessage(), ENT_QUOTES, 'UTF-8'));
            }
            error_log('SQLite connection error: ' . $e->getMessage());
            setup_problem_page('برنامه نمی‌تواند اطلاعات را ذخیره کند', [
                'در File Manager هاست، داخل پوشه برنامه، روی پوشه <code>data</code> راست‌کلیک و <b>Change Permissions</b> را انتخاب کنید.',
                'عدد <code>755</code> را بگذارید و ذخیره کنید. اگر درست نشد، <code>775</code> را امتحان کنید.',
                'اگر داخل <code>data</code> فایلی هست که نامش با <code>database</code> شروع و به <code>.sqlite</code> ختم می‌شود، برای آن عدد <code>644</code> بگذارید و هرگز پاکش نکنید.',
            ]);
        }
    } else {
        $host = defined('DB_HOST') ? DB_HOST : 'localhost';
        $port = defined('DB_PORT') ? (int)DB_PORT : 3306;
        $dbname = defined('DB_NAME') ? DB_NAME : '';
        $user = defined('DB_USER') ? DB_USER : '';
        $pass = defined('DB_PASS') ? DB_PASS : '';
        $charset = defined('DB_CHARSET') ? DB_CHARSET : 'utf8mb4';

        $dsn = "mysql:host={$host};port={$port};dbname={$dbname};charset={$charset}";

        $options = [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
            PDO::MYSQL_ATTR_INIT_COMMAND => "SET NAMES {$charset} COLLATE {$charset}_unicode_ci",
        ];

        try {
            $pdo = new PDO($dsn, $user, $pass, $options);
        } catch (PDOException $e) {
            if (defined('APP_DEBUG') && APP_DEBUG) {
                die('خطای اتصال به MySQL: ' . htmlspecialchars($e->getMessage(), ENT_QUOTES, 'UTF-8'));
            }
            error_log('Database connection error: ' . $e->getMessage());
            setup_problem_page('اتصال به دیتابیس MySQL برقرار نشد', [
                'در File Manager فایل <code>inc/config.php</code> را با <b>Edit</b> باز کنید.',
                'نام دیتابیس، نام کاربر و رمز را با چیزی که در cPanel، بخش <b>MySQL Databases</b> ساخته‌اید مقایسه کنید. نام‌ها معمولاً پیشوند حساب هاست دارند.',
                'در همان بخش مطمئن شوید کاربر به دیتابیس اضافه شده و <b>ALL PRIVILEGES</b> دارد.',
            ]);
        }
    }

    // ساخت و به‌روزرسانی خودکار جداول (فقط وقتی نسخه ساختار قدیمی است)
    ensure_database_schema($pdo, $driver);

    return $pdo;
}

/* ==========================================================================
   توابع کمکی کوتاه برای کوئری‌ها (کرسر همیشه بسته می‌شود؛ کرسر باز در SQLite
   تراکنش خواندن را باز نگه می‌دارد و نوشتن بعدی را با خطای قفل مواجه می‌کند)
   ========================================================================== */

function db_all($pdo, $sql, $params = []) {
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    return $stmt->fetchAll();
}

/** اولین ردیف یا null */
function db_one($pdo, $sql, $params = []) {
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $row = $stmt->fetch();
    $stmt->closeCursor();
    return $row ?: null;
}

/** اولین ستون از اولین ردیف یا null */
function db_val($pdo, $sql, $params = []) {
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $val = $stmt->fetchColumn();
    $stmt->closeCursor();
    return $val === false ? null : $val;
}

/** اجرای دستور نوشتن و برگرداندن تعداد ردیف‌های متأثر */
function db_run($pdo, $sql, $params = []) {
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    return $stmt->rowCount();
}

/* ==========================================================================
   مقدارهای سراسری سامانه (نسخه ساختار، کلید امضا، وضعیت HTTPS) در جدول app_meta
   ========================================================================== */

/**
 * @return array|null همه مقدارها، یا null اگر جدول هنوز ساخته نشده باشد
 */
function app_meta_all($pdo, $refresh = false) {
    static $cache = null;
    if ($cache === null || $refresh) {
        try {
            $rows = $pdo->query('SELECT name, value FROM app_meta')->fetchAll();
        } catch (PDOException $e) {
            return null;
        }
        $cache = [];
        foreach ($rows as $r) {
            $cache[$r['name']] = $r['value'];
        }
    }
    return $cache;
}

function app_meta_get($pdo, $name, $default = null) {
    $all = app_meta_all($pdo);
    return ($all !== null && isset($all[$name])) ? $all[$name] : $default;
}

function app_meta_set($pdo, $name, $value) {
    if (strpos($pdo->getAttribute(PDO::ATTR_DRIVER_NAME), 'mysql') !== false) {
        db_run($pdo, 'INSERT INTO app_meta (name, value) VALUES (:n, :v) ON DUPLICATE KEY UPDATE value = VALUES(value)', ['n' => $name, 'v' => (string)$value]);
    } else {
        db_run($pdo, 'INSERT OR REPLACE INTO app_meta (name, value) VALUES (:n, :v)', ['n' => $name, 'v' => (string)$value]);
    }
    app_meta_all($pdo, true);
}

/**
 * کلید محرمانه سامانه برای امضای کوکی‌ها
 */
function app_secret($pdo) {
    return (string)app_meta_get($pdo, 'secret', '');
}

/* ==========================================================================
   رمز اولیه مدیر: تصادفی ساخته می‌شود و فقط در پوشه محافظت‌شده data نوشته می‌شود
   ========================================================================== */

function initial_password_file() {
    return dirname(__DIR__) . '/data/initial-password.php';
}

/**
 * نوشتن رمز اولیه در فایل. پسوند php و دستور exit باعث می‌شود حتی اگر پوشه data
 * به‌اشتباه از وب در دسترس باشد، محتوای فایل نمایش داده نشود.
 *
 * @return bool
 */
function write_initial_password_file($username, $password) {
    $body = "<?php exit; ?>\n"
        . "رمز ورود اولیه پنل مدیریت (پس از اولین ورود و تغییر رمز، این فایل خودکار پاک می‌شود)\n\n"
        . 'نام کاربری: ' . $username . "\n"
        . 'رمز اولیه: ' . $password . "\n";
    $file = initial_password_file();
    if (!is_dir(dirname($file))) {
        @mkdir(dirname($file), 0755, true);
    }
    if (@file_put_contents($file, $body, LOCK_EX) === false) {
        return false;
    }
    @chmod($file, 0600);
    return true;
}

function random_initial_password() {
    $alphabet = 'abcdefghjkmnpqrstuvwxyz23456789';
    $out = '';
    for ($i = 0; $i < 12; $i++) {
        $out .= $alphabet[random_int(0, strlen($alphabet) - 1)];
    }
    return $out;
}

/**
 * اجرای یک کار فقط توسط یک درخواست در هر لحظه (بازدیدهای همزمانِ اولین اجرا منتظر می‌مانند)
 */
function with_schema_lock($pdo, $driver, $callback) {
    if ($driver !== 'sqlite') {
        $name = 'nfc_schema_' . substr(md5(defined('DB_NAME') ? DB_NAME : ''), 0, 16);
        $pdo->query('SELECT GET_LOCK(' . $pdo->quote($name) . ', 60)')->fetchAll();
        try {
            $callback();
        } finally {
            $pdo->query('SELECT RELEASE_LOCK(' . $pdo->quote($name) . ')')->fetchAll();
        }
        return;
    }
    $dbPath = sqlite_path();
    $fh = @fopen(dirname($dbPath) . '/.schema.lock', 'c');
    if ($fh) {
        flock($fh, LOCK_EX);
    }
    try {
        $callback();
    } finally {
        if ($fh) {
            flock($fh, LOCK_UN);
            fclose($fh);
        }
    }
}

/**
 * آیا ساختار پایگاه‌داده به‌روز است؟
 */
function schema_is_current($pdo) {
    $meta = app_meta_all($pdo, true);
    return $meta !== null && isset($meta['schema_version']) && (int)$meta['schema_version'] >= DB_SCHEMA_VERSION;
}

/**
 * ایجاد خودکار ساختار جداول و داده‌های پیش‌فرض مسابقه بدون نیاز به نصب دستی
 */
function ensure_database_schema($pdo, $driver) {
    if (schema_is_current($pdo)) {
        return;
    }
    with_schema_lock($pdo, $driver, function () use ($pdo, $driver) {
        // شاید درخواست همزمان دیگری در این فاصله کار را تمام کرده باشد
        if (!schema_is_current($pdo)) {
            upgrade_database_schema($pdo, $driver);
        }
    });
}

/**
 * جدول‌های امکانات جدید (تعریف یکسان برای SQLite و MySQL)
 */
function create_feature_tables($pdo, $driver) {
    $id = $driver === 'sqlite' ? 'id INTEGER PRIMARY KEY AUTOINCREMENT' : 'id INT AUTO_INCREMENT PRIMARY KEY';
    $tail = $driver === 'sqlite' ? '' : ' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci';
    $tables = [
        // امتیاز اضافه یا جریمه‌ای که داور می‌دهد
        "score_adjustments ({$id}, event_id INT NOT NULL, team_id INT NOT NULL, points INT NOT NULL, reason VARCHAR(200) NOT NULL,
            created_by INT NULL, created_at DATETIME NOT NULL,
            FOREIGN KEY (event_id) REFERENCES events(id) ON DELETE CASCADE, FOREIGN KEY (team_id) REFERENCES teams(id) ON DELETE CASCADE)",
        // تیمی که پس از پر شدن ظرفیت به تگ رسیده است
        "late_visits ({$id}, tag_id INT NOT NULL, team_id INT NOT NULL, created_at DATETIME NOT NULL, UNIQUE (tag_id, team_id),
            FOREIGN KEY (tag_id) REFERENCES tags(id) ON DELETE CASCADE, FOREIGN KEY (team_id) REFERENCES teams(id) ON DELETE CASCADE)",
        // رویدادهایی که مدیر رویداد، مشتری یا نصاب به آن‌ها محدود است
        "event_access (event_id INT NOT NULL, user_id INT NOT NULL, PRIMARY KEY (event_id, user_id),
            FOREIGN KEY (event_id) REFERENCES events(id) ON DELETE CASCADE, FOREIGN KEY (user_id) REFERENCES admins(id) ON DELETE CASCADE)",
        // تاریخچه تغییرات؛ عمداً کلید خارجی ندارد تا پس از حذف رویداد یا کاربر هم بماند
        "audit_log ({$id}, user_id INT NULL, username VARCHAR(100) NULL, event_id INT NULL, event_name VARCHAR(150) NULL,
            detail VARCHAR(500) NOT NULL, created_at DATETIME NOT NULL)",
        // کارهای ارسال‌شده پس از وصل شدن اینترنت؛ جلوی ثبت دوباره را می‌گیرد
        "offline_ops (op_id VARCHAR(64) NOT NULL PRIMARY KEY, created_at DATETIME NOT NULL)",
    ];
    foreach ($tables as $t) {
        $pdo->exec('CREATE TABLE IF NOT EXISTS ' . $t . $tail);
    }
    // لینک صفحه شروع برای رویدادهای موجود
    $up = $pdo->prepare('UPDATE events SET start_token = :t WHERE id = :id');
    foreach ($pdo->query('SELECT id FROM events WHERE start_token IS NULL')->fetchAll() as $ev) {
        $up->execute(['t' => generate_board_token(), 'id' => (int)$ev['id']]);
    }
}

function upgrade_database_schema($pdo, $driver) {
    try {
        if ($driver === 'sqlite') {
            $pdo->exec('PRAGMA journal_mode = WAL;');
            $pdo->exec('
                CREATE TABLE IF NOT EXISTS app_meta (
                    name VARCHAR(50) NOT NULL PRIMARY KEY,
                    value VARCHAR(255) NOT NULL
                );

                CREATE TABLE IF NOT EXISTS claim_backups (
                    id INTEGER PRIMARY KEY AUTOINCREMENT,
                    event_id INTEGER NOT NULL,
                    reason VARCHAR(50) NOT NULL,
                    claims_count INTEGER NOT NULL,
                    payload TEXT NOT NULL,
                    created_by INTEGER NULL,
                    created_at DATETIME NOT NULL,
                    FOREIGN KEY (event_id) REFERENCES events(id) ON DELETE CASCADE
                );

                CREATE TABLE IF NOT EXISTS admins (
                    id INTEGER PRIMARY KEY AUTOINCREMENT,
                    username VARCHAR(50) NOT NULL UNIQUE,
                    password_hash VARCHAR(255) NOT NULL,
                    must_change_password TINYINT NOT NULL DEFAULT 0,
                    created_at DATETIME NOT NULL
                );

                CREATE TABLE IF NOT EXISTS events (
                    id INTEGER PRIMARY KEY AUTOINCREMENT,
                    name VARCHAR(150) NOT NULL,
                    positions_count TINYINT NOT NULL DEFAULT 4,
                    show_result_to_scanner TINYINT NOT NULL DEFAULT 1,
                    is_active TINYINT NOT NULL DEFAULT 1,
                    logo_path VARCHAR(255) NULL,
                    logo_tint_mode TINYINT NOT NULL DEFAULT 1,
                    public_board TINYINT NOT NULL DEFAULT 0,
                    board_token VARCHAR(32) NULL,
                    lock_device_team TINYINT NOT NULL DEFAULT 0,
                    created_at DATETIME NOT NULL
                );

                CREATE TABLE IF NOT EXISTS colors (
                    id INTEGER PRIMARY KEY AUTOINCREMENT,
                    event_id INT NOT NULL,
                    name VARCHAR(50) NOT NULL,
                    hex CHAR(7) NOT NULL,
                    sort_order INT NOT NULL DEFAULT 0,
                    FOREIGN KEY (event_id) REFERENCES events(id) ON DELETE CASCADE
                );

                CREATE TABLE IF NOT EXISTS color_points (
                    color_id INT NOT NULL,
                    `rank` TINYINT NOT NULL,
                    points INT NOT NULL DEFAULT 0,
                    PRIMARY KEY (color_id, `rank`),
                    FOREIGN KEY (color_id) REFERENCES colors(id) ON DELETE CASCADE
                );

                CREATE TABLE IF NOT EXISTS teams (
                    id INTEGER PRIMARY KEY AUTOINCREMENT,
                    event_id INT NOT NULL,
                    name VARCHAR(100) NOT NULL,
                    UNIQUE (event_id, name),
                    FOREIGN KEY (event_id) REFERENCES events(id) ON DELETE CASCADE
                );

                CREATE TABLE IF NOT EXISTS tags (
                    id INTEGER PRIMARY KEY AUTOINCREMENT,
                    event_id INT NOT NULL,
                    name VARCHAR(100) NOT NULL,
                    color_id INT NULL,
                    code CHAR(22) NOT NULL UNIQUE,
                    created_at DATETIME NOT NULL,
                    FOREIGN KEY (event_id) REFERENCES events(id) ON DELETE CASCADE,
                    FOREIGN KEY (color_id) REFERENCES colors(id) ON DELETE SET NULL
                );

                CREATE TABLE IF NOT EXISTS claims (
                    id INTEGER PRIMARY KEY AUTOINCREMENT,
                    tag_id INT NOT NULL,
                    team_id INT NOT NULL,
                    `rank` TINYINT NOT NULL,
                    created_at DATETIME NOT NULL,
                    UNIQUE (tag_id, team_id),
                    UNIQUE (tag_id, `rank`),
                    FOREIGN KEY (tag_id) REFERENCES tags(id) ON DELETE CASCADE,
                    FOREIGN KEY (team_id) REFERENCES teams(id) ON DELETE CASCADE
                );

                CREATE TABLE IF NOT EXISTS rate_limits (
                    id INTEGER PRIMARY KEY AUTOINCREMENT,
                    kind VARCHAR(20) NOT NULL,
                    key_hash CHAR(64) NOT NULL,
                    created_at DATETIME NOT NULL
                );
                CREATE INDEX IF NOT EXISTS idx_rate_limits_kind_key ON rate_limits (kind, key_hash, created_at);

                CREATE TABLE IF NOT EXISTS device_locks (
                    id INTEGER PRIMARY KEY AUTOINCREMENT,
                    event_id INT NOT NULL,
                    device_hash CHAR(64) NOT NULL,
                    team_id INT NOT NULL,
                    created_at DATETIME NOT NULL,
                    UNIQUE (event_id, device_hash),
                    FOREIGN KEY (event_id) REFERENCES events(id) ON DELETE CASCADE,
                    FOREIGN KEY (team_id) REFERENCES teams(id) ON DELETE CASCADE
                );
                CREATE INDEX IF NOT EXISTS idx_device_locks_team ON device_locks (team_id);

                CREATE TABLE IF NOT EXISTS venues (
                    id INTEGER PRIMARY KEY AUTOINCREMENT,
                    name VARCHAR(150) NOT NULL,
                    created_at DATETIME NOT NULL
                );

                CREATE TABLE IF NOT EXISTS floors (
                    id INTEGER PRIMARY KEY AUTOINCREMENT,
                    venue_id INT NOT NULL,
                    name VARCHAR(100) NOT NULL,
                    sort_order INT NOT NULL DEFAULT 0,
                    FOREIGN KEY (venue_id) REFERENCES venues(id) ON DELETE CASCADE
                );

                CREATE TABLE IF NOT EXISTS zones (
                    id INTEGER PRIMARY KEY AUTOINCREMENT,
                    floor_id INT NOT NULL,
                    name VARCHAR(100) NOT NULL,
                    sort_order INT NOT NULL DEFAULT 0,
                    FOREIGN KEY (floor_id) REFERENCES floors(id) ON DELETE CASCADE
                );

                CREATE TABLE IF NOT EXISTS spots (
                    id INTEGER PRIMARY KEY AUTOINCREMENT,
                    zone_id INT NOT NULL,
                    name VARCHAR(150) NOT NULL,
                    description VARCHAR(500) NULL,
                    photo_near VARCHAR(100) NULL,
                    photo_wide VARCHAR(100) NULL,
                    created_by INT NULL,
                    created_at DATETIME NOT NULL,
                    FOREIGN KEY (zone_id) REFERENCES zones(id) ON DELETE CASCADE
                );

                CREATE TABLE IF NOT EXISTS tag_log (
                    id INTEGER PRIMARY KEY AUTOINCREMENT,
                    tag_id INT NOT NULL,
                    event_id INT NOT NULL,
                    user_id INT NULL,
                    action VARCHAR(30) NOT NULL,
                    note VARCHAR(255) NULL,
                    created_at DATETIME NOT NULL,
                    FOREIGN KEY (tag_id) REFERENCES tags(id) ON DELETE CASCADE,
                    FOREIGN KEY (event_id) REFERENCES events(id) ON DELETE CASCADE
                );
                CREATE INDEX IF NOT EXISTS idx_tag_log_tag ON tag_log (tag_id, created_at);

                CREATE TABLE IF NOT EXISTS event_assignments (
                    id INTEGER PRIMARY KEY AUTOINCREMENT,
                    event_id INT NOT NULL,
                    user_id INT NOT NULL,
                    floor_id INT NULL,
                    zone_id INT NULL,
                    FOREIGN KEY (event_id) REFERENCES events(id) ON DELETE CASCADE,
                    FOREIGN KEY (user_id) REFERENCES admins(id) ON DELETE CASCADE
                );
                CREATE INDEX IF NOT EXISTS idx_assign_event_user ON event_assignments (event_id, user_id);
            ');
        } else {
            $mySqlTables = [
                "CREATE TABLE IF NOT EXISTS app_meta (
                    name VARCHAR(50) NOT NULL PRIMARY KEY,
                    value VARCHAR(255) NOT NULL
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",

                "CREATE TABLE IF NOT EXISTS admins (
                    id INT AUTO_INCREMENT PRIMARY KEY,
                    username VARCHAR(50) NOT NULL UNIQUE,
                    password_hash VARCHAR(255) NOT NULL,
                    must_change_password TINYINT NOT NULL DEFAULT 0,
                    created_at DATETIME NOT NULL
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",

                "CREATE TABLE IF NOT EXISTS events (
                    id INT AUTO_INCREMENT PRIMARY KEY,
                    name VARCHAR(150) NOT NULL,
                    positions_count TINYINT NOT NULL DEFAULT 4,
                    show_result_to_scanner TINYINT NOT NULL DEFAULT 1,
                    is_active TINYINT NOT NULL DEFAULT 1,
                    logo_path VARCHAR(255) NULL,
                    logo_tint_mode TINYINT NOT NULL DEFAULT 1,
                    public_board TINYINT NOT NULL DEFAULT 0,
                    board_token VARCHAR(32) NULL,
                    lock_device_team TINYINT NOT NULL DEFAULT 0,
                    created_at DATETIME NOT NULL
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",

                "CREATE TABLE IF NOT EXISTS colors (
                    id INT AUTO_INCREMENT PRIMARY KEY,
                    event_id INT NOT NULL,
                    name VARCHAR(50) NOT NULL,
                    hex CHAR(7) NOT NULL,
                    sort_order INT NOT NULL DEFAULT 0,
                    FOREIGN KEY (event_id) REFERENCES events(id) ON DELETE CASCADE
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",

                "CREATE TABLE IF NOT EXISTS color_points (
                    color_id INT NOT NULL,
                    `rank` TINYINT NOT NULL,
                    points INT NOT NULL DEFAULT 0,
                    PRIMARY KEY (color_id, `rank`),
                    FOREIGN KEY (color_id) REFERENCES colors(id) ON DELETE CASCADE
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",

                "CREATE TABLE IF NOT EXISTS teams (
                    id INT AUTO_INCREMENT PRIMARY KEY,
                    event_id INT NOT NULL,
                    name VARCHAR(100) NOT NULL,
                    UNIQUE KEY unique_event_team (event_id, name),
                    FOREIGN KEY (event_id) REFERENCES events(id) ON DELETE CASCADE
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",

                "CREATE TABLE IF NOT EXISTS tags (
                    id INT AUTO_INCREMENT PRIMARY KEY,
                    event_id INT NOT NULL,
                    name VARCHAR(100) NOT NULL,
                    color_id INT NULL,
                    code CHAR(22) NOT NULL UNIQUE,
                    created_at DATETIME NOT NULL,
                    FOREIGN KEY (event_id) REFERENCES events(id) ON DELETE CASCADE,
                    FOREIGN KEY (color_id) REFERENCES colors(id) ON DELETE SET NULL
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",

                "CREATE TABLE IF NOT EXISTS claims (
                    id INT AUTO_INCREMENT PRIMARY KEY,
                    tag_id INT NOT NULL,
                    team_id INT NOT NULL,
                    `rank` TINYINT NOT NULL,
                    created_at DATETIME NOT NULL,
                    UNIQUE KEY unique_tag_team (tag_id, team_id),
                    UNIQUE KEY unique_tag_rank (tag_id, `rank`),
                    FOREIGN KEY (tag_id) REFERENCES tags(id) ON DELETE CASCADE,
                    FOREIGN KEY (team_id) REFERENCES teams(id) ON DELETE CASCADE
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",

                "CREATE TABLE IF NOT EXISTS rate_limits (
                    id INT AUTO_INCREMENT PRIMARY KEY,
                    kind VARCHAR(20) NOT NULL,
                    key_hash CHAR(64) NOT NULL,
                    created_at DATETIME NOT NULL,
                    INDEX idx_rate_kind_key (kind, key_hash, created_at)
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",

                "CREATE TABLE IF NOT EXISTS device_locks (
                    id INT AUTO_INCREMENT PRIMARY KEY,
                    event_id INT NOT NULL,
                    device_hash CHAR(64) NOT NULL,
                    team_id INT NOT NULL,
                    created_at DATETIME NOT NULL,
                    UNIQUE KEY unique_event_device (event_id, device_hash),
                    INDEX idx_device_locks_team (team_id),
                    FOREIGN KEY (event_id) REFERENCES events(id) ON DELETE CASCADE,
                    FOREIGN KEY (team_id) REFERENCES teams(id) ON DELETE CASCADE
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",

                "CREATE TABLE IF NOT EXISTS venues (
                    id INT AUTO_INCREMENT PRIMARY KEY,
                    name VARCHAR(150) NOT NULL,
                    created_at DATETIME NOT NULL
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",

                "CREATE TABLE IF NOT EXISTS floors (
                    id INT AUTO_INCREMENT PRIMARY KEY,
                    venue_id INT NOT NULL,
                    name VARCHAR(100) NOT NULL,
                    sort_order INT NOT NULL DEFAULT 0,
                    FOREIGN KEY (venue_id) REFERENCES venues(id) ON DELETE CASCADE
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",

                "CREATE TABLE IF NOT EXISTS zones (
                    id INT AUTO_INCREMENT PRIMARY KEY,
                    floor_id INT NOT NULL,
                    name VARCHAR(100) NOT NULL,
                    sort_order INT NOT NULL DEFAULT 0,
                    FOREIGN KEY (floor_id) REFERENCES floors(id) ON DELETE CASCADE
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",

                "CREATE TABLE IF NOT EXISTS spots (
                    id INT AUTO_INCREMENT PRIMARY KEY,
                    zone_id INT NOT NULL,
                    name VARCHAR(150) NOT NULL,
                    description VARCHAR(500) NULL,
                    photo_near VARCHAR(100) NULL,
                    photo_wide VARCHAR(100) NULL,
                    created_by INT NULL,
                    created_at DATETIME NOT NULL,
                    FOREIGN KEY (zone_id) REFERENCES zones(id) ON DELETE CASCADE
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",

                "CREATE TABLE IF NOT EXISTS tag_log (
                    id INT AUTO_INCREMENT PRIMARY KEY,
                    tag_id INT NOT NULL,
                    event_id INT NOT NULL,
                    user_id INT NULL,
                    action VARCHAR(30) NOT NULL,
                    note VARCHAR(255) NULL,
                    created_at DATETIME NOT NULL,
                    INDEX idx_tag_log_tag (tag_id, created_at),
                    FOREIGN KEY (tag_id) REFERENCES tags(id) ON DELETE CASCADE,
                    FOREIGN KEY (event_id) REFERENCES events(id) ON DELETE CASCADE
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",

                "CREATE TABLE IF NOT EXISTS event_assignments (
                    id INT AUTO_INCREMENT PRIMARY KEY,
                    event_id INT NOT NULL,
                    user_id INT NOT NULL,
                    floor_id INT NULL,
                    zone_id INT NULL,
                    INDEX idx_assign_event_user (event_id, user_id),
                    FOREIGN KEY (event_id) REFERENCES events(id) ON DELETE CASCADE,
                    FOREIGN KEY (user_id) REFERENCES admins(id) ON DELETE CASCADE
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",

                "CREATE TABLE IF NOT EXISTS claim_backups (
                    id INT AUTO_INCREMENT PRIMARY KEY,
                    event_id INT NOT NULL,
                    reason VARCHAR(50) NOT NULL,
                    claims_count INT NOT NULL,
                    payload MEDIUMTEXT NOT NULL,
                    created_by INT NULL,
                    created_at DATETIME NOT NULL,
                    FOREIGN KEY (event_id) REFERENCES events(id) ON DELETE CASCADE
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
            ];

            foreach ($mySqlTables as $tableSql) {
                $pdo->exec($tableSql);
            }
        }

        // مهاجرت خودکار: افزودن ستون‌های جدید به پایگاه‌داده‌های ساخته‌شده با نسخه‌های قبلی
        $migrations = [
            'events' => [
                'logo_path' => 'VARCHAR(255) NULL',
                'logo_tint_mode' => 'TINYINT NOT NULL DEFAULT 1',
                'public_board' => 'TINYINT NOT NULL DEFAULT 0',
                'board_token' => 'VARCHAR(32) NULL',
                'lock_device_team' => 'TINYINT NOT NULL DEFAULT 0',
                'venue_id' => 'INT NULL',
                'brand_1' => 'VARCHAR(7) NULL',
                'brand_2' => 'VARCHAR(7) NULL',
                'brand_3' => 'VARCHAR(7) NULL',
                // رمز تیم برای ثبت تگ و شرط «فقط تگ نصب‌شده»؛ برای رویدادهای موجود خاموش می‌ماند
                'require_team_pin' => 'TINYINT NOT NULL DEFAULT 0',
                'only_placed_tags' => 'TINYINT NOT NULL DEFAULT 0',
                // زمان‌بندی مسابقه (UTC)
                'starts_at' => 'DATETIME NULL',
                'ends_at' => 'DATETIME NULL',
                // صفحه شروع، متن‌ها و هویت برند
                'start_token' => 'VARCHAR(32) NULL',
                'intro_text' => 'TEXT NULL',
                'messages_text' => 'TEXT NULL',
                'footer_text' => 'VARCHAR(150) NULL',
                'show_credit' => 'TINYINT NOT NULL DEFAULT 1',
                'font_path' => 'VARCHAR(255) NULL',
                'multi_lang' => 'TINYINT NOT NULL DEFAULT 0',
                // شکل بازی
                'ordered_route' => 'TINYINT NOT NULL DEFAULT 0',
                'late_points' => 'INT NOT NULL DEFAULT 0',
                // بررسی حضور در محل (شعاع صفر = خاموش)
                'geo_lat' => 'DECIMAL(9,6) NULL',
                'geo_lng' => 'DECIMAL(9,6) NULL',
                'geo_radius' => 'INT NOT NULL DEFAULT 0',
                // مشتری، الگو و تأیید طرح
                'client_name' => 'VARCHAR(100) NULL',
                'is_template' => 'TINYINT NOT NULL DEFAULT 0',
                'approval_status' => 'VARCHAR(20) NULL',
                'approval_note' => 'VARCHAR(500) NULL',
                'approval_at' => 'DATETIME NULL',
                'approval_by' => 'INT NULL',
            ],
            'claims' => [
                'photo' => 'VARCHAR(100) NULL',
            ],
            'teams' => [
                'pin' => 'VARCHAR(10) NULL',
            ],
            'floors' => [
                'plan_image' => 'VARCHAR(100) NULL',
                'sketch_json' => 'TEXT NULL',
            ],
            'spots' => [
                'plan_x' => 'DECIMAL(6,3) NULL',
                'plan_y' => 'DECIMAL(6,3) NULL',
            ],
            'tags' => [
                'spot_id' => 'INT NULL',
                'status' => "VARCHAR(20) NOT NULL DEFAULT 'new'",
                'placed_at' => 'DATETIME NULL',
                'placed_by' => 'INT NULL',
                'verified_at' => 'DATETIME NULL',
                'verified_by' => 'INT NULL',
                'collected_at' => 'DATETIME NULL',
                'collected_by' => 'INT NULL',
                'route_order' => 'INT NOT NULL DEFAULT 0',
                'hint' => 'VARCHAR(500) NULL',
                'question' => 'VARCHAR(500) NULL',
                'answer' => 'VARCHAR(255) NULL',
                'photo_task' => 'VARCHAR(255) NULL',
            ],
            'admins' => [
                'must_change_password' => 'TINYINT NOT NULL DEFAULT 0',
                'role' => "VARCHAR(20) NOT NULL DEFAULT 'admin'",
                'display_name' => 'VARCHAR(100) NULL',
                'is_active' => 'TINYINT NOT NULL DEFAULT 1',
                'all_events' => 'TINYINT NOT NULL DEFAULT 0',
                'totp_secret' => 'VARCHAR(64) NULL',
                'totp_last' => 'INT NOT NULL DEFAULT 0',
                'totp_recovery' => 'TEXT NULL',
            ],
        ];
        foreach ($migrations as $table => $columns) {
            $existingColumns = [];
            if ($driver === 'sqlite') {
                foreach ($pdo->query("PRAGMA table_info({$table})")->fetchAll() as $col) {
                    $existingColumns[] = strtolower($col['name']);
                }
            } else {
                foreach ($pdo->query("SHOW COLUMNS FROM {$table}")->fetchAll() as $col) {
                    $existingColumns[] = strtolower($col['Field']);
                }
            }
            foreach ($columns as $colName => $colDef) {
                if (!in_array($colName, $existingColumns, true)) {
                    $pdo->exec("ALTER TABLE {$table} ADD COLUMN {$colName} {$colDef}");
                }
            }
        }

        create_feature_tables($pdo, $driver);

        // نصاب‌های قبلی که بدون انتخاب رویداد به همه دسترسی داشتند، یک بار با گزینه صریح «همه رویدادها» حفظ می‌شوند
        if (db_val($pdo, "SELECT value FROM app_meta WHERE name = 'placer_scope'") === null) {
            $pdo->exec("UPDATE admins SET all_events = 1 WHERE role = 'placer' AND id NOT IN (SELECT user_id FROM event_access)");
            app_meta_set($pdo, 'placer_scope', '1');
        }

        // ایندکس‌های کوئری‌های پرتکرار (در MySQL ستون‌های کلید خارجی خودشان ایندکس دارند)
        $indexes = [
            'idx_tags_event' => ['tags', 'event_id'],
            'idx_tags_spot' => ['tags', 'spot_id'],
            'idx_claims_team' => ['claims', 'team_id'],
            'idx_adjust_event' => ['score_adjustments', 'event_id'],
            'idx_audit_event' => ['audit_log', 'event_id'],
        ];
        foreach ($indexes as $idxName => $idx) {
            if ($driver === 'sqlite') {
                $pdo->exec("CREATE INDEX IF NOT EXISTS {$idxName} ON {$idx[0]} ({$idx[1]})");
            } elseif (count($pdo->query("SHOW INDEX FROM {$idx[0]} WHERE Column_name = '{$idx[1]}' AND Seq_in_index = 1")->fetchAll()) === 0) {
                $pdo->exec("CREATE INDEX {$idxName} ON {$idx[0]} ({$idx[1]})");
            }
        }

        // تقسیم کارهایی که طبقه یا بخش آن‌ها در نسخه‌های قبلی حذف شده بود
        $pdo->exec('DELETE FROM event_assignments WHERE floor_id IS NOT NULL AND floor_id NOT IN (SELECT id FROM floors)');
        $pdo->exec('DELETE FROM event_assignments WHERE zone_id IS NOT NULL AND zone_id NOT IN (SELECT id FROM zones)');

        if ((string)db_val($pdo, "SELECT value FROM app_meta WHERE name = 'secret'") === '') {
            app_meta_set($pdo, 'secret', bin2hex(random_bytes(32)));
        }

        // ۱. بررسی و ایجاد مدیر اولیه خودکار (در صورت عدم وجود)
        $freshInstall = ((int)db_val($pdo, 'SELECT COUNT(*) FROM admins') === 0);

        if ($freshInstall) {
            // رمز اولیه تصادفی است و فقط صاحب هاست (از File Manager) می‌تواند آن را ببیند؛
            // پس از اولین ورود، تغییر آن اجباری است
            $initialPass = random_initial_password();
            if (!write_initial_password_file('admin', $initialPass)) {
                throw new RuntimeException('پوشه data قابل نوشتن نیست؛ رمز اولیه مدیر ساخته نشد.');
            }
            db_run($pdo, 'INSERT INTO admins (username, password_hash, must_change_password, created_at) VALUES (:u, :p, 1, :c)', [
                'u' => 'admin',
                'p' => password_hash($initialPass, PASSWORD_DEFAULT),
                'c' => gmdate('Y-m-d H:i:s'),
            ]);
        } else {
            // نصب‌های قبلی: اگر کسی هنوز رمز پیش‌فرض عمومی (admin1234) را دارد، رمز تصادفی جایگزین می‌شود
            foreach ($pdo->query('SELECT id, username, password_hash FROM admins')->fetchAll() as $adm) {
                if (!password_verify('admin1234', $adm['password_hash'])) {
                    continue;
                }
                $initialPass = random_initial_password();
                if ($adm['username'] === 'admin' && write_initial_password_file('admin', $initialPass)) {
                    db_run($pdo, 'UPDATE admins SET password_hash = :p, must_change_password = 1 WHERE id = :id', [
                        'p' => password_hash($initialPass, PASSWORD_DEFAULT),
                        'id' => (int)$adm['id'],
                    ]);
                } else {
                    db_run($pdo, 'UPDATE admins SET must_change_password = 1 WHERE id = :id', ['id' => (int)$adm['id']]);
                }
            }
        }

        // ۲. ایجاد یک رویداد نمونه کامل (فقط در نصب تازه؛ حذف آخرین رویداد نباید آن را دوباره بسازد)
        $eventCount = (int)db_val($pdo, 'SELECT COUNT(*) FROM events');

        if ($freshInstall && $eventCount === 0) {
            $nowUtc = gmdate('Y-m-d H:i:s');
            $insEv = $pdo->prepare('
                INSERT INTO events (name, positions_count, show_result_to_scanner, is_active, lock_device_team, require_team_pin, created_at)
                VALUES (:name, :pos, :show_res, :active, 1, 1, :created)
            ');
            $insEv->execute([
                'name' => 'مسابقه رویداد NFC (پیش‌فرض)',
                'pos' => 4,
                'show_res' => 1,
                'active' => 1,
                'created' => $nowUtc,
            ]);
            $eventId = (int)$pdo->lastInsertId();
            db_run($pdo, 'UPDATE events SET start_token = :t WHERE id = :id', ['t' => generate_board_token(), 'id' => $eventId]);

            // افزودن رنگ‌های نمونه با امتیازات
            $colorsData = [
                ['name' => 'طلایی', 'hex' => '#f59e0b', 'points' => [1 => 100, 2 => 70, 3 => 50, 4 => 30]],
                ['name' => 'نقره‌ای', 'hex' => '#94a3b8', 'points' => [1 => 80, 2 => 50, 3 => 30, 4 => 20]],
                ['name' => 'قرمز', 'hex' => '#ef4444', 'points' => [1 => 60, 2 => 40, 3 => 20, 4 => 10]],
                ['name' => 'آبی', 'hex' => '#3b82f6', 'points' => [1 => 50, 2 => 30, 3 => 15, 4 => 5]],
            ];

            $insCol = $pdo->prepare('INSERT INTO colors (event_id, name, hex, sort_order) VALUES (:eid, :name, :hex, :order)');
            $insPt = $pdo->prepare('INSERT INTO color_points (color_id, `rank`, points) VALUES (:cid, :rank, :pts)');

            $firstColorId = null;
            $order = 1;
            foreach ($colorsData as $c) {
                $insCol->execute([
                    'eid' => $eventId,
                    'name' => $c['name'],
                    'hex' => $c['hex'],
                    'order' => $order++,
                ]);
                $cid = (int)$pdo->lastInsertId();
                if ($firstColorId === null) {
                    $firstColorId = $cid;
                }
                foreach ($c['points'] as $rnk => $pts) {
                    $insPt->execute([
                        'cid' => $cid,
                        'rank' => $rnk,
                        'pts' => $pts,
                    ]);
                }
            }

            // افزودن ۴ تیم اولیه
            $teamsList = ['تیم شاهین', 'تیم عقاب', 'تیم سیمرغ', 'تیم دماوند'];
            $insTm = $pdo->prepare('INSERT INTO teams (event_id, name) VALUES (:eid, :name)');
            foreach ($teamsList as $tName) {
                $insTm->execute(['eid' => $eventId, 'name' => $tName]);
            }
            ensure_team_pins($pdo, $eventId);

            // افزودن ۳ تگ آماده با کدهای تصادفی ۲۲ کاراکتری
            $insTag = $pdo->prepare('INSERT INTO tags (event_id, name, color_id, code, created_at) VALUES (:eid, :name, :cid, :code, :created)');
            for ($i = 1; $i <= 3; $i++) {
                $code = generate_tag_code();
                $insTag->execute([
                    'eid' => $eventId,
                    'name' => 'تگ شماره ' . str_replace(['1', '2', '3'], ['۱', '۲', '۳'], (string)$i),
                    'cid' => $firstColorId,
                    'code' => $code,
                    'created' => $nowUtc,
                ]);
            }
        }

        // نشانه پایان موفق؛ تا وقتی نسخه تغییر نکند این بخش دوباره اجرا نمی‌شود
        app_meta_set($pdo, 'schema_version', DB_SCHEMA_VERSION);
    } catch (Exception $e) {
        // خطای ساخت جداول نباید بی‌صدا نادیده گرفته شود؛ ثبت در لاگ و توقف با پیام قابل فهم
        error_log('Database auto-initialization error: ' . $e->getMessage());
        throw new RuntimeException('خطا در آماده‌سازی خودکار جداول پایگاه‌داده. جزئیات در لاگ خطای سرور ثبت شده است.', 0, $e);
    }
}
