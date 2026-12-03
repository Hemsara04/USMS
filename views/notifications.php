<?php
/**
 * Notification Centre
 * USMS - University Sports Management System
 * Full, filterable history of a user's notifications (all roles). Works without JavaScript.
 */

require_once __DIR__ . '/../config/auth_guard.php';
requireLogin();
require_once __DIR__ . '/../config/csrf.php';
require_once __DIR__ . '/../models/Notification.php';

$userId   = (int)$_SESSION['user_id'];
$userRole = (string)($_SESSION['role'] ?? '');

$status = $_GET['status'] ?? 'all';
if (!in_array($status, ['all', 'unread', 'read'], true)) {
    $status = 'all';
}
$type = (string)($_GET['type'] ?? '');
if ($type !== '' && !array_key_exists($type, Notification::TYPES)) {
    $type = '';
}
$page = max(1, (int)($_GET['page'] ?? 1));

$model   = new Notification();
$result  = $model->paginate($userId, $status, $type, $page, 15);
$unread  = $model->countUnread($userId);
$byType  = $model->countsByType($userId);
$total   = array_sum(array_map(fn($t) => (int)$t['total'], $byType));

$flashSuccess = $_SESSION['flash_success'] ?? null;
$flashError   = $_SESSION['flash_error'] ?? null;
unset($_SESSION['flash_success'], $_SESSION['flash_error']);

$pageTitle = 'Notifications';

function nc_url(array $overrides = []): string {
    global $status, $type;
    $q = array_filter(array_merge(['status' => $status, 'type' => $type], $overrides), fn($v) => $v !== '' && $v !== 'all' && $v !== null && $v !== 1);
    return 'notifications.php' . ($q ? '?' . http_build_query($q) : '');
}
$returnUrl = nc_url(['page' => $result['page'] > 1 ? $result['page'] : null]);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Notifications — USMS</title>
    <link href="https://fonts.googleapis.com/css2?family=Material+Symbols+Outlined:wght,FILL@100..700,0..1&display=block" rel="stylesheet">
    <link rel="stylesheet" href="../assets/css/dashboard.css">
    <link rel="stylesheet" href="../assets/css/notifications.css?v=<?= filemtime(__DIR__ . '/../assets/css/notifications.css') ?>">
</head>
<body class="dashboard">
<?php include __DIR__ . '/partials/role_sidebar.php'; ?>

<div class="main-wrapper">
    <?php include __DIR__ . '/partials/tic_header.php'; ?>

    <div class="page-content">
        <div class="page-title-row" style="margin-bottom: 20px;">
            <div>
                <h2 class="page-title">Notification Centre</h2>
                <p style="font-size: 13px; color: var(--text-3); margin-top: 3px;">
                    Squad selections, clearance reminders, attendance alerts, equipment and fixture updates — all in one place.
                </p>
            </div>
        </div>

        <?php if ($flashSuccess): ?>
            <div class="usms-nc-flash is-success" role="status"><span class="material-symbols-outlined">check_circle</span><?= htmlspecialchars($flashSuccess) ?></div>
        <?php endif; ?>
        <?php if ($flashError): ?>
            <div class="usms-nc-flash is-error" role="alert"><span class="material-symbols-outlined">error</span><?= htmlspecialchars($flashError) ?></div>
        <?php endif; ?>

        <div class="usms-nc-layout">
            <!-- Filters -->
            <aside class="usms-nc-card usms-nc-filters" aria-label="Filter notifications">
                <h4>Status</h4>
                <a href="<?= nc_url(['status' => 'all', 'page' => null]) ?>" class="usms-nc-filter <?= $status === 'all' ? 'is-active' : '' ?>">
                    <span class="material-symbols-outlined">inbox</span> All <span class="usms-nc-count"><?= $total ?></span>
                </a>
                <a href="<?= nc_url(['status' => 'unread', 'page' => null]) ?>" class="usms-nc-filter <?= $status === 'unread' ? 'is-active' : '' ?>">
                    <span class="material-symbols-outlined">mark_email_unread</span> Unread <span class="usms-nc-count"><?= $unread ?></span>
                </a>
                <a href="<?= nc_url(['status' => 'read', 'page' => null]) ?>" class="usms-nc-filter <?= $status === 'read' ? 'is-active' : '' ?>">
                    <span class="material-symbols-outlined">drafts</span> Read <span class="usms-nc-count"><?= max(0, $total - $unread) ?></span>
                </a>

                <div class="usms-nc-divider"></div>
                <h4>Category</h4>
                <a href="<?= nc_url(['type' => '', 'page' => null]) ?>" class="usms-nc-filter <?= $type === '' ? 'is-active' : '' ?>">
                    <span class="material-symbols-outlined">category</span> All categories
                </a>
                <?php foreach ($byType as $tKey => $t):
                    $meta = Notification::typeMeta($tKey); ?>
                    <a href="<?= nc_url(['type' => $tKey, 'page' => null]) ?>" class="usms-nc-filter <?= $type === $tKey ? 'is-active' : '' ?>">
                        <span class="material-symbols-outlined" style="color: <?= $meta['color'] ?>;"><?= $meta['icon'] ?></span>
                        <?= htmlspecialchars($meta['label']) ?>
                        <span class="usms-nc-count"><?= (int)$t['unread'] > 0 ? (int)$t['unread'] . ' new' : (int)$t['total'] ?></span>
                    </a>
                <?php endforeach; ?>
            </aside>

            <!-- List -->
            <section class="usms-nc-card">
                <div class="usms-nc-toolbar">
                    <div>
                        <div class="usms-nc-toolbar-title">
                            <?= $type !== '' ? htmlspecialchars(Notification::typeMeta($type)['label']) : 'All notifications' ?>
                            <?= $status !== 'all' ? ' · ' . ucfirst($status) : '' ?>
                        </div>
                        <div class="usms-nc-toolbar-sub">
                            <?= $result['total'] ?> notification<?= $result['total'] === 1 ? '' : 's' ?> · <?= $unread ?> unread overall
                        </div>
                    </div>
                    <div class="usms-nc-actions">
                        <form method="POST" action="../controllers/NotificationController.php?action=mark_all_read">
                            <?= csrf_field() ?>
                            <input type="hidden" name="return" value="<?= htmlspecialchars($returnUrl) ?>">
                            <button type="submit" class="btn btn-outline btn-sm" <?= $unread ? '' : 'disabled' ?>>
                                <span class="material-symbols-outlined" style="font-size:16px;">done_all</span> Mark all read
                            </button>
                        </form>
                        <form method="POST" action="../controllers/NotificationController.php?action=clear_read"
                              onsubmit="return confirm('Delete all read notifications? This cannot be undone.');">
                            <?= csrf_field() ?>
                            <input type="hidden" name="return" value="notifications.php">
                            <button type="submit" class="btn btn-outline btn-sm" <?= ($total - $unread) > 0 ? '' : 'disabled' ?>>
                                <span class="material-symbols-outlined" style="font-size:16px;">delete_sweep</span> Clear read
                            </button>
                        </form>
                    </div>
                </div>

                <?php if (!$result['items']): ?>
                    <div class="usms-notif-empty" style="padding: 60px 24px;">
                        <span class="material-symbols-outlined">notifications_off</span>
                        <strong><?= $status === 'unread' ? 'No unread notifications' : 'Nothing here yet' ?></strong>
                        <?= $status === 'unread' ? 'You are all caught up.' : 'Updates about your squads, clearances, attendance, equipment and fixtures will appear here.' ?>
                    </div>
                <?php else: ?>
                    <?php foreach ($result['items'] as $n):
                        $meta    = Notification::typeMeta($n['type']);
                        $isRead  = (int)$n['is_read'] === 1;
                        $link    = Notification::safeLink($n['link'] ?? null);
                        $created = strtotime($n['created_at']);
                        $age     = isset($n['age_seconds']) ? (int)$n['age_seconds'] : time() - $created;
                    ?>
                        <article class="usms-nc-row <?= $isRead ? '' : 'is-unread' ?>">
                            <span class="usms-notif-icon" style="background: <?= $meta['bg'] ?>; color: <?= $meta['color'] ?>;">
                                <span class="material-symbols-outlined"><?= $meta['icon'] ?></span>
                            </span>
                            <div class="usms-nc-main">
                                <div class="usms-nc-title"><?= htmlspecialchars($n['title'] !== '' ? $n['title'] : $meta['label']) ?></div>
                                <div class="usms-nc-msg"><?= nl2br(htmlspecialchars($n['message'])) ?></div>
                                <div class="usms-nc-meta">
                                    <span class="usms-nc-tag" style="background: <?= $meta['bg'] ?>; color: <?= $meta['color'] ?>;"><?= htmlspecialchars($meta['label']) ?></span>
                                    <span title="<?= date('l, M j Y g:i A', $created) ?>"><?= Notification::ago(max(0, $age)) ?> · <?= date('M j, g:i A', $created) ?></span>
                                    <?php if ($link): ?>
                                        <a class="usms-nc-open" href="<?= htmlspecialchars($link) ?>">Open &rarr;</a>
                                    <?php endif; ?>
                                </div>
                            </div>
                            <div class="usms-nc-row-actions">
                                <form method="POST" action="../controllers/NotificationController.php?action=<?= $isRead ? 'mark_unread' : 'mark_read' ?>">
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="id" value="<?= (int)$n['notification_id'] ?>">
                                    <input type="hidden" name="return" value="<?= htmlspecialchars($returnUrl) ?>">
                                    <button type="submit" class="usms-nc-iconbtn" title="<?= $isRead ? 'Mark as unread' : 'Mark as read' ?>" aria-label="<?= $isRead ? 'Mark as unread' : 'Mark as read' ?>">
                                        <span class="material-symbols-outlined"><?= $isRead ? 'mark_email_unread' : 'mark_email_read' ?></span>
                                    </button>
                                </form>
                                <form method="POST" action="../controllers/NotificationController.php?action=delete">
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="id" value="<?= (int)$n['notification_id'] ?>">
                                    <input type="hidden" name="return" value="<?= htmlspecialchars($returnUrl) ?>">
                                    <button type="submit" class="usms-nc-iconbtn is-danger" title="Delete" aria-label="Delete notification">
                                        <span class="material-symbols-outlined">delete</span>
                                    </button>
                                </form>
                            </div>
                        </article>
                    <?php endforeach; ?>

                    <?php if ($result['pages'] > 1): ?>
                        <nav class="usms-nc-pager" aria-label="Pagination">
                            <?php if ($result['page'] > 1): ?>
                                <a href="<?= nc_url(['page' => $result['page'] - 1]) ?>"><span class="material-symbols-outlined" style="font-size:16px;">chevron_left</span> Newer</a>
                            <?php else: ?>
                                <span class="is-disabled"><span class="material-symbols-outlined" style="font-size:16px;">chevron_left</span> Newer</span>
                            <?php endif; ?>
                            <span>Page <?= $result['page'] ?> of <?= $result['pages'] ?></span>
                            <?php if ($result['page'] < $result['pages']): ?>
                                <a href="<?= nc_url(['page' => $result['page'] + 1]) ?>">Older <span class="material-symbols-outlined" style="font-size:16px;">chevron_right</span></a>
                            <?php else: ?>
                                <span class="is-disabled">Older <span class="material-symbols-outlined" style="font-size:16px;">chevron_right</span></span>
                            <?php endif; ?>
                        </nav>
                    <?php endif; ?>
                <?php endif; ?>
            </section>
        </div>
    </div>
</div>
<script src="../assets/js/dashboard.js"></script>
</body>
</html>
