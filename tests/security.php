<?php
/**
 * تست امنیت: رمز عبور، تأیید دومرحله‌ای، تاریخچه ورود، دسترسی نصاب، محل مسابقه، آدرس ثابت و تنظیمات یکپارچه.
 * از run.php فراخوانی می‌شود ($app، مدیر واردشده $a و رمز او $adminPass آماده‌اند).
 */
if (!defined('APP_INIT')) {
    define('APP_INIT', true);
}
require_once dirname(__DIR__) . '/map/inc/security.php';
$audit = function ($needle) use ($app) {
    return (int)$app->val('SELECT COUNT(*) FROM audit_log WHERE detail LIKE ' . $app->db()->quote("%$needle%"));
};

section('امنیت: رمز عبور و تاریخچه ورود');
foreach (['kotah-7x' => 'حداقل', 'password123' => 'ساده', '1234567890' => 'ساده', 'my-admin-2026' => 'نام کاربری'] as $weak => $why) {
    $a->post('/admin/password', ['current_password' => $adminPass, 'new_password' => $weak, 'confirm_password' => $weak]);
    check("رمز «{$weak}» پذیرفته نمی‌شود", $a->has($why) && password_verify($adminPass, $app->val("SELECT password_hash FROM admins WHERE username='admin'")), $a->text());
}
$x = $app->browser();
$x->login('admin', 'eshtebah-kamel');
$x->login('ramz-e-man-1', 'x');
check('ورود ناموفق در تاریخچه ثبت می‌شود', $audit('آی‌پی') >= 2);
check('نام کاربری ناشناخته در تاریخچه ذخیره نمی‌شود', !(int)$app->val("SELECT COUNT(*) FROM audit_log WHERE username LIKE '%ramz-e-man%' OR detail LIKE '%ramz-e-man%'"));
$app->run('DELETE FROM rate_limits');

section('امنیت: تأیید دومرحله‌ای');
check('کد TOTP با نمونه استاندارد RFC 6238 یکی است', totp_code('GEZDGNBVGY3TQOJQGEZDGNBVGY3TQOJQ', 1) === '287082');
$a->post('/admin/password/2fa/start');
preg_match('/secret=([A-Z2-7]+)/', $a->body, $m);
$secret = isset($m[1]) ? $m[1] : '';
check('کلید و QR راه‌اندازی دیده می‌شود', strlen($secret) === 32 && $a->has('otpauth://totp/'), $a->text());
$a->post('/admin/password/2fa/enable', ['code' => '000000']);
check('با کد اشتباه روشن نمی‌شود', $app->val("SELECT totp_secret FROM admins WHERE username='admin'") === null);
$now = (int)floor(time() / 30);
$a->post('/admin/password/2fa/enable', ['code' => totp_code($secret, $now)]);
preg_match_all('#<li><code>([^<]+)</code>#', $a->body, $rc);
check('روشن می‌شود و کدهای بازیابی یک بار نمایش داده می‌شوند', $app->val("SELECT totp_secret FROM admins WHERE username='admin'") === $secret && count($rc[1]) >= 5, $a->text());
$a->get('/admin/password');
check('کدهای بازیابی دوباره دیده نمی‌شوند', $rc[1] && !$a->has($rc[1][0]));
$x = $app->browser();
$x->login('admin', $adminPass);
check('پس از رمز درست، کد دوم خواسته می‌شود', $x->endsWith('/admin/login/code') && $x->has('کد تأیید'), $x->url);
$x->get('/admin/events');
check('بدون کد دوم، پنل باز نمی‌شود', $x->endsWith('/admin/login'), $x->url);
$x->login('admin', $adminPass);
$x->post('/admin/login/code', ['code' => totp_code($secret, $now)], '/admin/login/code');
check('کدی که یک بار استفاده شده دوباره کار نمی‌کند', $x->has('کد درست نیست'), $x->text());
$x->post('/admin/login/code', ['code' => totp_code($secret, $now + 1)], '/admin/login/code');
check('با کد درست وارد می‌شود', $x->endsWith('/admin/events'), $x->url);
$y = $app->browser();
$y->login('admin', $adminPass);
$y->post('/admin/login/code', ['code' => $rc[1][0]], '/admin/login/code');
check('با کد بازیابی وارد می‌شود', $y->endsWith('/admin/events'), $y->url);
$y = $app->browser();
$y->login('admin', $adminPass);
$y->post('/admin/login/code', ['code' => $rc[1][0]], '/admin/login/code');
check('هر کد بازیابی یک بار کار می‌کند', $y->has('کد درست نیست'));
for ($i = 0; $i < 9; $i++) {
    $y->post('/admin/login/code', ['code' => '11111' . $i], '/admin/login/code');
}
check('حدس زدن کد محدود است', $y->has('تعداد کدهای اشتباه'), $y->text());
$app->run('DELETE FROM rate_limits');
$a->post('/admin/password/2fa/disable', ['code' => 'x']);
check('خاموش کردن هم کد می‌خواهد', $app->val("SELECT totp_secret FROM admins WHERE username='admin'") === $secret);
touch($app->dir . '/map/data/reset-2fa.txt');
$y = $app->browser();
$y->login('admin', $adminPass);
check('راه نجات صاحب هاست با فایل', $y->endsWith('/admin/events') && $app->val("SELECT totp_secret FROM admins WHERE username='admin'") === null && !is_file($app->dir . '/map/data/reset-2fa.txt'), $y->url);

section('امنیت: دسترسی نصاب و محل مسابقه');
$a->post('/admin/events/create', ['name' => 'امن', 'positions_count' => 3, 'is_active' => 1, 'template' => 'quick']);
preg_match('#/events/(\d+)#', $a->url, $m);
$id = (int)$m[1];
$E = "/admin/events/$id";
$a->post("$E/teams/create-bulk", ['teams_text' => "یک\nدو"]);
$a->post("$E/tags/create-bulk", ['count' => 2, 'prefix' => 'ام', 'color_id' => (int)$app->val("SELECT MIN(id) FROM colors WHERE event_id=$id")]);
$app->run("UPDATE events SET only_placed_tags = 0 WHERE id=$id");
$tags = $app->rows("SELECT id, code FROM tags WHERE event_id=$id ORDER BY id");
$team = (int)$app->val("SELECT MIN(id) FROM teams WHERE event_id=$id");
$n = function () use ($app, $id) { return (int)$app->val("SELECT COUNT(*) FROM claims c INNER JOIN tags t ON t.id=c.tag_id WHERE t.event_id=$id"); };
$a->post('/admin/users/create', ['username' => 'nasb9', 'display_name' => 'n', 'role' => 'placer'], '/admin/users');
$app->db()->prepare('UPDATE admins SET password_hash=?, must_change_password=0 WHERE username=?')->execute([password_hash($adminPass, PASSWORD_DEFAULT), 'nasb9']);
$pl = $app->browser();
$pl->login('nasb9', $adminPass);
$pl->get("/admin/field/event/$id");
check('نصاب بدون رویداد انتخاب‌شده چیزی نمی‌بیند', $pl->status === 404 || !$pl->has('امن'), $pl->status);
$app->run("UPDATE admins SET all_events = 1 WHERE username='nasb9'");
$pl->get("/admin/field/event/$id");
check('نصابی که «همه رویدادها» دارد می‌بیند', $pl->status === 200 && $pl->has('امن'), $pl->status);

$set = ['name' => 'امن', 'positions_count' => 3, 'is_active' => 1, 'all_parts' => 1, 'form_end' => 1, 'geo_sent' => 1, 'geo_on' => 1, 'geo_lat' => '۳۵٫۶۸۹۲', 'geo_lng' => '51.3890', 'geo_radius' => '300',
    'intro_text' => 'سلام', 'footer_text' => 'پانویس', 'client_name' => 'مشتری', 'starts_date' => '', 'starts_time' => '', 'ends_date' => '۱۴۴۰/۰۱/۰۱', 'ends_time' => '10:00', 'require_team_pin' => 1];
$a->post("$E/settings/update", $set);
$ev = $app->rows("SELECT * FROM events WHERE id=$id")[0];
check('یک دکمه ذخیره همه بخش‌های تنظیمات را ذخیره می‌کند', $ev['intro_text'] === 'سلام' && $ev['client_name'] === 'مشتری' && (int)$ev['geo_radius'] === 300 && abs($ev['geo_lat'] - 35.6892) < 0.0001 && strpos($ev['ends_at'], '2061') === 0 && (int)$ev['require_team_pin'] === 1, $ev);
$a->post("$E/settings/update", array_merge($set, ['ends_date' => '۱۴۴۰/۲۰/۰۱', 'intro_text' => 'دوم']));
check('تاریخ نادرست گفته می‌شود و بقیه ذخیره می‌شوند', $a->has('بقیه تنظیمات ذخیره شد') && $app->val("SELECT intro_text FROM events WHERE id=$id") === 'دوم' && $app->val("SELECT ends_at FROM events WHERE id=$id") === $ev['ends_at'], $a->text());
$cut = $set;
unset($cut['form_end']);
$cut['name'] = 'ناقص';
$a->post("$E/settings/update", $cut);
check('فرم نیمه‌رسیده تنظیمات را پاک نمی‌کند', $app->val("SELECT name FROM events WHERE id=$id") === 'امن', $a->text());

$app->run("UPDATE events SET require_team_pin = 0 WHERE id=$id");
$x = $app->browser();
claim($x, $tags[0]['code'], $team);
check('بدون موقعیت مکانی ثبت نمی‌شود', $n() === 0 && $x->has('موقعیت مکانی'), $x->text());
claim($x, $tags[0]['code'], $team, ['geo' => '35.8000,51.3890,30']);
check('دور از محل ثبت نمی‌شود', $n() === 0 && $x->has('در محل مسابقه نیستید'), $x->text());
claim($x, $tags[0]['code'], $team, ['geo' => '35.6893,51.3891,30']);
check('در محل ثبت می‌شود', $n() === 1, $x->text());

section('امنیت: عکس، پشتیبان و آدرس');
$app->run("UPDATE events SET geo_radius = 0 WHERE id=$id");
$app->run("UPDATE tags SET photo_task = 'عکس' WHERE id={$tags[1]['id']}");
$app->run('DELETE FROM rate_limits');
$bad = tempnam(sys_get_temp_dir(), 'nfcbad');
file_put_contents($bad, 'not an image');
$x->get('/' . $tags[1]['code']);
for ($i = 0; $i < 8; $i++) {
    $x->post('/' . $tags[1]['code'], ['team_id' => $team, 'photo' => new CURLFile($bad, 'image/jpeg', 'a.jpg')], '/' . $tags[1]['code']);
}
unlink($bad);
check('فرستادن پشت‌سرهم عکس محدود است', (int)$app->val("SELECT COUNT(*) FROM rate_limits") > 0 && $n() === 1 && $x->has('دقیقه'), $x->text());
$a->post('/admin/backup', ['backup_password' => 'poshtiban-1405']);
$tmp = tempnam(sys_get_temp_dir(), 'nfczip');
file_put_contents($tmp, $a->body);
$z = new ZipArchive();
$ok = $z->open($tmp) === true;
$enc = 0;
$plain = 0;
for ($i = 0; $ok && $i < $z->numFiles; $i++) {
    $st = $z->statIndex($i);
    if ($st['name'] !== 'README.txt') {
        $st['encryption_method'] ? $enc++ : $plain++;
    }
}
if ($ok) {
    $z->close();
}
unlink($tmp);
check('پشتیبان با رمز، همه فایل‌ها را رمز می‌کند', $ok && $enc > 0 && $plain === 0, [$ok, $enc, $plain]);
$st = $app->val("SELECT start_token FROM events WHERE id=$id");
$x = $app->browser();
$x->keepCookies = false;
$x->get("/start/$st", ['Host: evil.example']);
check('هدر Host جعلی وارد صفحه‌های عمومی نمی‌شود', strpos($x->body, 'evil.example') === false, $x->status);
$app->run('DELETE FROM rate_limits');
