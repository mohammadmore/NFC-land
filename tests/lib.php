<?php
/**
 * ابزارهای مشترک تست: اجرای یک نسخه موقت برنامه، مرورگر ساده (curl) و گزارش نتیجه
 */

error_reporting(E_ALL);
set_error_handler(function ($no, $msg, $file, $line) {
    if (!(error_reporting() & $no)) {
        return false; // خطای خاموش‌شده با @
    }
    throw new ErrorException($msg, 0, $no, $file, $line);
});

/** یک «مرورگر» با کوکی‌های جدا */
class Browser
{
    public $base;
    public $cookies = [];
    public $keepCookies = true;
    public $headers = [];
    public $status = 0;
    public $body = '';
    public $url = '';
    public $responseHeaders = [];

    public function __construct($base)
    {
        $this->base = $base;
    }

    public function get($path, $headers = [])
    {
        return $this->request('GET', $path, null, $headers);
    }

    /**
     * ارسال فرم. توکن CSRF از صفحه $from برداشته می‌شود (null یعنی بدون توکن خودکار).
     */
    public function post($path, $fields = [], $from = '/admin/password', $headers = [])
    {
        if ($from !== null) {
            $fields['csrf_token'] = $this->token($from);
        }
        return $this->request('POST', $path, $fields, $headers);
    }

    public function token($from)
    {
        $this->get($from);
        return preg_match('/name="csrf_token" value="([0-9a-f]+)"/', $this->body, $m) ? $m[1] : '';
    }

    public function handle($method, $url, $fields, $headers)
    {
        $ch = curl_init($url);
        $list = array_merge($this->headers, $headers);
        if ($this->keepCookies && $this->cookies) {
            $pairs = [];
            foreach ($this->cookies as $k => $v) {
                $pairs[] = $k . '=' . $v;
            }
            $list[] = 'Cookie: ' . implode('; ', $pairs);
        }
        $list[] = 'Expect:';
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HEADER => true,
            CURLOPT_HTTPHEADER => $list,
            CURLOPT_TIMEOUT => 60,
            CURLOPT_PROXY => '',
        ]);
        if ($method === 'POST') {
            $hasFile = false;
            foreach ((array)$fields as $f) {
                $hasFile = $hasFile || $f instanceof CURLFile;
            }
            curl_setopt($ch, CURLOPT_POST, true);
            curl_setopt($ch, CURLOPT_POSTFIELDS, $hasFile ? $fields : http_build_query((array)$fields));
        }
        return $ch;
    }

    public function absorb($ch, $raw)
    {
        $this->status = curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        $size = curl_getinfo($ch, CURLINFO_HEADER_SIZE);
        $this->body = substr($raw, $size);
        $this->responseHeaders = [];
        foreach (explode("\r\n", substr($raw, 0, $size)) as $line) {
            if (strpos($line, ':') === false) {
                continue;
            }
            list($k, $v) = explode(':', $line, 2);
            $k = strtolower(trim($k));
            $v = trim($v);
            $this->responseHeaders[$k] = $v;
            if ($k === 'set-cookie' && preg_match('/^([^=]+)=([^;]*)(.*)$/', $v, $m)) {
                if ($m[2] === 'deleted' || $m[2] === '') {
                    unset($this->cookies[$m[1]]);
                } else {
                    $this->cookies[$m[1]] = $m[2];
                }
            }
        }
    }

    public function request($method, $path, $fields = null, $headers = [])
    {
        $url = strpos($path, 'http') === 0 ? $path : $this->base . $path;
        for ($hop = 0; $hop < 6; $hop++) {
            $ch = $this->handle($method, $url, $fields, $headers);
            $raw = curl_exec($ch);
            if ($raw === false) {
                throw new RuntimeException('curl: ' . curl_error($ch) . ' ' . $url);
            }
            $this->absorb($ch, $raw);
            $this->url = $url;
            if (!isset($this->responseHeaders['location'])) {
                break;
            }
            $loc = $this->responseHeaders['location'];
            $url = strpos($loc, 'http') === 0 ? $loc : preg_replace('#^(https?://[^/]+).*$#', '$1', $this->base) . $loc;
            $method = 'GET';
            $fields = null;
        }
        return $this;
    }

    public function has($text)
    {
        return strpos(html_entity_decode($this->body, ENT_QUOTES, 'UTF-8'), $text) !== false;
    }

    public function endsWith($suffix)
    {
        return substr($this->url, -strlen($suffix)) === $suffix;
    }

    public function login($user, $pass)
    {
        return $this->post('/admin/login', ['username' => $user, 'password' => $pass], '/admin/login');
    }

    public function text()
    {
        return trim(preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags(preg_replace('#<(style|script)\b.*?</\1>#s', '', $this->body)), ENT_QUOTES, 'UTF-8')));
    }
}

/** اجرای همزمان چند درخواست POST آماده */
function post_all($jobs)
{
    $mh = curl_multi_init();
    $handles = [];
    foreach ($jobs as $i => $j) {
        $handles[$i] = $j[0]->handle('POST', $j[0]->base . $j[1], $j[2], []);
        curl_multi_add_handle($mh, $handles[$i]);
    }
    do {
        curl_multi_exec($mh, $running);
        curl_multi_select($mh, 0.2);
    } while ($running > 0);
    $statuses = [];
    foreach ($handles as $i => $ch) {
        $jobs[$i][0]->absorb($ch, curl_multi_getcontent($ch));
        $statuses[$i] = $jobs[$i][0]->status;
    }
    return $statuses;
}

/** یک نصب موقت و مستقل برنامه */
class App
{
    public $dir;
    public $base;
    public $port;
    public $pdo;
    private $proc;
    private $mysql;

    public function __construct($mysqlDsn = null)
    {
        $this->dir = sys_get_temp_dir() . '/nfc-test-' . bin2hex(random_bytes(6));
        mkdir($this->dir);
        $src = dirname(__DIR__) . '/map';
        self::copyDir($src, $this->dir . '/map');
        $this->mysql = $mysqlDsn;
        if ($mysqlDsn) {
            $this->configureMysql($mysqlDsn);
        }
    }

    private static function copyDir($from, $to)
    {
        mkdir($to);
        foreach (scandir($from) as $f) {
            // داده‌های محلی توسعه‌دهنده وارد تست نمی‌شود
            if ($f === '.' || $f === '..' || ($f === 'config.php') || (basename($from) === 'data' && $f !== '.htaccess')) {
                continue;
            }
            is_dir($from . '/' . $f) ? self::copyDir($from . '/' . $f, $to . '/' . $f) : copy($from . '/' . $f, $to . '/' . $f);
        }
    }

    private function configureMysql($cfg)
    {
        $admin = new PDO("mysql:host={$cfg['host']};port={$cfg['port']}", $cfg['user'], $cfg['pass'], [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
        $admin->exec("DROP DATABASE IF EXISTS `{$cfg['name']}`");
        $admin->exec("CREATE DATABASE `{$cfg['name']}` CHARACTER SET utf8mb4");
        $s = file_get_contents($this->dir . '/map/inc/config.sample.php');
        $s = str_replace(
            ["'DB_DRIVER', 'sqlite'", "'DB_HOST', 'localhost'", "'YourDatabaseName'", "'YourDatabaseUser'", "'YourStrongPasswordHere'", "'DB_PORT', 3306"],
            ["'DB_DRIVER', 'mysql'", "'DB_HOST', '{$cfg['host']}'", "'{$cfg['name']}'", "'{$cfg['user']}'", "'{$cfg['pass']}'", "'DB_PORT', {$cfg['port']}"],
            $s
        );
        file_put_contents($this->dir . '/map/inc/config.php', $s);
    }

    public function start($ini = [])
    {
        $sock = stream_socket_server('tcp://127.0.0.1:0');
        $this->port = (int)substr(strrchr(stream_socket_get_name($sock, false), ':'), 1);
        fclose($sock);
        $this->base = 'http://127.0.0.1:' . $this->port . '/map';
        $cmd = [PHP_BINARY, '-d', 'upload_max_filesize=16M', '-d', 'post_max_size=40M'];
        foreach ($ini as $k => $v) {
            $cmd[] = '-d';
            $cmd[] = $k . '=' . $v;
        }
        $cmd = array_merge($cmd, ['-S', '127.0.0.1:' . $this->port, '-t', $this->dir, __DIR__ . '/router.php']);
        $env = getenv();
        $env['PHP_CLI_SERVER_WORKERS'] = '8';
        $log = $this->dir . '/server.log';
        $this->proc = proc_open($cmd, [['file', '/dev/null', 'r'], ['file', $log, 'a'], ['file', $log, 'a']], $pipes, $this->dir, $env);
        for ($i = 0; $i < 100; $i++) {
            $c = @stream_socket_client('tcp://127.0.0.1:' . $this->port, $e1, $e2, 1);
            if ($c) {
                fclose($c);
                return $this;
            }
            usleep(50000);
        }
        throw new RuntimeException('server did not start');
    }

    public function stop()
    {
        if ($this->proc) {
            $pid = proc_get_status($this->proc)['pid'];
            // کارگرهای سرور داخلی فرزند این پردازه هستند
            foreach (preg_split('/\s+/', trim((string)shell_exec('ps -o pid= --ppid ' . (int)$pid))) as $child) {
                if ($child !== '') {
                    posix_kill((int)$child, SIGTERM);
                }
            }
            proc_terminate($this->proc);
            proc_close($this->proc);
            $this->proc = null;
        }
        $this->pdo = null;
    }

    public function cleanup()
    {
        $this->stop();
        shell_exec('rm -rf ' . escapeshellarg($this->dir));
    }

    public function browser()
    {
        return new Browser($this->base);
    }

    /** نام فایل پایگاه‌داده در نصب تازه تصادفی است */
    public function dbFile()
    {
        $files = glob($this->dir . '/map/data/database*.sqlite');
        return $files ? $files[0] : $this->dir . '/map/data/database.sqlite';
    }

    public function db()
    {
        if (!$this->pdo) {
            $opt = [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC];
            if ($this->mysql) {
                $c = $this->mysql;
                $this->pdo = new PDO("mysql:host={$c['host']};port={$c['port']};dbname={$c['name']};charset=utf8mb4", $c['user'], $c['pass'], $opt);
            } else {
                $this->pdo = new PDO('sqlite:' . $this->dbFile(), null, null, $opt);
                $this->pdo->exec('PRAGMA busy_timeout = 10000');
            }
        }
        return $this->pdo;
    }

    public function rows($sql)
    {
        return $this->db()->query($sql)->fetchAll();
    }

    public function val($sql)
    {
        $r = $this->db()->query($sql)->fetchAll(PDO::FETCH_NUM);
        return $r ? $r[0][0] : null;
    }

    public function run($sql)
    {
        return $this->db()->exec($sql);
    }

    public function initialPassword()
    {
        return preg_match('/رمز اولیه: (\S+)/u', file_get_contents($this->dir . '/map/data/initial-password.php'), $m) ? $m[1] : null;
    }
}

$GLOBALS['results'] = ['ok' => 0, 'fail' => []];

function section($name)
{
    echo "\n== $name\n";
}

function check($name, $cond, $detail = '')
{
    if ($cond) {
        $GLOBALS['results']['ok']++;
        echo "  ok    $name\n";
    } else {
        $GLOBALS['results']['fail'][] = $name;
        echo "  FAIL  $name" . ($detail !== '' ? '  --> ' . mb_substr(is_string($detail) ? $detail : json_encode($detail, JSON_UNESCAPED_UNICODE), 0, 600) : '') . "\n";
    }
}

/**
 * ثبت تگ توسط یک گوشی. $openPage: کد تگی که صفحه‌اش از قبل باز بوده است
 * (برای تگ‌های پر که فرم ندارند، مثل گوشی‌ای که صفحه را پیش از پر شدن باز کرده بود)
 */
function claim($phone, $code, $teamId, $extra = [], $openPage = null)
{
    return $phone->post('/' . $code, ['team_id' => $teamId] + $extra, '/' . ($openPage ?: $code));
}

function png_file($w = 60, $h = 40)
{
    $f = tempnam(sys_get_temp_dir(), 'nfcimg');
    $im = imagecreatetruecolor($w, $h);
    imagefill($im, 0, 0, imagecolorallocate($im, 200, 30, 90));
    imagepng($im, $f);
    return $f;
}

/** عکس گوشی: چرخیده (EXIF جهت ۶) و دارای مختصات GPS ساختگی */
function phone_jpeg($w, $h)
{
    $f = tempnam(sys_get_temp_dir(), 'nfcimg');
    $im = imagecreatetruecolor($w, $h);
    imagefilledrectangle($im, 0, 0, (int)($w / 2), $h, imagecolorallocate($im, 255, 0, 0));
    imagefilledrectangle($im, (int)($w / 2), 0, $w, $h, imagecolorallocate($im, 0, 0, 255));
    imagejpeg($im, $f, 90);
    $exif = "Exif\0\0MM" . pack('nN', 42, 8) . pack('n', 2)
        . pack('nnN', 0x0112, 3, 1) . pack('nn', 6, 0)
        . pack('nnNN', 0x010E, 2, 20, 38) . pack('N', 0) . "GPSSECRET-LOCATION\0\0";
    $data = file_get_contents($f);
    file_put_contents($f, substr($data, 0, 2) . "\xFF\xE1" . pack('n', strlen($exif) + 2) . $exif . substr($data, 2));
    return $f;
}
