<?php
/**
 * Notification Bell (platform-wide)
 * USMS - University Sports Management System
 *
 * Include from any page under /views after the user is signed in:
 *
 *     $bellButtonClass = 'icon-btn';   // optional: reuse the host page's icon-button style
 *     include __DIR__ . '/partials/notification_bell.php';
 *
 * Shows personal notifications (squad selections, clearance expiry, attendance flags, equipment,
 * fixture results, injury updates...) and the President's announcements in one dropdown.
 * The badge is rendered server-side and then kept fresh by assets/js/notifications.js (10s polling).
 * Item icons use the Material Symbols font, which the host page must load.
 */

if (empty($_SESSION['user_id'])) {
    return;
}

require_once __DIR__ . '/../../config/csrf.php';
require_once __DIR__ . '/../../models/Notification.php';

$bellUserId = (int)$_SESSION['user_id'];
$bellRole   = (string)($_SESSION['role'] ?? '');
$bellUnread = 0;
try {
    $bellUnread = (new Notification())->countUnread($bellUserId);
} catch (Throwable $e) {
    error_log('USMS bell count failed: ' . $e->getMessage());
}
$bellButtonClass = $bellButtonClass ?? '';
$bellAssetsBase  = '../assets';
$bellAssetsDir   = __DIR__ . '/../../assets';
?>
<?php if (!defined('USMS_NOTIF_ASSETS')): define('USMS_NOTIF_ASSETS', true); ?>
<link rel="stylesheet" href="<?= $bellAssetsBase ?>/css/notifications.css?v=<?= filemtime($bellAssetsDir . '/css/notifications.css') ?>">
<script src="<?= $bellAssetsBase ?>/js/notifications.js?v=<?= filemtime($bellAssetsDir . '/js/notifications.js') ?>" defer></script>
<?php endif; ?>
<div class="usms-notif"
     data-endpoint="../controllers/NotificationController.php"
     data-csrf="<?= htmlspecialchars(csrf_token(), ENT_QUOTES, 'UTF-8') ?>"
     data-poll="10000">
    <button type="button" class="usms-notif-btn <?= htmlspecialchars($bellButtonClass, ENT_QUOTES, 'UTF-8') ?>"
            aria-haspopup="dialog" aria-expanded="false" aria-label="Notifications<?= $bellUnread ? " ({$bellUnread} unread)" : '' ?>" title="Notifications">
        <svg class="usms-notif-bell" width="21" height="21" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M18 8A6 6 0 0 0 6 8c0 7-3 9-3 9h18s-3-2-3-9"></path><path d="M13.73 21a2 2 0 0 1-3.46 0"></path></svg>
        <span class="usms-notif-badge" <?= $bellUnread ? '' : 'hidden' ?>><?= $bellUnread > 99 ? '99+' : $bellUnread ?></span>
    </button>

    <div class="usms-notif-panel" role="dialog" aria-label="Notifications" hidden>
        <div class="usms-notif-head">
            <div>
                <div class="usms-notif-title">Notifications</div>
                <div class="usms-notif-sub" data-notif-summary>Loading…</div>
            </div>
            <button type="button" class="usms-notif-link" data-notif-markall>Mark all as read</button>
        </div>

        <div class="usms-notif-tabs" role="tablist">
            <button type="button" role="tab" class="is-active" aria-selected="true" data-notif-tab="personal">
                For you <span class="usms-notif-pill" data-notif-count="personal" hidden></span>
            </button>
            <button type="button" role="tab" aria-selected="false" data-notif-tab="announcements">
                Announcements <span class="usms-notif-pill" data-notif-count="announcements" hidden></span>
            </button>
        </div>

        <div class="usms-notif-body" data-notif-pane="personal" role="tabpanel">
            <div class="usms-notif-empty"><span class="usms-notif-spinner"></span></div>
        </div>
        <div class="usms-notif-body" data-notif-pane="announcements" role="tabpanel" hidden></div>

        <div class="usms-notif-foot">
            <a href="notifications.php" class="usms-notif-link">View all notifications</a>
            <?php if ($bellRole === 'President'): ?>
                <a href="pres_announcements.php" class="usms-notif-link">Manage announcements</a>
            <?php endif; ?>
        </div>
    </div>
</div>
