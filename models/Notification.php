<?php
/**
 * Notification Model
 * USMS - University Sports Management System
 *
 * Data access for per-user in-app notifications, announcement "seen" state and the
 * lightweight scheduled-job bookkeeping used by the notification sweeps.
 *
 * Note: the physical table is named `notfications` (historic typo in the original
 * schema). The name is kept so the other modules that reference it keep working.
 */

require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../config/schema.php';

class Notification {
    const TABLE = 'notfications';

    /**
     * Per-event presentation templates: label, Material Symbols icon and accent colours.
     * The JavaScript bell mirrors these keys (assets/js/notifications.js).
     */
    const TYPES = [
        'application'  => ['label' => 'Applications',  'icon' => 'assignment',          'color' => '#2563EB', 'bg' => '#EFF6FF'],
        'squad'        => ['label' => 'Squad Selection','icon' => 'groups',              'color' => '#7C3AED', 'bg' => '#F5F3FF'],
        'medical'      => ['label' => 'Medical',       'icon' => 'health_and_safety',   'color' => '#059669', 'bg' => '#ECFDF5'],
        'injury'       => ['label' => 'Injury Updates','icon' => 'personal_injury',     'color' => '#DC2626', 'bg' => '#FEF2F2'],
        'equipment'    => ['label' => 'Equipment',     'icon' => 'inventory_2',         'color' => '#D97706', 'bg' => '#FFFBEB'],
        'fixture'      => ['label' => 'Fixtures & Results', 'icon' => 'scoreboard',     'color' => '#0891B2', 'bg' => '#ECFEFF'],
        'attendance'   => ['label' => 'Attendance',    'icon' => 'event_busy',          'color' => '#EA580C', 'bg' => '#FFF7ED'],
        'report'       => ['label' => 'Reports',       'icon' => 'summarize',           'color' => '#0F766E', 'bg' => '#F0FDFA'],
        'account'      => ['label' => 'Account',       'icon' => 'person',              'color' => '#475569', 'bg' => '#F1F5F9'],
        'security'     => ['label' => 'Security',      'icon' => 'shield_lock',         'color' => '#B91C1C', 'bg' => '#FEF2F2'],
        'general'      => ['label' => 'General',       'icon' => 'notifications',       'color' => '#0F766E', 'bg' => '#F0FDFA'],
    ];

    private $db;

    public function __construct(?PDO $db = null) {
        $this->db = $db ?: Database::connect();
        usms_ensure_auth_schema($this->db);
    }

    public static function typeMeta(string $type): array {
        return self::TYPES[$type] ?? self::TYPES['general'];
    }

    // ------------------------------------------------------------------
    // Creating notifications
    // ------------------------------------------------------------------

    /**
     * Create a notification for one user.
     * When $refKey is given, the same event is only ever stored once per user (idempotent).
     *
     * @return bool true if a new row was inserted
     */
    public function create(int $userId, string $type, string $title, string $message, ?string $link = null, ?string $refKey = null): bool {
        if ($userId <= 0) {
            return false;
        }
        $type = array_key_exists($type, self::TYPES) ? $type : 'general';
        $stmt = $this->db->prepare("
            INSERT IGNORE INTO `" . self::TABLE . "` (`user_id`, `type`, `title`, `message`, `link`, `ref_key`, `is_read`, `created_at`)
            VALUES (:uid, :type, :title, :message, :link, :ref, 0, NOW())
        ");
        $stmt->execute([
            ':uid'     => $userId,
            ':type'    => $type,
            ':title'   => mb_substr($title, 0, 150),
            ':message' => $message,
            ':link'    => $link !== null ? mb_substr($link, 0, 255) : null,
            ':ref'     => $refKey !== null ? mb_substr($refKey, 0, 120) : null,
        ]);
        return $stmt->rowCount() === 1;
    }

    /**
     * Create the same notification for many users. Returns the number of rows inserted.
     */
    public function createForUsers(array $userIds, string $type, string $title, string $message, ?string $link = null, ?string $refKey = null): int {
        $created = 0;
        foreach (array_unique(array_map('intval', $userIds)) as $uid) {
            if ($this->create($uid, $type, $title, $message, $link, $refKey)) {
                $created++;
            }
        }
        return $created;
    }

    /**
     * Active user IDs for one or more roles.
     */
    public function userIdsByRole(array $roles): array {
        if (empty($roles)) {
            return [];
        }
        $placeholders = implode(',', array_fill(0, count($roles), '?'));
        $stmt = $this->db->prepare("SELECT `user_id` FROM `user` WHERE `role` IN ($placeholders) AND `account_status` = 'Active'");
        $stmt->execute(array_values($roles));
        return array_map('intval', $stmt->fetchAll(PDO::FETCH_COLUMN));
    }

    /** The login account that owns an athlete profile. */
    public function userIdForAthlete(int $athleteId): ?int {
        $stmt = $this->db->prepare("SELECT `user_id` FROM `Athletic` WHERE `athlete_id` = ? LIMIT 1");
        $stmt->execute([$athleteId]);
        $uid = $stmt->fetchColumn();
        return $uid ? (int)$uid : null;
    }

    /** Find a user ID by username (equipment requests store the coach username). */
    public function userIdByUsername(string $username): ?int {
        $stmt = $this->db->prepare("SELECT `user_id` FROM `user` WHERE `username` = ? LIMIT 1");
        $stmt->execute([$username]);
        $uid = $stmt->fetchColumn();
        return $uid ? (int)$uid : null;
    }

    // ------------------------------------------------------------------
    // Reading notifications
    // ------------------------------------------------------------------

    /** Most recent notifications for the bell dropdown. */
    public function recent(int $userId, int $limit = 8): array {
        $stmt = $this->db->prepare("
            SELECT `notification_id`, `type`, `title`, `message`, `link`, `is_read`, `created_at`,
                   TIMESTAMPDIFF(SECOND, `created_at`, NOW()) AS `age_seconds`
            FROM `" . self::TABLE . "`
            WHERE `user_id` = :uid
            ORDER BY `created_at` DESC, `notification_id` DESC
            LIMIT :lim
        ");
        $stmt->bindValue(':uid', $userId, PDO::PARAM_INT);
        $stmt->bindValue(':lim', max(1, min(50, $limit)), PDO::PARAM_INT);
        $stmt->execute();
        return $stmt->fetchAll();
    }

    /**
     * Paginated list with optional filters: status (all|unread|read) and type.
     */
    public function paginate(int $userId, string $status = 'all', string $type = '', int $page = 1, int $perPage = 15): array {
        $where  = ['`user_id` = :uid'];
        $params = [':uid' => $userId];
        if ($status === 'unread') {
            $where[] = '`is_read` = 0';
        } elseif ($status === 'read') {
            $where[] = '`is_read` = 1';
        }
        if ($type !== '' && array_key_exists($type, self::TYPES)) {
            $where[] = '`type` = :type';
            $params[':type'] = $type;
        }
        $whereSql = implode(' AND ', $where);

        $count = $this->db->prepare("SELECT COUNT(*) FROM `" . self::TABLE . "` WHERE $whereSql");
        $count->execute($params);
        $total = (int)$count->fetchColumn();

        $perPage = max(5, min(50, $perPage));
        $pages   = max(1, (int)ceil($total / $perPage));
        $page    = max(1, min($pages, $page));

        $stmt = $this->db->prepare("
            SELECT `notification_id`, `type`, `title`, `message`, `link`, `is_read`, `read_at`, `created_at`,
                   TIMESTAMPDIFF(SECOND, `created_at`, NOW()) AS `age_seconds`
            FROM `" . self::TABLE . "`
            WHERE $whereSql
            ORDER BY `created_at` DESC, `notification_id` DESC
            LIMIT :lim OFFSET :off
        ");
        foreach ($params as $k => $v) {
            $stmt->bindValue($k, $v, is_int($v) ? PDO::PARAM_INT : PDO::PARAM_STR);
        }
        $stmt->bindValue(':lim', $perPage, PDO::PARAM_INT);
        $stmt->bindValue(':off', ($page - 1) * $perPage, PDO::PARAM_INT);
        $stmt->execute();

        return ['items' => $stmt->fetchAll(), 'total' => $total, 'page' => $page, 'pages' => $pages, 'per_page' => $perPage];
    }

    /** Highest notification ID for the user; lets the bell detect new arrivals cheaply. */
    public function latestId(int $userId): int {
        $stmt = $this->db->prepare("SELECT COALESCE(MAX(`notification_id`), 0) FROM `" . self::TABLE . "` WHERE `user_id` = ?");
        $stmt->execute([$userId]);
        return (int)$stmt->fetchColumn();
    }

    public function countUnread(int $userId): int {
        $stmt = $this->db->prepare("SELECT COUNT(*) FROM `" . self::TABLE . "` WHERE `user_id` = ? AND `is_read` = 0");
        $stmt->execute([$userId]);
        return (int)$stmt->fetchColumn();
    }

    /** Unread / total counts grouped by type (for the notification centre filters). */
    public function countsByType(int $userId): array {
        $stmt = $this->db->prepare("
            SELECT `type`, COUNT(*) AS total, SUM(CASE WHEN `is_read` = 0 THEN 1 ELSE 0 END) AS unread
            FROM `" . self::TABLE . "` WHERE `user_id` = ? GROUP BY `type`
        ");
        $stmt->execute([$userId]);
        $out = [];
        foreach ($stmt->fetchAll() as $row) {
            $out[$row['type']] = ['total' => (int)$row['total'], 'unread' => (int)$row['unread']];
        }
        return $out;
    }

    // ------------------------------------------------------------------
    // Updating notifications (always scoped to the owner)
    // ------------------------------------------------------------------

    public function markRead(int $userId, int $notificationId): bool {
        $stmt = $this->db->prepare("
            UPDATE `" . self::TABLE . "` SET `is_read` = 1, `read_at` = COALESCE(`read_at`, NOW())
            WHERE `notification_id` = ? AND `user_id` = ?
        ");
        $stmt->execute([$notificationId, $userId]);
        return $stmt->rowCount() > 0 || $this->exists($userId, $notificationId);
    }

    public function markUnread(int $userId, int $notificationId): bool {
        $stmt = $this->db->prepare("
            UPDATE `" . self::TABLE . "` SET `is_read` = 0, `read_at` = NULL
            WHERE `notification_id` = ? AND `user_id` = ?
        ");
        $stmt->execute([$notificationId, $userId]);
        return $stmt->rowCount() > 0 || $this->exists($userId, $notificationId);
    }

    public function markAllRead(int $userId): int {
        $stmt = $this->db->prepare("UPDATE `" . self::TABLE . "` SET `is_read` = 1, `read_at` = NOW() WHERE `user_id` = ? AND `is_read` = 0");
        $stmt->execute([$userId]);
        return $stmt->rowCount();
    }

    public function delete(int $userId, int $notificationId): bool {
        $stmt = $this->db->prepare("DELETE FROM `" . self::TABLE . "` WHERE `notification_id` = ? AND `user_id` = ?");
        $stmt->execute([$notificationId, $userId]);
        return $stmt->rowCount() === 1;
    }

    public function deleteRead(int $userId): int {
        $stmt = $this->db->prepare("DELETE FROM `" . self::TABLE . "` WHERE `user_id` = ? AND `is_read` = 1");
        $stmt->execute([$userId]);
        return $stmt->rowCount();
    }

    /** Resolve (mark read) a notification identified by its event key, e.g. after the user fixed the issue. */
    /** Mark an event as handled for everyone who received it (e.g. once one admin approves a registration). */
    public function resolveForAll(string $refKey): void {
        $stmt = $this->db->prepare("UPDATE `" . self::TABLE . "` SET `is_read` = 1, `read_at` = COALESCE(`read_at`, NOW()) WHERE `ref_key` = ? AND `is_read` = 0");
        $stmt->execute([$refKey]);
    }

    public function resolveByRef(int $userId, string $refKey): void {
        $stmt = $this->db->prepare("UPDATE `" . self::TABLE . "` SET `is_read` = 1, `read_at` = COALESCE(`read_at`, NOW()) WHERE `user_id` = ? AND `ref_key` = ?");
        $stmt->execute([$userId, $refKey]);
    }

    private function exists(int $userId, int $notificationId): bool {
        $stmt = $this->db->prepare("SELECT 1 FROM `" . self::TABLE . "` WHERE `notification_id` = ? AND `user_id` = ?");
        $stmt->execute([$notificationId, $userId]);
        return (bool)$stmt->fetchColumn();
    }

    // ------------------------------------------------------------------
    // Announcement "seen" state (announcements are owned by the President module)
    // ------------------------------------------------------------------

    public function announcementsSeenAt(int $userId): ?string {
        $stmt = $this->db->prepare("SELECT `announcements_seen_at` FROM `notification_state` WHERE `user_id` = ?");
        $stmt->execute([$userId]);
        $value = $stmt->fetchColumn();
        return $value ?: null;
    }

    public function markAnnouncementsSeen(int $userId): void {
        $stmt = $this->db->prepare("
            INSERT INTO `notification_state` (`user_id`, `announcements_seen_at`) VALUES (?, NOW())
            ON DUPLICATE KEY UPDATE `announcements_seen_at` = NOW()
        ");
        $stmt->execute([$userId]);
    }

    /** Count announcements in a list that were published after the user last opened the tab. */
    public static function countNewAnnouncements(array $announcements, ?string $seenAt): int {
        if ($seenAt === null) {
            return count($announcements);
        }
        $seen = strtotime($seenAt);
        return count(array_filter($announcements, function ($a) use ($seen) {
            $stamp = strtotime($a['updated_at'] ?? '') ?: strtotime($a['created_at']);
            return $stamp > $seen;
        }));
    }

    // ------------------------------------------------------------------
    // Scheduled job bookkeeping
    // ------------------------------------------------------------------

    /**
     * Atomically claim a periodic job. Returns true for exactly one caller per interval,
     * so concurrent page loads never run the same sweep twice.
     */
    public function claimJob(string $jobName, int $intervalSeconds): bool {
        $stmt = $this->db->prepare("
            INSERT INTO `system_jobs` (`job_name`, `last_run_at`) VALUES (:job, NOW())
            ON DUPLICATE KEY UPDATE `last_run_at` = IF(`last_run_at` <= NOW() - INTERVAL :secs SECOND, NOW(), `last_run_at`)
        ");
        $stmt->bindValue(':job', $jobName);
        $stmt->bindValue(':secs', max(1, $intervalSeconds), PDO::PARAM_INT);
        $stmt->execute();
        // 1 = inserted (first run), 2 = updated (interval elapsed), 0 = still within the interval
        return $stmt->rowCount() > 0;
    }

    /** Only same-folder view links (e.g. "profile.php#security") are ever followed. */
    public static function safeLink(?string $link): ?string {
        if ($link === null || $link === '') {
            return null;
        }
        return preg_match('#^[A-Za-z0-9_\-]+\.php(\?[A-Za-z0-9_\-=&%.]*)?(\#[A-Za-z0-9_\-]*)?$#', $link) ? $link : null;
    }

    /** Compact relative time: "Just now", "5m ago", "3h ago", "2d ago", "1w ago". */
    public static function ago(int $seconds): string {
        if ($seconds < 60)     return 'Just now';
        if ($seconds < 3600)   return floor($seconds / 60) . 'm ago';
        if ($seconds < 86400)  return floor($seconds / 3600) . 'h ago';
        if ($seconds < 604800) return floor($seconds / 86400) . 'd ago';
        return floor($seconds / 604800) . 'w ago';
    }

    public function getDb(): PDO {
        return $this->db;
    }
}
