<?php
/** اطلاعات لازم برای کار بدون اینترنت نصاب */
if (!defined('APP_INIT')) {
    die('دسترسی مستقیم مجاز نیست.');
}
?>
<div id="fieldOffline" hidden data-base="<?= e(path_url('')) ?>" data-user="<?= (int)$_SESSION['admin_id'] ?>"></div>
