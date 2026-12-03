<?php
/**
 * Auth Controller
 * USMS - University Sports Management System
 *
 * Login, logout, self-registration (Athlete & Sports Council President), security-question
 * password reset, profile/password/security-question updates and approval of pending
 * self-registered accounts.
 *
 * Security: every POST is CSRF-protected, failed logins and security answers are throttled,
 * the session ID is rotated on sign-in, and passwords / answers are stored as bcrypt hashes.
 */

require_once __DIR__ . '/../config/session.php';
require_once __DIR__ . '/../config/csrf.php';
require_once __DIR__ . '/../config/sanitize.php';
require_once __DIR__ . '/../config/notify.php';
require_once __DIR__ . '/../models/User.php';
require_once __DIR__ . '/../models/LoginThrottle.php';

usms_start_session();

class AuthController {
    /** Faculties offered on the registration form. */
    const FACULTIES = [
        'Faculty of Science', 'Faculty of Arts', 'Faculty of Medicine', 'Faculty of Management & Finance',
        'Faculty of Technology', 'Faculty of Law', 'UCSC', 'Faculty of Education', 'Faculty of Nursing',
        'Faculty of Indigenous Medicine',
    ];

    /** Seconds a verified email may be used to answer the security question. */
    const RESET_WINDOW = 600;

    private $userModel;
    private $throttle;

    public function __construct() {
        $this->userModel = new User();
        $this->throttle  = new LoginThrottle();
    }

    // ==================================================================
    // Login / Logout
    // ==================================================================

    public function handleLogin() {
        $this->requirePost('login.php');
        $identifier   = clean_text($_POST['username'] ?? '', 120);
        $password     = (string)($_POST['password'] ?? '');
        $selectedRole = strtolower(clean_text($_POST['role'] ?? '', 40));
        $_SESSION['old_login'] = ['username' => $identifier, 'role' => $selectedRole];

        if (!csrf_verify()) {
            $this->fail('login.php', 'Your session expired. Please try signing in again.');
        }
        if ($identifier === '' || $password === '') {
            $this->fail('login.php', 'Please enter both your email/username and password.');
        }

        $ip = client_ip();
        $user = $this->userModel->findByEmailOrUsername($identifier);
        // Lock per account (email), so switching between username and email does not reset the counter.
        $throttleKey = $user ? (string)$user['email'] : $identifier;
        $wait = $this->throttle->lockedFor('login', $throttleKey, $ip);
        if ($wait > 0) {
            $this->fail('login.php', 'Too many failed sign-in attempts. Please try again in ' . LoginThrottle::formatWait($wait) . '.');
        }

        // Verify against a dummy hash when the user does not exist so response time doesn't reveal valid accounts.
        $hash = $user['password_hash'] ?? '$2y$10$oPCzjLv0QmZz1bONw95yIuJlF.EsHoONqzdcfySldKFsDjBxSXRSO';
        if (!password_verify($password, $hash) || !$user) {
            $this->throttle->recordFailure('login', $throttleKey, $ip);
            $left = $this->throttle->remainingAttempts('login', $throttleKey);
            $msg = 'Invalid username/email or password.';
            if ($left === 0) {
                $msg .= ' Your account is locked for ' . LoginThrottle::WINDOW_MINUTES . ' minutes.';
            } elseif ($left <= 2) {
                $msg .= " {$left} attempt" . ($left === 1 ? '' : 's') . ' left before a ' . LoginThrottle::WINDOW_MINUTES . '-minute lock.';
            }
            $this->fail('login.php', $msg);
        }

        // Correct password: account state and role checks come after, so they reveal nothing to guessers.
        $status = $user['account_status'] ?? 'Active';
        if ($status === 'Pending') {
            $this->fail('login.php', 'Your registration is awaiting approval by the System Administrator. You will be able to sign in once it is approved.');
        }
        if ($status !== 'Active') {
            $this->fail('login.php', 'Your account has been suspended. Please contact the System Administrator.');
        }
        if ($selectedRole !== '') {
            $dbRole = strtolower($user['role']);
            $isAdminMatch = ($selectedRole === 'admin' && in_array($dbRole, ['system_admin', 'admin'], true));
            if (!$isAdminMatch && $selectedRole !== $dbRole) {
                $this->fail('login.php', 'Role mismatch: this account is registered as ' . usms_role_label($user['role']) . '. Choose that role or "Auto Detect".');
            }
        }

        $this->throttle->recordSuccess('login', $throttleKey, $ip);
        $this->userModel->rehashIfNeeded((int)$user['user_id'], $password, $user['password_hash']);
        $previousLogin = $this->userModel->recordLogin((int)$user['user_id']);

        usms_login_session($user, $this->userModel->displayName($user));
        $_SESSION['previous_login_at'] = $previousLogin;
        unset($_SESSION['old_login'], $_SESSION['pw_reset']);

        if ($this->userModel->hasDefaultSecurityAnswer($user)) {
            Notify::defaultSecurityAnswer((int)$user['user_id'], $user['role']);
        }

        $home = usms_role_home($user['role']);
        if ($home === 'login.php') {
            usms_logout_session();
            usms_start_session();
            $this->fail('login.php', 'Your account role has no portal yet. Please contact the System Administrator.');
        }
        header('Location: ../views/' . $home);
        exit;
    }

    public function handleLogout() {
        usms_logout_session();
        header('Location: ../views/login.php?logged_out=1');
        exit;
    }

    // ==================================================================
    // Self-registration
    // ==================================================================

    public function handleRegister() {
        $this->requirePost('register.php');

        $role = strtolower(clean_text($_POST['role'] ?? 'athlete', 20));
        $in = [
            'role'               => $role,
            'fullname'           => clean_text($_POST['fullname'] ?? '', 255),
            'email'              => strtolower(clean_text($_POST['email'] ?? '', 75)),
            'phone'              => clean_text($_POST['phone'] ?? '', 20),
            'index_number'       => normalize_index_number(clean_text($_POST['index_number'] ?? '', 20)),
            'faculty'            => clean_text($_POST['faculty'] ?? '', 255),
            'academic_year'      => clean_text($_POST['academic_year'] ?? '1', 2),
            'height'             => clean_text($_POST['height'] ?? '', 10),
            'weight'             => clean_text($_POST['weight'] ?? '', 10),
            'emergency_contact'  => clean_text($_POST['emergency_contact'] ?? '', 20),
            'preferred_sport_id' => clean_text($_POST['preferred_sport_id'] ?? '', 10),
            'security_question'  => clean_text($_POST['security_question'] ?? '', 255),
        ];
        $securityAnswer = clean_text($_POST['security_answer'] ?? '', 100);
        $password       = (string)($_POST['password'] ?? '');
        $confirm        = (string)($_POST['confirm_password'] ?? '');

        if (!csrf_verify()) {
            $this->failForm('register.php', $in, ['_form' => 'Your session expired. Please submit the form again.']);
        }
        if (!in_array($role, ['athlete', 'president'], true)) {
            // Staff roles (Coach, TIC, Medical Officer, Admin) are provisioned by the System Administrator only.
            $this->failForm('register.php', $in, ['_form' => 'Staff accounts are created by the System Administrator. Only students and the Sports Council President can self-register.']);
        }

        $errors = [];
        if (mb_strlen($in['fullname']) < 3 || !preg_match("/^[\p{L} .'-]+$/u", $in['fullname'])) {
            $errors['fullname'] = 'Enter your full name (letters, spaces, apostrophes and hyphens only).';
        }
        if (!is_uoc_email($in['email'])) {
            $errors['email'] = 'Use your official University of Colombo email ending in @uoc.ac.lk.';
        } elseif ($this->userModel->emailExists($in['email'])) {
            $errors['email'] = 'An account with this email address already exists. Try logging in or resetting your password.';
        }
        if (!is_valid_phone($in['phone'])) {
            $errors['phone'] = 'Enter a valid contact number (7–15 digits, e.g. 077 123 4567).';
        }
        if (!is_valid_index_number($in['index_number'])) {
            $errors['index_number'] = 'Enter a valid student index number (e.g. SC/2023/1024 or 24020486).';
        }
        if (!in_array($in['security_question'], User::SECURITY_QUESTIONS, true)) {
            $errors['security_question'] = 'Choose one of the listed security questions.';
        }
        if (mb_strlen($securityAnswer) < 2) {
            $errors['security_answer'] = 'Your security answer must be at least 2 characters.';
        } elseif (in_array(strtolower($securityAnswer), User::DEFAULT_SECURITY_ANSWERS, true)) {
            $errors['security_answer'] = 'That answer is too common. Choose something only you would know.';
        }
        if ($policy = password_policy_error($password)) {
            $errors['password'] = $policy;
        } elseif ($password !== $confirm) {
            $errors['confirm_password'] = 'Passwords do not match.';
        }

        if ($role === 'athlete') {
            if (!isset($errors['index_number']) && $this->userModel->indexExists($in['index_number'])) {
                $errors['index_number'] = "Index number {$in['index_number']} is already registered to an athlete profile.";
            }
            if (!in_array($in['faculty'], self::FACULTIES, true)) {
                $errors['faculty'] = 'Select your faculty.';
            }
            if (!ctype_digit($in['academic_year']) || (int)$in['academic_year'] < 1 || (int)$in['academic_year'] > 4) {
                $errors['academic_year'] = 'Select your year of study (1–4).';
            }
            foreach (['height' => [100, 250, 'cm'], 'weight' => [30, 200, 'kg']] as $field => [$min, $max, $unit]) {
                if ($in[$field] !== '' && (!is_numeric($in[$field]) || (float)$in[$field] < $min || (float)$in[$field] > $max)) {
                    $errors[$field] = ucfirst($field) . " must be between {$min} and {$max} {$unit}.";
                }
            }
            if ($in['emergency_contact'] !== '' && !is_valid_phone($in['emergency_contact'])) {
                $errors['emergency_contact'] = 'Enter a valid emergency contact number.';
            }
            if ($in['preferred_sport_id'] !== '') {
                $sportIds = array_column($this->userModel->getSports(), 'sport_id');
                if (!ctype_digit($in['preferred_sport_id']) || !in_array((int)$in['preferred_sport_id'], array_map('intval', $sportIds), true)) {
                    $errors['preferred_sport_id'] = 'Select a sport from the list.';
                }
            }
        } elseif (!isset($errors['index_number']) && $this->userModel->referenceExists($in['index_number'], 'President')) {
            $errors['index_number'] = 'A Sports Council President account already exists for this index number.';
        }

        if ($errors) {
            $this->failForm('register.php', $in, $errors);
        }

        $username = $this->userModel->generateUsername($in['fullname'], $in['email']);
        $data = [
            'username'          => $username,
            'email'             => $in['email'],
            'phone'             => $in['phone'],
            'password'          => $password,
            'full_name'         => $in['fullname'],
            'index_number'      => $in['index_number'],
            'faculty'           => $in['faculty'],
            'academic_year'     => (int)$in['academic_year'],
            'height'            => $in['height'] !== '' ? round((float)$in['height'], 2) : null,
            'weight'            => $in['weight'] !== '' ? round((float)$in['weight'], 2) : null,
            'emergency_contact' => $in['emergency_contact'],
            'preferred_sport_id'=> $in['preferred_sport_id'] !== '' ? (int)$in['preferred_sport_id'] : null,
            'security_question' => $in['security_question'],
            'security_answer'   => $securityAnswer,
        ];

        try {
            if ($role === 'athlete') {
                $result = $this->userModel->registerAthlete($data);
                $athleteNo = User::athleteNumber($result['athlete_id']);
                Notify::welcome($result['user_id'], 'Athlete', $in['fullname'], $athleteNo);
                if ($result['application_id']) {
                    Notify::applicationSubmitted($result['application_id']);
                }
                $message = "Welcome, {$in['fullname']}! Your athlete number is {$athleteNo}. Sign in with {$in['email']} or username '{$username}'.";
                if ($data['preferred_sport_id'] && !$result['application_id']) {
                    $message .= ' No season is open yet, so apply for your sport from the portal once one opens.';
                }
            } else {
                $userId = $this->userModel->registerPresident($data);
                Notify::accountPendingApproval($userId, $in['fullname'], 'President');
                $message = 'Registration submitted. A System Administrator must approve your Sports Council President account before you can sign in.';
            }
        } catch (Throwable $e) {
            error_log('USMS registration failed: ' . $e->getMessage());
            $this->failForm('register.php', $in, ['_form' => 'We could not create your account right now. Please try again.']);
        }

        unset($_SESSION['old_input'], $_SESSION['field_errors']);
        $_SESSION['success'] = $message;
        header('Location: ../views/login.php');
        exit;
    }

    // ==================================================================
    // Forgot password (security question) — two steps
    // ==================================================================

    /** Step 1: look up the account and show the user's own security question. */
    public function handleForgotLookup() {
        $this->requirePost('forgot_password.php');
        $email = strtolower(clean_text($_POST['email'] ?? '', 75));
        $_SESSION['old_fp_email'] = $email;

        if (!csrf_verify()) {
            $this->fail('forgot_password.php', 'Your session expired. Please try again.');
        }
        if (!is_uoc_email($email) && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $this->fail('forgot_password.php', 'Enter the email address registered to your account.');
        }
        $wait = $this->throttle->lockedFor('reset', $email, client_ip());
        if ($wait > 0) {
            $this->fail('forgot_password.php', 'Too many incorrect answers. Password reset is locked for ' . LoginThrottle::formatWait($wait) . '.');
        }

        $user = $this->userModel->findByEmail($email);
        if (!$user) {
            // Counts toward the per-IP limit so the lookup cannot be used to scan for registered emails.
            $this->throttle->recordFailure('reset', $email, client_ip());
            $this->fail('forgot_password.php', 'No account is registered with this email address.');
        }
        if (($user['account_status'] ?? 'Active') !== 'Active') {
            $this->fail('forgot_password.php', 'This account is not active yet, so its password cannot be reset.');
        }

        $_SESSION['pw_reset'] = [
            'user_id'  => (int)$user['user_id'],
            'email'    => $user['email'],
            'question' => $user['security_question'],
            'expires'  => time() + self::RESET_WINDOW,
        ];
        header('Location: ../views/forgot_password.php');
        exit;
    }

    /** Step 2: verify the answer and set the new password. */
    public function handleForgotPassword() {
        $this->requirePost('forgot_password.php');
        $reset = $_SESSION['pw_reset'] ?? null;

        if (!csrf_verify()) {
            $this->fail('forgot_password.php', 'Your session expired. Please try again.');
        }
        if (!$reset || ($reset['expires'] ?? 0) < time()) {
            unset($_SESSION['pw_reset']);
            $this->fail('forgot_password.php', 'Your reset session expired. Enter your email to start again.');
        }

        $email  = $reset['email'];
        $ip     = client_ip();
        $answer = clean_text($_POST['security_answer'] ?? '', 100);
        $new    = (string)($_POST['new_password'] ?? '');
        $confirm = (string)($_POST['confirm_password'] ?? '');

        $wait = $this->throttle->lockedFor('reset', $email, $ip);
        if ($wait > 0) {
            unset($_SESSION['pw_reset']);
            $this->fail('forgot_password.php', 'Too many incorrect answers. Password reset is locked for ' . LoginThrottle::formatWait($wait) . '.');
        }
        if ($answer === '' || $new === '' || $confirm === '') {
            $this->fail('forgot_password.php', 'Please answer the security question and enter your new password twice.');
        }
        if ($policy = password_policy_error($new)) {
            $this->fail('forgot_password.php', $policy);
        }
        if ($new !== $confirm) {
            $this->fail('forgot_password.php', 'New passwords do not match.');
        }

        $user = $this->userModel->findByEmail($email);
        if (!$user || (int)$user['user_id'] !== (int)$reset['user_id']) {
            unset($_SESSION['pw_reset']);
            $this->fail('forgot_password.php', 'We could not verify your account. Please start again.');
        }
        if (!$this->userModel->verifySecurityAnswer($user, $answer)) {
            $this->throttle->recordFailure('reset', $email, $ip);
            $left = $this->throttle->remainingAttempts('reset', $email);
            if ($left === 0) {
                unset($_SESSION['pw_reset']);
                $this->fail('forgot_password.php', 'Incorrect security answer. Password reset is now locked for ' . LoginThrottle::WINDOW_MINUTES . ' minutes.');
            }
            $this->fail('forgot_password.php', "Incorrect security answer. {$left} attempt" . ($left === 1 ? '' : 's') . ' remaining.');
        }

        if (!$this->userModel->updatePassword((int)$user['user_id'], $new)) {
            $this->fail('forgot_password.php', 'Failed to update password. Please try again.');
        }
        $this->throttle->recordSuccess('reset', $email, $ip);
        $this->throttle->recordSuccess('login', $email, $ip);   // a successful reset also lifts a login lock
        Notify::passwordChanged((int)$user['user_id'], 'reset');

        unset($_SESSION['pw_reset'], $_SESSION['old_fp_email']);
        $_SESSION['success'] = 'Password reset successfully! You can now log in with your new password.';
        header('Location: ../views/login.php');
        exit;
    }

    public function handleForgotRestart() {
        unset($_SESSION['pw_reset']);
        header('Location: ../views/forgot_password.php');
        exit;
    }

    // ==================================================================
    // Signed-in account settings (profile page)
    // ==================================================================

    public function handleUpdateProfile() {
        $userId = $this->requireSignedInPost('profile.php');
        $email = strtolower(clean_text($_POST['email'] ?? '', 75));
        $phone = clean_text($_POST['phone_number'] ?? '', 20);

        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $this->flash('profile.php', 'error', 'Please provide a valid official email address.');
        }
        if ($email !== strtolower((string)($_SESSION['email'] ?? '')) && !is_uoc_email($email)) {
            $this->flash('profile.php', 'error', 'A new email address must be an official @uoc.ac.lk address.');
        }
        if ($this->userModel->emailTakenByOther($email, $userId)) {
            $this->flash('profile.php', 'error', 'That email address is already used by another account.');
        }
        if (!is_valid_phone($phone)) {
            $this->flash('profile.php', 'error', 'Enter a valid contact phone number (7–15 digits).');
        }

        try {
            $this->userModel->updateProfile($userId, $email, $phone);
            $_SESSION['email'] = $email;
            $this->flash('profile.php', 'success', 'Your profile details have been successfully updated!');
        } catch (Throwable $e) {
            error_log('USMS profile update failed: ' . $e->getMessage());
            $this->flash('profile.php', 'error', 'Failed to update your profile. Please try again.');
        }
    }

    public function handleChangePassword() {
        $userId = $this->requireSignedInPost('profile.php#security');
        $current = (string)($_POST['current_password'] ?? '');
        $new     = (string)($_POST['new_password'] ?? '');
        $confirm = (string)($_POST['confirm_password'] ?? '');

        if ($current === '' || $new === '' || $confirm === '') {
            $this->flash('profile.php#security', 'error', 'All password fields are required.');
        }
        if ($new !== $confirm) {
            $this->flash('profile.php#security', 'error', 'New password and confirmation do not match.');
        }
        if ($policy = password_policy_error($new)) {
            $this->flash('profile.php#security', 'error', $policy);
        }
        if (!$this->userModel->verifyPassword($userId, $current)) {
            $this->flash('profile.php#security', 'error', 'Your current password was entered incorrectly.');
        }
        if (hash_equals($current, $new)) {
            $this->flash('profile.php#security', 'error', 'Your new password must be different from the current one.');
        }

        $this->userModel->updatePassword($userId, $new);
        session_regenerate_id(true);
        Notify::passwordChanged($userId, 'profile');
        $this->flash('profile.php#security', 'success', 'Password changed successfully! Keep your credentials secure.');
    }

    public function handleUpdateSecurityQuestion() {
        $userId   = $this->requireSignedInPost('profile.php#security-question');
        $question = clean_text($_POST['security_question'] ?? '', 255);
        $answer   = clean_text($_POST['security_answer'] ?? '', 100);
        $password = (string)($_POST['current_password'] ?? '');
        $back     = 'profile.php#security-question';

        if (!in_array($question, User::SECURITY_QUESTIONS, true)) {
            $this->flash($back, 'error', 'Choose one of the listed security questions.');
        }
        if (mb_strlen($answer) < 2) {
            $this->flash($back, 'error', 'Your security answer must be at least 2 characters.');
        }
        if (in_array(strtolower($answer), User::DEFAULT_SECURITY_ANSWERS, true)) {
            $this->flash($back, 'error', 'That answer is too common. Choose something only you would know.');
        }
        if (!$this->userModel->verifyPassword($userId, $password)) {
            $this->flash($back, 'error', 'Your current password was entered incorrectly.');
        }

        $this->userModel->updateSecurityQuestion($userId, $question, $answer);
        Notify::securityQuestionChanged($userId);
        $this->flash($back, 'success', 'Security question updated. Use it to recover your password if you ever forget it.');
    }

    // ==================================================================
    // Pending account approval (System Administrator)
    // ==================================================================

    public function handleAccountDecision(bool $approve) {
        require_once __DIR__ . '/../config/auth_guard.php';
        requireRole(['System_Admin', 'Admin']);
        $this->requirePost('admin_pending_accounts.php');
        if (!csrf_verify()) {
            $this->flash('admin_pending_accounts.php', 'error', 'Your session expired. Please try again.');
        }

        $userId = filter_var($_POST['user_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        $account = $userId ? $this->userModel->findById($userId) : null;
        if (!$account || ($account['account_status'] ?? '') !== 'Pending') {
            $this->flash('admin_pending_accounts.php', 'error', 'That registration is no longer pending.');
        }

        $name = ucwords(str_replace('_', ' ', $account['username']));
        Notify::accountDecisionMade($userId);
        if ($approve) {
            $this->userModel->approveAccount($userId);
            Notify::accountApproved($userId);
            $this->flash('admin_pending_accounts.php', 'success', "{$name}'s account has been approved and can now sign in.");
        }
        $this->userModel->rejectPendingAccount($userId);
        $this->flash('admin_pending_accounts.php', 'success', "{$name}'s registration was declined and removed.");
    }

    // ==================================================================
    // Helpers
    // ==================================================================

    private function requirePost(string $view): void {
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            header('Location: ../views/' . $view);
            exit;
        }
    }

    /** POST + signed in + valid CSRF token. Returns the user ID. */
    private function requireSignedInPost(string $back): int {
        require_once __DIR__ . '/../config/auth_guard.php';
        requireLogin();
        $this->requirePost($back);
        if (!csrf_verify()) {
            $this->flash($back, 'error', 'Your session expired. Please reload the page and try again.');
        }
        return (int)$_SESSION['user_id'];
    }

    private function fail(string $view, string $message): void {
        $_SESSION['error'] = $message;
        header('Location: ../views/' . $view);
        exit;
    }

    /** Re-display a form with field-specific errors and the (non-secret) input preserved. */
    private function failForm(string $view, array $input, array $errors): void {
        $_SESSION['old_input']    = $input;
        $_SESSION['field_errors'] = $errors;
        $_SESSION['error'] = $errors['_form'] ?? (count($errors) === 1
            ? reset($errors)
            : 'Please correct the ' . count($errors) . ' highlighted fields below.');
        header('Location: ../views/' . $view);
        exit;
    }

    private function flash(string $view, string $type, string $message): void {
        $_SESSION[$type === 'success' ? 'flash_success' : 'flash_error'] = $message;
        header('Location: ../views/' . $view);
        exit;
    }
}

// Route request to the appropriate controller action
$authController = new AuthController();
$action = $_GET['action'] ?? '';

switch ($action) {
    case 'login':                    $authController->handleLogin(); break;
    case 'register':                 $authController->handleRegister(); break;
    case 'forgot_lookup':            $authController->handleForgotLookup(); break;
    case 'forgot_password':          $authController->handleForgotPassword(); break;
    case 'forgot_restart':           $authController->handleForgotRestart(); break;
    case 'logout':                   $authController->handleLogout(); break;
    case 'update_profile':           $authController->handleUpdateProfile(); break;
    case 'change_password':          $authController->handleChangePassword(); break;
    case 'update_security_question': $authController->handleUpdateSecurityQuestion(); break;
    case 'approve_account':          $authController->handleAccountDecision(true); break;
    case 'reject_account':           $authController->handleAccountDecision(false); break;
    default:
        header('Location: ../views/login.php');
        exit;
}
