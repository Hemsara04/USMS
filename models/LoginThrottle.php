<?php
/**
 * Login Throttle Model
 * USMS - University Sports Management System
 *
 * Records failed sign-in and security-question attempts and temporarily locks an
 * account identifier (and an abusive IP address) after too many failures.
 */

require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../config/schema.php';

class LoginThrottle {
    const MAX_PER_IDENTIFIER = 5;    // failures allowed per account in the window
    const MAX_PER_IP         = 20;   // failures allowed per IP address in the window
    const WINDOW_MINUTES     = 15;   // lock-out window

    private $db;

    public function __construct(?PDO $db = null) {
        $this->db = $db ?: Database::connect();
        usms_ensure_auth_schema($this->db);
    }

    private function normalise(string $identifier): string {
        return mb_substr(strtolower(trim($identifier)), 0, 120);
    }

    /**
     * Seconds until another attempt is allowed (0 = not locked).
     */
    public function lockedFor(string $type, string $identifier, string $ip): int {
        // All time arithmetic happens in SQL so PHP/MySQL timezone differences cannot skew the window.
        $window = (int)self::WINDOW_MINUTES;
        $sql = "
            SELECT COUNT(*) AS failures,
                   TIMESTAMPDIFF(SECOND, NOW(), MAX(`attempted_at`) + INTERVAL {$window} MINUTE) AS wait_seconds
            FROM `login_attempts`
            WHERE `attempt_type` = ? AND %s = ? AND `success` = 0
              AND `attempted_at` >= NOW() - INTERVAL {$window} MINUTE
        ";

        $stmt = $this->db->prepare(sprintf($sql, '`identifier`'));
        $stmt->execute([$type, $this->normalise($identifier)]);
        $byId = $stmt->fetch();

        $stmt = $this->db->prepare(sprintf($sql, '`ip_address`'));
        $stmt->execute([$type, $ip]);
        $byIp = $stmt->fetch();

        $wait = 0;
        foreach ([[$byId, self::MAX_PER_IDENTIFIER], [$byIp, self::MAX_PER_IP]] as [$row, $max]) {
            if ((int)$row['failures'] >= $max) {
                $wait = max($wait, (int)$row['wait_seconds']);
            }
        }
        return max(0, $wait);
    }

    /** Failures remaining for an identifier before it is locked. */
    public function remainingAttempts(string $type, string $identifier): int {
        $window = (int)self::WINDOW_MINUTES;
        $stmt = $this->db->prepare("
            SELECT COUNT(*) FROM `login_attempts`
            WHERE `attempt_type` = ? AND `identifier` = ? AND `success` = 0
              AND `attempted_at` >= NOW() - INTERVAL {$window} MINUTE
        ");
        $stmt->execute([$type, $this->normalise($identifier)]);
        return max(0, self::MAX_PER_IDENTIFIER - (int)$stmt->fetchColumn());
    }

    public function recordFailure(string $type, string $identifier, string $ip): void {
        $this->record($type, $identifier, $ip, 0);
    }

    /**
     * A successful attempt clears the identifier's failure history.
     */
    public function recordSuccess(string $type, string $identifier, string $ip): void {
        $stmt = $this->db->prepare("DELETE FROM `login_attempts` WHERE `attempt_type` = ? AND `identifier` = ? AND `success` = 0");
        $stmt->execute([$type, $this->normalise($identifier)]);
        $this->record($type, $identifier, $ip, 1);
        // Keep the table small: drop entries older than a day.
        $this->db->exec("DELETE FROM `login_attempts` WHERE `attempted_at` < NOW() - INTERVAL 1 DAY");
    }

    private function record(string $type, string $identifier, string $ip, int $success): void {
        $stmt = $this->db->prepare("
            INSERT INTO `login_attempts` (`identifier`, `ip_address`, `attempt_type`, `success`, `attempted_at`)
            VALUES (?, ?, ?, ?, NOW())
        ");
        $stmt->execute([$this->normalise($identifier), $ip, $type, $success]);
    }

    public static function formatWait(int $seconds): string {
        $minutes = (int)ceil($seconds / 60);
        return $minutes <= 1 ? 'about a minute' : $minutes . ' minutes';
    }
}
