<?php
/** فهرست آمادگی رویداد: $checks و $link_checks */
if (!defined('APP_INIT')) {
    die('دسترسی مستقیم مجاز نیست.');
}
$labels = ['ok' => ['✓', 'آماده'], 'warn' => ['!', 'بهتر است'], 'fail' => ['✕', 'لازم است']];
?>
<ol class="ready-list">
    <?php foreach ($checks as $c): ?>
        <li class="ready-<?= e($c['state']) ?>">
            <span class="ready-icon" aria-hidden="true"><?= $labels[$c['state']][0] ?></span>
            <div class="ready-text"><strong><?= e($c['title']) ?></strong> <span class="ready-state"><?= e($labels[$c['state']][1]) ?></span><p><?= e($c['detail']) ?></p></div>
            <?php if (!empty($link_checks) && $c['link']): ?><a href="<?= e($c['link']) ?>" class="btn btn-sm <?= $c['state'] === 'fail' ? 'btn-primary' : 'btn-secondary' ?>"><?= $c['state'] === 'ok' ? 'دیدن' : 'انجام دادن' ?></a><?php endif; ?>
        </li>
    <?php endforeach; ?>
</ol>
