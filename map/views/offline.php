<?php
/**
 * پوسته بدون اینترنت: سرویس‌ورکر وقتی به شبکه دسترسی ندارد این صفحه را نشان می‌دهد
 */
if (!defined('APP_INIT')) {
    die('دسترسی مستقیم مجاز نیست.');
}
?>
<div class="scan-page-wrapper play-page">
    <div class="scan-container">
        <div class="scan-glass-card">
            <div class="play-head"><h1 class="play-title" id="offTitle">اینترنت وصل نیست</h1></div>
            <div class="scan-card-body">
                <p class="play-sub" id="offText"></p>
                <button type="button" class="btn btn-tag-gradient btn-lg btn-block" id="offSave" hidden></button>
                <button type="button" class="btn btn-glass-secondary btn-block mt-2" id="offRetry">تلاش دوباره</button>
            </div>
        </div>
    </div>
</div>
<?= play_data_html([], 0, '') ?>
