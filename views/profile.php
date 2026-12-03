<?php
/**
 * Universal User Profile & Account Settings
 * USMS - University Sports Management System
 * Accessible to all system roles: Athlete, Coach, TIC, Medical Officer, President, Admin
 */

require_once __DIR__ . '/../config/auth_guard.php';

$userId   = $_SESSION['user_id'] ?? null;
$userRole = $_SESSION['role'] ?? 'User';

if (!$userId) {
    header('Location: login.php');
    exit;
}

require_once __DIR__ . '/../config/csrf.php';
require_once __DIR__ . '/../models/User.php';
$userModel = new User();
$userProfile = $userModel->getFullProfileDetails($userId);
$accountRow = $userModel->findByEmailOrUsername($userProfile['email'] ?? '');
$hasDefaultAnswer = $accountRow ? $userModel->hasDefaultSecurityAnswer($accountRow) : false;
$currentQuestion = (string)($accountRow['security_question'] ?? '');

if (!$userProfile) {
    die("User profile could not be loaded.");
}

$pageTitle = 'Account Profile & Security';
$flashSuccess = $_SESSION['flash_success'] ?? null;
$flashError   = $_SESSION['flash_error'] ?? null;
unset($_SESSION['flash_success'], $_SESSION['flash_error']);

// Role badge styling
$roleColor = 'var(--teal)';
$roleBg    = 'var(--teal-light)';
$roleIcon  = 'person';

if ($userRole === 'Coach') {
    $roleColor = 'var(--accent)';
    $roleBg    = 'var(--accent-bg)';
    $roleIcon  = 'sports';
} elseif ($userRole === 'TIC') {
    $roleColor = '#D97706';
    $roleBg    = '#FFFBEB';
    $roleIcon  = 'supervisor_account';
} elseif ($userRole === 'Medical_Officer' || $userRole === 'Physiotherapist') {
    $roleColor = '#059669';
    $roleBg    = '#ECFDF5';
    $roleIcon  = 'medical_services';
} elseif ($userRole === 'President') {
    $roleColor = '#7C3AED';
    $roleBg    = '#F5F3FF';
    $roleIcon  = 'shield_person';
} elseif ($userRole === 'System_Admin') {
    $roleColor = '#DC2626';
    $roleBg    = '#FEF2F2';
    $roleIcon  = 'admin_panel_settings';
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= htmlspecialchars($pageTitle) ?> — USMS</title>
    <link href="https://fonts.googleapis.com/css2?family=Material+Symbols+Outlined:wght,FILL@100..700,0..1&display=block" rel="stylesheet">
    <link rel="stylesheet" href="../assets/css/dashboard.css">
    <style>
        .profile-grid {
            display: grid;
            grid-template-columns: 360px 1fr;
            gap: 24px;
            align-items: start;
        }
        @media (max-width: 1024px) {
            .profile-grid {
                grid-template-columns: 1fr;
            }
        }
        .profile-hero-card {
            background: var(--card);
            border: 1px solid var(--border);
            border-radius: var(--r-lg);
            padding: 28px 24px;
            text-align: center;
            box-shadow: var(--shadow-xs);
        }
        .profile-avatar-large {
            width: 88px;
            height: 88px;
            border-radius: 50%;
            background: linear-gradient(135deg, var(--side-bg), #1e293b);
            color: #ffffff;
            font-size: 34px;
            font-weight: 800;
            display: flex;
            align-items: center;
            justify-content: center;
            margin: 0 auto 16px auto;
            border: 4px solid var(--card);
            box-shadow: 0 4px 14px rgba(0,0,0,0.12);
        }
        .profile-fullname {
            font-size: 20px;
            font-weight: 800;
            color: var(--text-1);
            margin-bottom: 4px;
        }
        .profile-handle {
            font-size: 13px;
            color: var(--text-3);
            margin-bottom: 14px;
        }
        .role-tag-pill {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            padding: 4px 12px;
            border-radius: 20px;
            font-size: 12px;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 0.04em;
        }
        .meta-list {
            margin-top: 24px;
            padding-top: 20px;
            border-top: 1px solid var(--border);
            text-align: left;
        }
        .meta-row {
            display: flex;
            justify-content: space-between;
            align-items: center;
            padding: 10px 0;
            border-bottom: 1px dashed var(--border);
            font-size: 13px;
        }
        .meta-row:last-child {
            border-bottom: none;
        }
        .meta-label {
            color: var(--text-3);
            font-weight: 500;
        }
        .meta-value {
            color: var(--text-1);
            font-weight: 700;
            text-align: right;
        }
        .settings-card {
            background: var(--card);
            border: 1px solid var(--border);
            border-radius: var(--r-lg);
            padding: 24px;
            margin-bottom: 24px;
            box-shadow: var(--shadow-xs);
        }
        .settings-card-header {
            display: flex;
            align-items: center;
            gap: 10px;
            margin-bottom: 18px;
            padding-bottom: 14px;
            border-bottom: 1px solid var(--border);
        }
        .settings-card-title {
            font-size: 16px;
            font-weight: 700;
            color: var(--text-1);
        }
        .form-grid-2 {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 16px;
        }
        @media (max-width: 640px) {
            .form-grid-2 {
                grid-template-columns: 1fr;
            }
        }
        .input-readonly {
            background: #F8FAFC !important;
            color: var(--text-3) !important;
            cursor: not-allowed;
            border-color: #E2E8F0 !important;
        }
    </style>
</head>
<body class="dashboard">

<?php include __DIR__ . '/partials/role_sidebar.php'; ?>

<div class="main-wrapper">
    <?php include __DIR__ . '/partials/tic_header.php'; ?>

    <div class="page-content">

        <!-- Page Header -->
        <div class="page-title-row" style="margin-bottom: 24px;">
            <div>
                <h2 class="page-title">Account Profile & Security Settings</h2>
                <p style="font-size: 13px; color: var(--text-3); margin-top: 3px;">
                    Review your official university credentials, update direct contact details, and manage password security.
                </p>
            </div>
            <div>
                <span class="role-tag-pill" style="background: <?= $roleBg ?>; color: <?= $roleColor ?>; border: 1px solid <?= $roleColor ?>33;">
                    <span class="material-symbols-outlined" style="font-size: 16px;"><?= $roleIcon ?></span>
                    <?= htmlspecialchars($userRole) ?>
                </span>
            </div>
        </div>

        <?php if (!empty($flashSuccess)): ?>
            <div style="background: #F0FDF4; border: 1px solid #BBF7D0; color: #166534; padding: 12px 18px; border-radius: var(--r); margin-bottom: 20px; display: flex; align-items: center; gap: 10px; font-size: 13.5px;">
                <span class="material-symbols-outlined" style="color: #16A34A; font-size: 20px;">check_circle</span>
                <span><?= htmlspecialchars($flashSuccess) ?></span>
            </div>
        <?php endif; ?>

        <?php if (!empty($flashError)): ?>
            <div style="background: #FEF2F2; border: 1px solid #FECACA; color: #991B1B; padding: 12px 18px; border-radius: var(--r); margin-bottom: 20px; display: flex; align-items: center; gap: 10px; font-size: 13.5px;">
                <span class="material-symbols-outlined" style="color: #DC2626; font-size: 20px;">error</span>
                <span><?= htmlspecialchars($flashError) ?></span>
            </div>
        <?php endif; ?>

        <!-- Two-Column Profile & Settings Grid -->
        <div class="profile-grid">
            
            <!-- Left: Profile Summary Card -->
            <div class="profile-hero-card">
                <div class="profile-avatar-large">
                    <?= strtoupper(substr($userProfile['username'], 0, 1)) ?>
                </div>

                <div class="profile-fullname"><?= htmlspecialchars($userProfile['full_name']) ?></div>
                <div class="profile-handle">@<?= htmlspecialchars($userProfile['username']) ?></div>

                <div style="margin-bottom: 18px;">
                    <span class="role-tag-pill" style="background: <?= $roleBg ?>; color: <?= $roleColor ?>; border: 1px solid <?= $roleColor ?>33;">
                        <span class="material-symbols-outlined" style="font-size: 15px;"><?= $roleIcon ?></span>
                        <?= htmlspecialchars($userRole) ?>
                    </span>
                </div>

                <div style="background: #F0FDF4; border: 1px solid #BBF7D0; border-radius: 8px; padding: 8px 12px; display: inline-flex; align-items: center; gap: 6px; font-size: 12px; color: #15803D; font-weight: 600;">
                    <span class="material-symbols-outlined" style="font-size: 16px;">verified</span>
                    Authenticated & Verified
                </div>

                <div class="meta-list">
                    <div class="meta-row">
                        <span class="meta-label">User ID</span>
                        <span class="meta-value">USR-<?= str_pad($userProfile['user_id'], 4, '0', STR_PAD_LEFT) ?></span>
                    </div>
                    <div class="meta-row">
                        <span class="meta-label">Primary Email</span>
                        <span class="meta-value" style="font-size: 12px;"><?= htmlspecialchars($userProfile['email']) ?></span>
                    </div>
                    <div class="meta-row">
                        <span class="meta-label">Direct Phone</span>
                        <span class="meta-value"><?= htmlspecialchars($userProfile['phone_number'] ?: 'Not Provided') ?></span>
                    </div>

                    <?php foreach ($userProfile['meta'] as $mLabel => $mVal): ?>
                        <div class="meta-row">
                            <span class="meta-label"><?= htmlspecialchars($mLabel) ?></span>
                            <span class="meta-value"><?= htmlspecialchars($mVal) ?></span>
                        </div>
                    <?php endforeach; ?>
                </div>
            </div>

            <!-- Right: Settings & Password Forms -->
            <div>
                
                <!-- Section 1: Update Contact Details -->
                <div class="settings-card">
                    <div class="settings-card-header">
                        <span class="material-symbols-outlined" style="color: var(--teal); font-size: 22px;">contact_mail</span>
                        <div>
                            <div class="settings-card-title">Contact & Communication Details</div>
                            <div style="font-size: 12px; color: var(--text-3);">Keep your official university email and mobile phone number current.</div>
                        </div>
                    </div>

                    <form action="../controllers/AuthController.php?action=update_profile" method="POST">
                        <?= csrf_field() ?>
                        <div class="form-grid-2">
                            <div class="form-group">
                                <label class="form-label">System Username</label>
                                <input type="text" class="form-input input-readonly" value="<?= htmlspecialchars($userProfile['username']) ?>" readonly>
                                <span style="font-size: 11px; color: var(--text-3); margin-top: 3px; display: block;">Username is fixed to your registration record.</span>
                            </div>

                            <div class="form-group">
                                <label class="form-label">System Authority Role</label>
                                <input type="text" class="form-input input-readonly" value="<?= htmlspecialchars($userRole) ?>" readonly>
                                <span style="font-size: 11px; color: var(--text-3); margin-top: 3px; display: block;">Managed via Central Administration.</span>
                            </div>
                        </div>

                        <div class="form-grid-2" style="margin-top: 12px;">
                            <div class="form-group">
                                <label class="form-label">Official University Email <span style="color: var(--danger)">*</span></label>
                                <input type="email" name="email" class="form-input" value="<?= htmlspecialchars($userProfile['email']) ?>" required>
                            </div>

                            <div class="form-group">
                                <label class="form-label">Contact Phone Number <span style="color: var(--danger)">*</span></label>
                                <input type="text" name="phone_number" class="form-input" value="<?= htmlspecialchars($userProfile['phone_number'] ?: '+94 11 258 1835') ?>" required>
                            </div>
                        </div>

                        <div style="margin-top: 18px; text-align: right;">
                            <button type="submit" class="btn btn-teal">
                                <span class="material-symbols-outlined" style="font-size: 16px;">save</span>
                                Save Contact Changes
                            </button>
                        </div>
                    </form>
                </div>

                <!-- Section 2: Security & Password Management -->
                <div class="settings-card" id="security">
                    <div class="settings-card-header">
                        <span class="material-symbols-outlined" style="color: #2563EB; font-size: 22px;">lock_reset</span>
                        <div>
                            <div class="settings-card-title">Security & Password Management</div>
                            <div style="font-size: 12px; color: var(--text-3);">Update your account credentials using your current password verification.</div>
                        </div>
                    </div>

                    <form action="../controllers/AuthController.php?action=change_password" method="POST">
                        <?= csrf_field() ?>
                        <div class="form-group" style="margin-bottom: 14px;">
                            <label class="form-label">Current Account Password <span style="color: var(--danger)">*</span></label>
                            <input type="password" name="current_password" class="form-input" placeholder="Enter your current password" autocomplete="current-password" required>
                        </div>

                        <div class="form-grid-2">
                            <div class="form-group">
                                <label class="form-label">New Password <span style="color: var(--danger)">*</span></label>
                                <input type="password" name="new_password" class="form-input" placeholder="8+ characters, letters &amp; numbers" minlength="8" maxlength="72" autocomplete="new-password" required>
                            </div>

                            <div class="form-group">
                                <label class="form-label">Confirm New Password <span style="color: var(--danger)">*</span></label>
                                <input type="password" name="confirm_password" class="form-input" placeholder="Re-enter new password" minlength="8" maxlength="72" autocomplete="new-password" required>
                            </div>
                        </div>

                        <div style="background: #F8FAFC; border: 1px solid var(--border); border-radius: 6px; padding: 10px 14px; margin-top: 14px; font-size: 12px; color: var(--text-3); line-height: 1.4;">
                            <span class="material-symbols-outlined" style="font-size: 15px; vertical-align: middle; color: #2563EB;">shield</span>
                            Passwords are stored as bcrypt hashes. Use at least 8 characters with letters and numbers; mixing in uppercase letters and symbols makes it stronger.
                        </div>

                        <div style="margin-top: 18px; text-align: right;">
                            <button type="submit" class="btn btn-outline" style="border-color: #2563EB; color: #2563EB;">
                                <span class="material-symbols-outlined" style="font-size: 16px;">key</span>
                                Update Account Password
                            </button>
                        </div>
                    </form>
                </div>

                <!-- Section 3: Password-recovery security question -->
                <div class="settings-card" id="security-question">
                    <div class="settings-card-header">
                        <span class="material-symbols-outlined" style="color: #7C3AED; font-size: 22px;">quiz</span>
                        <div>
                            <div class="settings-card-title">Password Recovery Question</div>
                            <div style="font-size: 12px; color: var(--text-3);">Used on the "Forgot Password" page to confirm it is really you.</div>
                        </div>
                    </div>
                    <?php if ($hasDefaultAnswer): ?>
                        <div style="background: #FFFBEB; border: 1px solid #FDE68A; color: #92400E; border-radius: 8px; padding: 10px 14px; margin-bottom: 16px; font-size: 12.5px; line-height: 1.45; display: flex; gap: 8px; align-items: flex-start;">
                            <span class="material-symbols-outlined" style="font-size: 18px; color: #D97706;">warning</span>
                            <span>Your account still uses a shared default security answer, so anyone who knows it could reset your password. Choose your own question and answer below.</span>
                        </div>
                    <?php endif; ?>
                    <form action="../controllers/AuthController.php?action=update_security_question" method="POST">
                        <?= csrf_field() ?>
                        <div class="form-group" style="margin-bottom: 14px;">
                            <label class="form-label" for="security_question">Security Question <span style="color: var(--danger)">*</span></label>
                            <select name="security_question" id="security_question" class="form-input" required>
                                <?php foreach (User::SECURITY_QUESTIONS as $question): ?>
                                    <option value="<?= htmlspecialchars($question) ?>" <?= $question === $currentQuestion ? 'selected' : '' ?>><?= htmlspecialchars($question) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="form-grid-2">
                            <div class="form-group">
                                <label class="form-label" for="security_answer">New Secret Answer <span style="color: var(--danger)">*</span></label>
                                <input type="text" name="security_answer" id="security_answer" class="form-input" placeholder="Not case-sensitive" minlength="2" maxlength="100" autocomplete="off" required>
                            </div>
                            <div class="form-group">
                                <label class="form-label" for="sq_current_password">Current Password <span style="color: var(--danger)">*</span></label>
                                <input type="password" name="current_password" id="sq_current_password" class="form-input" placeholder="Confirm it's you" autocomplete="current-password" required>
                            </div>
                        </div>
                        <div style="margin-top: 18px; text-align: right;">
                            <button type="submit" class="btn btn-outline" style="border-color: #7C3AED; color: #7C3AED;">
                                <span class="material-symbols-outlined" style="font-size: 16px;">verified_user</span>
                                Save Security Question
                            </button>
                        </div>
                    </form>
                </div>

            </div>

        </div>

    </div>
</div>

<script src="../assets/js/dashboard.js"></script>
</body>
</html>
