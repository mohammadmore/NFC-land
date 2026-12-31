<?php
/**
 * نمادهای خطی یکدست (SVG درون‌خطی؛ بدون فایل یا درخواست اضافه و بدون وابستگی به ایموجی گوشی)
 */
if (!defined('APP_INIT')) {
    die('دسترسی مستقیم مجاز نیست.');
}

function ic($name, $class = '') {
    static $paths = [
        'activity' => '<path d="M3 12h4l3-8 4 16 3-8h4"/>',
        'box' => '<path d="M12 3l8 4.5v9L12 21l-8-4.5v-9z"/><path d="M4 7.5l8 4.5 8-4.5M12 12v9"/>',
        'building' => '<path d="M5 21V4h10v17M15 9h4v12M3 21h18M8 8h1M11 8h1M8 12h1M11 12h1M8 16h1M11 16h1"/>',
        'camera' => '<path d="M4 7h4l2-3h4l2 3h4v13H4z"/><circle cx="12" cy="13" r="3.5"/>',
        'chart' => '<path d="M4 4v16h16M8 16v-4M12 16V8M16 16v-6"/>',
        'check' => '<path d="M5 12.5l4.5 4.5L19 7.5"/>',
        'clock' => '<circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/>',
        'compass' => '<circle cx="12" cy="12" r="9"/><path d="M15.5 8.5l-2 5-5 2 2-5z"/>',
        'door' => '<path d="M6 21V3h12v18M3 21h18M14 12h.01"/>',
        'download' => '<path d="M12 4v11M7 11l5 5 5-5M4 20h16"/>',
        'edit' => '<path d="M4 20h4L19 9l-4-4L4 16zM13 7l4 4"/>',
        'eye' => '<path d="M2 12s3.5-7 10-7 10 7 10 7-3.5 7-10 7S2 12 2 12z"/><circle cx="12" cy="12" r="3"/>',
        'file' => '<path d="M6 3h8l4 4v14H6zM14 3v4h4M9 12h6M9 16h6"/>',
        'gear' => '<path d="M4 7h9M17 7h3M4 17h3M11 17h9"/><circle cx="15" cy="7" r="2"/><circle cx="9" cy="17" r="2"/>',
        'help' => '<circle cx="12" cy="12" r="9"/><path d="M9.5 9.5a2.5 2.5 0 1 1 3.5 2.3c-.7.3-1 .8-1 1.7M12 17h.01"/>',
        'image' => '<path d="M4 5h16v14H4zM4 16l5-5 4 4 2-2 5 4"/><circle cx="15" cy="9" r="1.2"/>',
        'info' => '<circle cx="12" cy="12" r="9"/><path d="M12 11v5M12 8h.01"/>',
        'key' => '<circle cx="8" cy="15" r="4"/><path d="M11 12l8-8M16 7l3 3"/>',
        'lock' => '<path d="M6 11h12v9H6zM8.5 11V7.5a3.5 3.5 0 0 1 7 0V11"/>',
        'map' => '<path d="M3 6l6-2 6 2 6-2v14l-6 2-6-2-6 2zM9 4v14M15 6v14"/>',
        'menu' => '<path d="M4 7h16M4 12h16M4 17h16"/>',
        'nfc' => '<path d="M7 3h10v18H7zM11 18h2"/><path d="M10 8.5a3 3 0 0 1 4 0M10.8 11a1.6 1.6 0 0 1 2.4 0"/>',
        'offline' => '<path d="M3 3l18 18M5 12a10 10 0 0 1 4-2.4M2 8.5A15 15 0 0 1 6 6M10 5.2A15 15 0 0 1 22 8.5M15 10a10 10 0 0 1 4 2M8.5 15.5a5 5 0 0 1 6 0M12 19h.01"/>',
        'palette' => '<path d="M12 3a9 9 0 1 0 0 18c1.5 0 2-1 1.5-2.2-.6-1.4.3-2.8 1.8-2.8H18a3 3 0 0 0 3-3c0-5.5-4-10-9-10z"/><path d="M7.5 12h.01M9.5 8h.01M14.5 7.5h.01"/>',
        'pin' => '<path d="M12 21s7-6.2 7-11.5a7 7 0 1 0-14 0C5 14.800 12 21 12 21z"/><circle cx="12" cy="9.500" r="2.500"/>',
        'print' => '<path d="M7 8V3h10v5M7 17H4V8h16v9h-3M7 14h10v7H7z"/>',
        'refresh' => '<path d="M20 11a8 8 0 0 0-14-4.500L4 9M4 4v5h5M4 13a8 8 0 0 0 14 4.500l2-2.500M20 20v-5h-5"/>',
        'save' => '<path d="M5 4h11l3 3v13H5zM8 4v5h7V4M8 20v-6h8v6"/>',
        'search' => '<circle cx="11" cy="11" r="6.500"/><path d="M16 16l5 5"/>',
        'shield' => '<path d="M12 3l8 3v5c0 5-3.500 8.500-8 10-4.500-1.500-8-5-8-10V6z"/><path d="M8.500 12l2.500 2.500 4.500-5"/>',
        'stop' => '<path d="M8 3h8l5 5v8l-5 5H8l-5-5V8zM8 12h8"/>',
        'tag' => '<path d="M3 11V3h8l10 10-8 8z"/><path d="M7.500 7.500h.01"/>',
        'tool' => '<path d="M14.500 6.500a4.500 4.500 0 0 1 5.800-1l-3 3 .7 2 2 .7 3-3M20 9.500a4.500 4.500 0 0 1-6 3.500l-7.500 7.500-3-3L11 10a4.500 4.500 0 0 1 3.500-6"/>',
        'trash' => '<path d="M4 7h16M9 7V4h6v3M6 7l1 13h10l1-13M10 11v5M14 11v5"/>',
        'trophy' => '<path d="M7 4h10v5a5 5 0 0 1-10 0zM7 6H4c0 3 1 4.500 3.500 5M17 6h3c0 3-1 4.500-3.500 5M12 14v4M8 20h8M9.500 20c0-1.500 1-2 2.500-2s2.500.5 2.500 2"/>',
        'undo' => '<path d="M9 14L4 9l5-5M4 9h10a6 6 0 0 1 0 12h-3"/>',
        'unlock' => '<path d="M6 11h12v9H6zM8.500 11V7.500a3.500 3.500 0 0 1 6.800-1"/>',
        'user' => '<circle cx="12" cy="8" r="4"/><path d="M4.500 21c.5-4.500 3.500-7 7.500-7s7 2.500 7.500 7"/>',
        'users' => '<circle cx="9" cy="8" r="3.500"/><path d="M2.500 20c.5-4 3-6 6.500-6s6 2 6.500 6M15.500 5a3.500 3.500 0 0 1 0 6.500M17.500 14.500c2.300.8 3.700 2.600 4 5.500"/>',
        'wand' => '<path d="M4 20L15 9M13 7l4 4M18 3v4M16 5h4M7 4v3M5.500 5.500h3M19 14v3M17.500 15.500h3"/>',
        'warn' => '<path d="M12 4l9.500 16.500h-19zM12 10v5M12 18h.01"/>',
        'x' => '<path d="M6 6l12 12M18 6L6 18"/>',
    ];
    return '<svg class="ic' . ($class !== '' ? ' ' . $class : '') . '" viewBox="0 0 24 24" aria-hidden="true">' . $paths[$name] . '</svg>';
}
