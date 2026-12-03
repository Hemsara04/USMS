<?php
/**
 * Notification Service (event-triggered notifications)
 * USMS - University Sports Management System
 *
 * Turns platform events into targeted in-app notifications. Each public method is one
 * event: it looks up whatever it needs, builds the message from a template and decides
 * who receives it. Event keys (ref_key) make every event idempotent, so re-running a
 * hook or a scheduled sweep never produces duplicates.
 *
 * Other modules should call these through the safe facade in config/notify.php:
 *     Notify::squadSubmitted($fixtureId, $athleteIds);
 */

require_once __DIR__ . '/Notification.php';

class NotificationService {
    /** Attendance below this percentage is flagged (proposal §8.1.3). */
    const ATTENDANCE_THRESHOLD = 70;
    /** Minimum recorded sessions before an attendance flag is raised. */
    const ATTENDANCE_MIN_SESSIONS = 3;
    /** Days before expiry that a clearance warning is sent (proposal §8.1.6). */
    const CLEARANCE_WARNING_DAYS = 7;

    private static $instance = null;
    private $notifications;
    private $db;

    public function __construct(?Notification $notifications = null) {
        $this->notifications = $notifications ?: new Notification();
        $this->db = $this->notifications->getDb();
    }

    public static function instance(): self {
        if (self::$instance === null) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    // ==================================================================
    // Account & security events (authentication module)
    // ==================================================================

    public function welcome(int $userId, string $role, string $displayName, ?string $athleteNumber = null): void {
        $first = explode(' ', trim($displayName))[0] ?: 'there';
        if ($role === 'Athlete') {
            $message = "Your athlete profile is ready" . ($athleteNumber ? " (Athlete No. {$athleteNumber})" : '') .
                ". Complete your physical details and emergency contact, then apply for a sport.";
            $link = 'athletic_regestration.php?view=profile-view';
        } else {
            $message = 'Your ' . usms_role_label_safe($role) . ' account is ready. Review your profile and set your own security question.';
            $link = 'profile.php#security';
        }
        $this->notifications->create($userId, 'account', "Welcome to USMS, {$first}!", $message, $link, 'account:welcome');
    }

    /** A self-registered account (e.g. Sports Council President) is waiting for an administrator. */
    public function accountPendingApproval(int $newUserId, string $displayName, string $role): void {
        $admins = $this->notifications->userIdsByRole(['System_Admin', 'Admin']);
        $this->notifications->createForUsers(
            $admins,
            'account',
            'Registration awaiting approval',
            "{$displayName} registered as " . usms_role_label_safe($role) . ' and needs administrator approval before signing in.',
            'admin_pending_accounts.php',
            "account:pending:{$newUserId}"
        );
    }

    /** An administrator approved or declined a pending registration: clear the request for all admins. */
    public function accountDecisionMade(int $userId): void {
        $this->notifications->resolveForAll("account:pending:{$userId}");
    }

    public function accountApproved(int $userId): void {
        $this->notifications->create($userId, 'account', 'Account approved',
            'An administrator approved your registration. Welcome aboard! Review your profile and keep your security question up to date.',
            'profile.php#security-question', 'account:approved');
    }

    public function passwordChanged(int $userId, string $method = 'profile'): void {
        $how = $method === 'reset' ? 'using your security question' : 'from your profile settings';
        $this->notifications->create($userId, 'security', 'Your password was changed',
            "Your password was changed {$how} on " . date('M j, Y \a\t g:i A') . ". If this wasn't you, contact the System Administrator immediately.",
            'profile.php#security', 'security:password:' . date('YmdHis'));
    }

    public function securityQuestionChanged(int $userId): void {
        $this->notifications->resolveByRef($userId, 'security:default-answer');
        $this->notifications->create($userId, 'security', 'Security question updated',
            'Your password-recovery security question was updated on ' . date('M j, Y \a\t g:i A') . '.',
            'profile.php#security', 'security:question:' . date('YmdHis'));
    }

    /** The account still uses a well-known default security answer. */
    public function defaultSecurityAnswer(int $userId, string $role): void {
        $link = 'profile.php#security-question';
        $this->notifications->create($userId, 'security', 'Set your own security question',
            'Your account is still using a default security answer, so anyone who knows it could reset your password. Choose a personal security question now.',
            $link, 'security:default-answer');
    }

    // ==================================================================
    // Athlete registration & sport applications
    // ==================================================================

    public function applicationSubmitted(int $applicationId): void {
        $app = $this->application($applicationId);
        if (!$app) {
            return;
        }
        $ref = 'APP-' . date('Y', strtotime($app['applied_date'])) . '-' . str_pad((string)$applicationId, 4, '0', STR_PAD_LEFT);
        $this->notifications->create((int)$app['user_id'], 'application', 'Application received',
            "Your application for {$app['sport_name']} (Season {$app['season_year']}) was submitted. Reference {$ref}. You'll be notified when it is reviewed.",
            'athletic_regestration.php?view=applications-view', "application:submitted:{$applicationId}");

        $staff = $this->notifications->userIdsByRole(['Coach', 'System_Admin']);
        $this->notifications->createForUsers($staff, 'application', 'New sport application',
            "{$app['full_name']} ({$app['index_number']}) applied to join {$app['sport_name']} for Season {$app['season_year']}.",
            null, "application:new:{$applicationId}");
    }

    /** Status of an application changed (Shortlisted / Approved / Rejected). */
    public function applicationDecision(int $applicationId): void {
        $app = $this->application($applicationId);
        if (!$app || $app['status'] === 'Pending') {
            return;
        }
        $templates = [
            'Shortlisted' => ['Application shortlisted', "Good news! You have been shortlisted for {$app['sport_name']} (Season {$app['season_year']}). Watch for trial and medical clearance updates."],
            'Approved'    => ['Application approved', "Congratulations! Your application to join {$app['sport_name']} (Season {$app['season_year']}) was approved. Your training calendar now includes this sport."],
            'Rejected'    => ['Application not successful', "Your application for {$app['sport_name']} (Season {$app['season_year']}) was not approved." .
                (!empty($app['rejection_reason']) ? " Reason: {$app['rejection_reason']}" : '')],
        ];
        if (!isset($templates[$app['status']])) {
            return;
        }
        [$title, $message] = $templates[$app['status']];
        $this->notifications->create((int)$app['user_id'], 'application', $title, $message,
            'athletic_regestration.php?view=applications-view', "application:{$app['status']}:{$applicationId}");
    }

    // ==================================================================
    // Squad selection & fixtures (Training & Fixture module)
    // ==================================================================

    /** Coach submitted / TIC nominated a squad: inform the athletes and the TIC approvers. */
    public function squadSubmitted(int $fixtureId, array $athleteIds = []): void {
        $fixture = $this->fixture($fixtureId);
        if (!$fixture) {
            return;
        }
        if (empty($athleteIds)) {
            $athleteIds = $this->squadAthletes($fixtureId, 'Pending');
        }
        foreach ($this->athleteUsers($athleteIds) as $athlete) {
            $this->notifications->create((int)$athlete['user_id'], 'squad', 'Nominated for a match squad',
                "You were nominated for {$fixture['label']}. Final selection is pending Teacher-in-Charge approval.",
                'athletic_regestration.php?view=calendar-view&week=' . $fixture['fixture_date'], "squad:nominated:{$fixtureId}");
        }
        $tics = $this->notifications->userIdsByRole(['TIC']);
        $count = count($athleteIds);
        $this->notifications->createForUsers($tics, 'squad', 'Squad awaiting approval',
            "A {$count}-player squad was submitted for {$fixture['label']} and needs your approval.",
            'tic_squad_approval.php', "squad:submitted:{$fixtureId}:" . date('YmdHi'));
    }

    /** TIC approved or rejected a single squad entry. */
    public function squadEntryDecision(int $squadId): void {
        $stmt = $this->db->prepare("SELECT fixture_id, athlete_id, tic_approval_status FROM match_squads WHERE squad_id = ?");
        $stmt->execute([$squadId]);
        $row = $stmt->fetch();
        if ($row) {
            $this->notifySquadStatus((int)$row['fixture_id'], [(int)$row['athlete_id']], $row['tic_approval_status']);
        }
    }

    /** TIC approved or rejected the whole squad for a fixture. */
    public function squadFixtureDecision(int $fixtureId, string $status): void {
        if (!in_array($status, ['Approved', 'Rejected'], true)) {
            return;
        }
        $athletes = $this->squadAthletes($fixtureId, $status);
        $this->notifySquadStatus($fixtureId, $athletes, $status);

        $fixture = $this->fixture($fixtureId);
        if ($fixture && $athletes) {
            $coaches = $this->notifications->userIdsByRole(['Coach']);
            $verb = $status === 'Approved' ? 'approved' : 'rejected';
            $this->notifications->createForUsers($coaches, 'squad', 'Squad ' . $verb . ' by TIC',
                "The Teacher-in-Charge {$verb} the squad for {$fixture['label']} (" . count($athletes) . ' players).',
                'coach_squad_selection.php', "squad:fixture:{$status}:{$fixtureId}");
        }
    }

    private function notifySquadStatus(int $fixtureId, array $athleteIds, string $status): void {
        $fixture = $this->fixture($fixtureId);
        if (!$fixture || !in_array($status, ['Approved', 'Rejected'], true)) {
            return;
        }
        foreach ($this->athleteUsers($athleteIds) as $athlete) {
            if ($status === 'Approved') {
                $title = 'You made the squad!';
                $message = "You have been selected for {$fixture['label']}. The fixture is now on your calendar.";
            } else {
                $title = 'Squad selection update';
                $message = "You were not confirmed in the final squad for {$fixture['label']}. Keep training — more fixtures are coming.";
            }
            $this->notifications->create((int)$athlete['user_id'], 'squad', $title, $message,
                'athletic_regestration.php?view=calendar-view&week=' . $fixture['fixture_date'], "squad:{$status}:{$fixtureId}");
        }
    }

    /** Coach logged a result: inform the approved squad. */
    public function matchResult(int $fixtureId): void {
        $fixture = $this->fixture($fixtureId);
        if (!$fixture) {
            return;
        }
        $stmt = $this->db->prepare("SELECT scores, scorers FROM match_results WHERE fixture_id = ?");
        $stmt->execute([$fixtureId]);
        $result = $stmt->fetch();
        if (!$result) {
            return;
        }
        $scores = trim($result['scores']);
        $message = "Final score for {$fixture['label']}: {$fixture['home_team']} {$scores} {$fixture['opponent']}.";
        if (!empty($result['scorers'])) {
            $message .= ' Scorers: ' . mb_substr(trim($result['scorers']), 0, 120) . '.';
        }
        $refKey = 'fixture:result:' . $fixtureId . ':' . md5($scores . '|' . $result['scorers']);
        foreach ($this->athleteUsers($this->squadAthletes($fixtureId, 'Approved')) as $athlete) {
            $this->notifications->create((int)$athlete['user_id'], 'fixture', 'Match result recorded', $message,
                'athletic_regestration.php?view=dashboard-view', $refKey);
        }
        $this->notifications->createForUsers($this->notifications->userIdsByRole(['TIC']), 'fixture',
            'Match result recorded', $message, 'tic_squad_approval.php', $refKey);
    }

    /** Coach saved attendance: flag athletes who drop below the threshold for that sport. */
    public function attendanceRecorded(int $sessionId): void {
        $stmt = $this->db->prepare("SELECT ts.sport_id, s.sport_name FROM training_sessions ts JOIN sports s ON s.sport_id = ts.sport_id WHERE ts.session_id = ?");
        $stmt->execute([$sessionId]);
        $session = $stmt->fetch();
        if (!$session) {
            return;
        }
        $week = date('o-\WW');
        $coaches = $this->notifications->userIdsByRole(['Coach']);
        foreach ($this->attendanceRates((int)$session['sport_id'], $sessionId) as $row) {
            $rate = (float)$row['rate'];
            if ((int)$row['recorded'] < self::ATTENDANCE_MIN_SESSIONS || $rate >= self::ATTENDANCE_THRESHOLD) {
                continue;
            }
            $pct = round($rate) . '%';
            $refKey = "attendance:low:{$row['athlete_id']}:{$session['sport_id']}:{$week}";
            if ($row['user_id']) {
                $this->notifications->create((int)$row['user_id'], 'attendance', 'Attendance below ' . self::ATTENDANCE_THRESHOLD . '%',
                    "Your {$session['sport_name']} training attendance is {$pct} ({$row['present']} of {$row['recorded']} sessions). Athletes below " .
                    self::ATTENDANCE_THRESHOLD . '% may not be considered for match squads.',
                    'athletic_regestration.php?view=calendar-view', $refKey);
            }
            $this->notifications->createForUsers($coaches, 'attendance', 'Low attendance flag',
                "{$row['full_name']} is at {$pct} attendance for {$session['sport_name']} ({$row['present']}/{$row['recorded']} sessions).",
                'attendance_report.php?sport=' . (int)$session['sport_id'], $refKey);
        }
    }

    /**
     * Attendance per athlete for a sport. Excused absences are not counted.
     * When $sessionId is given only athletes recorded in that session are returned.
     */
    public function attendanceRates(int $sportId, ?int $sessionId = null): array {
        $sql = "
            SELECT a.athlete_id, a.user_id, a.full_name,
                   SUM(CASE WHEN ta.status = 'Present' THEN 1 ELSE 0 END) AS present,
                   SUM(CASE WHEN ta.status IN ('Present','Absent') THEN 1 ELSE 0 END) AS recorded,
                   100 * SUM(CASE WHEN ta.status = 'Present' THEN 1 ELSE 0 END)
                       / NULLIF(SUM(CASE WHEN ta.status IN ('Present','Absent') THEN 1 ELSE 0 END), 0) AS rate
            FROM training_attendance ta
            JOIN training_sessions ts ON ts.session_id = ta.session_id
            JOIN Athletic a ON a.athlete_id = ta.athlete_id
            WHERE ts.sport_id = :sport AND YEAR(ts.session_date) = YEAR(CURDATE())";
        $params = [':sport' => $sportId];
        if ($sessionId) {
            $sql .= " AND ta.athlete_id IN (SELECT athlete_id FROM training_attendance WHERE session_id = :sid)";
            $params[':sid'] = $sessionId;
        }
        $sql .= " GROUP BY a.athlete_id, a.user_id, a.full_name";
        $stmt = $this->db->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll();
    }

    // ==================================================================
    // Medical & equipment events
    // ==================================================================

    public function injuryLogged(int $athleteId, string $injuryType, string $severity = ''): void {
        $athlete = $this->athleteUsers([$athleteId])[0] ?? null;
        if (!$athlete) {
            return;
        }
        $severityText = $severity !== '' ? strtolower($severity) . ' ' : '';
        $stamp = date('YmdHi');
        $this->notifications->create((int)$athlete['user_id'], 'injury', 'Injury recorded by Medical Officer',
            "A {$severityText}injury was recorded on your profile: {$injuryType}. Your status is under medical review until you are cleared.",
            'athletic_regestration.php?view=dashboard-view', "injury:{$athleteId}:{$stamp}");
        $this->notifications->createForUsers($this->notifications->userIdsByRole(['Coach']), 'injury', 'Player injury update',
            "{$athlete['full_name']} has a new {$severityText}injury ({$injuryType}) and is under medical review.",
            'coach_squad_selection.php', "injury:{$athleteId}:{$stamp}");
    }

    public function clearanceIssued(int $athleteId): void {
        $stmt = $this->db->prepare("
            SELECT mc.clearance_id, mc.status, mc.expiry_date, s.sport_name
            FROM medical_clearances mc LEFT JOIN sports s ON s.sport_id = mc.sport_id
            WHERE mc.athletic_id = ? ORDER BY mc.clearance_id DESC LIMIT 1
        ");
        $stmt->execute([$athleteId]);
        $clearance = $stmt->fetch();
        $userId = $this->notifications->userIdForAthlete($athleteId);
        if (!$clearance || !$userId) {
            return;
        }
        $sport = $clearance['sport_name'] ?: 'your sport';
        if ($clearance['status'] === 'Cleared') {
            $title = 'Medical clearance issued';
            $message = "You are medically cleared for {$sport} until " . date('M j, Y', strtotime($clearance['expiry_date'])) . '.';
        } else {
            $title = 'Medical clearance not granted';
            $message = "The Medical Officer has not cleared you for {$sport} at this time. You cannot be selected for match squads until you are cleared.";
        }
        $this->notifications->create($userId, 'medical', $title, $message,
            'athletic_regestration.php?view=dashboard-view', "clearance:issued:{$clearance['clearance_id']}");
    }

    public function equipmentRequested(int $equipmentId, int $quantity, string $requesterName): void {
        $stmt = $this->db->prepare("SELECT item_name FROM equipment WHERE equipment_id = ?");
        $stmt->execute([$equipmentId]);
        $item = $stmt->fetchColumn() ?: 'equipment';
        $requester = ucwords(str_replace('_', ' ', $requesterName));
        $this->notifications->createForUsers($this->notifications->userIdsByRole(['TIC']), 'equipment', 'New equipment request',
            "{$requester} requested {$quantity} × {$item}.", 'tic_equipment_requests.php',
            "equipment:request:{$equipmentId}:" . md5($requesterName . $quantity . date('YmdHi')));
    }

    /** TIC approved (issued) or rejected an equipment request. */
    public function equipmentDecision(int $issueId): void {
        $stmt = $this->db->prepare("
            SELECT ei.issue_id, ei.status, ei.quantity, ei.athletic_id, ei.recipient_type, ei.recipient_name,
                   ei.expected_return_date, e.item_name
            FROM equipment_issue ei JOIN equipment e ON e.equipment_id = ei.equipment_id
            WHERE ei.issue_id = ?
        ");
        $stmt->execute([$issueId]);
        $issue = $stmt->fetch();
        if (!$issue || !in_array($issue['status'], ['Issued', 'Rejected'], true)) {
            return;
        }
        if ($issue['recipient_type'] === 'Athlete' && $issue['athletic_id']) {
            $userId = $this->notifications->userIdForAthlete((int)$issue['athletic_id']);
            $link = 'athletic_regestration.php?view=dashboard-view';
        } else {
            $userId = $issue['recipient_name'] ? $this->notifications->userIdByUsername($issue['recipient_name']) : null;
            $link = 'coach_equipment_requests.php';
        }
        if (!$userId) {
            return;
        }
        if ($issue['status'] === 'Issued') {
            $title = 'Equipment request approved';
            $message = "{$issue['quantity']} × {$issue['item_name']} has been issued to you. Please return it by " .
                date('M j, Y', strtotime($issue['expected_return_date'])) . '.';
        } else {
            $title = 'Equipment request rejected';
            $message = "Your request for {$issue['quantity']} × {$issue['item_name']} was rejected by the Teacher-in-Charge.";
        }
        $this->notifications->create($userId, 'equipment', $title, $message, $link, "equipment:{$issue['status']}:{$issueId}");
    }

    // ==================================================================
    // Scheduled sweeps (run lazily from the notification polling endpoint)
    // ==================================================================

    public function runScheduledSweeps(): void {
        if ($this->notifications->claimJob('sweep_clearance_expiry', 6 * 3600)) {
            $this->sweepClearanceExpiry();
        }
        if ($this->notifications->claimJob('weekly_attendance_digest', 24 * 3600)) {
            $this->weeklyAttendanceDigest();
        }
    }

    /** Warn athletes (and Medical Officers) 7 days before a clearance expires, and when it has expired. */
    public function sweepClearanceExpiry(): int {
        $sent = 0;
        $days = (int)self::CLEARANCE_WARNING_DAYS;
        $stmt = $this->db->query("
            SELECT mc.clearance_id, mc.athletic_id, mc.expiry_date, a.user_id, a.full_name, s.sport_name,
                   (mc.expiry_date < CURDATE()) AS is_expired
            FROM medical_clearances mc
            JOIN Athletic a ON a.athlete_id = mc.athletic_id
            LEFT JOIN sports s ON s.sport_id = mc.sport_id
            WHERE mc.status = 'Cleared' AND mc.expiry_date <= CURDATE() + INTERVAL {$days} DAY
              AND mc.clearance_id = (SELECT MAX(m2.clearance_id) FROM medical_clearances m2
                                     WHERE m2.athletic_id = mc.athletic_id AND m2.sport_id = mc.sport_id)
        ");
        $medics = $this->notifications->userIdsByRole(['Medical_Officer']);
        foreach ($stmt->fetchAll() as $row) {
            $sport = $row['sport_name'] ?: 'sport';
            $date  = date('M j, Y', strtotime($row['expiry_date']));
            if ($row['is_expired']) {
                $kind = 'expired';
                $athleteMsg = "Your medical clearance for {$sport} expired on {$date}. You cannot be selected for match squads until it is renewed.";
                $staffMsg   = "{$row['full_name']}'s clearance for {$sport} expired on {$date}.";
                $title      = 'Medical clearance expired';
            } else {
                $kind = 'expiring';
                $athleteMsg = "Your medical clearance for {$sport} expires on {$date}. Book a review with the Medical Officer to stay eligible.";
                $staffMsg   = "{$row['full_name']}'s clearance for {$sport} expires on {$date}.";
                $title      = 'Medical clearance expiring soon';
            }
            $refKey = "clearance:{$kind}:{$row['clearance_id']}";
            if ($this->notifications->create((int)$row['user_id'], 'medical', $title, $athleteMsg,
                'athletic_regestration.php?view=dashboard-view', $refKey)) {
                $sent++;
            }
            $this->notifications->createForUsers($medics, 'medical', $title, $staffMsg, 'med_athlete_registry.php', $refKey);
        }
        return $sent;
    }

    /** Tell TICs (and coaches) that last week's attendance summary report is ready. */
    public function weeklyAttendanceDigest(?string $weekStart = null): int {
        $monday = $weekStart ?: date('Y-m-d', strtotime('monday last week'));
        $label  = date('M j', strtotime($monday)) . ' – ' . date('M j, Y', strtotime($monday . ' +6 days'));
        $stmt = $this->db->prepare("SELECT COUNT(*) FROM training_sessions WHERE session_date BETWEEN ? AND ? + INTERVAL 6 DAY");
        $stmt->execute([$monday, $monday]);
        $sessions = (int)$stmt->fetchColumn();
        return $this->notifications->createForUsers(
            $this->notifications->userIdsByRole(['TIC', 'Coach']),
            'report',
            'Weekly attendance summary is ready',
            "Attendance summary for {$label}: {$sessions} training session" . ($sessions === 1 ? '' : 's') . ' recorded. Open the report to review athletes below ' . self::ATTENDANCE_THRESHOLD . '%.',
            'attendance_report.php?week=' . $monday,
            'report:attendance:' . $monday
        );
    }

    // ==================================================================
    // Lookups
    // ==================================================================

    private function application(int $applicationId) {
        $stmt = $this->db->prepare("
            SELECT sa.application_id, sa.status, sa.rejection_reason, sa.applied_date,
                   a.user_id, a.full_name, a.index_number, s.sport_name, se.season_year
            FROM sport_application sa
            JOIN Athletic a ON a.athlete_id = sa.athletic_id
            JOIN sports s ON s.sport_id = sa.sport_id
            JOIN seasons se ON se.season_id = sa.season_id
            WHERE sa.application_id = ?
        ");
        $stmt->execute([$applicationId]);
        return $stmt->fetch();
    }

    private function fixture(int $fixtureId) {
        $stmt = $this->db->prepare("
            SELECT f.fixture_id, f.opponent, f.home_team, f.fixture_date, f.fixture_time, f.fixture_type, s.sport_name
            FROM fixtures f JOIN sports s ON s.sport_id = f.sport_id WHERE f.fixture_id = ?
        ");
        $stmt->execute([$fixtureId]);
        $f = $stmt->fetch();
        if (!$f) {
            return null;
        }
        $home = $f['home_team'] ?: 'University of Colombo';
        $f['home_team'] = $home;
        $f['label'] = "{$f['sport_name']}: {$home} vs {$f['opponent']} (" .
            date('M j', strtotime($f['fixture_date'])) . ', ' . date('g:i A', strtotime($f['fixture_time'])) . ')';
        return $f;
    }

    private function squadAthletes(int $fixtureId, string $status): array {
        $stmt = $this->db->prepare("SELECT athlete_id FROM match_squads WHERE fixture_id = ? AND tic_approval_status = ?");
        $stmt->execute([$fixtureId, $status]);
        return array_map('intval', $stmt->fetchAll(PDO::FETCH_COLUMN));
    }

    /** athlete_id, user_id, full_name for a list of athlete IDs. */
    private function athleteUsers(array $athleteIds): array {
        $ids = array_values(array_filter(array_unique(array_map('intval', $athleteIds))));
        if (!$ids) {
            return [];
        }
        $placeholders = implode(',', array_fill(0, count($ids), '?'));
        $stmt = $this->db->prepare("SELECT athlete_id, user_id, full_name FROM Athletic WHERE athlete_id IN ($placeholders)");
        $stmt->execute($ids);
        return $stmt->fetchAll();
    }
}

/** Role label without depending on the session helper being loaded. */
function usms_role_label_safe(string $role): string {
    if (function_exists('usms_role_label')) {
        return usms_role_label($role);
    }
    return str_replace('_', ' ', $role);
}
