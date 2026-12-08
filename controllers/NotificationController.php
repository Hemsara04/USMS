<?php
/**
 * Notification Controller
 * USMS - University Sports Management System
 *
 * Backs the notification bell (JSON, polled every 10 seconds) and the notification centre page.
 *
 *   GET  ?action=count                 unread count + new announcements + latest id (cheap poll)
 *   GET  ?action=feed                  recent notifications + active announcements for the bell
 *   POST ?action=mark_read             id
 *   POST ?action=mark_unread           id
 *   POST ?action=mark_all_read
 *   POST ?action=delete                id
 *   POST ?action=clear_read
 *   POST ?action=announcements_seen
 *
 * Every POST needs the CSRF token (form field `csrf_token` or `X-CSRF-Token` header).
 * Requests that ask for JSON get JSON; plain form posts redirect back to the notification centre.
 */

require_once __DIR__ . '/../config/auth_guard.php';
require_once __DIR__ . '/../config/csrf.php';
require_once __DIR__ . '/../config/notify.php';
require_once __DIR__ . '/../models/Notification.php';
require_once __DIR__ . '/../models/Announcement.php';

class NotificationController {
    /** How often (per session) a poll may trigger the scheduled sweeps. */
    const SWEEP_EVERY_SECONDS = 300;

    private Notification $notifications;
    private int $userId;
    private string $role;

    public function __construct() {
        $action = $_GET['action'] ?? 'feed';
        $isPoll = in_array($action, ['count', 'feed'], true);

        // Background polling must not keep an idle session alive, so it doesn't "touch" activity.
        requireLogin(!$isPoll);

        $this->userId = (int)$_SESSION['user_id'];
        $this->role   = (string)($_SESSION['role'] ?? '');
        $this->notifications = new Notification();
    }

    public function handle(string $action): void {
        switch ($action) {
            case 'count':              $this->count(); break;
            case 'feed':               $this->feed(); break;
            case 'mark_read':          $this->mutate(fn() => $this->notifications->markRead($this->userId, $this->id()), 'Notification marked as read.'); break;
            case 'mark_unread':        $this->mutate(fn() => $this->notifications->markUnread($this->userId, $this->id()), 'Notification marked as unread.'); break;
            case 'mark_all_read':      $this->mutate(fn() => $this->notifications->markAllRead($this->userId) >= 0, 'All notifications marked as read.'); break;
            case 'delete':             $this->mutate(fn() => $this->notifications->delete($this->userId, $this->id()), 'Notification deleted.'); break;
            case 'clear_read':         $this->mutate(fn() => $this->notifications->deleteRead($this->userId) >= 0, 'Read notifications cleared.'); break;
            case 'announcements_seen': $this->mutate(function () { $this->notifications->markAnnouncementsSeen($this->userId); return true; }, 'Announcements marked as seen.'); break;
            default:
                $this->json(['ok' => false, 'error' => 'Unknown action.'], 400);
        }
    }

    // ------------------------------------------------------------------
    // Read endpoints
    // ------------------------------------------------------------------

    private function count(): void {
        $this->maybeRunSweeps();
        $announcements = $this->announcements();
        $this->json([
            'ok'                => true,
            'unread'            => $this->notifications->countUnread($this->userId),
            'latest_id'         => $this->notifications->latestId($this->userId),
            'announcements_new' => Notification::countNewAnnouncements($announcements, $this->notifications->announcementsSeenAt($this->userId)),
            'announcements_sig' => $this->announcementSignature($announcements),
        ]);
    }

    private function feed(): void {
        $this->maybeRunSweeps();
        $limit = max(1, min(20, (int)($_GET['limit'] ?? 8)));

        $items = array_map([$this, 'presentNotification'], $this->notifications->recent($this->userId, $limit));

        $announcements = $this->announcements();
        $seenAt = $this->notifications->announcementsSeenAt($this->userId);
        $seenTs = $seenAt ? strtotime($seenAt) : 0;
        $annItems = array_map(function ($a) use ($seenTs) {
            $created = strtotime($a['created_at']);
            return [
                'id'        => (int)$a['announcement_id'],
                'title'     => (string)$a['title'],
                'content'   => (string)$a['content'],
                'priority'  => (string)$a['priority'],
                'audience'  => (string)$a['target_audience'],
                'publisher' => ucwords(str_replace('_', ' ', (string)($a['publisher_name'] ?? 'President'))),
                'time'      => date('M j, g:i A', $created),
                'ago'       => Notification::ago(max(0, time() - $created)),
                'is_new'    => $created > $seenTs,
            ];
        }, $announcements);

        $this->json([
            'ok'                => true,
            'unread'            => $this->notifications->countUnread($this->userId),
            'latest_id'         => $this->notifications->latestId($this->userId),
            'items'             => $items,
            'announcements'     => $annItems,
            'announcements_new' => Notification::countNewAnnouncements($announcements, $seenAt),
            'announcements_sig' => $this->announcementSignature($announcements),
        ]);
    }

    // ------------------------------------------------------------------
    // Write endpoints
    // ------------------------------------------------------------------

    private function mutate(callable $operation, string $successMessage): void {
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            $this->respondError('This action must be submitted with POST.', 405);
        }
        if (!csrf_verify()) {
            $this->respondError('Your session expired. Refresh the page and try again.', 419);
        }

        $ok = (bool)$operation();
        if (usms_wants_json()) {
            $this->json(['ok' => $ok, 'unread' => $this->notifications->countUnread($this->userId)], $ok ? 200 : 404);
        }
        $_SESSION[$ok ? 'flash_success' : 'flash_error'] = $ok ? $successMessage : 'That notification no longer exists.';
        $this->redirectBack();
    }

    private function id(): int {
        $id = filter_var($_POST['id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        return $id ?: 0;
    }

    // ------------------------------------------------------------------
    // Helpers
    // ------------------------------------------------------------------

    /** Clearance-expiry warnings and the weekly attendance digest are piggy-backed on polling. */
    private function maybeRunSweeps(): void {
        $last = (int)($_SESSION['notif_sweep_at'] ?? 0);
        if (time() - $last >= self::SWEEP_EVERY_SECONDS) {
            $_SESSION['notif_sweep_at'] = time();
            session_write_close();             // don't hold the session lock while the sweep runs
            Notify::runScheduledSweeps();      // fail-safe; each job also has a global interval lock
            return;
        }
        session_write_close();
    }

    private function announcements(): array {
        try {
            return (new Announcement())->getActiveForNotifications(15, $this->role);
        } catch (Throwable $e) {
            error_log('USMS announcements feed failed: ' . $e->getMessage());
            return [];
        }
    }

    /** Changes whenever an announcement is published, edited or withdrawn. */
    private function announcementSignature(array $announcements): string {
        return substr(md5(implode('|', array_map(fn($a) => $a['announcement_id'] . ':' . $a['created_at'] . ':' . $a['priority'], $announcements))), 0, 12);
    }

    private function presentNotification(array $row): array {
        $meta = Notification::typeMeta((string)$row['type']);
        $age  = isset($row['age_seconds']) ? max(0, (int)$row['age_seconds']) : max(0, time() - strtotime($row['created_at']));
        return [
            'id'      => (int)$row['notification_id'],
            'type'    => (string)$row['type'],
            'label'   => $meta['label'],
            'icon'    => $meta['icon'],
            'color'   => $meta['color'],
            'bg'      => $meta['bg'],
            'title'   => (string)($row['title'] !== '' ? $row['title'] : $meta['label']),
            'message' => (string)$row['message'],
            'link'    => Notification::safeLink($row['link'] ?? null),
            'is_read' => (bool)$row['is_read'],
            'time'    => date('M j, g:i A', strtotime($row['created_at'])),
            'ago'     => Notification::ago($age),
        ];
    }

    private function respondError(string $message, int $status): void {
        if (usms_wants_json()) {
            $this->json(['ok' => false, 'error' => $message], $status);
        }
        $_SESSION['flash_error'] = $message;
        $this->redirectBack();
    }

    private function redirectBack(): void {
        $back = 'notifications.php';
        $ref  = (string)($_POST['return'] ?? '');
        if (preg_match('#^notifications\.php(\?[A-Za-z0-9_\-=&%]*)?$#', $ref)) {
            $back = $ref;
        }
        header('Location: ../views/' . $back);
        exit;
    }

    private function json(array $payload, int $status = 200): void {
        http_response_code($status);
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store');
        echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        exit;
    }
}

$controller = new NotificationController();
$controller->handle((string)($_GET['action'] ?? 'feed'));
