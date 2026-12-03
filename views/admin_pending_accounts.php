<?php
/**
 * Pending Registrations (System Administrator)
 * USMS - University Sports Management System
 *
 * Sports Council Presidents self-register with their student index; their accounts stay
 * "Pending" until an administrator approves them here. Approval/decline is handled by
 * AuthController (approve_account / reject_account) and the applicant is notified.
 */
require_once __DIR__ . '/../config/auth_guard.php';
requireRole(['System_Admin', 'Admin']);
require_once __DIR__ . '/../config/csrf.php';
require_once __DIR__ . '/../models/User.php';

$activeAdminPage = 'pending';
$userModel = new User();
$pending = $userModel->getPendingAccounts();

$flashSuccess = $_SESSION['flash_success'] ?? null;
$flashError   = $_SESSION['flash_error'] ?? null;
unset($_SESSION['flash_success'], $_SESSION['flash_error']);
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Pending Registrations | USMS Admin</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&family=Material+Symbols+Outlined">
    <style>
        .admin-alert { display:flex; align-items:center; gap:12px; padding:14px 18px; border-radius:8px; margin-bottom:20px; font-size:14px; font-weight:500; }
        .success-alert { background:#ecfdf3; color:#067647; border:1px solid #abefc6; }
        .error-alert { background:#fef3f2; color:#b42318; border:1px solid #fecdca; }
        .pending-actions { display:flex; gap:8px; justify-content:flex-end; }
        .pending-actions form { margin:0; }
        .pending-approve, .pending-reject { min-height:36px; display:inline-flex; align-items:center; gap:6px; padding:0 14px; border-radius:8px; font-weight:700; font-size:13px; cursor:pointer; }
        .pending-approve { color:#fff; background:#067647; border:1px solid #067647; }
        .pending-approve:hover { background:#05603a; }
        .pending-reject { color:#b42318; background:#fff; border:1px solid #fecdca; }
        .pending-reject:hover { background:#fef3f2; }
        .pending-approve .material-symbols-outlined, .pending-reject .material-symbols-outlined { font-size:18px; }
        .pending-who strong { display:block; }
        .pending-who span { color:var(--admin-muted); font-size:13px; }
        .pending-empty { padding:48px 22px; text-align:center; color:var(--admin-muted); }
        .pending-empty .material-symbols-outlined { display:block; font-size:44px; color:#cbd5e1; margin-bottom:8px; }
        .pending-note { margin-top:18px; padding:14px 18px; border:1px dashed var(--admin-border); border-radius:10px; color:#475467; font-size:13px; line-height:1.55; background:#fff; }
    </style>
</head>
<body>
<div class="admin-shell">
    <?php require __DIR__ . '/partials/admin_sidebar.php'; ?>
    <main class="admin-main">
        <header class="admin-topbar">
            <div class="admin-search"><span class="material-symbols-outlined">how_to_reg</span> Registration approvals</div>
            <div class="admin-top-actions">
                <?php $bellButtonClass = 'admin-icon-button'; include __DIR__ . '/partials/notification_bell.php'; ?>
                <a href="profile.php" class="admin-icon-button" aria-label="Profile" title="My Profile" style="text-decoration:none; color:inherit;">
                    <span class="material-symbols-outlined">account_circle</span>
                </a>
                <a href="../controllers/AuthController.php?action=logout" class="admin-logout" style="text-decoration:none; color:inherit;">
                    <span class="material-symbols-outlined">logout</span> Logout
                </a>
            </div>
        </header>

        <section class="admin-content">
            <?php if ($flashSuccess): ?>
                <div class="admin-alert success-alert" role="status"><span class="material-symbols-outlined">check_circle</span><div><?= htmlspecialchars($flashSuccess) ?></div></div>
            <?php endif; ?>
            <?php if ($flashError): ?>
                <div class="admin-alert error-alert" role="alert"><span class="material-symbols-outlined">error</span><div><?= htmlspecialchars($flashError) ?></div></div>
            <?php endif; ?>

            <div class="admin-page-header">
                <div>
                    <h1>Pending Registrations</h1>
                    <p>Self-registered Sports Council President accounts wait here until you verify the student index and approve them. Applicants are notified of the decision.</p>
                </div>
                <span class="admin-chip <?= $pending ? 'warning' : 'success' ?>"><?= count($pending) ?> awaiting review</span>
            </div>

            <section class="admin-card">
                <div class="admin-card-header">
                    <div>
                        <h2>Awaiting approval</h2>
                        <p>Oldest requests first</p>
                    </div>
                </div>

                <?php if (!$pending): ?>
                    <div class="pending-empty">
                        <span class="material-symbols-outlined">task_alt</span>
                        No registrations are waiting for approval.
                    </div>
                <?php else: ?>
                    <div class="admin-table-wrap">
                        <table class="admin-table">
                            <thead>
                                <tr><th>Applicant</th><th>Requested role</th><th>Student index</th><th>Phone</th><th>Registered</th><th></th></tr>
                            </thead>
                            <tbody>
                            <?php foreach ($pending as $acct): ?>
                                <tr>
                                    <td class="pending-who">
                                        <strong><?= htmlspecialchars(ucwords(str_replace('_', ' ', $acct['username']))) ?></strong>
                                        <span><?= htmlspecialchars($acct['email']) ?></span>
                                    </td>
                                    <td><span class="admin-chip neutral"><?= htmlspecialchars(usms_role_label($acct['role'])) ?></span></td>
                                    <td><?= htmlspecialchars($acct['reference_no'] ?: '—') ?></td>
                                    <td><?= htmlspecialchars($acct['phone_number'] ?: '—') ?></td>
                                    <td><?= $acct['created_at'] ? date('M j, Y g:i A', strtotime($acct['created_at'])) : '—' ?></td>
                                    <td>
                                        <div class="pending-actions">
                                            <form method="POST" action="../controllers/AuthController.php?action=approve_account">
                                                <?= csrf_field() ?>
                                                <input type="hidden" name="user_id" value="<?= (int)$acct['user_id'] ?>">
                                                <button type="submit" class="pending-approve"><span class="material-symbols-outlined">check</span> Approve</button>
                                            </form>
                                            <form method="POST" action="../controllers/AuthController.php?action=reject_account"
                                                  onsubmit="return confirm('Decline and remove this registration? The applicant will need to register again.');">
                                                <?= csrf_field() ?>
                                                <input type="hidden" name="user_id" value="<?= (int)$acct['user_id'] ?>">
                                                <button type="submit" class="pending-reject"><span class="material-symbols-outlined">close</span> Decline</button>
                                            </form>
                                        </div>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>
            </section>

            <div class="pending-note">
                <strong>Staff accounts</strong> (Coach, TIC, Medical Officer) are not self-registered — create them from
                <a href="admin_user_management.php">User Management</a>. Athletes are activated immediately when they register.
            </div>
        </section>
    </main>
</div>
</body>
</html>
