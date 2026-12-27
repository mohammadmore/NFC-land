<?php
/**
 * مسیریاب سرور داخلی PHP برای تست‌ها: همان کاری که map/.htaccess روی Apache انجام می‌دهد
 */
$path = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
$root = $_SERVER['DOCUMENT_ROOT'];
if (strpos($path, '/map/assets/') === 0 && is_file($root . $path)) {
    return false;
}
if (preg_match('#^/map/(inc|views|data)(/|$)#', $path)) {
    http_response_code(403);
    exit;
}
$_SERVER['SCRIPT_NAME'] = '/map/index.php';
chdir($root . '/map');
require $root . '/map/index.php';
