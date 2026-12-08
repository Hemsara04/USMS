<?php
/**
 * User Model
 * USMS - University Sports Management System
 *
 * Authentication, self-registration (Athlete & Sports Council President), account
 * approval, password / security-question management and profile look-ups.
 * Passwords and security answers are stored only as bcrypt hashes.
 */

require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../config/schema.php';

class User {
    /** Roles that may create their own account (proposal §8.1.1). Staff are provisioned by the admin. */
    const SELF_REGISTER_ROLES = ['Athlete', 'President'];

    /** Security answers that ship as defaults (seed data / admin provisioning). */
    const DEFAULT_SECURITY_ANSWERS = ['football', 'colombo'];

    const SECURITY_QUESTIONS = [
        'What is your favorite sport?',
        'What was the name of your first school?',
        'What is your birthplace / hometown?',
        "What is your mother's maiden name?",
        'What was your childhood nickname?',
        'What was the name of your first sports coach?',
    ];

    private $db;

    public function __construct(?PDO $db = null) {
        $this->db = $db ?: Database::connect();
        usms_ensure_auth_schema($this->db);
    }

    // ------------------------------------------------------------------
    // Look-ups
    // ------------------------------------------------------------------

    /** Find user by either email or username. */
    public function findByEmailOrUsername($identifier) {
        $stmt = $this->db->prepare("SELECT * FROM `user` WHERE `email` = :email OR `username` = :username LIMIT 1");
        $stmt->execute([':email' => $identifier, ':username' => $identifier]);
        return $stmt->fetch();
    }

    public function emailExists($email) {
        $stmt = $this->db->prepare("SELECT COUNT(*) FROM `user` WHERE `email` = :email");
        $stmt->execute([':email' => trim($email)]);
        return (int)$stmt->fetchColumn() > 0;
    }

    /** True when another account already uses this e-mail address. */
    public function emailTakenByOther(string $email, int $userId): bool {
        $stmt = $this->db->prepare("SELECT COUNT(*) FROM `user` WHERE `email` = ? AND `user_id` <> ?");
        $stmt->execute([trim($email), $userId]);
        return (int)$stmt->fetchColumn() > 0;
    }

    public function usernameExists($username) {
        $stmt = $this->db->prepare("SELECT COUNT(*) FROM `user` WHERE `username` = :username");
        $stmt->execute([':username' => $username]);
        return (int)$stmt->fetchColumn() > 0;
    }

    public function findByEmail($email) {
        $stmt = $this->db->prepare("SELECT * FROM `user` WHERE `email` = :email LIMIT 1");
        $stmt->execute([':email' => trim($email)]);
        return $stmt->fetch();
    }

    /** Index number already registered to an athlete profile. */
    public function indexExists($index_number) {
        $stmt = $this->db->prepare("SELECT COUNT(*) FROM `Athletic` WHERE `index_number` = :idx");
        $stmt->execute([':idx' => trim($index_number)]);
        return (int)$stmt->fetchColumn() > 0;
    }

    /** Role-specific reference (e.g. President's student index) already used by another account of that role. */
    public function referenceExists(string $reference, string $role): bool {
        $stmt = $this->db->prepare("SELECT COUNT(*) FROM `user` WHERE `reference_no` = ? AND `role` = ?");
        $stmt->execute([trim($reference), $role]);
        return (int)$stmt->fetchColumn() > 0;
    }

    public function findById($user_id) {
        $stmt = $this->db->prepare("SELECT `user_id`, `username`, `email`, `phone_number`, `role`, `security_question`, `account_status` FROM `user` WHERE `user_id` = :id LIMIT 1");
        $stmt->execute([':id' => $user_id]);
        return $stmt->fetch();
    }

    /** Display name: the athlete's full name when available, otherwise derived from the username. */
    public function displayName(array $user): string {
        if (($user['role'] ?? '') === 'Athlete') {
            $stmt = $this->db->prepare("SELECT `full_name` FROM `Athletic` WHERE `user_id` = ? LIMIT 1");
            $stmt->execute([(int)$user['user_id']]);
            $name = $stmt->fetchColumn();
            if ($name) {
                return $name;
            }
        }
        return ucwords(str_replace('_', ' ', $user['username']));
    }

    /** Build a unique username from a full name (e.g. "Kasun Perera" -> kasun_perera, kasun_perera1...). */
    public function generateUsername(string $fullName, string $email): string {
        $base = strtolower(preg_replace('/[^a-zA-Z0-9_]/', '', str_replace(' ', '_', trim($fullName))) ?? '');
        if ($base === '') {
            $base = strtolower(preg_replace('/[^a-zA-Z0-9_]/', '', explode('@', $email)[0]) ?? 'user');
        }
        $base = substr($base, 0, 40);
        $username = $base;
        $counter = 1;
        while ($this->usernameExists($username)) {
            $username = $base . $counter++;
        }
        return $username;
    }

    /** The currently active season (used to file a registration's sport preference). */
    public function activeSeason() {
        return $this->db->query("SELECT `season_id`, `season_year` FROM `seasons` WHERE `status` = 'Active' ORDER BY `season_year` DESC, `season_id` DESC LIMIT 1")->fetch();
    }

    public function getSports(): array {
        return $this->db->query("SELECT `sport_id`, `sport_name` FROM `sports` ORDER BY `sport_name`")->fetchAll();
    }

    /** Unique athlete number shown on the profile, derived from the athlete's primary key. */
    public static function athleteNumber($athleteId): string {
        return 'USMS-ATH-' . str_pad((string)(int)$athleteId, 5, '0', STR_PAD_LEFT);
    }

    // ------------------------------------------------------------------
    // Account creation
    // ------------------------------------------------------------------

    /**
     * Create a user account (used by seed scripts). Status defaults to Active.
     */
    public function create($username, $email, $password, $role, $security_question = 'What is your favorite sport?', $security_answer = 'football', $phone = '+94 11 258 1835', $status = 'Active', $referenceNo = null) {
        $stmt = $this->db->prepare("
            INSERT INTO `user` (`username`, `email`, `phone_number`, `password_hash`, `role`, `security_question`, `security_answere_hash`, `account_status`, `reference_no`, `created_at`)
            VALUES (:username, :email, :phone, :password_hash, :role, :security_question, :security_answere_hash, :status, :ref, NOW())
        ");
        return $stmt->execute([
            ':username'              => $username,
            ':email'                 => $email,
            ':phone'                 => $phone,
            ':password_hash'         => password_hash($password, PASSWORD_BCRYPT),
            ':role'                  => $role,
            ':security_question'     => $security_question,
            ':security_answere_hash' => self::hashSecurityAnswer($security_answer),
            ':status'                => $status,
            ':ref'                   => $referenceNo,
        ]);
    }

    /**
     * Self-register a student athlete: user + Athletic profile (+ optional sport application) in one transaction.
     *
     * @param array $d keys: username, email, phone, password, full_name, index_number, faculty, academic_year,
     *                 security_question, security_answer, height?, weight?, emergency_contact?, preferred_sport_id?
     * @return array ['user_id' => int, 'athlete_id' => int, 'application_id' => ?int]
     * @throws Exception on failure (transaction rolled back)
     */
    public function registerAthlete(array $d): array {
        // Join an outer transaction if one is open (e.g. tests); otherwise run atomically on our own.
        $ownTransaction = !$this->db->inTransaction();
        if ($ownTransaction) {
            $this->db->beginTransaction();
        }
        try {
            $this->create($d['username'], $d['email'], $d['password'], 'Athlete', $d['security_question'], $d['security_answer'], $d['phone']);
            $userId = (int)$this->db->lastInsertId();

            $stmt = $this->db->prepare("
                INSERT INTO `Athletic` (`user_id`, `index_number`, `full_name`, `academic_year`, `faculty`, `height`, `weight`, `emergency_Contact`)
                VALUES (:user_id, :index_number, :full_name, :academic_year, :faculty, :height, :weight, :contact)
            ");
            $stmt->execute([
                ':user_id'       => $userId,
                ':index_number'  => $d['index_number'],
                ':full_name'     => $d['full_name'],
                ':academic_year' => (int)$d['academic_year'],
                ':faculty'       => $d['faculty'],
                ':height'        => $d['height'] ?? null,
                ':weight'        => $d['weight'] ?? null,
                ':contact'       => ($d['emergency_contact'] ?? '') !== '' ? $d['emergency_contact'] : $d['phone'],
            ]);
            $athleteId = (int)$this->db->lastInsertId();

            $applicationId = null;
            $season = !empty($d['preferred_sport_id']) ? $this->activeSeason() : null;
            if ($season) {
                $stmt = $this->db->prepare("
                    INSERT INTO `sport_application` (`athletic_id`, `sport_id`, `season_id`, `status`, `statement_of_interest`, `applied_date`)
                    VALUES (?, ?, ?, 'Pending', ?, NOW())
                ");
                $stmt->execute([$athleteId, (int)$d['preferred_sport_id'], (int)$season['season_id'], 'Sport preference selected during registration.']);
                $applicationId = (int)$this->db->lastInsertId();
            }

            if ($ownTransaction) {
                $this->db->commit();
            }
            return ['user_id' => $userId, 'athlete_id' => $athleteId, 'application_id' => $applicationId];
        } catch (Throwable $e) {
            if ($ownTransaction && $this->db->inTransaction()) {
                $this->db->rollBack();
            }
            throw $e;
        }
    }

    /**
     * Backwards-compatible wrapper used by earlier code.
     */
    public function createAthlete($username, $email, $phone, $password, $fullname, $index_number, $faculty, $academic_year, $security_question, $security_answer) {
        try {
            $this->registerAthlete(compact('username', 'email', 'phone', 'password', 'index_number', 'faculty', 'academic_year', 'security_question', 'security_answer') + ['full_name' => $fullname]);
            return true;
        } catch (Throwable $e) {
            return false;
        }
    }

    /**
     * Self-register a Sports Council President. The account stays Pending until an administrator approves it.
     *
     * @return int new user ID
     */
    public function registerPresident(array $d): int {
        $this->create($d['username'], $d['email'], $d['password'], 'President', $d['security_question'], $d['security_answer'], $d['phone'], 'Pending', $d['index_number']);
        return (int)$this->db->lastInsertId();
    }

    // ------------------------------------------------------------------
    // Account approval (System Administrator)
    // ------------------------------------------------------------------

    public function getPendingAccounts(): array {
        return $this->db->query("
            SELECT `user_id`, `username`, `email`, `phone_number`, `role`, `reference_no`, `created_at`
            FROM `user` WHERE `account_status` = 'Pending'
            ORDER BY `created_at` ASC, `user_id` ASC
        ")->fetchAll();
    }

    public function countPendingAccounts(): int {
        return (int)$this->db->query("SELECT COUNT(*) FROM `user` WHERE `account_status` = 'Pending'")->fetchColumn();
    }

    /** Activate a pending account. Returns false if it was not pending. */
    public function approveAccount(int $userId): bool {
        $stmt = $this->db->prepare("UPDATE `user` SET `account_status` = 'Active' WHERE `user_id` = ? AND `account_status` = 'Pending'");
        $stmt->execute([$userId]);
        return $stmt->rowCount() === 1;
    }

    /** Remove a pending registration that was declined (it never had access, so nothing else references it). */
    public function rejectPendingAccount(int $userId): bool {
        $this->db->beginTransaction();
        try {
            $stmt = $this->db->prepare("SELECT `user_id` FROM `user` WHERE `user_id` = ? AND `account_status` = 'Pending' FOR UPDATE");
            $stmt->execute([$userId]);
            if (!$stmt->fetchColumn()) {
                $this->db->rollBack();
                return false;
            }
            $this->db->prepare("DELETE FROM `notfications` WHERE `user_id` = ?")->execute([$userId]);
            $this->db->prepare("DELETE FROM `user` WHERE `user_id` = ? AND `account_status` = 'Pending'")->execute([$userId]);
            $this->db->commit();
            return true;
        } catch (Throwable $e) {
            $this->db->rollBack();
            throw $e;
        }
    }

    // ------------------------------------------------------------------
    // Credentials
    // ------------------------------------------------------------------

    public static function hashSecurityAnswer(string $answer): string {
        return password_hash(strtolower(trim($answer)), PASSWORD_BCRYPT);
    }

    public function updatePassword($user_id, $new_password) {
        $stmt = $this->db->prepare("UPDATE `user` SET `password_hash` = :hash WHERE `user_id` = :id");
        return $stmt->execute([':hash' => password_hash($new_password, PASSWORD_BCRYPT), ':id' => $user_id]);
    }

    /** Verify a security answer against its bcrypt hash (case-insensitive, trimmed). */
    public function verifySecurityAnswer($user, $answer) {
        if (empty($user) || empty($user['security_answere_hash'])) {
            return false;
        }
        return password_verify(strtolower(trim($answer)), $user['security_answere_hash']);
    }

    /** True when the account still uses one of the well-known default answers. */
    public function hasDefaultSecurityAnswer(array $user): bool {
        foreach (self::DEFAULT_SECURITY_ANSWERS as $answer) {
            if ($this->verifySecurityAnswer($user, $answer)) {
                return true;
            }
        }
        return false;
    }

    public function updateSecurityQuestion(int $userId, string $question, string $answer): bool {
        $stmt = $this->db->prepare("UPDATE `user` SET `security_question` = ?, `security_answere_hash` = ? WHERE `user_id` = ?");
        return $stmt->execute([$question, self::hashSecurityAnswer($answer), $userId]);
    }

    public function verifyPassword($userId, $plainPassword) {
        $stmt = $this->db->prepare("SELECT `password_hash` FROM `user` WHERE `user_id` = :id LIMIT 1");
        $stmt->execute([':id' => (int)$userId]);
        $hash = $stmt->fetchColumn();
        return $hash ? password_verify($plainPassword, $hash) : false;
    }

    /** Remember the previous sign-in time and stamp the new one. Returns the previous value. */
    public function recordLogin(int $userId): ?string {
        $stmt = $this->db->prepare("SELECT `last_login_at` FROM `user` WHERE `user_id` = ?");
        $stmt->execute([$userId]);
        $previous = $stmt->fetchColumn() ?: null;
        $this->db->prepare("UPDATE `user` SET `last_login_at` = NOW() WHERE `user_id` = ?")->execute([$userId]);
        return $previous;
    }

    /** Re-hash a password created with an older cost/algorithm on successful login. */
    public function rehashIfNeeded(int $userId, string $password, string $hash): void {
        if (password_needs_rehash($hash, PASSWORD_BCRYPT)) {
            $this->updatePassword($userId, $password);
        }
    }

    // ------------------------------------------------------------------
    // Profile
    // ------------------------------------------------------------------

    public function updateProfile($userId, $email, $phone) {
        $stmt = $this->db->prepare("UPDATE `user` SET `email` = :email, `phone_number` = :phone WHERE `user_id` = :id");
        return $stmt->execute([':email' => trim($email), ':phone' => trim($phone), ':id' => (int)$userId]);
    }

    /** Full profile details including role-specific metadata. */
    public function getFullProfileDetails($userId) {
        $stmt = $this->db->prepare("
            SELECT `user_id`, `username`, `email`, `phone_number`, `role`, `security_question`,
                   `account_status`, `last_login_at`, `created_at`, `reference_no`
            FROM `user` WHERE `user_id` = :id LIMIT 1
        ");
        $stmt->execute([':id' => (int)$userId]);
        $user = $stmt->fetch();
        if (!$user) {
            return null;
        }

        $user['full_name'] = ucwords(str_replace('_', ' ', $user['username']));
        $user['meta'] = [];

        if ($user['role'] === 'Athlete') {
            $stmtAth = $this->db->prepare("SELECT * FROM `Athletic` WHERE `user_id` = :uid LIMIT 1");
            $stmtAth->execute([':uid' => (int)$userId]);
            $ath = $stmtAth->fetch();
            if ($ath) {
                if (!empty($ath['full_name'])) {
                    $user['full_name'] = $ath['full_name'];
                }
                $user['meta'] = [
                    'Athlete Number'  => self::athleteNumber($ath['athlete_id']),
                    'Index Number'    => $ath['index_number'] ?? 'N/A',
                    'Faculty'         => $ath['faculty'] ?? 'General',
                    'Academic Year'   => $ath['academic_year'] ?? '—',
                    'Medical Status'  => $ath['medical_status'] ?? 'Fit to Compete',
                    'Emergency Phone' => $ath['emergency_Contact'] ?: $user['phone_number'],
                ];
            }
        } elseif ($user['role'] === 'Coach') {
            $user['meta'] = [
                'Department'      => 'Department of Physical Education',
                'Designation'     => 'Varsity Head Coach',
                'Specialization'  => 'Tactical Formations & Match Operations',
                'Station'         => 'Colombo University Gymnasium & Grounds'
            ];
        } elseif ($user['role'] === 'TIC') {
            $user['meta'] = [
                'Department'      => 'Academic Faculty / Sports Advisory Board',
                'Designation'     => 'Teacher-in-Charge (TIC)',
                'Oversight'       => 'Requisitions & Competitive Squad Approvals',
                'Office'          => 'Faculty Sports Secretariat'
            ];
        } elseif ($user['role'] === 'Medical_Officer' || $user['role'] === 'Physiotherapist') {
            $user['meta'] = [
                'Clinic'          => 'University Health Centre & Sports Clinic',
                'Designation'     => ($user['role'] === 'Medical_Officer') ? 'University Medical Officer' : 'Sports Physiotherapist',
                'Registry'        => 'SLMC Certified Clinical Board',
                'Scope'           => 'Biometric Screening & Rehabilitation Clearance'
            ];
        } elseif ($user['role'] === 'President') {
            $user['meta'] = [
                'Council'         => 'Amalgamated Club / Sports Council',
                'Designation'     => 'Student Sports Council President',
                'Student Index'   => $user['reference_no'] ?: '—',
                'Mandate'         => 'Campus-wide Sports Governance & Notice Center'
            ];
        } else {
            $user['meta'] = [
                'Division'        => 'Information & Systems Division',
                'Designation'     => 'System Administrator',
                'Privileges'      => 'Root Portal Configuration & Audit Control'
            ];
        }

        return $user;
    }
}
?>
