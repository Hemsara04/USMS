<?php
require_once __DIR__ . '/../config/session.php';
require_once __DIR__ . '/../config/csrf.php';
require_once __DIR__ . '/../config/sanitize.php';
require_once __DIR__ . '/../models/User.php';
usms_start_session();

$errorMsg    = $_SESSION['error'] ?? '';
$old         = $_SESSION['old_input'] ?? [];
$fieldErrors = $_SESSION['field_errors'] ?? [];
unset($_SESSION['error'], $_SESSION['old_input'], $_SESSION['field_errors']);

$userModel = new User();
$sports    = $userModel->getSports();
$season    = $userModel->activeSeason();

$role = $old['role'] ?? (($_GET['role'] ?? '') === 'president' ? 'president' : 'athlete');
$role = in_array($role, ['athlete', 'president'], true) ? $role : 'athlete';

$faculties = [
    'Faculty of Science', 'Faculty of Arts', 'Faculty of Medicine', 'Faculty of Management & Finance',
    'Faculty of Technology', 'Faculty of Law', 'UCSC', 'Faculty of Education', 'Faculty of Nursing',
    'Faculty of Indigenous Medicine',
];

/** Old value helper */
function old_val(array $old, string $key, string $default = ''): string {
    return e($old[$key] ?? $default);
}
/** Field error markup + invalid class helpers */
function field_error(array $errors, string $key): string {
    return isset($errors[$key]) ? '<div class="auth-field-error" id="err-' . e($key) . '">' . e($errors[$key]) . '</div>' : '';
}
function invalid(array $errors, string $key): string {
    return isset($errors[$key]) ? ' is-invalid" aria-invalid="true" aria-describedby="err-' . e($key) : '';
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Register - UOC Sports Management</title>
    <link rel="stylesheet" href="../assets/css/style.css">
    <link rel="stylesheet" href="../assets/css/auth.css?v=<?= filemtime(__DIR__ . '/../assets/css/auth.css') ?>">
</head>
<body>

    <div class="auth-wrapper">

        <div class="auth-sidebar">
            <div class="auth-sidebar-bg"></div>
            <div class="auth-sidebar-content">
                <h1 class="auth-sidebar-title" data-athlete="JOIN THE<br>TEAM" data-president="LEAD THE<br>COUNCIL">JOIN THE<br>TEAM</h1>
                <p class="auth-sidebar-subtitle">University of Colombo Sports Portal</p>
            </div>
        </div>

        <div class="auth-main" style="align-items: flex-start; padding: 2rem 1.5rem;">
            <div class="auth-card" style="max-width: 560px; margin: 0.5rem auto 2.5rem auto;">

                <div class="auth-header" style="margin-bottom: 1.15rem;">
                    <h2 class="auth-title" style="font-size: 1.65rem;">Create Account</h2>
                    <p class="auth-subtitle">Join the University of Colombo Sports Community</p>
                </div>

                <?php if ($errorMsg !== ''): ?>
                    <div class="alert-box alert-error" role="alert">
                        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="10"></circle><line x1="12" y1="8" x2="12" y2="12"></line><line x1="12" y1="16" x2="12.01" y2="16"></line></svg>
                        <span><?= e($errorMsg) ?></span>
                    </div>
                <?php endif; ?>

                <form action="../controllers/AuthController.php?action=register" method="POST" data-once>
                    <?= csrf_field() ?>

                    <!-- Who is registering? (staff accounts are created by the System Administrator) -->
                    <div class="auth-role-switch" role="radiogroup" aria-label="Account type">
                        <input type="radio" name="role" id="role-athlete" value="athlete" <?= $role === 'athlete' ? 'checked' : '' ?>>
                        <label for="role-athlete"><strong>Student Athlete</strong>Join sports &amp; track training</label>
                        <input type="radio" name="role" id="role-president" value="president" <?= $role === 'president' ? 'checked' : '' ?>>
                        <label for="role-president"><strong>Council President</strong>Requires admin approval</label>
                    </div>

                    <div class="alert-box alert-info" data-role-only="president" hidden>
                        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="10"></circle><line x1="12" y1="16" x2="12" y2="12"></line><line x1="12" y1="8" x2="12.01" y2="8"></line></svg>
                        <span>Sports Council President accounts are reviewed by the System Administrator. You'll be able to sign in once your registration is approved. Coaches, TICs and Medical Officers receive accounts from the administrator.</span>
                    </div>

                    <!-- Full Name -->
                    <div class="auth-form-group" style="margin-bottom: 0.9rem;">
                        <label class="auth-form-label" for="fullname">Full Name</label>
                        <div class="auth-input-wrapper">
                            <svg class="auth-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"></path><circle cx="12" cy="7" r="4"></circle></svg>
                            <input type="text" id="fullname" name="fullname" class="auth-input<?= invalid($fieldErrors, 'fullname') ?>" placeholder="e.g. Kasun Perera" value="<?= old_val($old, 'fullname') ?>" autocomplete="name" maxlength="255" required>
                        </div>
                        <?= field_error($fieldErrors, 'fullname') ?>
                    </div>

                    <!-- Email -->
                    <div class="auth-form-group" style="margin-bottom: 0.9rem;">
                        <label class="auth-form-label" for="email">University Email (@uoc.ac.lk)</label>
                        <div class="auth-input-wrapper">
                            <svg class="auth-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M4 4h16c1.1 0 2 .9 2 2v12c0 1.1-.9 2-2 2H4c-1.1 0-2-.9-2-2V6c0-1.1.9-2 2-2z"></path><polyline points="22,6 12,13 2,6"></polyline></svg>
                            <input type="email" id="email" name="email" class="auth-input<?= invalid($fieldErrors, 'email') ?>" placeholder="student@uoc.ac.lk" pattern=".+@uoc\.ac\.lk" title="Email address must end with @uoc.ac.lk" value="<?= old_val($old, 'email') ?>" autocomplete="email" maxlength="75" required>
                        </div>
                        <?= field_error($fieldErrors, 'email') ?: '<div class="auth-hint">Must be an official University of Colombo email (@uoc.ac.lk)</div>' ?>
                    </div>

                    <!-- Index number & Phone -->
                    <div class="auth-grid-2">
                        <div class="auth-form-group">
                            <label class="auth-form-label" for="index_number">Student Index Number</label>
                            <div class="auth-input-wrapper">
                                <svg class="auth-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M4 19.5A2.5 2.5 0 0 1 6.5 17H20"></path><path d="M6.5 2H20v20H6.5A2.5 2.5 0 0 1 4 19.5v-15A2.5 2.5 0 0 1 6.5 2z"></path></svg>
                                <input type="text" id="index_number" name="index_number" class="auth-input<?= invalid($fieldErrors, 'index_number') ?>" placeholder="e.g. SC/2023/1024" value="<?= old_val($old, 'index_number') ?>" maxlength="20" required>
                            </div>
                            <?= field_error($fieldErrors, 'index_number') ?: '<div class="auth-hint">SC/2023/1024 or 24020486</div>' ?>
                        </div>
                        <div class="auth-form-group">
                            <label class="auth-form-label" for="phone">Contact Number</label>
                            <div class="auth-input-wrapper">
                                <svg class="auth-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M22 16.92v3a2 2 0 0 1-2.18 2 19.79 19.79 0 0 1-8.63-3.07 19.5 19.5 0 0 1-6-6 19.79 19.79 0 0 1-3.07-8.67A2 2 0 0 1 4.11 2h3a2 2 0 0 1 2 1.72 12.84 12.84 0 0 0 .7 2.81 2 2 0 0 1-.45 2.11L8.09 9.91a16 16 0 0 0 6 6l1.27-1.27a2 2 0 0 1 2.11-.45 12.84 12.84 0 0 0 2.81.7A2 2 0 0 1 22 16.92z"></path></svg>
                                <input type="tel" id="phone" name="phone" class="auth-input<?= invalid($fieldErrors, 'phone') ?>" placeholder="077 123 4567" value="<?= old_val($old, 'phone') ?>" autocomplete="tel" maxlength="20" required>
                            </div>
                            <?= field_error($fieldErrors, 'phone') ?: '<div class="auth-hint">Mobile number</div>' ?>
                        </div>
                    </div>

                    <!-- Athlete-only: Faculty & Academic Year -->
                    <div class="auth-grid-2" data-role-only="athlete">
                        <div class="auth-form-group">
                            <label class="auth-form-label" for="faculty">Faculty</label>
                            <div class="auth-input-wrapper">
                                <svg class="auth-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M3 9l9-7 9 7v11a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2z"></path></svg>
                                <select id="faculty" name="faculty" class="auth-input<?= invalid($fieldErrors, 'faculty') ?>" required>
                                    <option value="" disabled <?= empty($old['faculty']) ? 'selected' : '' ?>>Select Faculty</option>
                                    <?php foreach ($faculties as $f): ?>
                                        <option value="<?= e($f) ?>" <?= ($old['faculty'] ?? '') === $f ? 'selected' : '' ?>><?= e($f === 'UCSC' ? 'UCSC (School of Computing)' : $f) ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <?= field_error($fieldErrors, 'faculty') ?>
                        </div>
                        <div class="auth-form-group">
                            <label class="auth-form-label" for="academic_year">Academic Year</label>
                            <div class="auth-input-wrapper">
                                <svg class="auth-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polygon points="12 2 15.09 8.26 22 9.27 17 14.14 18.18 21.02 12 17.77 5.82 21.02 7 14.14 2 9.27 8.91 8.26 12 2"></polygon></svg>
                                <select id="academic_year" name="academic_year" class="auth-input<?= invalid($fieldErrors, 'academic_year') ?>" required>
                                    <?php foreach ([1 => '1st Year', 2 => '2nd Year', 3 => '3rd Year', 4 => '4th Year'] as $y => $label): ?>
                                        <option value="<?= $y ?>" <?= (int)($old['academic_year'] ?? 1) === $y ? 'selected' : '' ?>><?= $label ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <?= field_error($fieldErrors, 'academic_year') ?>
                        </div>
                    </div>

                    <!-- Athlete-only: Sport preference -->
                    <div class="auth-form-group" style="margin-bottom: 0.9rem;" data-role-only="athlete">
                        <label class="auth-form-label" for="preferred_sport_id">Sport Preference <span style="font-weight:400; color:var(--text-muted);">(optional)</span></label>
                        <div class="auth-input-wrapper">
                            <svg class="auth-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="10"></circle><path d="M12 2a15 15 0 0 1 0 20M2 12h20"></path></svg>
                            <select id="preferred_sport_id" name="preferred_sport_id" class="auth-input<?= invalid($fieldErrors, 'preferred_sport_id') ?>">
                                <option value="">No preference — I'll apply later</option>
                                <?php foreach ($sports as $s): ?>
                                    <option value="<?= (int)$s['sport_id'] ?>" <?= (string)($old['preferred_sport_id'] ?? '') === (string)$s['sport_id'] ? 'selected' : '' ?>><?= e($s['sport_name']) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <?= field_error($fieldErrors, 'preferred_sport_id') ?: '<div class="auth-hint">' . ($season
                            ? 'We\'ll submit an application for the ' . e($season['season_year']) . ' season on your behalf.'
                            : 'No season is open right now — you can apply from your portal later.') . '</div>' ?>
                    </div>

                    <!-- Athlete-only: optional physical profile & emergency contact -->
                    <details class="auth-panel" data-role-only="athlete" <?= array_intersect_key($fieldErrors, array_flip(['height', 'weight', 'emergency_contact'])) || !empty($old['height']) || !empty($old['emergency_contact']) ? 'open' : '' ?>>
                        <summary>Physical profile &amp; emergency contact (optional)</summary>
                        <div class="auth-grid-2">
                            <div class="auth-form-group">
                                <label class="auth-form-label" for="height">Height (cm)</label>
                                <input type="number" id="height" name="height" class="auth-input<?= invalid($fieldErrors, 'height') ?>" style="padding-left: 0.85rem;" min="100" max="250" step="0.1" placeholder="e.g. 175" value="<?= old_val($old, 'height') ?>">
                                <?= field_error($fieldErrors, 'height') ?>
                            </div>
                            <div class="auth-form-group">
                                <label class="auth-form-label" for="weight">Weight (kg)</label>
                                <input type="number" id="weight" name="weight" class="auth-input<?= invalid($fieldErrors, 'weight') ?>" style="padding-left: 0.85rem;" min="30" max="200" step="0.1" placeholder="e.g. 68" value="<?= old_val($old, 'weight') ?>">
                                <?= field_error($fieldErrors, 'weight') ?>
                            </div>
                        </div>
                        <div class="auth-form-group" style="margin-bottom: 0;">
                            <label class="auth-form-label" for="emergency_contact">Emergency Contact Number</label>
                            <input type="tel" id="emergency_contact" name="emergency_contact" class="auth-input<?= invalid($fieldErrors, 'emergency_contact') ?>" style="padding-left: 0.85rem;" placeholder="Parent / guardian phone" maxlength="20" value="<?= old_val($old, 'emergency_contact') ?>">
                            <?= field_error($fieldErrors, 'emergency_contact') ?: '<div class="auth-hint">Defaults to your contact number if left blank.</div>' ?>
                        </div>
                    </details>

                    <!-- Security Question (password recovery) -->
                    <div class="auth-panel">
                        <div class="auth-form-group" style="margin-bottom: 0.6rem;">
                            <label class="auth-form-label" for="security_question">Security Question (Password Recovery)</label>
                            <div class="auth-input-wrapper">
                                <svg class="auth-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"></circle><path d="M9.09 9a3 3 0 0 1 5.83 1c0 2-3 3-3 3"></path><line x1="12" y1="17" x2="12.01" y2="17"></line></svg>
                                <select id="security_question" name="security_question" class="auth-input<?= invalid($fieldErrors, 'security_question') ?>" required>
                                    <?php foreach (User::SECURITY_QUESTIONS as $q): ?>
                                        <option value="<?= e($q) ?>" <?= ($old['security_question'] ?? '') === $q ? 'selected' : '' ?>><?= e($q) ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <?= field_error($fieldErrors, 'security_question') ?>
                        </div>
                        <div class="auth-form-group" style="margin-bottom: 0;">
                            <label class="auth-form-label" for="security_answer">Your Secret Answer</label>
                            <div class="auth-input-wrapper">
                                <svg class="auth-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M21 2l-2 2m-6.5 6.5l-3 3-1.5-1.5-3 3 1.5 1.5-3 3 1.5 1.5 4.5-4.5m10-10l-2 2"></path><circle cx="16.5" cy="7.5" r="3.5"></circle></svg>
                                <input type="text" id="security_answer" name="security_answer" class="auth-input<?= invalid($fieldErrors, 'security_answer') ?>" placeholder="Something only you would know" autocomplete="off" maxlength="100" required>
                            </div>
                            <?= field_error($fieldErrors, 'security_answer') ?: '<div class="auth-hint">Not case-sensitive. Stored encrypted and used to verify you if you forget your password.</div>' ?>
                        </div>
                    </div>

                    <!-- Passwords -->
                    <div class="auth-grid-2">
                        <div class="auth-form-group">
                            <label class="auth-form-label" for="password">Password</label>
                            <div class="auth-input-wrapper">
                                <svg class="auth-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="11" width="18" height="11" rx="2" ry="2"></rect><path d="M7 11V7a5 5 0 0 1 10 0v4"></path></svg>
                                <input type="password" id="password" name="password" class="auth-input has-toggle<?= invalid($fieldErrors, 'password') ?>" placeholder="••••••••" minlength="8" maxlength="72" autocomplete="new-password" data-caps-warning="caps-warning" required>
                                <button type="button" class="password-toggle-btn" onclick="togglePasswordVisibility('password', this)" aria-label="Show password">
                                    <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"></path><circle cx="12" cy="12" r="3"></circle></svg>
                                </button>
                            </div>
                            <div class="pw-meter" data-strength-for="password" data-strength-label="pw-meter-label" data-score="0" aria-hidden="true"><span></span><span></span><span></span><span></span></div>
                            <div class="pw-meter-label" id="pw-meter-label" aria-live="polite"></div>
                            <?= field_error($fieldErrors, 'password') ?>
                            <div class="caps-warning" id="caps-warning">Caps Lock is on.</div>
                        </div>
                        <div class="auth-form-group">
                            <label class="auth-form-label" for="confirm_password">Confirm Password</label>
                            <div class="auth-input-wrapper">
                                <svg class="auth-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="11" width="18" height="11" rx="2" ry="2"></rect><path d="M7 11V7a5 5 0 0 1 10 0v4"></path></svg>
                                <input type="password" id="confirm_password" name="confirm_password" class="auth-input has-toggle<?= invalid($fieldErrors, 'confirm_password') ?>" placeholder="••••••••" minlength="8" maxlength="72" autocomplete="new-password" data-match-for="password" required>
                                <button type="button" class="password-toggle-btn" onclick="togglePasswordVisibility('confirm_password', this)" aria-label="Show password">
                                    <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"></path><circle cx="12" cy="12" r="3"></circle></svg>
                                </button>
                            </div>
                            <?= field_error($fieldErrors, 'confirm_password') ?: '<div class="auth-hint">8+ characters with letters and numbers</div>' ?>
                        </div>
                    </div>

                    <button type="submit" class="btn btn-primary auth-btn" data-busy="Creating account…"
                            data-role-text data-athlete-text="Create Athlete Account" data-president-text="Submit for Approval">Create Athlete Account</button>
                </form>

                <div class="auth-footer">
                    Already have an account? <a href="login.php" class="auth-link">Log In here</a>
                </div>

            </div>
        </div>

    </div>

    <script src="../assets/js/auth.js?v=<?= filemtime(__DIR__ . '/../assets/js/auth.js') ?>"></script>
</body>
</html>
