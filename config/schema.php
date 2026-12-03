<?php
/**
 * Authentication & Notification Schema Upgrade (idempotent)
 * USMS - University Sports Management System
 *
 * Brings an existing USMS database up to date with the columns and tables used by the
 * authentication and notification modules. It is safe to run any number of times:
 * every change is guarded by a SHOW COLUMNS / SHOW INDEX check, following the same
 * convention as database_migration_sync.php.
 *
 * It runs automatically (once) the first time an auth/notification model is used, and
 * can also be run manually:   php config/schema.php
 */

require_once __DIR__ . '/db.php';

if (!defined('USMS_AUTH_SCHEMA_MARKER')) {
    define('USMS_AUTH_SCHEMA_MARKER', 'schema_auth_notifications_v2');
}

/**
 * Ensure the schema is current. Costs a single indexed lookup once it has been applied.
 */
function usms_ensure_auth_schema(?PDO $db = null): void {
    static $checked = false;
    if ($checked) {
        return;
    }
    $db = $db ?: Database::connect();

    try {
        $stmt = $db->prepare('SELECT 1 FROM `system_jobs` WHERE `job_name` = ? LIMIT 1');
        $stmt->execute([USMS_AUTH_SCHEMA_MARKER]);
        if ($stmt->fetchColumn()) {
            $checked = true;
            return;
        }
    } catch (PDOException $e) {
        // system_jobs does not exist yet -> run the upgrade below
    }

    usms_apply_auth_schema($db);
    $checked = true;
}

/**
 * Apply every schema change (each step checks before altering).
 */
function usms_apply_auth_schema(PDO $db, bool $verbose = false): void {
    $log = function ($msg) use ($verbose) { if ($verbose) echo $msg . PHP_EOL; };
    $hasColumn = function ($table, $column) use ($db) {
        return (bool)$db->query("SHOW COLUMNS FROM `{$table}` LIKE " . $db->quote($column))->fetch();
    };
    $hasIndex = function ($table, $index) use ($db) {
        return (bool)$db->query("SHOW INDEX FROM `{$table}` WHERE Key_name = " . $db->quote($index))->fetch();
    };

    // 1. Notifications table (legacy name `notfications` is kept for compatibility).
    $db->exec("CREATE TABLE IF NOT EXISTS `notfications` (
        `notification_id` int(11) NOT NULL AUTO_INCREMENT,
        `user_id` int(11) NOT NULL,
        `message` text NOT NULL,
        `is_read` tinyint(4) NOT NULL DEFAULT 0,
        `created_at` datetime NOT NULL DEFAULT current_timestamp(),
        PRIMARY KEY (`notification_id`),
        KEY `user_id` (`user_id`),
        CONSTRAINT `notfications_ibfk_1` FOREIGN KEY (`user_id`) REFERENCES `user` (`user_id`)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci");

    $notifColumns = [
        'type'    => "ALTER TABLE `notfications` ADD COLUMN `type` VARCHAR(40) NOT NULL DEFAULT 'general' AFTER `user_id`",
        'title'   => "ALTER TABLE `notfications` ADD COLUMN `title` VARCHAR(150) NOT NULL DEFAULT '' AFTER `type`",
        'link'    => "ALTER TABLE `notfications` ADD COLUMN `link` VARCHAR(255) NULL DEFAULT NULL AFTER `message`",
        'ref_key' => "ALTER TABLE `notfications` ADD COLUMN `ref_key` VARCHAR(120) NULL DEFAULT NULL AFTER `link`",
        'read_at' => "ALTER TABLE `notfications` ADD COLUMN `read_at` DATETIME NULL DEFAULT NULL AFTER `is_read`",
    ];
    foreach ($notifColumns as $column => $sql) {
        if (!$hasColumn('notfications', $column)) {
            $db->exec($sql);
            $log("Added notfications.{$column}");
        }
    }
    $db->exec("ALTER TABLE `notfications` MODIFY COLUMN `is_read` TINYINT(4) NOT NULL DEFAULT 0");
    $db->exec("ALTER TABLE `notfications` MODIFY COLUMN `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP");
    if (!$hasIndex('notfications', 'uniq_user_ref')) {
        $db->exec("ALTER TABLE `notfications` ADD UNIQUE KEY `uniq_user_ref` (`user_id`, `ref_key`)");
        $log('Added unique index notfications.uniq_user_ref');
    }
    if (!$hasIndex('notfications', 'idx_user_unread')) {
        $db->exec("ALTER TABLE `notfications` ADD KEY `idx_user_unread` (`user_id`, `is_read`, `created_at`)");
        $log('Added index notfications.idx_user_unread');
    }

    // 2. User account lifecycle columns.
    if (!$hasColumn('user', 'account_status')) {
        $db->exec("ALTER TABLE `user` ADD COLUMN `account_status` ENUM('Active','Pending','Suspended') NOT NULL DEFAULT 'Active'");
        $log('Added user.account_status');
    }
    if (!$hasColumn('user', 'last_login_at')) {
        $db->exec("ALTER TABLE `user` ADD COLUMN `last_login_at` DATETIME NULL DEFAULT NULL");
        $log('Added user.last_login_at');
    }
    if (!$hasColumn('user', 'created_at')) {
        $db->exec("ALTER TABLE `user` ADD COLUMN `created_at` DATETIME NULL DEFAULT CURRENT_TIMESTAMP");
        $log('Added user.created_at');
    }
    if (!$hasColumn('user', 'reference_no')) {
        // Role-specific identifier for non-athlete accounts (student index for the President, staff ID for staff).
        $db->exec("ALTER TABLE `user` ADD COLUMN `reference_no` VARCHAR(30) NULL DEFAULT NULL");
        $log('Added user.reference_no');
    }

    // 3. Brute-force protection for login and security-question resets.
    $db->exec("CREATE TABLE IF NOT EXISTS `login_attempts` (
        `attempt_id` int(11) NOT NULL AUTO_INCREMENT,
        `identifier` varchar(120) NOT NULL,
        `ip_address` varchar(45) NOT NULL,
        `attempt_type` enum('login','reset') NOT NULL DEFAULT 'login',
        `success` tinyint(1) NOT NULL DEFAULT 0,
        `attempted_at` datetime NOT NULL DEFAULT current_timestamp(),
        PRIMARY KEY (`attempt_id`),
        KEY `idx_identifier` (`attempt_type`, `identifier`, `attempted_at`),
        KEY `idx_ip` (`attempt_type`, `ip_address`, `attempted_at`)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci");

    // 4. Per-user notification state (when announcements were last viewed).
    $db->exec("CREATE TABLE IF NOT EXISTS `notification_state` (
        `user_id` int(11) NOT NULL,
        `announcements_seen_at` datetime DEFAULT NULL,
        PRIMARY KEY (`user_id`),
        CONSTRAINT `notification_state_ibfk_1` FOREIGN KEY (`user_id`) REFERENCES `user` (`user_id`) ON DELETE CASCADE
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci");

    // 5. Scheduled job bookkeeping (clearance expiry sweep, weekly attendance digest, schema marker).
    $db->exec("CREATE TABLE IF NOT EXISTS `system_jobs` (
        `job_name` varchar(80) NOT NULL,
        `last_run_at` datetime NOT NULL,
        PRIMARY KEY (`job_name`)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci");

    $stmt = $db->prepare("INSERT INTO `system_jobs` (`job_name`, `last_run_at`) VALUES (?, NOW())
                          ON DUPLICATE KEY UPDATE `last_run_at` = NOW()");
    $stmt->execute([USMS_AUTH_SCHEMA_MARKER]);
    $log('Auth & notification schema is up to date.');
}

// Allow running directly from the command line: php config/schema.php
if (PHP_SAPI === 'cli' && realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) {
    usms_apply_auth_schema(Database::connect(), true);
}
