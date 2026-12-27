<?php
/**
 * NFC Event Tag Scoring - Image clean-up (حذف موقعیت مکانی و فراداده، چرخش درست، کوچک‌سازی)
 *
 * عکس گوشی معمولاً مختصات GPS محل را در خود دارد. پیش از ذخیره، همه فراداده‌ها پاک می‌شود.
 * این کار بدون افزونه GD هم انجام می‌شود؛ GD فقط برای چرخاندن و کوچک کردن لازم است.
 */

if (!defined('APP_INIT')) {
    die('دسترسی مستقیم مجاز نیست.');
}

/** بیشترین تعداد پیکسل قابل قبول (عکس‌های بسیار بزرگ حافظه سرور را پر می‌کنند) */
define('IMAGE_MAX_PIXELS', 60000000);

/**
 * خواندن جهت عکس (۱ تا ۸) از EXIF یک فایل JPEG
 */
function jpeg_orientation($data) {
    foreach (jpeg_segments($data) as $seg) {
        if ($seg['marker'] !== 0xE1 || substr($data, $seg['start'] + 4, 6) !== "Exif\0\0") {
            continue;
        }
        $tiff = substr($data, $seg['start'] + 10, $seg['length'] - 10);
        if (strlen($tiff) < 14) {
            return 1;
        }
        $le = substr($tiff, 0, 2) === 'II';
        $u16 = $le ? 'v' : 'n';
        $u32 = $le ? 'V' : 'N';
        $ifd = unpack($u32, substr($tiff, 4, 4))[1];
        if ($ifd + 2 > strlen($tiff)) {
            return 1;
        }
        $count = unpack($u16, substr($tiff, $ifd, 2))[1];
        for ($i = 0; $i < $count; $i++) {
            $entry = substr($tiff, $ifd + 2 + $i * 12, 12);
            if (strlen($entry) < 12) {
                return 1;
            }
            if (unpack($u16, substr($entry, 0, 2))[1] === 0x0112) {
                $o = unpack($u16, substr($entry, 8, 2))[1];
                return ($o >= 1 && $o <= 8) ? $o : 1;
            }
        }
        return 1;
    }
    return 1;
}

/**
 * بخش‌های سرآیند JPEG تا پیش از داده تصویر
 *
 * @return array [['marker' => int, 'start' => int, 'length' => int (همراه نشانگر)], ...]
 */
function jpeg_segments($data) {
    $out = [];
    $len = strlen($data);
    $pos = 2;
    while ($pos + 4 <= $len && $data[$pos] === "\xFF") {
        $marker = ord($data[$pos + 1]);
        if ($marker === 0xFF) { // بایت پرکننده
            $pos++;
            continue;
        }
        if ($marker === 0xDA) { // شروع داده تصویر
            break;
        }
        $segLen = unpack('n', substr($data, $pos + 2, 2))[1] + 2;
        $out[] = ['marker' => $marker, 'start' => $pos, 'length' => $segLen];
        $pos += $segLen;
    }
    return $out;
}

/**
 * حذف EXIF، GPS، XMP، IPTC و توضیحات از JPEG بدون فشرده‌سازی دوباره.
 * در صورت نیاز فقط «جهت عکس» دوباره نوشته می‌شود تا عکس چرخیده دیده نشود.
 */
function strip_jpeg($data, $orientation = 1) {
    $segs = jpeg_segments($data);
    if (empty($segs)) {
        return $data;
    }
    $out = "\xFF\xD8";
    if ($orientation > 1) {
        $exif = "Exif\0\0" . 'MM' . pack('nN', 42, 8) . pack('n', 1) . pack('nnN', 0x0112, 3, 1) . pack('nn', $orientation, 0) . pack('N', 0);
        $out .= "\xFF\xE1" . pack('n', strlen($exif) + 2) . $exif;
    }
    $end = 2;
    foreach ($segs as $s) {
        $m = $s['marker'];
        $isMeta = ($m === 0xE1 || $m === 0xED || $m === 0xFE || ($m >= 0xE3 && $m <= 0xEC));
        if (!$isMeta) {
            $out .= substr($data, $s['start'], $s['length']);
        }
        $end = $s['start'] + $s['length'];
    }
    return $out . substr($data, $end);
}

function strip_png($data) {
    $out = substr($data, 0, 8);
    $pos = 8;
    $len = strlen($data);
    while ($pos + 12 <= $len) {
        $size = unpack('N', substr($data, $pos, 4))[1] + 12;
        $type = substr($data, $pos + 4, 4);
        if (!in_array($type, ['eXIf', 'tEXt', 'zTXt', 'iTXt', 'tIME'], true)) {
            $out .= substr($data, $pos, $size);
        }
        $pos += $size;
        if ($type === 'IEND') {
            break;
        }
    }
    return $out;
}

function strip_webp($data) {
    if (substr($data, 0, 4) !== 'RIFF' || substr($data, 8, 4) !== 'WEBP') {
        return $data;
    }
    $out = '';
    $pos = 12;
    $len = strlen($data);
    while ($pos + 8 <= $len) {
        $type = substr($data, $pos, 4);
        $size = unpack('V', substr($data, $pos + 4, 4))[1];
        $chunk = substr($data, $pos, 8 + $size + ($size % 2));
        if ($type === 'VP8X' && strlen($chunk) > 8) {
            $chunk[8] = chr(ord($chunk[8]) & ~0x0C); // خاموش کردن پرچم‌های EXIF و XMP
        }
        if ($type !== 'EXIF' && $type !== 'XMP ') {
            $out .= $chunk;
        }
        $pos += 8 + $size + ($size % 2);
    }
    return 'RIFF' . pack('V', strlen($out) + 4) . 'WEBP' . $out;
}

/**
 * آیا حافظه PHP برای باز کردن این عکس کافی است؟ (در صورت امکان سقف حافظه موقتاً بالا می‌رود)
 */
function image_memory_ok($width, $height) {
    $limit = ini_bytes('memory_limit');
    if ($limit <= 0) {
        return true;
    }
    // تصویر باز شده، کپی چرخیده/کوچک‌شده و حاشیه اطمینان
    $need = memory_get_usage(true) + (int)($width * $height * 9) + 16 * 1048576;
    if ($need <= $limit) {
        return true;
    }
    return $need <= 768 * 1048576 && @ini_set('memory_limit', (string)$need) !== false;
}

/**
 * باز کردن تصویر با GD در جهت درست
 *
 * @return resource|GdImage|null
 */
function open_image_gd($path, $info, $orientation) {
    $loaders = [IMAGETYPE_JPEG => 'imagecreatefromjpeg', IMAGETYPE_PNG => 'imagecreatefrompng'];
    if (defined('IMAGETYPE_WEBP')) {
        $loaders[IMAGETYPE_WEBP] = 'imagecreatefromwebp';
    }
    if (!isset($loaders[$info[2]]) || !function_exists('imagecreatetruecolor') || !function_exists($loaders[$info[2]])
        || $info[0] * $info[1] > IMAGE_MAX_PIXELS || !image_memory_ok($info[0], $info[1])) {
        return null;
    }
    $img = @$loaders[$info[2]]($path);
    if (!$img) {
        return null;
    }
    // تبدیل ۸ حالت EXIF به چرخش و آینه
    if (in_array($orientation, [2, 4, 5, 7], true)) {
        imageflip($img, in_array($orientation, [2, 5, 7], true) ? IMG_FLIP_HORIZONTAL : IMG_FLIP_VERTICAL);
    }
    $angle = [3 => 180, 5 => 90, 6 => -90, 7 => -90, 8 => 90];
    if (isset($angle[$orientation])) {
        $rotated = imagerotate($img, $angle[$orientation], 0);
        if ($rotated) {
            $img = $rotated;
        }
    }
    return $img;
}

/**
 * نوشتن تصویر کوچک‌شده
 */
function write_resized_gd($img, $dest, $type, $maxSide) {
    $w = imagesx($img);
    $h = imagesy($img);
    $scale = min(1, $maxSide / max($w, $h));
    $nw = max(1, (int)round($w * $scale));
    $nh = max(1, (int)round($h * $scale));
    $dst = imagecreatetruecolor($nw, $nh);
    if ($type === IMAGETYPE_JPEG) {
        imagefill($dst, 0, 0, imagecolorallocate($dst, 255, 255, 255));
    } else {
        imagealphablending($dst, false);
        imagesavealpha($dst, true);
    }
    imagecopyresampled($dst, $img, 0, 0, 0, 0, $nw, $nh, $w, $h);
    if ($type === IMAGETYPE_JPEG) {
        return imagejpeg($dst, $dest, 82);
    }
    return $type === IMAGETYPE_PNG ? imagepng($dst, $dest, 7) : imagewebp($dst, $dest, 82);
}

/**
 * ساخت تصویر کوچک JPEG (در صورت نبود GD یا کمبود حافظه، false)
 */
function make_thumbnail_gd($srcPath, $destPath, $maxSide = 400) {
    $info = @getimagesize($srcPath);
    if (!$info) {
        return false;
    }
    $orientation = $info[2] === IMAGETYPE_JPEG ? jpeg_orientation((string)file_get_contents($srcPath, false, null, 0, 262144)) : 1;
    $img = open_image_gd($srcPath, $info, $orientation);
    return $img ? write_resized_gd($img, $destPath, IMAGETYPE_JPEG, $maxSide) : false;
}

/**
 * بررسی و ذخیره پاک‌شده یک تصویر آپلودی (JPG، PNG یا WEBP)
 *
 * @param array|null $file ردیف $_FILES
 * @param string $destBase مسیر مقصد بدون پسوند
 * @param string $what نام تصویر برای پیام خطا (مثلاً «عکس»)
 * @param int $maxMb سقف حجم برنامه
 * @param int $maxSide بیشترین طول ضلع پس از کوچک‌سازی
 * @return array ['ok' => bool, 'ext' => string|null, 'error' => string|null] خطای null یعنی فایلی ارسال نشده
 */
function store_clean_image($file, $destBase, $what, $maxMb, $maxSide) {
    $fail = function ($msg) {
        return ['ok' => false, 'ext' => null, 'error' => $msg];
    };
    if (!$file || !isset($file['error']) || $file['error'] === UPLOAD_ERR_NO_FILE) {
        return $fail(null);
    }
    $limit = upload_limit($maxMb);
    if ($file['error'] !== UPLOAD_ERR_OK) {
        return $fail(upload_error_text($file['error'], $what, $limit));
    }
    if ($file['size'] > $limit) {
        return $fail(upload_error_text(UPLOAD_ERR_INI_SIZE, $what, $limit));
    }
    if (!is_uploaded_file($file['tmp_name'])) {
        return $fail('فایل ارسالی معتبر نیست.');
    }
    $allowed = [IMAGETYPE_JPEG => 'jpg', IMAGETYPE_PNG => 'png'];
    if (defined('IMAGETYPE_WEBP')) {
        $allowed[IMAGETYPE_WEBP] = 'webp';
    }
    $info = @getimagesize($file['tmp_name']);
    if (!$info || !isset($allowed[$info[2]]) || $info[0] < 1 || $info[1] < 1) {
        return $fail('فرمت ' . $what . ' پشتیبانی نمی‌شود؛ فقط JPG، PNG و WEBP پذیرفته می‌شود (PDF را ابتدا به تصویر تبدیل کنید).');
    }
    if ($info[0] * $info[1] > IMAGE_MAX_PIXELS) {
        return $fail('ابعاد ' . $what . ' بیش از حد بزرگ است (' . fa_num($info[0]) . '×' . fa_num($info[1]) . ' پیکسل). تصویر کوچک‌تری انتخاب کنید.');
    }

    $type = $info[2];
    $ext = $allowed[$type];
    $dest = $destBase . '.' . $ext;
    $data = (string)file_get_contents($file['tmp_name']);
    $orientation = $type === IMAGETYPE_JPEG ? jpeg_orientation($data) : 1;

    $ok = false;
    if ($orientation > 1 || max($info[0], $info[1]) > $maxSide) {
        $img = open_image_gd($file['tmp_name'], $info, $orientation);
        $ok = $img && write_resized_gd($img, $dest, $type, $maxSide);
        unset($img);
    }
    if (!$ok) {
        $clean = $type === IMAGETYPE_JPEG ? strip_jpeg($data, $orientation) : ($type === IMAGETYPE_PNG ? strip_png($data) : strip_webp($data));
        $ok = @file_put_contents($dest, $clean) !== false;
    }
    if (!$ok) {
        return $fail('خطا در ذخیره ' . $what . '. فضای هاست و مجوز نوشتن پوشه را بررسی کنید.');
    }
    return ['ok' => true, 'ext' => $ext, 'error' => null];
}
