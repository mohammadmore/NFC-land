<?php
/**
 * تست سراسری سامانه: یک نصب موقت می‌سازد، آن را با سرور داخلی PHP اجرا می‌کند و همه مسیرهای اصلی را می‌آزماید.
 *
 *   php tests/run.php            روی SQLite
 *   php tests/run.php mysql      روی MySQL/MariaDB (دیتابیس موقت؛ مشخصات از متغیرهای NFC_TEST_DB_*)
 */
require __DIR__ . '/lib.php';

$mysql = null;
if (isset($argv[1]) && $argv[1] === 'mysql') {
    $env = function ($k, $d) { $v = getenv('NFC_TEST_DB_' . $k); return $v === false ? $d : $v; };
    // این دیتابیس در شروع تست پاک می‌شود؛ هرگز نام دیتابیس واقعی را ندهید
    $mysql = ['host' => $env('HOST', '127.0.0.1'), 'port' => (int)$env('PORT', 3306), 'user' => $env('USER', 'root'), 'pass' => $env('PASS', ''), 'name' => $env('NAME', 'nfc_test')];
    if (substr($mysql['name'], -5) !== '_test') {
        fwrite(STDERR, "NFC_TEST_DB_NAME must end with _test\n");
        exit(2);
    }
}

$app = new App($mysql);
register_shutdown_function(function () use ($app) { $app->cleanup(); });
$app->start();
$ADMIN_PASS = 'Studio!Test2026';

// ------------------------------------------------------------------
section('نصب تازه');
$jobs = [];
for ($i = 0; $i < 12; $i++) {
    $jobs[] = [$app->browser(), '/admin/login', []];
}
$st = post_all($jobs);
check('بازدید همزمان اول خطای سرور ندارد', max($st) < 500, $st);
check('فقط یک مدیر و یک رویداد نمونه ساخته می‌شود', (int)$app->val('SELECT COUNT(*) FROM admins') === 1 && (int)$app->val('SELECT COUNT(*) FROM events') === 1);
$first = $app->initialPassword();
$a = $app->browser();
$a->get('/admin/login');
check('رمز اولیه در صفحه ورود نمایش داده نمی‌شود', !$a->has($first) && !$a->has('admin1234'));
$a->login('admin', 'admin1234');
check('رمز عمومی قدیمی کار نمی‌کند', $a->endsWith('/admin/login'));
$a->login('admin', $first);
check('ورود با رمز اولیه به تغییر رمز می‌رود', $a->endsWith('/admin/password'), $a->url);
$a->post('/admin/password', ['current_password' => $first, 'new_password' => $ADMIN_PASS, 'confirm_password' => $ADMIN_PASS]);
check('رمز تغییر کرد', $a->endsWith('/admin/events'), $a->text());
check('فایل رمز اولیه پاک شد', !is_file($app->dir . '/map/data/initial-password.php'));

// ------------------------------------------------------------------
if (!$mysql) {
    check('نام فایل پایگاه‌داده نصب تازه قابل حدس نیست', (bool)preg_match('/database-[0-9a-f]{32}\.sqlite$/', $app->dbFile()), $app->dbFile());
}
section('ساخت رویداد، رنگ، تیم، تگ و محل');
$a->post('/admin/events/create', ['name' => 'رویداد "تست" & <b>', 'positions_count' => 3, 'is_active' => 1, 'show_result_to_scanner' => 1]);
preg_match('#/events/(\d+)#', $a->url, $m);
$eid = (int)$m[1];
$E = "/admin/events/$eid";
check('عنوان دوبار escape نمی‌شود', strpos($a->body, '&amp;amp;') === false && strpos($a->body, '&amp;quot;') === false);
check('رویداد جدید فقط به تگ نصب‌شده امتیاز می‌دهد', (int)$app->val("SELECT only_placed_tags FROM events WHERE id=$eid") === 1);
$a->post("$E/colors/create", ['name' => 'قرمز', 'hex' => '#ff0000', 'sort_order' => 1]);
$cid = (int)$app->val("SELECT MAX(id) FROM colors WHERE event_id=$eid");
$pts = ["colors[$cid][name]" => 'قرمز', "colors[$cid][hex]" => '#ff0000', "colors[$cid][sort_order]" => 1, "points[$cid][1]" => 10, "points[$cid][2]" => 5, "points[$cid][3]" => -2];
$a->post("$E/colors/update-points", $pts);
check('فرم ناقص (بریده‌شده) ذخیره نمی‌شود', (int)$app->val("SELECT SUM(points) FROM color_points WHERE color_id=$cid") === 0, $a->text());
$a->post("$E/colors/update-points", $pts + ['form_end' => 1]);
check('امتیازها ذخیره شد', (int)$app->val("SELECT SUM(points) FROM color_points WHERE color_id=$cid") === 13);
$a->post("$E/teams/create-bulk", ['teams_text' => "الف\nب\nج\nد\nالف"]);
check('تیم گروهی با گزارش تکراری', $a->has('۴ تیم') && $a->has('۱ نام تکراری'));
$a->post("$E/tags/create-bulk", ['count' => 6, 'prefix' => 'T', 'color_id' => $cid]);
$a->post("$E/tags/create-single", ['name' => 'بی‌رنگ']);
$a->post('/admin/venues/create', ['name' => 'هتل', 'for_event' => $eid]);
preg_match('#/venues/(\d+)#', $a->url, $m);
$vid = (int)$m[1];
$V = "/admin/venues/$vid";
$evil = "x'+(window.__pwn=1)+'";
$a->post("$V/floors/create", ['name' => 'همکف']);
$a->post("$V/floors/create", ['name' => $evil]);
$fl = array_column($app->rows("SELECT id FROM floors WHERE venue_id=$vid ORDER BY id"), 'id');
foreach ($fl as $f) {
    $a->post("$V/zones/create", ['floor_id' => $f, 'name' => "بخش $f"]);
}
$zn = array_column($app->rows("SELECT id FROM zones ORDER BY id"), 'id');
$tags = $app->rows("SELECT id, code, name FROM tags WHERE event_id=$eid ORDER BY id");
$teams = array_column($app->rows("SELECT id FROM teams WHERE event_id=$eid ORDER BY id"), 'id');
$a->get($V);
check('هیچ اسکریپت یا رویداد inline در صفحه نیست', !preg_match('/\son[a-z]+\s*=\s*["\']/i', $a->body) && !preg_match('/<script(?![^>]*\bsrc=)/i', $a->body));
check('CSP اسکریپت خارجی و inline را می‌بندد', strpos($a->responseHeaders['content-security-policy'], "script-src 'self'") !== false);

// ------------------------------------------------------------------
section('نصب، تأیید و عکس‌ها');
$place = function ($tag, $fields, $files = []) use ($a) {
    foreach ($files as $k => $f) {
        $fields[$k] = new CURLFile($f, 'image/jpeg', 'photo.jpg');
    }
    return $a->post("/admin/field/tag/{$tag['id']}/place", $fields);
};
$place($tags[0], ['spot_id' => 'new', 'zone_id' => $zn[0], 'spot_name' => 'کنار در'], ['photo_near' => phone_jpeg(1200, 600)]);
$spot = (int)$app->val("SELECT spot_id FROM tags WHERE id={$tags[0]['id']}");
check('نصب با عکس', $spot > 0 && $a->has('نصب شد'), $a->text());
$photo = $app->val("SELECT photo_near FROM spots WHERE id=$spot");
$file = glob($app->dir . '/map/data/photos/' . $photo)[0];
$raw = file_get_contents($file);
check('مختصات و EXIF از عکس پاک شد', strpos($raw, 'GPSSECRET') === false && strpos($raw, 'Exif') === false);
$sz = getimagesize($file);
$im = imagecreatefromjpeg($file);
$top = imagecolorsforindex($im, imagecolorat($im, (int)($sz[0] / 2), 20));
check('عکس چرخیده گوشی صاف ذخیره شد', $sz[1] > $sz[0] && $top['red'] > 200 && $top['blue'] < 80, [$sz, $top]);
$a->get("/admin/photo/$spot/near/thumb");
check('تصویر کوچک برای کادر باز می‌شود', $a->status === 200 && strpos($a->responseHeaders['content-type'], 'image/') === 0);
$anon = $app->browser()->get("/admin/photo/$spot/near");
check('عکس بدون ورود دیده نمی‌شود', strpos(isset($anon->responseHeaders['content-type']) ? $anon->responseHeaders['content-type'] : '', 'image/') !== 0);
$a->post("/admin/field/tag/{$tags[0]['id']}/verify");
check('تأیید', $app->val("SELECT status FROM tags WHERE id={$tags[0]['id']}") === 'verified');
$place($tags[1], ['spot_id' => $spot, 'zone_id' => $zn[0]]);
check('دو تگ در یک نقطه نصب نمی‌شود', !$app->val("SELECT spot_id FROM tags WHERE id={$tags[1]['id']}"), $a->text());
$place($tags[1], ['spot_id' => 'new', 'zone_id' => $zn[0], 'spot_name' => 'پشت ستون']);

// گم‌شده ← نقطه‌اش به تگ دیگر داده شد ← تأیید تگ قبلی نباید دو تگ فعال در یک نقطه بسازد
$spot2 = (int)$app->val("SELECT spot_id FROM tags WHERE id={$tags[1]['id']}");
$a->post("/admin/field/tag/{$tags[1]['id']}/missing");
$place($tags[2], ['spot_id' => $spot2, 'zone_id' => $zn[0]]);
$a->post("/admin/field/tag/{$tags[1]['id']}/verify");
check('تأیید تگ قبلی نقطه‌ای که پر شده رد می‌شود',
    (int)$app->val("SELECT COUNT(*) FROM tags WHERE spot_id=$spot2 AND status IN ('placed','verified')") === 1 && $app->val("SELECT status FROM tags WHERE id={$tags[1]['id']}") === 'missing', $a->text());
$a->post("/admin/field/tag/{$tags[1]['id']}/unassign");
check('تگ گم‌شده به آماده نصب برمی‌گردد', $app->val("SELECT status FROM tags WHERE id={$tags[1]['id']}") === 'new');

$old = $tags[2]['code'];
$a->post("/admin/field/tag/{$tags[2]['id']}/verify");
$a->post("/admin/field/tag/{$tags[2]['id']}/replace-code");
$tags[2] = $app->rows("SELECT id, code, name, status FROM tags WHERE id={$tags[2]['id']}")[0];
check('تعویض کد: کد قبلی باطل و تأیید قبلی برداشته می‌شود', $app->browser()->get("/$old")->status === 404 && $tags[2]['status'] === 'placed', $tags[2]);

$a->post("/admin/field/tag/{$tags[3]['id']}/place", ['spot_id' => 'new', 'zone_id' => 999999, 'spot_name' => 'z', 'return' => 'x'], '/admin/password', ['X-Requested-With: fetch']);
$j = json_decode($a->body, true);
check('فرم نصب پاسخ JSON برای انتقال می‌گیرد', isset($j['redirect']), $a->body);
$a->get($j['redirect'] = preg_replace('#^/map#', '', $j['redirect']));
check('خطای فرم نصب گم نمی‌شود', preg_match('/alert alert-(error|warning)/', $a->body) === 1);
$a->post("/admin/field/tag/{$tags[3]['id']}/place", ['csrf_token' => 'bad', 'spot_id' => 'new'], null, ['X-Requested-With: fetch']);
$j = json_decode($a->body, true);
check('فرم منقضی JSON توکن تازه می‌دهد', $a->status === 403 && !empty($j['csrf']) && !empty($j['error']), $a->body);

// ------------------------------------------------------------------
section('ثبت تیم‌ها');
$A = $tags[0]['code'];
$phones = [];
$want = ['اولین', 'دومین', 'سومین'];
for ($i = 0; $i < 3; $i++) {
    $phones[$i] = $app->browser();
    claim($phones[$i], $A, $teams[$i]);
    check("ثبت رتبه " . ($i + 1), $phones[$i]->has('ثبت شد'), $phones[$i]->text());
}
$open = $tags[2]['code'];
$full = claim($app->browser(), $A, $teams[3], [], $open);
check('ظرفیت پر', $full->has('۳ تیم دیگر') && (int)$app->val("SELECT COUNT(*) FROM claims WHERE tag_id={$tags[0]['id']}") === 3, $full->text());
$dup = claim($app->browser(), $A, $teams[0], [], $open);
check('ثبت دوباره همان تیم پیام درست دارد (نه «تیم دیگر»)', $dup->has('قبلاً توسط تیم شما'), $dup->text());
$nw = claim($app->browser(), $tags[4]['code'], $teams[0]);
check('تگ نصب‌نشده امتیاز نمی‌دهد', (int)$app->val("SELECT COUNT(*) FROM claims WHERE tag_id={$tags[4]['id']}") === 0 && $nw->has('هنوز برای مسابقه فعال نشده'), $nw->text());
foreach (['collected', 'missing'] as $s) {
    $app->run("UPDATE tags SET status='$s' WHERE id={$tags[2]['id']}");
    claim($app->browser(), $tags[2]['code'], $teams[0]);
    check("تگ $s امتیاز نمی‌دهد", (int)$app->val("SELECT COUNT(*) FROM claims WHERE tag_id={$tags[2]['id']}") === 0);
}
$app->run("UPDATE tags SET status='placed' WHERE id={$tags[2]['id']}");
$nc = $app->browser();
$tok = $nc->token('/' . $tags[2]['code']);
$nc->keepCookies = false;
$nc->post('/' . $tags[2]['code'], ['team_id' => $teams[0], 'csrf_token' => $tok], null);
check('بدون کوکی پیام روشن داده می‌شود', $nc->status === 403 && $nc->has('کوکی'), $nc->text());
$ex = $app->browser();
$ex->get('/' . $tags[2]['code']);
$ex->post('/' . $tags[2]['code'], ['team_id' => $teams[0], 'csrf_token' => 'old'], null);
check('فرم منقضی به صفحه تگ برمی‌گردد', $ex->status === 200 && $ex->has('دوباره تیم خود را انتخاب'), $ex->text());
$ex->post('/' . $tags[2]['code'], ['team_id[]' => $teams[0]], '/' . $tags[2]['code']);
check('پارامتر آرایه‌ای خطای سرور نمی‌دهد', $ex->status === 200, $ex->status);
$arr = $app->browser()->post('/admin/login', ['username[]' => 'admin', 'password[]' => 'x'], '/admin/login');
check('ورود با پارامتر آرایه‌ای خطای سرور نمی‌دهد', $arr->status < 500, $arr->status);

$app->run("UPDATE events SET lock_device_team=1 WHERE id=$eid");
$ph = $app->browser();
claim($ph, $tags[2]['code'], $teams[0]);
$app->run("UPDATE tags SET status='placed' WHERE id={$tags[3]['id']}");
claim($ph, $tags[3]['code'], $teams[1]);
check('قفل گوشی: ثبت برای تیم دیگر رد می‌شود', $ph->has('فقط برای همان تیم') && (int)$app->val("SELECT COUNT(*) FROM claims WHERE tag_id={$tags[3]['id']}") === 0, $ph->text());
$app->run("UPDATE events SET lock_device_team=0, require_team_pin=1 WHERE id=$eid");
$pin = $app->val("SELECT pin FROM teams WHERE id={$teams[1]}");
$p2 = $app->browser();
claim($p2, $tags[3]['code'], $teams[1]);
check('رمز تیم: بدون رمز رد', $p2->has('را وارد کنید') && (int)$app->val("SELECT COUNT(*) FROM claims WHERE tag_id={$tags[3]['id']}") === 0, $p2->text());
claim($p2, $tags[3]['code'], $teams[1], ['team_pin' => $pin === '000000' ? '111111' : '000000']);
check('رمز تیم: رمز غلط رد', $p2->has('اشتباه است'), $p2->text());
$faPin = strtr($pin, array_combine(range(0, 9), ['۰', '۱', '۲', '۳', '۴', '۵', '۶', '۷', '۸', '۹']));
claim($p2, $tags[3]['code'], $teams[1], ['team_pin' => $faPin]);
check('رمز تیم: رمز درست (با رقم فارسی) پذیرفته', $p2->has('ثبت شد'), $p2->text());
$app->run("DELETE FROM claims WHERE tag_id={$tags[3]['id']}");
claim($p2, $tags[3]['code'], $teams[1]);
check('رمز تیم: بار دوم پرسیده نمی‌شود', $p2->has('ثبت شد'), $p2->text());
claim($p2, $tags[3]['code'], $teams[2], [], $open);
check('رمز تیم: ثبت برای تیم دیگر بدون رمز آن رد', $p2->has('را وارد کنید'), $p2->text());
$app->run("DELETE FROM claims WHERE tag_id={$tags[3]['id']}");
$a->post("$E/teams/{$teams[1]}/new-pin");
claim($p2, $tags[3]['code'], $teams[1]);
check('رمز جدید، گوشی‌های قبلی را از کار می‌اندازد', (int)$app->val("SELECT COUNT(*) FROM claims WHERE tag_id={$tags[3]['id']}") === 0, $p2->text());
$app->run("UPDATE events SET require_team_pin=0 WHERE id=$eid");

// ------------------------------------------------------------------
section('محدودیت‌های نرخ');
$bad = $app->browser();
for ($i = 0; $i < 62; $i++) {
    $bad->get('/' . substr(str_repeat("Zz$i", 22), 0, 22));
}
check('کد نامعتبر زیاد ۴۲۹ می‌گیرد', $bad->status === 429, $bad->status);
$other = claim($app->browser(), $tags[3]['code'], $teams[2]);
check('همان لحظه تگ معتبر از همان شبکه باز و ثبت می‌شود', $other->has('ثبت شد'), $other->text());

// ------------------------------------------------------------------
section('همزمانی');
$a->post('/admin/events/create', ['name' => 'رقابت', 'positions_count' => 10, 'is_active' => 1]);
preg_match('#/events/(\d+)#', $a->url, $m);
$rid = (int)$m[1];
$a->post("/admin/events/$rid/teams/create-bulk", ['teams_text' => implode("\n", array_map(function ($i) { return "تیم $i"; }, range(1, 30)))]);
$a->post("/admin/events/$rid/tags/create-bulk", ['count' => 5, 'prefix' => 'R']);
$rt = $app->rows("SELECT id, code FROM tags WHERE event_id=$rid ORDER BY id");
$rteams = array_column($app->rows("SELECT id FROM teams WHERE event_id=$rid"), 'id');
$jobs = [];
foreach ($rteams as $t) {
    $b = $app->browser();
    $jobs[] = [$b, '/' . $rt[0]['code'], ['team_id' => $t, 'csrf_token' => $b->token('/' . $rt[0]['code'])]];
}
$st = post_all($jobs);
$ranks = array_map('intval', array_column($app->rows("SELECT `rank` FROM claims WHERE tag_id={$rt[0]['id']} ORDER BY `rank`"), 'rank'));
check('۳۰ تیم همزمان: دقیقاً ۱۰ رتبه پیوسته و بدون خطای سرور', $ranks === range(1, 10) && max($st) < 500, [$ranks, array_count_values($st)]);
foreach ([1, 2, 3, 4] as $k) {
    $jobs = [];
    foreach (array_slice($rteams, 0, 10) as $t) {
        $b = $app->browser();
        $jobs[] = [$b, '/' . $rt[$k]['code'], ['team_id' => $t, 'csrf_token' => $b->token('/' . $rt[$k]['code'])]];
    }
    post_all($jobs);
}
$cl = array_column($app->rows("SELECT cl.id FROM claims cl JOIN tags t ON t.id=cl.tag_id WHERE t.event_id=$rid"), 'id');
check('۵۰ ثبت ساخته شد', count($cl) === 50, count($cl));
$tok = $a->token('/admin/password');
$jobs = [];
foreach (array_slice($cl, 0, 40) as $c) {
    $b = $app->browser();
    $b->cookies = $a->cookies;
    $jobs[] = [$b, "/admin/events/$rid/claims/$c/delete", ['csrf_token' => $tok]];
}
$st = post_all($jobs);
$left = (int)$app->val("SELECT COUNT(*) FROM claims cl JOIN tags t ON t.id=cl.tag_id WHERE t.event_id=$rid");
$holes = $app->rows("SELECT cl.tag_id, COUNT(*) n, MAX(cl.`rank`) m FROM claims cl JOIN tags t ON t.id=cl.tag_id WHERE t.event_id=$rid GROUP BY cl.tag_id HAVING COUNT(*) <> MAX(cl.`rank`)");
check('۴۰ حذف همزمان: همه انجام شد، رتبه‌ها پیوسته ماند', $left === 10 && !$holes && max($st) < 500, [$left, $holes, array_count_values($st)]);

// ------------------------------------------------------------------
section('پشتیبان و بازگردانی');
$before = $app->rows("SELECT tag_id, team_id, `rank`, created_at FROM claims WHERE tag_id IN (SELECT id FROM tags WHERE event_id=$rid) ORDER BY tag_id, `rank`");
$a->post("/admin/events/$rid/reset-claims");
check('پاکسازی ثبت‌ها', (int)$app->val("SELECT COUNT(*) FROM claims WHERE tag_id IN (SELECT id FROM tags WHERE event_id=$rid)") === 0);
$bid = $app->val("SELECT MAX(id) FROM claim_backups WHERE event_id=$rid");
$a->post("/admin/events/$rid/backups/$bid/restore");
check('بازگردانی دقیقاً همان ثبت‌ها را برمی‌گرداند', $before == $app->rows("SELECT tag_id, team_id, `rank`, created_at FROM claims WHERE tag_id IN (SELECT id FROM tags WHERE event_id=$rid) ORDER BY tag_id, `rank`"), $a->text());
$a->post('/admin/backup', []);
$tmp = tempnam(sys_get_temp_dir(), 'nfcbk');
file_put_contents($tmp, $a->body);
$zip = new ZipArchive();
$ok = $zip->open($tmp) === true;
$names = [];
$dbCopy = null;
for ($i = 0; $ok && $i < $zip->numFiles; $i++) {
    $names[] = $zip->getNameIndex($i);
    if (substr(end($names), -7) === '.sqlite') {
        $dbCopy = $tmp . '.sqlite';
        file_put_contents($dbCopy, $zip->getFromIndex($i));
    }
}
check('پشتیبان عکس‌ها را هم دارد', (bool)preg_grep('#^data/photos/.+#', $names), array_slice($names, 0, 8));
if ($mysql) {
    check('پشتیبان MySQL می‌گوید پایگاه‌داده جداست', $dbCopy === null && strpos($zip->getFromName('README.txt'), 'MySQL') !== false);
} else {
    $bk = new PDO('sqlite:' . $dbCopy);
    check('پایگاه‌داده داخل پشتیبان سالم است', $bk->query('PRAGMA integrity_check')->fetchColumn() === 'ok' && (int)$bk->query('SELECT COUNT(*) FROM events')->fetchColumn() === (int)$app->val('SELECT COUNT(*) FROM events'));
    $bk = null;
    unlink($dbCopy);
}
unlink($tmp);
check('فایل موقت پشتیبان روی سرور نمی‌ماند', !glob($app->dir . '/map/data/backup*'));

// ------------------------------------------------------------------
section('ذخیره گروهی بیش از ۵۰۰ تگ');
for ($i = 0; $i < 13; $i++) {
    $a->post("/admin/events/$rid/tags/create-bulk", ['count' => 50, 'prefix' => 'B' . $i]);
}
$rows = [];
foreach ($app->rows("SELECT id FROM tags WHERE event_id=$rid ORDER BY id") as $i => $r) {
    $rows[$r['id']] = ['name' => "جدید $i", 'color_id' => ''];
}
$a->post("/admin/events/$rid/tags/update-bulk", ['rows_json' => json_encode($rows)]);
check(count($rows) . ' تگ یکجا ذخیره شد', (int)$app->val("SELECT COUNT(*) FROM tags WHERE event_id=$rid AND name LIKE 'جدید%'") === count($rows), $a->text());

// ------------------------------------------------------------------
section('تغییر محل برگزاری');
$a->post('/admin/venues/create', ['name' => 'سالن']);
preg_match('#/venues/(\d+)#', $a->url, $m);
$vid2 = (int)$m[1];
$placer = null;
$a->post('/admin/users/create', ['username' => 'placer1', 'display_name' => 'نصاب', 'role' => 'placer']);
preg_match('/رمز موقت: (\S+)/u', html_entity_decode($a->body), $m);
$temp = $m[1];
$puid = (int)$app->val("SELECT id FROM admins WHERE username='placer1'");
$a->post("/admin/field/event/$eid/team/save", ['user_id' => $puid, 'floors[]' => $fl[0]]);
check('تقسیم کار ذخیره شد', (int)$app->val("SELECT COUNT(*) FROM event_assignments WHERE event_id=$eid") === 1);
$set = ['name' => 'رویداد', 'positions_count' => 5, 'is_active' => 1, 'show_result_to_scanner' => 1, 'public_board' => 1, 'require_team_pin' => 1, 'venue_id' => $vid2];
$n = (int)$app->val("SELECT COUNT(*) FROM tags WHERE event_id=$eid AND spot_id IS NOT NULL");
$a->post("$E/settings/update", $set + ['logo' => new CURLFile(png_file(), 'image/png', 'l.png')]);
check('تگ‌ها و تقسیم کار از محل قبلی جدا شد و در تاریخچه ثبت شد',
    $n > 0 && (int)$app->val("SELECT COUNT(*) FROM tags WHERE event_id=$eid AND spot_id IS NOT NULL") === 0
    && (int)$app->val("SELECT COUNT(*) FROM event_assignments WHERE event_id=$eid") === 0
    && (int)$app->val("SELECT COUNT(*) FROM tag_log WHERE event_id=$eid AND action='reset'") >= $n, $a->text());
check('ثبت‌های تیم‌ها با تغییر محل حفظ می‌شود', (int)$app->val("SELECT COUNT(*) FROM claims WHERE tag_id={$tags[0]['id']}") === 3);
check('ردیف امتیاز برای جایگاه‌های جدید', (int)$app->val("SELECT COUNT(*) FROM color_points WHERE color_id=$cid") === 5);
$a->post("$E/settings/update", $set + ['logo' => new CURLFile(__FILE__, 'image/png', 'x.png')]);
check('فایل غیرتصویری به‌عنوان لوگو رد می‌شود', preg_match('/alert alert-warning/', $a->body) === 1);

// ------------------------------------------------------------------
section('خروجی CSV');
$app->run("UPDATE teams SET name='=HYPERLINK(1)' WHERE id={$teams[3]}");
$a->get("$E/export/leaderboard");
$csv = $a->body;
check('فرمول در نام تیم خنثی می‌شود و عددها خام می‌مانند', strpos($csv, "'=HYPERLINK") !== false && !preg_match('/(^|,)"?\'-?\d/m', $csv), $csv);
check('نام فایل فارسی استاندارد', strpos($a->responseHeaders['content-disposition'], "filename*=UTF-8''") !== false);
$a->get("$E/export/tags");
check('لینک تگ در خروجی', strpos($a->body, $tags[0]['code']) !== false);
$a->get("$E/export/teams");
check('خروجی رمز تیم‌ها', strpos($a->body, $app->val("SELECT pin FROM teams WHERE id={$teams[0]}")) !== false);

// ------------------------------------------------------------------
section('همه صفحه‌ها باز می‌شوند');
$app->run("UPDATE events SET venue_id=$vid WHERE id=$eid");
foreach (['colors' => 'colors/update-points', 'teams' => 'teams/update-bulk', 'tags' => 'tags/update-bulk'] as $t => $act) {
    $a->get("$E?tab=$t");
    $ok = preg_match('#<form [^>]*' . $act . '".*?(<button type="submit"[^>]*>)#s', $a->body, $m) && strpos($m[1], 'formaction') === false;
    check("Enter در جدول $t دکمه حذف را فعال نمی‌کند", $ok, isset($m[1]) ? $m[1] : '');
}
$pages = ['/admin/health', '/admin/events', '/admin/venues', $V, "$V/floors/{$fl[0]}/plan", "$V/floors/{$fl[1]}/plan?mode=sketch", '/admin/users', '/admin/field', "/admin/field/event/$eid", "/admin/field/event/$eid/team", "/admin/field/event/$eid/print",
    "/admin/field/tag/{$tags[0]['id']}", "/$A", "/$A?as=player", "$E/tags/print", "$E/export/claims", "$E/teams/{$teams[0]}/claims-json"];
foreach (['settings', 'colors', 'teams', 'tags', 'leaderboard', 'export'] as $t) {
    $pages[] = "$E?tab=$t";
}
foreach (['all', 'mine', 'todo-install', 'todo-verify', 'todo-collect', 'missing', 'stale'] as $f) {
    $pages[] = "/admin/field/event/$eid?filter=$f";
}
$broken = [];
foreach ($pages as $p) {
    $a->get($p);
    if ($a->status !== 200 || preg_match('/(Warning|Notice|Deprecated|Fatal error)<\/b>:/', $a->body)) {
        $broken[$p] = $a->status;
    }
}
check(count($pages) . ' صفحه', !$broken, $broken);
foreach (["$E/garbage" => 404, '/admin/garbage' => 404, '/admin/events/999999' => 404, '/zzz' => 404] as $p => $code) {
    $a->get($p);
    check("$p → $code", $a->status === $code, $a->status);
}
$board = $app->val("SELECT board_token FROM events WHERE id=$eid");
$pub = $app->browser()->get("/board/$board/data");
check('لیدربورد عمومی', json_decode($pub->body, true)['success'] === true);

(function () use ($app, $a) { require __DIR__ . '/features.php'; })();
(function () use ($app, $a, $ADMIN_PASS) { $adminPass = $ADMIN_PASS; require __DIR__ . '/security.php'; })();

// ------------------------------------------------------------------
section('ورود، نشست و خروج');
$p = $app->browser();
$p->login('placer1', $temp);
$p->post('/admin/password', ['current_password' => $temp, 'new_password' => 'Nassab-2026-a', 'confirm_password' => 'Nassab-2026-a']);
$p->get('/admin/users');
check('نصاب به بخش کاربران دسترسی ندارد', !$p->endsWith('/admin/users') || $p->status !== 200, $p->url);
$p->post("$E/reset-claims");
check('نصاب نمی‌تواند ثبت‌ها را پاک کند', (int)$app->val("SELECT COUNT(*) FROM claims WHERE tag_id={$tags[0]['id']}") === 3);
$p2 = $app->browser();
$p2->login('placer1', 'Nassab-2026-a');
$p2->post('/admin/password', ['current_password' => 'Nassab-2026-a', 'new_password' => 'Nassab-2026-b', 'confirm_password' => 'Nassab-2026-b']);
$p->get('/admin/field');
check('تغییر رمز، نشست‌های دیگر همان کاربر را می‌بندد', $p->endsWith('/admin/login'), $p->url);
$p2->get('/admin/field');
check('نشست فعلی باز می‌ماند', $p2->endsWith('/admin/field'), $p2->url);
$a->post("/admin/users/$puid/reset-password");
$p2->get('/admin/field');
check('بازنشانی رمز توسط مدیر، نشست کاربر را می‌بندد', $p2->endsWith('/admin/login'), $p2->url);
$a->get('/admin/logout');
$a->get('/admin/events');
check('خروج با لینک GET انجام نمی‌شود', $a->endsWith('/admin/events'), $a->url);
$b = $app->browser();
$b->post('/admin/events/create', ['name' => 'هک'], '/admin/login');
check('بدون ورود رویدادی ساخته نمی‌شود', (int)$app->val("SELECT COUNT(*) FROM events WHERE name='هک'") === 0);
$cr = $app->browser();
$cr->cookies = $a->cookies;
$cr->post('/admin/events/create', ['name' => 'جعل', 'csrf_token' => 'x'], null);
check('بدون توکن CSRF رویدادی ساخته نمی‌شود', (int)$app->val("SELECT COUNT(*) FROM events WHERE name='جعل'") === 0 && $cr->status === 403, $cr->status);
$at = $app->browser();
for ($i = 0; $i < 6; $i++) {
    $at->login('admin', 'wrong');
}
$at->login('admin', $ADMIN_PASS);
check('بعد از ۵ رمز غلط، حتی رمز درست از دستگاه ناشناس پذیرفته نمی‌شود', $at->endsWith('/admin/login'));
$a->post('/admin/logout', []);
$a->get('/admin/events');
check('خروج با دکمه', $a->endsWith('/admin/login'), $a->url);
$a->login('admin', $ADMIN_PASS);
check('مدیر واقعی از دستگاه آشنا با حمله دیگران قفل نمی‌شود', $a->endsWith('/admin/events'), $a->url);

// ------------------------------------------------------------------
if (!$mysql) {
    section('ارتقای نصب‌های قدیمی');
    $app->stop();
    $db = $app->db();
    $db->exec("UPDATE app_meta SET value='1' WHERE name='schema_version'");
    $db->prepare('UPDATE admins SET password_hash=?, must_change_password=0 WHERE username=?')->execute([password_hash('admin1234', PASSWORD_DEFAULT), 'admin']);
    $events = (int)$app->val('SELECT COUNT(*) FROM events');
    $db->exec('DELETE FROM rate_limits'); // تلاش‌های ناموفق بخش قبل
    $app->pdo = null;
    $db = null;
    $app->start();
    $x = $app->browser();
    $x->login('admin', 'admin1234');
    check('نصب قدیمی با رمز عمومی دیگر با آن باز نمی‌شود', $x->endsWith('/admin/login'), $x->url);
    $x = $app->browser();
    $x->login('admin', $app->initialPassword());
    check('با رمز تصادفی فایل باز می‌شود', $x->endsWith('/admin/password'), $x->url);
    $x->post('/admin/password', ['current_password' => $app->initialPassword(), 'new_password' => $ADMIN_PASS, 'confirm_password' => $ADMIN_PASS]);
    check('اطلاعات حفظ شد', (int)$app->val('SELECT COUNT(*) FROM events') === $events);

    // حذف همه رویدادها نباید رویداد نمونه را برگرداند
    $app->run('DELETE FROM events');
    $app->run("UPDATE app_meta SET value='1' WHERE name='schema_version'");
    $app->browser()->get('/admin/login');
    check('رویداد نمونه پس از حذف برنمی‌گردد', (int)$app->val('SELECT COUNT(*) FROM events') === 0);

    section('سقف حجم آپلود');
    $app->stop();
    $app->start(['post_max_size' => '1M', 'upload_max_filesize' => '1M']);
    $x->base = $app->base;
    $big = tempnam(sys_get_temp_dir(), 'nfcbig');
    file_put_contents($big, str_repeat('x', 2 * 1024 * 1024));
    $x->post('/admin/venues/create', ['f' => new CURLFile($big)]);
    unlink($big);
    check('فایل بزرگ‌تر از سقف سرور پیام حجم می‌گیرد، نه «فرم منقضی»', $x->status === 413 && $x->has('حجم'), [$x->status, $x->text()]);
}

// ------------------------------------------------------------------
section('راهنمای هاست');
$h = $app->browser()->get('/');
check('آدرس اصلی به صفحه ورود می‌رود', $h->endsWith('/admin/login'), $h->url);
$h->get('/admin/health');
check('بررسی هاست بدون ورود دیده نمی‌شود', $h->endsWith('/admin/login'), $h->url);
$cfg = $app->dir . '/map/inc/config.php';
$good = file_get_contents($cfg);
$fresh = str_replace(["'DB_DRIVER', 'sqlite'", "'DB_PASS', '"], ["'DB_DRIVER', 'mysql'", "'DB_PASS', 'wrong"], $good);
$fresh = preg_replace("/'DB_PORT', \\d+/", "'DB_PORT', 1", $fresh);
file_put_contents($cfg, $fresh);
sleep(3); // opcache
$h->get('/admin/login');
check('خطای دیتابیس راهنمای قابل فهم می‌دهد و رمز را لو نمی‌دهد', $h->status === 503 && $h->has('MySQL Databases') && !$h->has('wrong'), $h->text());
file_put_contents($cfg, $good);
sleep(3);
$h->get('/admin/login');
check('پس از اصلاح، برنامه باز می‌شود', $h->status === 200, $h->status);

// ------------------------------------------------------------------
section('هشدار تگ مشکوک');
if (!defined('APP_INIT')) {
    define('APP_INIT', true);
}
require_once dirname(__DIR__) . '/map/inc/field.php';
$ago = function ($min) { return gmdate('Y-m-d H:i:s', time() - $min * 60); };
$tg = function ($id) use ($ago) { return ['id' => $id, 'status' => 'placed', 'zone_id' => 1, 'placed_at' => $ago(300), 'verified_at' => null]; };
$list = [$tg(1), $tg(2), $tg(3)];
check('تگ بی‌فعالیت با دو ثبت تازه در همان بخش مشکوک است', field_stale_tags($list, [2 => [$ago(50)], 3 => [$ago(40)]], 4) === [1 => true]);
$st = field_stale_tags($list, [1 => [$ago(45)], 2 => [$ago(100)], 3 => [$ago(90)]], 4);
check('ثبت‌های قدیمی‌تر از آخرین فعالیت تگ هشدار نمی‌سازد', !isset($st[1]), $st);
check('تگ پرشده مشکوک نیست', field_stale_tags([$tg(1), $tg(2)], [1 => [$ago(200)], 2 => [$ago(50), $ago(40)]], 1) === []);

// ------------------------------------------------------------------
section('انتقال به HTTPS');
$raw = function () use ($app) {
    $b = $app->browser();
    $ch = $b->handle('GET', $app->base . '/admin/login', null, []);
    $b->absorb($ch, curl_exec($ch));
    return isset($b->responseHeaders['location']) ? $b->responseHeaders['location'] : '';
};
check('پیش از اولین ورود با HTTPS، انتقالی نیست', $raw() === '');
$app->run('DELETE FROM rate_limits');
$s = $app->browser();
$s->headers = ['X-Forwarded-Proto: https'];
$s->get('/admin/login');
$tk = preg_match('/name="csrf_token" value="([0-9a-f]+)"/', $s->body, $m) ? $m[1] : '';
$ch = $s->handle('POST', $app->base . '/admin/login', ['username' => 'admin', 'password' => $ADMIN_PASS, 'csrf_token' => $tk], []);
$s->absorb($ch, curl_exec($ch));
$s->get('/admin/login');
check('پس از ورود با HTTPS، HSTS فرستاده می‌شود', isset($s->responseHeaders['strict-transport-security']));
check('پس از ورود با HTTPS، بازدید HTTP منتقل می‌شود', strpos($raw(), 'https://127.0.0.1') === 0, $raw());

$log = is_file($app->dir . '/server.log') ? file_get_contents($app->dir . '/server.log') : '';
// سرور داخلی PHP خودش رد شدن فایل بزرگ در تست بالا را گزارش می‌کند
$log = preg_replace('/^.*POST Content-Length of .* exceeds the limit.*$/m', '', $log);
preg_match_all('/PHP (Warning|Notice|Deprecated|Fatal error|Parse error).*/', $log, $m);
section('گزارش خطای PHP');
check('هیچ هشدار یا خطای PHP در لاگ نیست', !$m[0], array_slice(array_unique($m[0]), 0, 8));

$r = $GLOBALS['results'];
echo "\n" . $r['ok'] . ' passed, ' . count($r['fail']) . " failed\n";
exit($r['fail'] ? 1 : 0);
