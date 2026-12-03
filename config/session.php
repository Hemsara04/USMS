<?php
/**
 * Session Management Helper (shared by all modules)
 * USMS - University Sports Management System
 *
 *  - Hardened session cookies (HttpOnly, SameSite=Lax, Secure on HTTPS, strict mode)
 *  - Session ID rotation on login to prevent session fixation
 *  - Idle timeout and periodic re-validation of the signed-in account
 *  - A single source of truth for each role's landing page
 */

if (!defined('USMS_SESSION_IDLE_TIMEOUT')) {
    define('USMS_SESSION_IDLE_TIMEOUT', 1800);   // 30 minutes without activity signs the user out
    define('USMS_SESSION_REVALIDATE', 300);      // re-check account status/role every 5 minutes

    // USMS is deployed for UCSC: keep PHP dates aligned with the MySQL server clock (Sri Lanka time).
    // XAMPP ships with date.timezone = Europe/Berlin, which made PHP and MySQL timestamps disagree.
    date_default_timezone_set('Asia/Colombo');
}

/**
 * Start the session with secure cookie settings (safe to call repeatedly).
 */
function usms_start_session(): void {
    if (session_status() === PHP_SESSION_ACTIVE) {
        return;
    }
    if (!headers_sent()) {
        ini_set('session.use_strict_mode', '1');
        ini_set('session.use_only_cookies', '1');
        $secure = !empty($_SERVER['HTTPS']) && strtolower((string)$_SERVER['HTTPS']) !== 'off';
        session_set_cookie_params([
            'lifetime' => 0,
            'path'     => '/',
            'secure'   => $secure,
            'httponly' => true,
            'samesite' => 'Lax',
        ]);
    }
    session_start();
}

/**
 * Landing page (inside /views) for each role. Roles without a portal yet
 * (Physiotherapist, Facility_Manager) return login.php and are told so at sign-in.
 */
function usms_role_home(string $role): string {
    switch ($role) {
        case 'Athlete':          return 'athletic_regestration.php';
        case 'TIC':              return 'tic_equipment_requests.php';
        case 'Medical_Officer':  return 'med_athlete_roster.php';
        case 'President':        return 'pres_announcements.php';
        case 'Coach':            return 'coach_training_sessions.php';
        case 'System_Admin':
        case 'Admin':            return 'admin_user_management.php';
        default:                 return 'login.php';
    }
}

/**
 * Human friendly role label.
 */
function usms_role_label(string $role): string {
    $labels = [
        'Athlete'          => 'Student Athlete',
        'Coach'            => 'Coach',
        'TIC'              => 'Teacher-in-Charge',
        'Medical_Officer'  => 'Medical Officer',
        'Physiotherapist'  => 'Physiotherapist',
        'President'        => 'Sports Council President',
        'System_Admin'     => 'System Administrator',
        'Admin'            => 'System Administrator',
        'Facility_Manager' => 'Facility Manager',
    ];
    return $labels[$role] ?? $role;
}

/**
 * Establish an authenticated session for a verified user.
 */
function usms_login_session(array $user, string $displayName = ''): void {
    usms_start_session();
    session_regenerate_id(true);          // prevent session fixation
    unset($_SESSION['csrf_token']);       // a fresh CSRF token is issued after login

    $now = time();
    $_SESSION['user_id']        = (int)$user['user_id'];
    $_SESSION['username']       = $user['username'];
    $_SESSION['email']          = $user['email'];
    $_SESSION['role']           = $user['role'];
    $_SESSION['full_name']      = $displayName !== '' ? $displayName : ucwords(str_replace('_', ' ', $user['username']));
    $_SESSION['login_at']       = $now;
    $_SESSION['last_activity']  = $now;
    $_SESSION['last_validated'] = $now;
}

/**
 * Destroy the current session completely (server data + cookie).
 */
function usms_logout_session(): void {
    usms_start_session();
    $_SESSION = [];
    if (ini_get('session.use_cookies')) {
        $p = session_get_cookie_params();
        setcookie(session_name(), '', time() - 42000, $p['path'], $p['domain'], $p['secure'], $p['httponly']);
    }
    session_destroy();
}

/**
 * True when the signed-in session has been idle longer than the timeout.
 */
function usms_session_is_idle(): bool {
    $last = (int)($_SESSION['last_activity'] ?? 0);
    return $last > 0 && (time() - $last) > USMS_SESSION_IDLE_TIMEOUT;
}

/**
 * Record user activity. Background polling (e.g. notification badge) must NOT call this,
 * otherwise an open tab would keep the session alive forever.
 */
function usms_touch_session(): void {
    $_SESSION['last_activity'] = time();
}

/**
 * Whether the current request expects a JSON response (AJAX/fetch).
 */
function usms_wants_json(): bool {
    $xhr    = strtolower($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '') === 'xmlhttprequest';
    $accept = stripos($_SERVER['HTTP_ACCEPT'] ?? '', 'application/json') !== false;
    return $xhr || $accept;
}
