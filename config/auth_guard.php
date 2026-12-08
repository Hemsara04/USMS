<?php
/**
 * Authentication Guard Middleware (Role-Based Access Control)
 * USMS - University Sports Management System
 *
 *   requireLogin()           - any signed-in, active account
 *   requireRole('Coach')     - one role
 *   requireRole(['A', 'B'])  - any of several roles
 *
 * Also enforces the idle timeout and re-validates the account every few minutes so a
 * suspended/deleted user or a changed role takes effect without waiting for logout.
 * Requests made with fetch()/AJAX receive JSON 401/403 responses instead of redirects.
 */

require_once __DIR__ . '/session.php';
require_once __DIR__ . '/db.php';

usms_start_session();

/**
 * Stop the request because the user is not (or no longer) signed in.
 */
function usms_deny_unauthenticated(string $message = ''): void {
    if (usms_wants_json()) {
        http_response_code(401);
        header('Content-Type: application/json');
        echo json_encode(['status' => 'error', 'message' => $message ?: 'Please sign in to continue.', 'redirect' => '../views/login.php']);
        exit;
    }
    if ($message !== '') {
        $_SESSION['error'] = $message;
    }
    header('Location: ../views/login.php');
    exit;
}

/**
 * Re-load the account at most every USMS_SESSION_REVALIDATE seconds.
 * Signs the user out if the account was removed, suspended or is still pending.
 */
function usms_revalidate_account(): void {
    $last = (int)($_SESSION['last_validated'] ?? 0);
    if ($last > 0 && (time() - $last) < USMS_SESSION_REVALIDATE) {
        return;
    }
    try {
        require_once __DIR__ . '/schema.php';
        $db = Database::connect();
        usms_ensure_auth_schema($db);
        $stmt = $db->prepare('SELECT `role`, `account_status` FROM `user` WHERE `user_id` = ? LIMIT 1');
        $stmt->execute([(int)$_SESSION['user_id']]);
        $account = $stmt->fetch();
    } catch (Throwable $e) {
        return; // database hiccup: keep the session rather than locking everyone out
    }

    if (!$account || ($account['account_status'] ?? 'Active') !== 'Active') {
        usms_logout_session();
        usms_start_session();
        usms_deny_unauthenticated('Your account is no longer active. Please contact the System Administrator.');
    }
    $_SESSION['role'] = $account['role'];   // role changes by an admin apply immediately
    $_SESSION['last_validated'] = time();
}

/**
 * Ensures the user is logged in.
 *
 * @param bool $touch Count this request as user activity (false for background polling).
 */
function requireLogin(bool $touch = true) {
    if (empty($_SESSION['user_id'])) {
        usms_deny_unauthenticated();
    }

    if (usms_session_is_idle()) {
        usms_logout_session();
        usms_start_session();
        usms_deny_unauthenticated('You were signed out after 30 minutes of inactivity. Please log in again.');
    }

    usms_revalidate_account();

    if ($touch || empty($_SESSION['last_activity'])) {
        usms_touch_session();
    }
}

/**
 * Ensures the user has a specific role, otherwise redirects to their own dashboard.
 *
 * @param array|string $allowedRoles
 */
function requireRole($allowedRoles, bool $touch = true) {
    requireLogin($touch);

    $roles = (array) $allowedRoles;
    if (in_array($_SESSION['role'], $roles, true)) {
        return;
    }

    if (usms_wants_json()) {
        http_response_code(403);
        header('Content-Type: application/json');
        echo json_encode(['status' => 'error', 'message' => 'You do not have permission to perform this action.']);
        exit;
    }

    // Signed in but not permitted here: send them to their own landing page.
    header('Location: ../views/' . usms_role_home((string)$_SESSION['role']));
    exit;
}
?>
