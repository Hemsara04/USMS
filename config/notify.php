<?php
/**
 * Notification Dispatcher (shared helper for all modules)
 * USMS - University Sports Management System
 *
 * A fail-safe facade over NotificationService. Every call is wrapped so that a
 * notification problem can never break the business action that triggered it
 * (approving a squad, issuing equipment, etc.). Errors are written to the PHP log.
 *
 * Example (inside any controller, after the action succeeded):
 *     require_once __DIR__ . '/../config/notify.php';
 *     Notify::squadSubmitted($fixtureId, $athleteIds);
 *
 * @method static void welcome(int $userId, string $role, string $displayName, ?string $athleteNumber = null)
 * @method static void accountPendingApproval(int $newUserId, string $displayName, string $role)
 * @method static void accountDecisionMade(int $userId)
 * @method static void accountApproved(int $userId)
 * @method static void passwordChanged(int $userId, string $method = 'profile')
 * @method static void securityQuestionChanged(int $userId)
 * @method static void defaultSecurityAnswer(int $userId, string $role)
 * @method static void applicationSubmitted(int $applicationId)
 * @method static void applicationDecision(int $applicationId)
 * @method static void squadSubmitted(int $fixtureId, array $athleteIds = [])
 * @method static void squadEntryDecision(int $squadId)
 * @method static void squadFixtureDecision(int $fixtureId, string $status)
 * @method static void matchResult(int $fixtureId)
 * @method static void attendanceRecorded(int $sessionId)
 * @method static void injuryLogged(int $athleteId, string $injuryType, string $severity = '')
 * @method static void clearanceIssued(int $athleteId)
 * @method static void equipmentRequested(int $equipmentId, int $quantity, string $requesterName)
 * @method static void equipmentDecision(int $issueId)
 * @method static void runScheduledSweeps()
 */

require_once __DIR__ . '/session.php';
require_once __DIR__ . '/../models/NotificationService.php';

final class Notify {
    public static function __callStatic(string $event, array $args) {
        try {
            $service = NotificationService::instance();
            if (!method_exists($service, $event)) {
                error_log("[USMS notify] Unknown notification event '{$event}'");
                return null;
            }
            return $service->$event(...$args);
        } catch (Throwable $e) {
            error_log("[USMS notify] {$event} failed: " . $e->getMessage());
            return null;
        }
    }
}
