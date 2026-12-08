<?php
require_once __DIR__ . '/../config/session.php';
require_once __DIR__ . '/../config/csrf.php';
require_once __DIR__ . '/../config/sanitize.php';
usms_start_session();

// Already signed in? Go straight to the right portal.
if (!empty($_SESSION['user_id']) && !usms_session_is_idle()) {
    $home = usms_role_home((string)($_SESSION['role'] ?? ''));
    if ($home !== 'login.php') {
        header('Location: ' . $home);
        exit;
    }
}

$errorMsg   = $_SESSION['error'] ?? '';
$successMsg = $_SESSION['success'] ?? '';
$oldLogin   = $_SESSION['old_login'] ?? [];
unset($_SESSION['error'], $_SESSION['success'], $_SESSION['old_login']);

$infoMsg = '';
if (isset($_GET['logged_out']) && $errorMsg === '' && $successMsg === '') {
    $infoMsg = 'You have been signed out securely.';
}

$roles = [
    ''                => 'Auto Detect from Account',
    'athlete'         => 'Athlete',
    'coach'           => 'Coach',
    'tic'             => 'TIC (Teacher in Charge)',
    'medical_officer' => 'Medical Officer',
    'president'       => 'President (Sports Council)',
    'admin'           => 'System Admin',
];
$oldRole = $oldLogin['role'] ?? '';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Login - UOC Sports Management</title>
    <link rel="stylesheet" href="../assets/css/style.css">
    <link rel="stylesheet" href="../assets/css/auth.css?v=<?= filemtime(__DIR__ . '/../assets/css/auth.css') ?>">
</head>
<body>

    <div class="auth-wrapper">

        <!-- Left Sidebar (Branding & Image) -->
        <div class="auth-sidebar">
            <div class="auth-sidebar-bg"></div>
            <div class="auth-sidebar-content">
                <h1 class="auth-sidebar-title">UOC SPORTS<br>MANAGEMENT</h1>
                <p class="auth-sidebar-subtitle">University of Colombo Sports Portal</p>
            </div>
        </div>

        <!-- Right Side (Login Form) -->
        <div class="auth-main">
            <div class="auth-card">

                <div class="auth-header">
                    <h2 class="auth-title">Unified Login Portal</h2>
                    <p class="auth-subtitle">Access your sports account</p>
                </div>

                <?php if ($errorMsg !== ''): ?>
                    <div class="alert-box alert-error" role="alert">
                        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="10"></circle><line x1="12" y1="8" x2="12" y2="12"></line><line x1="12" y1="16" x2="12.01" y2="16"></line></svg>
                        <span><?= e($errorMsg) ?></span>
                    </div>
                <?php endif; ?>

                <?php if ($successMsg !== ''): ?>
                    <div class="alert-box alert-success" role="status">
                        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M22 11.08V12a10 10 0 1 1-5.93-9.14"></path><polyline points="22 4 12 14.01 9 11.01"></polyline></svg>
                        <span><?= e($successMsg) ?></span>
                    </div>
                <?php endif; ?>

                <?php if ($infoMsg !== ''): ?>
                    <div class="alert-box alert-info" role="status">
                        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="3" y="11" width="18" height="11" rx="2" ry="2"></rect><path d="M7 11V7a5 5 0 0 1 10 0v4"></path></svg>
                        <span><?= e($infoMsg) ?></span>
                    </div>
                <?php endif; ?>

                <form action="../controllers/AuthController.php?action=login" method="POST" data-once>
                    <?= csrf_field() ?>

                    <div class="auth-form-group">
                        <label class="auth-form-label" for="username">Email / Username</label>
                        <div class="auth-input-wrapper">
                            <svg class="auth-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"></path><circle cx="12" cy="7" r="4"></circle></svg>
                            <input type="text" id="username" name="username" class="auth-input" placeholder="Email or Username" value="<?= e($oldLogin['username'] ?? '') ?>" autocomplete="username" required <?= empty($oldLogin['username']) ? 'autofocus' : '' ?>>
                        </div>
                    </div>

                    <div class="auth-form-group">
                        <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 0.4rem;">
                            <label class="auth-form-label" for="password" style="margin-bottom: 0;">Password</label>
                            <a href="forgot_password.php" class="auth-link" style="font-size: 0.8rem; font-weight: 500;">Forgot Password?</a>
                        </div>
                        <div class="auth-input-wrapper">
                            <svg class="auth-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="11" width="18" height="11" rx="2" ry="2"></rect><path d="M7 11V7a5 5 0 0 1 10 0v4"></path></svg>
                            <input type="password" id="password" name="password" class="auth-input has-toggle" placeholder="••••••••" autocomplete="current-password" data-caps-warning="caps-warning" required <?= !empty($oldLogin['username']) ? 'autofocus' : '' ?>>
                            <button type="button" class="password-toggle-btn" onclick="togglePasswordVisibility('password', this)" aria-label="Show password" title="Toggle password visibility">
                                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"></path><circle cx="12" cy="12" r="3"></circle></svg>
                            </button>
                        </div>
                        <div class="caps-warning" id="caps-warning">Caps Lock is on.</div>
                    </div>

                    <div class="auth-form-group">
                        <label class="auth-form-label" for="role">Select your role</label>
                        <div class="auth-input-wrapper">
                            <svg class="auth-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="2" y="7" width="20" height="14" rx="2" ry="2"></rect><path d="M16 21V5a2 2 0 0 0-2-2h-4a2 2 0 0 0-2 2v16"></path></svg>
                            <select id="role" name="role" class="auth-input">
                                <?php foreach ($roles as $value => $label): ?>
                                    <option value="<?= e($value) ?>" <?= $oldRole === $value ? 'selected' : '' ?>><?= e($label) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    </div>

                    <button type="submit" class="btn btn-success auth-btn" data-busy="Signing in…">Log In</button>
                </form>

                <div class="auth-footer">
                    Don't have an account? <a href="register.php" id="register-link" class="auth-link">Register here</a>
                </div>

            </div>
        </div>

    </div>

    <script src="../assets/js/auth.js?v=<?= filemtime(__DIR__ . '/../assets/js/auth.js') ?>"></script>
</body>
</html>
