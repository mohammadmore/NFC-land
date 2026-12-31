<?php
/**
 * NFC Event Tag Scoring - زبان صفحه‌های شرکت‌کنندگان (فارسی، انگلیسی، عربی)
 *
 * متن فارسی خودش کلید ترجمه است؛ اگر ترجمه‌ای نباشد همان فارسی نمایش داده می‌شود.
 */

if (!defined('APP_INIT')) {
    die('دسترسی مستقیم مجاز نیست.');
}

function app_languages() {
    return ['fa' => 'فارسی', 'en' => 'English', 'ar' => 'العربية'];
}

function current_lang() {
    return isset($GLOBALS['app_lang']) ? $GLOBALS['app_lang'] : 'fa';
}

/**
 * زبان انتخابی این گوشی، فقط برای رویدادهایی که چندزبانه هستند.
 * زبان گوشی مبنا نیست، چون گوشی بسیاری از فارسی‌زبان‌ها انگلیسی است.
 */
function use_event_language($event) {
    $GLOBALS['app_lang'] = 'fa';
    if (empty($event['multi_lang'])) {
        return;
    }
    $GLOBALS['app_lang_switch'] = true;
    $langs = app_languages();
    if (isset($_GET['lang'], $langs[$_GET['lang']])) {
        set_app_cookie('nfc_lang', $_GET['lang'], time() + 180 * 86400);
    }
    if (isset($_COOKIE['nfc_lang'], $langs[$_COOKIE['nfc_lang']])) {
        $GLOBALS['app_lang'] = $_COOKIE['nfc_lang'];
    }
}

/** عدد با ارقام زبان فعلی */
function num_l($n) {
    return current_lang() === 'fa' ? fa_num($n) : (string)$n;
}

function rank_word($rank) {
    $rank = (int)$rank;
    if (current_lang() === 'en') {
        $suffix = ($rank % 100 >= 11 && $rank % 100 <= 13) ? 'th' : (['th', 'st', 'nd', 'rd', 'th', 'th', 'th', 'th', 'th', 'th'][$rank % 10]);
        return $rank . $suffix;
    }
    return current_lang() === 'ar' ? 'رقم ' . $rank : rank_to_words_fa($rank);
}

function t($fa, $vars = []) {
    $lang = current_lang();
    $text = $fa;
    if ($lang !== 'fa') {
        $all = translations();
        if (isset($all[$fa])) {
            $text = $all[$fa][$lang === 'en' ? 0 : 1];
        }
    }
    foreach ($vars as $k => $v) {
        $text = str_replace('{' . $k . '}', (string)$v, $text);
    }
    return $text;
}

/** @return array [فارسی => [انگلیسی، عربی]] */
function translations() {
    static $map = null;
    if ($map === null) {
        $map = require __DIR__ . '/translations.php';
    }
    return $map;
}
