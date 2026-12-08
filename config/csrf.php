<?php
/**
 * CSRF Protection Helper (Synchroniser Token Pattern)
 * USMS - University Sports Management System
 *
 * Usage in a form:      <?= csrf_field() ?>
 * Usage in a fetch():   headers: { 'X-CSRF-Token': token }
 * Usage in a handler:   if (!csrf_verify()) { ...reject... }
 */

require_once __DIR__ . '/session.php';

/**
 * Get (or lazily create) the per-session CSRF token.
 */
function csrf_token(): string {
    usms_start_session();
    if (empty($_SESSION['csrf_token']) || !is_string($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

/**
 * Hidden form input carrying the CSRF token.
 */
function csrf_field(): string {
    return '<input type="hidden" name="csrf_token" value="' . htmlspecialchars(csrf_token(), ENT_QUOTES, 'UTF-8') . '">';
}

/**
 * Verify a submitted token (POST field or X-CSRF-Token header) in constant time.
 */
function csrf_verify($token = null): bool {
    usms_start_session();
    if ($token === null) {
        $token = $_POST['csrf_token'] ?? ($_SERVER['HTTP_X_CSRF_TOKEN'] ?? '');
    }
    $expected = $_SESSION['csrf_token'] ?? '';
    return is_string($token) && $token !== '' && is_string($expected) && $expected !== ''
        && hash_equals($expected, $token);
}
