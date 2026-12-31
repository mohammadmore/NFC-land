<?php
/**
 * تست امکانات: زمان‌بندی، بازی، صفحه تیم، روز مسابقه، نقش‌ها، مشتری، الگو، گزارش و کار بدون اینترنت.
 * از run.php فراخوانی می‌شود ($app و مدیر واردشده $a آماده‌اند).
 */
section('امکانات: ساخت از الگو و آماده‌سازی');
$a->post('/admin/events/create', ['name' => 'جشنواره', 'positions_count' => 2, 'is_active' => 1, 'show_result_to_scanner' => 1, 'client_name' => 'شرکت الف', 'template' => 'quick']);
preg_match('#/events/(\d+)#', $a->url, $m);
$fid = (int)$m[1];
$F = "/admin/events/$fid";
check('الگوی آماده رنگ و امتیاز می‌سازد', (int)$app->val("SELECT COUNT(*) FROM colors WHERE event_id=$fid") === 3 && (int)$app->val("SELECT positions_count FROM events WHERE id=$fid") === 4);
check('صفحه آماده‌سازی باز می‌شود و کارهای مانده را می‌گوید', $a->has('کار لازم مانده است') && $a->has('شرکت الف'), $a->url);
$fc = (int)$app->val("SELECT MIN(id) FROM colors WHERE event_id=$fid");
$a->post("$F/teams/create-bulk", ['teams_text' => "عقاب\nشاهین\nباز\nقوش\nهما"]);
$a->post("$F/tags/create-bulk", ['count' => 3, 'prefix' => 'ت', 'color_id' => $fc]);
$tg = $app->rows("SELECT id, code, name FROM tags WHERE event_id=$fid ORDER BY id");
$tm = $app->rows("SELECT id, name FROM teams WHERE event_id=$fid ORDER BY id");
check('تیم و تگ ساخته شد', count($tg) === 3 && count($tm) === 5, [count($tg), count($tm)]);
$app->run("UPDATE events SET venue_id = NULL, only_placed_tags = 0 WHERE id=$fid");
$start = '/start/' . $app->val("SELECT start_token FROM events WHERE id=$fid");
$T = function ($i) use ($tm) { return (int)$tm[$i]['id']; };
$claims = function ($w = '1=1') use ($app, $fid) { return (int)$app->val("SELECT COUNT(*) FROM claims cl INNER JOIN tags t ON t.id=cl.tag_id WHERE t.event_id=$fid AND $w"); };

// ------------------------------------------------------------------
section('امکانات: زمان شروع و پایان');
$a->post("$F/schedule/update", ['starts_date' => '۱۴۲۰/۰۱/۱۵', 'starts_time' => '۱۸:۳۰', 'ends_date' => '۱۴۲۰/۰۱/۱۵', 'ends_time' => '۲۰:۰۰']);
check('زمان شمسی به وقت ایران ذخیره می‌شود', $app->val("SELECT starts_at FROM events WHERE id=$fid") === '2041-04-03 15:00:00', $app->val("SELECT starts_at FROM events WHERE id=$fid"));
$p = $app->browser();
claim($p, $tg[0]['code'], $T(0), [], ltrim($start, '/'));
check('پیش از شروع، تگ ثبت نمی‌شود', $claims() === 0 && $p->has('هنوز شروع نشده'), $p->text());
$p->get('/' . $tg[0]['code']);
check('شمارش معکوس نمایش داده می‌شود', $p->has('data-countdown="'));
$a->post("$F/schedule/update", ['starts_date' => '1405/13/40', 'starts_time' => '10:00', 'ends_date' => '', 'ends_time' => '']);
check('تاریخ نادرست چیزی را عوض نمی‌کند', $app->val("SELECT starts_at FROM events WHERE id=$fid") === '2041-04-03 15:00:00' && $a->has('درست نیست'));
$a->post("$F/schedule/update", ['starts_date' => '1420/01/15', 'starts_time' => '20:00', 'ends_date' => '1420/01/15', 'ends_time' => '18:00']);
check('پایان پیش از شروع پذیرفته نمی‌شود', $a->has('بعد از زمان شروع'));
$a->post("$F/time/start");
check('شروع با یک دکمه', $a->endsWith("$F/live") && $app->val("SELECT starts_at FROM events WHERE id=$fid") <= gmdate('Y-m-d H:i:s'), $a->url);
$a->post("$F/time/end");
$q = $app->browser();
claim($q, $tg[0]['code'], $T(0), [], ltrim($start, '/'));
check('پس از پایان، تگ ثبت نمی‌شود', $claims() === 0 && $q->has('تمام شده'), $q->text());
$a->post("$F/time/start");
check('شروع دوباره، پایان گذشته را برمی‌دارد', $app->val("SELECT ends_at FROM events WHERE id=$fid") === null);
$a->post("$F/time/extend");
check('تمدید ۱۰ دقیقه‌ای', abs(strtotime($app->val("SELECT ends_at FROM events WHERE id=$fid") . ' UTC') - time() - 600) < 10);

// ------------------------------------------------------------------
section('امکانات: صفحه شروع و تیم من');
$p = $app->browser();
$p->get($start);
check('صفحه شروع قوانین و تیم‌ها را دارد', $p->has('چطور بازی کنیم؟') && $p->has('شاهین'));
$p->post($start, ['team_id' => $T(1)], $start);
check('انتخاب تیم به صفحه تیم می‌رود', $p->endsWith('/team') && $p->has('شاهین') && $p->has('پس از اولین ثبت با همین گوشی'), $p->url);
$p->get('/' . $tg[0]['code']);
claim($p, $tg[0]['code'], $T(1));
$p->get("$start/team");
check('تگ پیداشده و باقی‌مانده دیده می‌شود', $p->has('۱ تگ پیدا شده، ۲ تگ مانده') && $p->has('۱۰۰'), $p->text());
check('رتبه وقتی جدول عمومی خاموش است دیده نمی‌شود', !$p->has('رتبه ۱ از'));
$x = $app->browser();
$x->get("$start/team");
check('بدون انتخاب تیم، صفحه تیم باز نمی‌شود', $x->endsWith($start));
$x->get('/start/AAAAAAAAAAAAAAAAAAAAAA');
check('توکن نادرست صفحه ندارد', $x->status === 404);
$app->run("UPDATE events SET require_team_pin = 1 WHERE id=$fid");
$x->post($start, ['team_id' => $T(0), 'team_pin' => '0'], $start);
check('با رمز اشتباه نمی‌شود وارد صفحه تیم شد', !$x->endsWith('/team') && $x->has('اشتباه است'), $x->text());
$x->post($start, ['team_id' => $T(0), 'team_pin' => $app->val("SELECT pin FROM teams WHERE id=" . $T(0))], $start);
check('با رمز درست وارد می‌شود', $x->endsWith('/team'), $x->text());
$x->post($start, ['team_id' => $T(1)], $start);
check('رمز یک تیم راه تیم دیگر را باز نمی‌کند', !$x->endsWith('/team'));
$app->run("UPDATE events SET require_team_pin = 0 WHERE id=$fid");

// ------------------------------------------------------------------
section('امکانات: سؤال، عکس، سرنخ و بازی مرحله‌ای');
$rows = [];
foreach ($tg as $i => $t) {
    $rows[$t['id']] = ['route_order' => $i + 1, 'hint' => 'سرنخ' . ($i + 1), 'question' => $i === 1 ? 'پایتخت؟' : '', 'answer' => $i === 1 ? 'تهران|Tehran' : '', 'photo_task' => $i === 2 ? 'عکس تیمی' : ''];
}
$a->post("$F/tags/challenges", ['rows_json' => json_encode($rows), 'form_end' => 1]);
check('سرنخ و سؤال ذخیره شد', $app->val("SELECT answer FROM tags WHERE id={$tg[1]['id']}") === 'تهران|Tehran', $a->text());
$p->get("$start/team");
check('سرنخ تگ‌های مانده دیده می‌شود', $p->has('سرنخ2') && $p->has('سرنخ3') && !$p->has('سرنخ1'));
$p->get('/' . $tg[1]['code']);
check('جواب درست در صفحه لو نمی‌رود', $p->has('پایتخت؟') && !$p->has('تهران') && !$p->has('Tehran'));
claim($p, $tg[1]['code'], $T(1), ['answer' => 'شیراز']);
check('جواب غلط ثبت نمی‌شود', $claims("cl.tag_id={$tg[1]['id']}") === 0 && $p->has('جواب درست نیست'), $p->text());
claim($p, $tg[1]['code'], $T(1), ['answer' => ' tehran ']);
check('جواب درست ثبت می‌شود', $claims("cl.tag_id={$tg[1]['id']}") === 1, $p->text());
claim($p, $tg[2]['code'], $T(1));
check('بدون عکس مأموریت ثبت نمی‌شود', $claims("cl.tag_id={$tg[2]['id']}") === 0 && $p->has('عکس مأموریت'), $p->text());
$bad = tempnam(sys_get_temp_dir(), 'nfcimg');
file_put_contents($bad, '<?php echo 1;');
claim($p, $tg[2]['code'], $T(1), ['photo' => new CURLFile($bad, 'image/jpeg', 'a.jpg')]);
check('فایل غیرعکس رد می‌شود', $claims("cl.tag_id={$tg[2]['id']}") === 0, $p->text());
claim($p, $tg[2]['code'], $T(1), ['photo' => new CURLFile(phone_jpeg(400, 300), 'image/jpeg', 'a.jpg')]);
$photo = $app->val("SELECT photo FROM claims WHERE tag_id={$tg[2]['id']}");
$pf = $app->dir . '/map/data/claim_photos/' . $photo;
check('عکس مأموریت ذخیره می‌شود و موقعیت مکانی ندارد', $photo && is_file($pf) && strpos(file_get_contents($pf), 'GPSSECRET') === false, $p->text());
$photoClaim = (int)$app->val("SELECT id FROM claims WHERE tag_id={$tg[2]['id']}");
$p->get("/admin/claim-photo/$photoClaim");
check('شرکت‌کننده عکس‌ها را نمی‌بیند', $p->endsWith('/admin/login'));
$a->get("/admin/claim-photo/$photoClaim");
check('مدیر عکس را می‌بیند', $a->status === 200 && strpos($a->responseHeaders['content-type'], 'image/') === 0);
$game = ['client_name' => 'شرکت الف', 'intro_text' => "خوش آمدید <b>\nخط دو", 'messages_text' => 'پیام ویژه ما', 'footer_text' => 'با همکاری شرکت الف', 'multi_lang' => 1, 'ordered_route' => 1, 'late_points' => 7];
$a->post("$F/game/update", $game);
$r = $app->browser();
$r->post($start, ['team_id' => $T(2)], $start);
check('در بازی مرحله‌ای فقط سرنخ بعدی دیده می‌شود', $r->has('سرنخ1') && !$r->has('سرنخ2'));
claim($r, $tg[1]['code'], $T(2), ['answer' => 'تهران']);
check('تگ خارج از نوبت ثبت نمی‌شود', $claims("cl.tag_id={$tg[1]['id']}") === 1 && $r->has('نوبت این تگ نیست'), $r->text());
claim($r, $tg[0]['code'], $T(2));
check('تگ نوبتی ثبت می‌شود و پیام ویژه رویداد می‌آید', $claims("cl.tag_id={$tg[0]['id']}") === 2 && $r->has('پیام ویژه ما'), $r->text());

// ------------------------------------------------------------------
section('امکانات: برند و زبان');
$v = $app->browser();
$v->get($start);
check('متن خوش‌آمد امن نمایش داده می‌شود', strpos($v->body, 'خوش آمدید &lt;b&gt;') !== false);
check('نوشته پایین صفحه و حذف نام استودیو', $v->has('با همکاری شرکت الف') && !$v->has('Powered by Asva'));
$v->get("$start?lang=en");
check('انگلیسی چپ‌به‌راست', $v->has('dir="ltr"') && $v->has('How to play') && !$v->has('چطور بازی کنیم'));
$v->get('/' . $tg[0]['code']);
check('زبان در صفحه تگ می‌ماند', $v->has('Choose your team') && !preg_match('/[\x{0600}-\x{06FF}]{3,} [\x{0600}-\x{06FF}]{3,} [\x{0600}-\x{06FF}]{3,}/u', str_replace('با همکاری شرکت الف', '', strip_tags(preg_replace('#<(script|style)\b.*?</\1>#s', '', $v->body)))), $v->text());
$v->get("$start?lang=ar");
check('عربی', $v->has('كيف نلعب') && $v->has('dir="rtl"'));
$ft = tempnam(sys_get_temp_dir(), 'nfcfont');
file_put_contents($ft, 'not a font');
$a->post("$F/game/update", $game + ['font' => new CURLFile($ft, 'font/woff2', 'x.woff2')]);
check('فایل غیر فونت رد می‌شود', $app->val("SELECT font_path FROM events WHERE id=$fid") === null);
$a->post("$F/game/update", $game + ['font' => new CURLFile($app->dir . '/map/assets/fonts/vazirmatn-regular.woff2', 'font/woff2', 'x.woff2')]);
$v->get($start);
check('فونت اختصاصی در صفحه شرکت‌کننده', $v->has('EventFont') && is_file($app->dir . '/map/' . $app->val("SELECT font_path FROM events WHERE id=$fid")));

// ------------------------------------------------------------------
section('امکانات: ظرفیت پر، ثبت دستی و امتیاز داور');
$app->run("UPDATE events SET positions_count = 2 WHERE id=$fid");
$l = $app->browser();
claim($l, $tg[0]['code'], $T(3), [], ltrim($start, '/'));
check('تیم دیررس امتیاز حضور می‌گیرد', (int)$app->val("SELECT COUNT(*) FROM late_visits WHERE team_id={$T(3)}") === 1 && $claims("cl.tag_id={$tg[0]['id']}") === 2, $l->text());
claim($l, $tg[0]['code'], $T(3));
check('حضور تکراری ثبت نمی‌شود', (int)$app->val("SELECT COUNT(*) FROM late_visits WHERE team_id={$T(3)}") === 1);
$a->post("$F/claims/manual", ['tag_id' => $tg[1]['id'], 'team_id' => $T(4)]);
check('ثبت دستی رتبه بعدی را می‌دهد', (int)$app->val("SELECT `rank` FROM claims WHERE tag_id={$tg[1]['id']} AND team_id={$T(4)}") === 2, $a->text());
$a->post("$F/claims/manual", ['tag_id' => $tg[1]['id'], 'team_id' => $T(4)]);
$a->post("$F/claims/manual", ['tag_id' => $tg[1]['id'], 'team_id' => (int)$app->val("SELECT MIN(id) FROM teams WHERE event_id<>$fid")]);
check('ثبت دستی تکراری یا تیم رویداد دیگر رد می‌شود', $claims("cl.tag_id={$tg[1]['id']}") === 2);
$a->post("$F/adjust/create", ['team_id' => $T(0), 'kind' => 'bonus', 'amount' => '۵۰۰', 'reason' => 'شعار خوب']);
$a->post("$F/adjust/create", ['team_id' => $T(1), 'kind' => 'penalty', 'amount' => '30', 'reason' => 'تقلب']);
$a->post("$F/adjust/create", ['team_id' => $T(1), 'kind' => 'bonus', 'amount' => '30', 'reason' => '']);
check('امتیاز و جریمه داور ثبت می‌شود و بدون دلیل نه', (int)$app->val("SELECT COUNT(*) FROM score_adjustments WHERE event_id=$fid") === 2 && (int)$app->val("SELECT SUM(points) FROM score_adjustments WHERE event_id=$fid") === 470);
$app->run("UPDATE events SET public_board = 1 WHERE id=$fid");
$board = '/board/' . $app->val("SELECT board_token FROM events WHERE id=$fid");
$v->get("$board/data");
$bd = json_decode($v->body, true);
$by = array_column($bd['rows'], 'points', 'team');
check('جدول عمومی امتیاز داور و حضور را دارد', $by['عقاب'] === 500 && $by['قوش'] === 7 && $bd['rows'][0]['team'] === 'عقاب' && $bd['phase'] === 'running', $bd);
$p->get("$start/team");
check('تیم دلیل جریمه و رتبه خود را می‌بیند', $p->has('تقلب') && $p->has('رتبه ۲ از ۵ تیم'), $p->text());
$v->get("$board/display");
check('نمایشگر باز می‌شود', $v->status === 200 && $v->has('display.js'));

// ------------------------------------------------------------------
section('امکانات: روز مسابقه و گزارش');
$a->get("$F/live");
check('صفحه روز مسابقه آخرین ثبت‌ها را دارد', $a->status === 200 && $a->has('آخرین ثبت‌ها') && $a->has('قوش'));
check('ثبت‌های پشت‌سرهم مشکوک نشان داده می‌شود', $a->has('ثانیه فاصله'));
$a->get("$F/live?part=1");
check('بخش زنده بدون قالب صفحه', !$a->has('<html') && $a->has('پنج تیم اول'));
$a->get("$F/report");
check('گزارش برندگان، نمودار و عکس دارد', $a->status === 200 && $a->has('مقام اول') && $a->has('ثبت‌ها در طول مسابقه') && $a->has("/admin/claim-photo/$photoClaim"));

// ------------------------------------------------------------------
section('امکانات: نقش مدیر رویداد و مشتری');
$pw = 'Str0ng!pass9';
foreach (['mgr' => 'manager', 'cli' => 'client', 'fieldman' => 'placer', 'nobody' => 'manager'] as $un => $role) {
    $a->post('/admin/users/create', ['username' => $un, 'display_name' => $un, 'role' => $role] + ($un === 'nobody' ? [] : ['events' => [$fid]]), '/admin/users');
}
$setPw = function ($un) use ($app, $pw) { $app->run("UPDATE admins SET must_change_password = 0, password_hash = '" . password_hash($pw, PASSWORD_DEFAULT) . "' WHERE username = '$un'"); };
array_map($setPw, ['mgr', 'cli', 'fieldman', 'nobody']);
check('کاربران با رویدادشان ساخته شدند', (int)$app->val("SELECT COUNT(*) FROM event_access WHERE event_id=$fid") === 3, $a->text());
$app->run('DELETE FROM rate_limits');
$login = function ($u) use ($app, $pw) { $b = $app->browser(); $b->login($u, $pw); return $b; };
$other = (int)$app->val("SELECT MIN(id) FROM events WHERE id<>$fid AND is_template=0");
$otherName = $app->val("SELECT name FROM events WHERE id=$other");
$otherTag = (int)$app->val("SELECT MIN(id) FROM tags WHERE event_id=$other");
$mg = $login('mgr');
check('مدیر رویداد فقط رویداد خودش را در فهرست دارد', $mg->endsWith('/admin/events') && $mg->has('جشنواره') && !$mg->has($otherName), $mg->url);
$denied = function ($b, $path, $post = false) { $post ? $b->post($path, ['name' => 'هک', 'teams_text' => 'هک']) : $b->get($path); return $b->status >= 400 || !$b->endsWith($path); };
$bad = [];
foreach (["/admin/events/$other", "/admin/events/$other/live", "/admin/events/$other/report", "/admin/events/$other/export/csv", '/admin/users', '/admin/audit', '/admin/health', '/admin/venues', "/admin/client/$other", "/admin/field/event/$other"] as $u) {
    if (!$denied($mg, $u)) { $bad[] = $u; }
}
check('مدیر رویداد به رویدادهای دیگر و بخش‌های مدیر دسترسی ندارد', !$bad, $bad);
$n1 = (int)$app->val('SELECT COUNT(*) FROM events');
$mg->post('/admin/events/create', ['name' => 'هک', 'positions_count' => 2]);
$mg->post("$F/duplicate");
$mg->post("$F/save-template", ['name' => 'هک']);
$mg->post("$F/delete");
$mg->post("/admin/events/$other/teams/create-bulk", ['teams_text' => 'هک']);
$mg->post("/admin/events/$other/time/end");
$mg->post("/admin/events/$other/adjust/create", ['team_id' => 1, 'amount' => 5, 'reason' => 'x']);
check('ساخت، کپی، الگو، حذف و تغییر رویداد دیگر برای مدیر رویداد بسته است', (int)$app->val('SELECT COUNT(*) FROM events') === $n1 && !(int)$app->val("SELECT COUNT(*) FROM teams WHERE name='هک'") && !$app->val("SELECT ends_at FROM events WHERE id=$other"));
$mg->post("$F/teams/create-bulk", ['teams_text' => 'تیم مدیر رویداد']);
check('مدیر رویداد رویداد خودش را مدیریت می‌کند', (int)$app->val("SELECT COUNT(*) FROM teams WHERE event_id=$fid") === 6);
$no = $login('nobody');
check('مدیر رویداد بدون رویداد هیچ‌چیز نمی‌بیند', !$no->has('جشنواره') && !$no->has($otherName) && $denied($no, $F));
$fm = $login('fieldman');
$fm->get('/admin/field');
check('نصاب محدود فقط رویداد خودش را دارد', $fm->has('جشنواره') && !$fm->has($otherName) && $denied($fm, "/admin/field/event/$other") && $denied($fm, "/admin/field/tag/$otherTag") && $denied($fm, "/admin/claim-photo/$photoClaim"));

$cl = $login('cli');
$C = "/admin/client/$fid";
check('مشتری مستقیم به رویداد خودش می‌رسد', $cl->endsWith($C) && $cl->has('ظاهر رویداد'), $cl->url);
$bad = [];
foreach (['/admin/events', $F, "$F/live", "$F/report", "$F/export/csv", '/admin/field', "/admin/field/event/$fid", "/admin/field/tag/{$tg[0]['id']}", '/admin/users', '/admin/venues', "/admin/client/$other"] as $u) {
    if (!$denied($cl, $u)) { $bad[] = $u; }
}
check('مشتری به پنل مدیریت دسترسی ندارد', !$bad, $bad);
$cl->post("$C/teams", ['teams_text' => 'دیرآمده'], $C);
check('پس از شروع، فهرست تیم‌ها برای مشتری قفل است', !(int)$app->val("SELECT COUNT(*) FROM teams WHERE name='دیرآمده'"));
$cl->get("$C/report");
check('مشتری گزارش خودش را می‌بیند', $cl->status === 200 && $cl->has('مقام اول'));
$cl->post("$C/approve", ['decision' => 'changes', 'note' => ''], $C);
check('درخواست اصلاح بدون توضیح پذیرفته نمی‌شود', $app->val("SELECT approval_status FROM events WHERE id=$fid") === null);
$cl->post("$C/approve", ['decision' => 'changes', 'note' => 'لوگو بزرگ‌تر'], $C);
$a->get("$F?tab=setup");
check('استودیو درخواست اصلاح را می‌بیند', $a->has('لوگو بزرگ‌تر'), $a->text());
$cl->post("$C/approve", ['decision' => 'approved'], $C);
check('تأیید مشتری ثبت می‌شود', $app->val("SELECT approval_status FROM events WHERE id=$fid") === 'approved');
$set = ['name' => 'جشنواره', 'positions_count' => 2, 'is_active' => 1, 'show_result_to_scanner' => 1, 'public_board' => 1, 'brand_1' => '#112233', 'brand_2' => '#445566', 'brand_3' => '#778899'];
$mg->post("$F/settings/update", $set, "$F?tab=settings");
if ($app->val("SELECT brand_1 FROM events WHERE id=$fid") !== '#112233') {
    $mg->post("$F/update", $set, "$F?tab=settings");
}
check('با تغییر رنگ، تأیید مشتری باطل می‌شود', $app->val("SELECT brand_1 FROM events WHERE id=$fid") === '#112233' && $app->val("SELECT approval_status FROM events WHERE id=$fid") === null, $mg->text());

// ------------------------------------------------------------------
section('امکانات: رویداد تازه از الگوی خودتان');
$a->post("$F/save-template", ['name' => 'الگوی من']);
$tpl = (int)$app->val('SELECT id FROM events WHERE is_template=1');
check('الگو بدون تیم ساخته می‌شود و در کار میدانی نیست', $tpl > 0 && !(int)$app->val("SELECT COUNT(*) FROM teams WHERE event_id=$tpl"), $a->text());
$a->post('/admin/events/create', ['name' => 'از الگو', 'positions_count' => 9, 'is_active' => 1, 'template' => "event-$tpl"]);
$nid = (int)$app->val("SELECT id FROM events WHERE name='از الگو'");
check('رویداد از روی الگو با تگ و سؤال ساخته می‌شود', $nid && (int)$app->val("SELECT COUNT(*) FROM tags WHERE event_id=$nid") === 3 && (int)$app->val("SELECT COUNT(*) FROM tags WHERE event_id=$nid AND question IS NOT NULL") === 1 && (int)$app->val("SELECT is_template FROM events WHERE id=$nid") === 0);
check('توکن و کد تگ تکراری نیست', (int)$app->val('SELECT COUNT(DISTINCT start_token) FROM events') === (int)$app->val('SELECT COUNT(*) FROM events') && (int)$app->val('SELECT COUNT(DISTINCT code) FROM tags') === (int)$app->val('SELECT COUNT(*) FROM tags'));
$a->post('/admin/users/create', ['username' => 'cli2', 'display_name' => 'c', 'role' => 'client', 'events' => [$nid]], '/admin/users');
$setPw('cli2');
$c2 = $login('cli2');
$c2->post("/admin/client/$nid/teams", ['teams_text' => "سرخ\nآبی\nسرخ"], "/admin/client/$nid");
check('مشتری پیش از شروع تیم اضافه می‌کند', (int)$app->val("SELECT COUNT(*) FROM teams WHERE event_id=$nid") === 2, $c2->text());
$c2->post("/admin/client/$nid/teams/{$T(0)}/delete", [], "/admin/client/$nid");
check('مشتری تیم رویداد دیگر را حذف نمی‌کند', (int)$app->val("SELECT COUNT(*) FROM teams WHERE id={$T(0)}") === 1);

// ------------------------------------------------------------------
section('امکانات: کار بدون اینترنت');
$p->get('/sw.js');
check('سرویس‌ورکر از ریشه سرو می‌شود', $p->status === 200 && strpos($p->responseHeaders['content-type'], 'javascript') !== false);
$app->run("UPDATE events SET ordered_route = 0, positions_count = 4 WHERE id=$fid");
$o = $app->browser();
$o->get('/sync-token');
$tok = json_decode($o->body, true);
$sync = ['team_id' => $T(0), 'csrf_token' => $tok['csrf']];
$o->post('/' . $tg[0]['code'], $sync, null, ['X-Requested-With: fetch', 'X-Offline-Sync: 1']);
$res = json_decode($o->body, true);
check('ثبت صف‌شده فرستاده می‌شود', $res['type'] === 'success' && !$res['retry'] && $claims("cl.tag_id={$tg[0]['id']} AND cl.team_id={$T(0)}") === 1, $o->body);
$o->post('/' . $tg[0]['code'], $sync, null, ['X-Requested-With: fetch', 'X-Offline-Sync: 1']);
check('ارسال دوباره همان ثبت، تکراری نمی‌شود', $claims("cl.tag_id={$tg[0]['id']} AND cl.team_id={$T(0)}") === 1);
$o->post('/' . $tg[1]['code'], ['team_id' => $T(0), 'csrf_token' => 'x'], null, ['X-Requested-With: fetch', 'X-Offline-Sync: 1']);
check('بدون توکن معتبر ثبت نمی‌شود', $claims("cl.tag_id={$tg[1]['id']} AND cl.team_id={$T(0)}") === 0);
$vid = (int)$app->val('SELECT MIN(venue_id) FROM events WHERE venue_id IS NOT NULL');
$zid = (int)$app->val("SELECT MIN(z.id) FROM zones z INNER JOIN floors f ON f.id=z.floor_id WHERE f.venue_id=$vid");
$app->run("UPDATE events SET venue_id=$vid WHERE id=$fid");
$fm->get('/sync-token');
$ftok = json_decode($fm->body, true);
$op = str_repeat('ab12', 8);
$place = ['csrf_token' => $ftok['csrf'], 'floor_id' => (int)$app->val("SELECT floor_id FROM zones WHERE id=$zid"), 'zone_id' => $zid, 'spot_id' => 'new', 'spot_name' => 'نقطه آفلاین', 'photo_near' => new CURLFile(phone_jpeg(300, 200), 'image/jpeg', 'n.jpg')];
for ($i = 0; $i < 2; $i++) {
    $fm->post("/admin/field/tag/{$tg[1]['id']}/place", $place, null, ['X-Requested-With: fetch', "X-Offline-Op: $op"]);
    $rs[$i] = json_decode($fm->body, true);
}
check('کار نصاب فقط یک بار ثبت می‌شود', $rs[0]['ok'] && $rs[1]['ok'] && (int)$app->val("SELECT COUNT(*) FROM spots WHERE name='نقطه آفلاین'") === 1, $rs);
$fm->post("/admin/field/tag/$otherTag/verify", ['csrf_token' => $ftok['csrf']], null, ['X-Requested-With: fetch', 'X-Offline-Op: ' . str_repeat('cd34', 8)]);
$rx = json_decode($fm->body, true);
check('صف آفلاین دور زدن دسترسی نیست', empty($rx['ok']) && $app->val("SELECT status FROM tags WHERE id=$otherTag") !== 'verified', $fm->body);

// ------------------------------------------------------------------
section('امکانات: تاریخچه تغییرات');
$a->post('/admin/users/create', ['username' => 'secretman', 'display_name' => 's', 'role' => 'placer'], '/admin/users');
preg_match('/رمز[^:]*:\s*(\S+)/u', $a->text(), $sm);
$temp = isset($sm[1]) ? trim($sm[1], '»«.،') : '';
check('رمز موقت کاربر تازه دیده می‌شود و درست است', $temp !== '' && password_verify($temp, $app->val("SELECT password_hash FROM admins WHERE username='secretman'")), $temp);
$a->get('/admin/audit');
check('تاریخچه کار و نام کاربر را نشان می‌دهد', $a->status === 200 && $a->has('mgr') && $a->has('شعار خوب'));
$all = implode(' ', array_column($app->rows('SELECT detail FROM audit_log'), 'detail'));
check('رمزها در تاریخچه نیستند', $temp !== '' && strpos($all, 'secretman') !== false && strpos($all, $temp) === false);
$a->post("$F/delete");
check('حذف رویداد همه وابسته‌ها و عکس‌ها را پاک می‌کند', !is_file($pf) && !(int)$app->val("SELECT COUNT(*) FROM score_adjustments WHERE event_id=$fid") && !(int)$app->val("SELECT COUNT(*) FROM event_access WHERE event_id=$fid") && !(int)$app->val("SELECT COUNT(*) FROM late_visits WHERE team_id={$T(3)}"), $a->text());
$app->run('DELETE FROM rate_limits');
