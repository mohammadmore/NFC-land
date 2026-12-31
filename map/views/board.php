<?php
/**
 * NFC Event Tag Scoring - Public Live Leaderboard View
 * فقط در صورتی نمایش داده می‌شود که ادمین «نمایش عمومی لیدربورد» را فعال کرده باشد.
 */
if (!defined('APP_INIT')) {
    die('دسترسی مستقیم مجاز نیست.');
}
$extra_scripts = ['/assets/board.js'];
$theme_palette = event_brand_palette($board_event);
$body_class = 'is-board-view';
$brand_event = $board_event;
?>

<div class="board-wrapper">
    <div class="card board-card">
        <div class="card-header board-header">
            <div>
                <h1 class="card-title board-title"><?= ic('trophy') ?> <?= e(t('جدول رده‌بندی')) ?></h1>
                <div class="board-event-name"><?= e($board_event['name']) ?></div>
            </div>
            <div class="board-live" aria-live="polite">
                <span class="board-live-dot"></span>
                <span><?= e(t('زنده')) ?></span>
                <span class="text-muted">· <?= e(t('به‌روزرسانی')) ?>: <span id="boardUpdated">—</span></span>
            </div>
        </div>
        <div class="card-body p-0">
            <div class="table-responsive">
                <table class="table board-table">
                    <thead>
                        <tr>
                            <th class="text-center w-sm"><?= e(t('رتبه')) ?></th>
                            <th><?= e(t('تیم')) ?></th>
                            <th class="text-center"><?= e(t('امتیاز')) ?></th>
                            <th class="text-center"><?= e(t('تگ‌ها')) ?></th>
                        </tr>
                    </thead>
                    <tbody id="boardTbody" data-empty="<?= e(t('هنوز تیمی در این رویداد ثبت نشده است.')) ?>" data-src="<?= e(path_url('/board/' . $board_event['board_token'] . '/data')) ?>">
                        <?php if (empty($board)): ?>
                            <tr><td colspan="4" class="text-center text-muted p-4"><?= e(t('هنوز تیمی در این رویداد ثبت نشده است.')) ?></td></tr>
                        <?php else: ?>
                            <?php foreach ($board as $row): ?>
                                <tr class="<?= $row['medal'] ? 'board-top board-top-' . (int)$row['rank'] : '' ?>">
                                    <td class="text-center font-bold board-rank"><?= rank_badge($row['rank'], $row['medal'] ? 1 : 0, num_l($row['rank'])) ?></td>
                                    <td class="font-bold"><?= e($row['team']) ?></td>
                                    <td class="text-center"><span class="points-badge"><?= num_l($row['points']) ?></span></td>
                                    <td class="text-center"><?= num_l($row['tags']) ?></td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>
