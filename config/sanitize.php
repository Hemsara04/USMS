<?php
/**
 * Input Sanitisation & Validation Helpers
 * USMS - University Sports Management System
 *
 * Output escaping, text cleaning and the shared validation rules used by
 * registration, password reset and profile forms.
 */

if (!function_exists('e')) {
    /** Escape a value for safe HTML output. */
    function e($value): string {
        return htmlspecialchars((string)($value ?? ''), ENT_QUOTES, 'UTF-8');
    }
}

/**
 * Trim, strip control characters and cap the length of free text.
 */
function clean_text($value, int $maxLength = 255): string {
    if (!is_scalar($value)) {
        return '';
    }
    $value = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u', '', trim((string)$value)) ?? '';
    return mb_substr($value, 0, $maxLength);
}

/** Official University of Colombo e-mail address. */
function is_uoc_email(string $email): bool {
    return (bool)filter_var($email, FILTER_VALIDATE_EMAIL) && str_ends_with(strtolower($email), '@uoc.ac.lk');
}

/** Normalise a student index number (upper-case, no spaces). */
function normalize_index_number(string $index): string {
    return strtoupper(preg_replace('/\s+/', '', trim($index)) ?? '');
}

/**
 * Accepted index formats: SC/2023/1024, 2023/CS/104 or an 8-digit index (24020486).
 */
function is_valid_index_number(string $index): bool {
    return (bool)preg_match('#^([A-Z]{2,4}/\d{4}/\d{3,6}|\d{4}/[A-Z]{2,4}/\d{3,6}|\d{8})$#', $index);
}

/** Phone number with 7–15 digits (spaces, dashes, brackets and a leading + allowed). */
function is_valid_phone(string $phone): bool {
    if ($phone === '' || strlen($phone) > 20 || !preg_match('/^\+?[0-9 ()-]+$/', $phone)) {
        return false;
    }
    $digits = strlen(preg_replace('/\D/', '', $phone));
    return $digits >= 7 && $digits <= 15;
}

/**
 * Shared password policy. Returns an error message, or null when the password is acceptable.
 */
function password_policy_error(string $password): ?string {
    if (strlen($password) < 8) {
        return 'Password must be at least 8 characters long.';
    }
    if (strlen($password) > 72) {
        return 'Password must be 72 characters or fewer.';
    }
    if (!preg_match('/[A-Za-z]/', $password) || !preg_match('/\d/', $password)) {
        return 'Password must contain at least one letter and one number.';
    }
    return null;
}

/** Client IP address used for throttling (REMOTE_ADDR only; proxy headers are spoofable). */
function client_ip(): string {
    return substr((string)($_SERVER['REMOTE_ADDR'] ?? '0.0.0.0'), 0, 45);
}
