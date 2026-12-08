<?php
// Authentication & notification module tests.
// Run with XAMPP PHP:   /Applications/XAMPP/xamppfiles/bin/php tests/auth_notification_test.php
// Needs the USMS database with its seed data. Every test record is rolled back.

require_once __DIR__ . '/../config/schema.php';
require_once __DIR__ . '/../config/sanitize.php';
require_once __DIR__ . '/../models/User.php';
require_once __DIR__ . '/../models/LoginThrottle.php';
require_once __DIR__ . '/../models/Notification.php';
require_once __DIR__ . '/../models/NotificationService.php';

$db = Database::connect();
usms_ensure_auth_schema($db);   // DDL must run before the transaction starts

$passed = 0;
function check($ok, $message) {
    global $passed;
    if (!$ok) {
        throw new RuntimeException('FAIL: ' . $message);
    }
    $passed++;
}
function notificationsFor(PDO $db, int $userId, string $refPrefix): array {
    $stmt = $db->prepare("SELECT * FROM notfications WHERE user_id = ? AND ref_key LIKE ? ORDER BY notification_id");
    $stmt->execute([$userId, $refPrefix . '%']);
    return $stmt->fetchAll();
}

// ---------------------------------------------------------------- pure helpers
check(is_valid_index_number(normalize_index_number(' cs/2024/0486 ')), 'Faculty-style index numbers are accepted after normalising.');
check(is_valid_index_number('24020486'), '8-digit UCSC index numbers are accepted.');
check(!is_valid_index_number('hello'), 'Arbitrary text is not an index number.');
check(is_uoc_email('student@uoc.ac.lk') && !is_uoc_email('student@gmail.com'), 'Only @uoc.ac.lk emails pass the university check.');
check(password_policy_error('short1') !== null, 'Passwords under 8 characters are rejected.');
check(password_policy_error('onlyletters') !== null, 'Passwords without a digit are rejected.');
check(password_policy_error('Athlete2026') === null, 'A letters+digits password of 8+ characters is accepted.');
check(User::athleteNumber(22) === 'USMS-ATH-00022', 'Athlete numbers are zero-padded and prefixed.');
check(Notification::safeLink('profile.php#security') === 'profile.php#security', 'Same-folder view links are allowed.');
check(Notification::safeLink('attendance_report.php?week=2026-11-23') !== null, 'Links with simple query strings are allowed.');
check(Notification::safeLink('https://evil.example/x.php') === null && Notification::safeLink('javascript:alert(1)') === null, 'External and script links are dropped.');
check(Notification::ago(30) === 'Just now' && Notification::ago(7200) === '2h ago', 'Relative time labels are compact.');

$db->beginTransaction();
try {
    $users    = new User();
    $notes    = new Notification($db);
    $service  = new NotificationService($notes);
    $throttle = new LoginThrottle();

    // ------------------------------------------------------------ registration
    $season = $db->query("SELECT season_id FROM seasons WHERE status = 'Active' ORDER BY season_id DESC LIMIT 1")->fetchColumn();
    $sport  = (int)$db->query('SELECT sport_id FROM sports ORDER BY sport_id LIMIT 1')->fetchColumn();
    $reg = $users->registerAthlete([
        'username' => 'test_athlete_' . mt_rand(1000, 9999), 'email' => 'test.athlete.' . mt_rand(1000, 9999) . '@uoc.ac.lk',
        'password' => 'Athlete2026', 'phone' => '0771234567', 'security_question' => User::SECURITY_QUESTIONS[0],
        'security_answer' => 'Royal College', 'index_number' => 'CS/2099/' . mt_rand(10000, 99999), 'full_name' => 'Test Athlete',
        'faculty' => 'UCSC', 'academic_year' => 2, 'height' => 175, 'weight' => 68, 'emergency_contact' => '0711111111',
        'preferred_sport_id' => $sport,
    ]);
    check($reg['user_id'] > 0 && $reg['athlete_id'] > 0, 'Athlete registration creates both the user and the Athletic profile.');
    check($season ? $reg['application_id'] > 0 : $reg['application_id'] === null, 'A sport preference becomes a Pending application when a season is active.');
    $athleteUser = $users->findById($reg['user_id']);
    check($athleteUser['role'] === 'Athlete' && $athleteUser['account_status'] === 'Active', 'Self-registered athletes are active immediately.');
    check($users->verifyPassword($reg['user_id'], 'Athlete2026') && !$users->verifyPassword($reg['user_id'], 'wrong'), 'Passwords are verified against the bcrypt hash.');
    $row = $users->findByEmailOrUsername($athleteUser['email']);
    check(str_starts_with($row['password_hash'], '$2y$'), 'Passwords are stored as bcrypt hashes, never plain text.');
    check($users->verifySecurityAnswer($row, '  royal college ') && !$users->hasDefaultSecurityAnswer($row), 'Security answers are case/space-insensitive and not a default.');

    $presId = $users->registerPresident([
        'username' => 'test_pres_' . mt_rand(1000, 9999), 'email' => 'test.pres.' . mt_rand(1000, 9999) . '@uoc.ac.lk',
        'password' => 'Council2026', 'phone' => '0779998887', 'security_question' => User::SECURITY_QUESTIONS[1],
        'security_answer' => 'Kandy', 'index_number' => '2409' . mt_rand(1000, 9999),
    ]);
    check($users->findById($presId)['account_status'] === 'Pending', 'President self-registration waits for administrator approval.');
    check(in_array($presId, array_map('intval', array_column($users->getPendingAccounts(), 'user_id')), true), 'Pending accounts are listed for the administrator.');
    $admins = $notes->userIdsByRole(['System_Admin', 'Admin']);
    $service->accountPendingApproval($presId, 'Test President', 'President');
    $service->accountDecisionMade($presId);
    $stillOpen = $db->prepare("SELECT COUNT(*) FROM notfications WHERE ref_key = ? AND is_read = 0");
    $stillOpen->execute(["account:pending:{$presId}"]);
    check((int)$stillOpen->fetchColumn() === 0, 'Once one admin decides, the approval request is cleared for every admin' . ($admins ? '' : ' (no admin users in seed)') . '.');
    $users->approveAccount($presId);
    check($users->findById($presId)['account_status'] === 'Active', 'Approving activates the account.');

    // ------------------------------------------------------------ brute-force throttle
    $ip = '203.0.113.' . mt_rand(1, 250);
    $id = $athleteUser['email'];
    for ($i = 0; $i < LoginThrottle::MAX_PER_IDENTIFIER; $i++) {
        check($throttle->lockedFor('login', $id, $ip) === 0, 'No lock before the limit is reached (attempt ' . ($i + 1) . ').');
        $throttle->recordFailure('login', $id, $ip);
    }
    check($throttle->lockedFor('login', strtoupper($id), $ip) > 0, 'Five failures lock the account (identifier is case-insensitive).');
    $throttle->recordSuccess('login', $id, $ip);
    check($throttle->lockedFor('login', $id, $ip) === 0, 'A successful sign-in or reset clears the lock.');

    // ------------------------------------------------------------ notification store
    $uid = (int)$reg['user_id'];
    check($notes->create($uid, 'general', 'Hello', 'First', 'profile.php', 'test:once'), 'Notifications are created.');
    check(!$notes->create($uid, 'general', 'Hello', 'Duplicate', 'profile.php', 'test:once'), 'The same event (ref_key) is never delivered twice.');
    $notes->create($uid, 'general', 'Second', 'Second message');
    $unread = $notes->countUnread($uid);
    check($unread >= 2, 'Unread count includes new notifications.');
    $latest = $notes->latestId($uid);
    check($notes->markRead($uid, $latest) && $notes->countUnread($uid) === $unread - 1, 'Marking one as read lowers the unread count.');
    $otherUser = (int)$db->query("SELECT user_id FROM user WHERE user_id <> {$uid} ORDER BY user_id LIMIT 1")->fetchColumn();
    check(!$notes->markRead($otherUser, $latest) && !$notes->delete($otherUser, $latest), 'Users cannot read or delete other users\' notifications.');
    check($notes->markUnread($uid, $latest) && $notes->countUnread($uid) === $unread, 'Notifications can be marked unread again.');
    $notes->markAllRead($uid);
    check($notes->countUnread($uid) === 0, 'Mark all as read clears the badge.');
    $page = $notes->paginate($uid, 'read', 'general', 1, 15);
    check($page['total'] >= 2 && isset($page['items'][0]['age_seconds']), 'The notification centre paginates and filters by status and type.');
    check($notes->deleteRead($uid) >= 2 && $notes->paginate($uid, 'read', 'general')['total'] === 0, 'Clearing read notifications deletes them.');
    $seen = $notes->announcementsSeenAt($uid);
    $notes->markAnnouncementsSeen($uid);
    check($notes->announcementsSeenAt($uid) !== null && $seen === null, 'Viewing announcements records when they were seen.');
    $job = 'test_job_' . mt_rand(100000, 999999);
    check($notes->claimJob($job, 3600) && !$notes->claimJob($job, 3600), 'A scheduled job can only be claimed once per interval.');

    // ------------------------------------------------------------ platform events
    $service->welcome($uid, 'Athlete', 'Test Athlete', User::athleteNumber($reg['athlete_id']));
    check(count(notificationsFor($db, $uid, 'account:welcome')) === 1, 'Welcome notification is sent on registration.');

    if ($reg['application_id']) {
        $service->applicationSubmitted($reg['application_id']);
        check(count(notificationsFor($db, $uid, 'application:submitted')) === 1, 'Athletes get a receipt when an application is submitted.');
        $db->prepare("UPDATE sport_application SET status = 'Approved' WHERE application_id = ?")->execute([$reg['application_id']]);
        $service->applicationDecision($reg['application_id']);
        $decision = notificationsFor($db, $uid, 'application:');
        check(count($decision) >= 2 && str_contains(end($decision)['title'], 'pproved'), 'Application decisions notify the athlete.');
    }

    // Squad selection: nominate the new athlete for a seeded fixture, then approve
    $fixtureId = (int)$db->query('SELECT fixture_id FROM fixtures ORDER BY fixture_id LIMIT 1')->fetchColumn();
    $db->prepare("INSERT INTO match_squads (fixture_id, athlete_id, tic_approval_status) VALUES (?, ?, 'Pending')")->execute([$fixtureId, $reg['athlete_id']]);
    $squadId = (int)$db->lastInsertId();
    $service->squadSubmitted($fixtureId, [$reg['athlete_id']]);
    check(count(notificationsFor($db, $uid, "squad:nominated:{$fixtureId}")) === 1, 'Nominated athletes are told about the squad selection.');
    $tic = (int)$db->query("SELECT user_id FROM user WHERE role = 'TIC' AND account_status = 'Active' LIMIT 1")->fetchColumn();
    check($tic === 0 || count(notificationsFor($db, $tic, "squad:submitted:{$fixtureId}")) >= 1, 'TICs are asked to approve new squads.');
    $db->prepare("UPDATE match_squads SET tic_approval_status = 'Approved' WHERE squad_id = ?")->execute([$squadId]);
    $service->squadEntryDecision($squadId);
    $made = notificationsFor($db, $uid, "squad:Approved:{$fixtureId}");
    check(count($made) === 1 && $made[0]['type'] === 'squad', 'Approved athletes are told they made the squad.');

    // Match result
    $db->prepare("INSERT INTO match_results (fixture_id, scores, scorers, match_report) VALUES (?, '3 - 1', 'Test Athlete', 'Good game')")->execute([$fixtureId]);
    $service->matchResult($fixtureId);
    check(count(notificationsFor($db, $uid, "fixture:result:{$fixtureId}")) === 1, 'The approved squad receives the fixture result.');

    // Injury status change
    $service->injuryLogged($reg['athlete_id'], 'Hamstring strain', 'Moderate');
    check(count(notificationsFor($db, $uid, "injury:{$reg['athlete_id']}")) === 1, 'Athletes are notified when an injury is recorded.');

    // Clearance issued + 7-day expiry warning
    $db->prepare("INSERT INTO medical_clearances (athletic_id, sport_id, season_id, expiry_date, status, cleared_date)
                  VALUES (?, ?, ?, CURDATE() + INTERVAL 5 DAY, 'Cleared', CURDATE())")
       ->execute([$reg['athlete_id'], $sport, $season ?: (int)$db->query('SELECT season_id FROM seasons LIMIT 1')->fetchColumn()]);
    $service->clearanceIssued($reg['athlete_id']);
    check(count(notificationsFor($db, $uid, 'clearance:issued')) === 1, 'Athletes are told when a clearance is issued.');
    $service->sweepClearanceExpiry();
    $service->sweepClearanceExpiry();
    check(count(notificationsFor($db, $uid, 'clearance:expiring')) === 1, 'Clearances expiring within 7 days trigger exactly one warning.');

    // Equipment request + decision
    $equipmentId = (int)$db->query('SELECT equipment_id FROM equipment ORDER BY equipment_id LIMIT 1')->fetchColumn();
    $service->equipmentRequested($equipmentId, 2, 'coach_sunil');
    check($tic === 0 || count(notificationsFor($db, $tic, "equipment:request:{$equipmentId}")) >= 1, 'TICs are notified about new equipment requests.');
    $db->prepare("INSERT INTO equipment_issue (equipment_id, quantity, athletic_id, recipient_type, issue_date, expected_return_date, status)
                  VALUES (?, 1, ?, 'Athlete', CURDATE(), CURDATE() + INTERVAL 7 DAY, 'Issued')")->execute([$equipmentId, $reg['athlete_id']]);
    $issueId = (int)$db->lastInsertId();
    $service->equipmentDecision($issueId);
    check(count(notificationsFor($db, $uid, "equipment:Issued:{$issueId}")) === 1, 'Recipients are told when equipment is issued.');

    // Attendance below 70% (3 sessions, 1 present)
    $sessionIds = [];
    foreach ([['-3 days', 'Present'], ['-2 days', 'Absent'], ['-1 days', 'Absent']] as [$offset, $status]) {
        $db->prepare("INSERT INTO training_sessions (sport_id, session_date, start_time, duration_minutes, session_type) VALUES (?, ?, '16:00:00', '01:30:00', 'Practice')")
           ->execute([$sport, date('Y-m-d', strtotime($offset))]);
        $sessionIds[] = $sid = (int)$db->lastInsertId();
        $db->prepare('INSERT INTO training_attendance (session_id, athlete_id, status) VALUES (?, ?, ?)')->execute([$sid, $reg['athlete_id'], $status]);
    }
    $service->attendanceRecorded(end($sessionIds));
    $flag = notificationsFor($db, $uid, "attendance:low:{$reg['athlete_id']}");
    check(count($flag) === 1 && str_contains($flag[0]['message'], '33%'), 'Athletes below 70% attendance are flagged (33% here).');
    $service->attendanceRecorded(end($sessionIds));
    check(count(notificationsFor($db, $uid, "attendance:low:{$reg['athlete_id']}")) === 1, 'The low-attendance flag is sent once per week, not on every save.');

    // Weekly digest
    $monday = date('Y-m-d', strtotime('monday this week'));
    $sent = $service->weeklyAttendanceDigest($monday);
    check($sent >= 0 && $service->weeklyAttendanceDigest($monday) === 0, 'The weekly attendance digest is idempotent per week.');

    // Security events
    $service->passwordChanged($uid, 'reset');
    check(count(notificationsFor($db, $uid, 'security:password')) === 1, 'Password changes raise a security notification.');

    $types = $db->prepare('SELECT DISTINCT type FROM notfications WHERE user_id = ?');
    $types->execute([$uid]);
    $types = $types->fetchAll(PDO::FETCH_COLUMN);
    foreach ($types as $t) {
        check(array_key_exists($t, Notification::TYPES), "Notification type '{$t}' has an icon/colour template.");
    }

    $db->rollBack();
    echo "PASS: {$passed} authentication & notification checks (all test data rolled back).\n";
} catch (Throwable $e) {
    if ($db->inTransaction()) {
        $db->rollBack();
    }
    fwrite(STDERR, $e->getMessage() . "\n" . $e->getTraceAsString() . "\n");
    exit(1);
}
