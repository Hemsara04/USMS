<?php
require_once __DIR__ . '/../config/session.php';
require_once __DIR__ . '/../config/csrf.php';
require_once __DIR__ . '/../config/sanitize.php';
usms_start_session();

$errorMsg   = $_SESSION['error'] ?? '';
$successMsg = $_SESSION['success'] ?? '';
$oldEmail   = $_SESSION['old_fp_email'] ?? '';
unset($_SESSION['error'], $_SESSION['success']);

// Step 2 is shown while a verified email lookup is still valid (10 minutes).
$reset = $_SESSION['pw_reset'] ?? null;
if ($reset && ($reset['expires'] ?? 0) < time()) {
    unset($_SESSION['pw_reset']);
    $reset = null;
    if ($errorMsg === '') {
        $errorMsg = 'Your reset session expired. Enter your email to start again.';
    }
}
$step = $reset ? 2 : 1;
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Forgot Password - UOC Sports Management</title>
    <link rel="stylesheet" href="../assets/css/style.css">
    <link rel="stylesheet" href="../assets/css/auth.css?v=<?= filemtime(__DIR__ . '/../assets/css/auth.css') ?>">
</head>
<body>

    <div class="auth-wrapper">

        <div class="auth-sidebar">
            <div class="auth-sidebar-bg"></div>
            <div class="auth-sidebar-content">
                <h1 class="auth-sidebar-title">RECOVER<br>ACCOUNT</h1>
                <p class="auth-sidebar-subtitle">University of Colombo Sports Portal</p>
            </div>
        </div>

        <div class="auth-main">
            <div class="auth-card" style="max-width: 500px;">

                <div class="auth-header" style="margin-bottom: 1.1rem;">
                    <h2 class="auth-title">Reset Password</h2>
                    <p class="auth-subtitle">Verify your identity with your security question</p>
                </div>

                <div class="auth-steps" aria-label="Progress">
                    <div class="auth-step <?= $step === 1 ? 'is-active' : 'is-done' ?>"><span class="auth-step-num"><?= $step === 1 ? '1' : '&#10003;' ?></span> Find account</div>
                    <div class="auth-step-line"></div>
                    <div class="auth-step <?= $step === 2 ? 'is-active' : '' ?>"><span class="auth-step-num">2</span> Answer &amp; reset</div>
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

                <?php if ($step === 1): ?>
                    <!-- Step 1: identify the account -->
                    <form action="../controllers/AuthController.php?action=forgot_lookup" method="POST" data-once>
                        <?= csrf_field() ?>
                        <div class="auth-form-group">
                            <label class="auth-form-label" for="email">Registered Email Address</label>
                            <div class="auth-input-wrapper">
                                <svg class="auth-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M4 4h16c1.1 0 2 .9 2 2v12c0 1.1-.9 2-2 2H4c-1.1 0-2-.9-2-2V6c0-1.1.9-2 2-2z"></path><polyline points="22,6 12,13 2,6"></polyline></svg>
                                <input type="email" id="email" name="email" class="auth-input" placeholder="student@uoc.ac.lk" value="<?= e($oldEmail) ?>" autocomplete="email" required autofocus>
                            </div>
                            <div class="auth-hint">We'll show the security question you chose when you registered.</div>
                        </div>
                        <button type="submit" class="btn btn-primary auth-btn" data-busy="Looking up…">Continue</button>
                    </form>
                <?php else: ?>
                    <!-- Step 2: answer the account's own question and choose a new password -->
                    <div class="auth-identity">
                        <span>Resetting password for <strong><?= e($reset['email']) ?></strong></span>
                        <a href="../controllers/AuthController.php?action=forgot_restart" class="auth-link" style="font-size: 0.8rem;">Not you?</a>
                    </div>

                    <form action="../controllers/AuthController.php?action=forgot_password" method="POST" data-once>
                        <?= csrf_field() ?>
                        <div class="auth-panel">
                            <div class="auth-form-group" style="margin-bottom: 0.6rem;">
                                <span class="auth-form-label">Your Security Question</span>
                                <div class="auth-question"><?= e($reset['question']) ?></div>
                            </div>
                            <div class="auth-form-group" style="margin-bottom: 0;">
                                <label class="auth-form-label" for="security_answer">Your Secret Answer</label>
                                <div class="auth-input-wrapper">
                                    <svg class="auth-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M21 2l-2 2m-6.5 6.5l-3 3-1.5-1.5-3 3 1.5 1.5-3 3 1.5 1.5 4.5-4.5m10-10l-2 2"></path><circle cx="16.5" cy="7.5" r="3.5"></circle></svg>
                                    <input type="text" id="security_answer" name="security_answer" class="auth-input" placeholder="Enter your secret answer" autocomplete="off" required autofocus>
                                </div>
                                <div class="auth-hint">Not case-sensitive. After 5 incorrect answers, reset is locked for 15 minutes.</div>
                            </div>
                        </div>

                        <div class="auth-grid-2">
                            <div class="auth-form-group">
                                <label class="auth-form-label" for="new_password">New Password</label>
                                <div class="auth-input-wrapper">
                                    <svg class="auth-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="11" width="18" height="11" rx="2" ry="2"></rect><path d="M7 11V7a5 5 0 0 1 10 0v4"></path></svg>
                                    <input type="password" id="new_password" name="new_password" class="auth-input has-toggle" placeholder="••••••••" minlength="8" maxlength="72" autocomplete="new-password" required>
                                    <button type="button" class="password-toggle-btn" onclick="togglePasswordVisibility('new_password', this)" aria-label="Show password">
                                        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"></path><circle cx="12" cy="12" r="3"></circle></svg>
                                    </button>
                                </div>
                                <div class="pw-meter" data-strength-for="new_password" data-strength-label="pw-meter-label" data-score="0" aria-hidden="true"><span></span><span></span><span></span><span></span></div>
                                <div class="pw-meter-label" id="pw-meter-label" aria-live="polite"></div>
                            </div>
                            <div class="auth-form-group">
                                <label class="auth-form-label" for="confirm_password">Confirm Password</label>
                                <div class="auth-input-wrapper">
                                    <svg class="auth-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="11" width="18" height="11" rx="2" ry="2"></rect><path d="M7 11V7a5 5 0 0 1 10 0v4"></path></svg>
                                    <input type="password" id="confirm_password" name="confirm_password" class="auth-input has-toggle" placeholder="••••••••" minlength="8" maxlength="72" autocomplete="new-password" data-match-for="new_password" required>
                                    <button type="button" class="password-toggle-btn" onclick="togglePasswordVisibility('confirm_password', this)" aria-label="Show password">
                                        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"></path><circle cx="12" cy="12" r="3"></circle></svg>
                                    </button>
                                </div>
                                <div class="auth-hint">8+ characters with letters and numbers</div>
                            </div>
                        </div>

                        <button type="submit" class="btn btn-primary auth-btn" data-busy="Resetting…">Reset Password</button>
                    </form>
                <?php endif; ?>

                <div class="auth-footer">
                    Remember your password? <a href="login.php" class="auth-link">Back to Log In</a>
                </div>

            </div>
        </div>

    </div>

    <script src="../assets/js/auth.js?v=<?= filemtime(__DIR__ . '/../assets/js/auth.js') ?>"></script>
</body>
</html>
