<?php
/**
 * Weekly Attendance Summary (email-style report)
 * USMS - University Sports Management System
 *
 * Opened from the "Weekly attendance summary is ready" notification (TIC / Coach) or the sidebar.
 * Flags athletes whose season attendance has fallen below 70% (with at least 3 recorded sessions).
 */

require_once __DIR__ . '/../config/auth_guard.php';
requireRole(['TIC', 'Coach', 'System_Admin', 'Admin']);
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../models/NotificationService.php';

$db = Database::connect();
$threshold = NotificationService::ATTENDANCE_THRESHOLD;
$minSessions = NotificationService::ATTENDANCE_MIN_SESSIONS;

// Normalise ?week= to the Monday of that week (default: the current week).
$weekParam = (string)($_GET['week'] ?? '');
$weekTs = preg_match('/^\d{4}-\d{2}-\d{2}$/', $weekParam) ? strtotime($weekParam) : false;
$weekTs = $weekTs ?: time();
$monday = date('Y-m-d', strtotime('monday this week', $weekTs));
$sunday = date('Y-m-d', strtotime($monday . ' +6 days'));
$yearStart = date('Y-01-01', strtotime($monday));
$prevWeek = date('Y-m-d', strtotime($monday . ' -7 days'));
$nextWeek = date('Y-m-d', strtotime($monday . ' +7 days'));
$isCurrentWeek = $monday === date('Y-m-d', strtotime('monday this week'));
$weekLabel = date('M j', strtotime($monday)) . ' – ' . date('M j, Y', strtotime($sunday));

$sports = $db->query('SELECT sport_id, sport_name FROM sports ORDER BY sport_name')->fetchAll();
$sportFilter = (int)($_GET['sport'] ?? 0);
$sportClause = $sportFilter > 0 ? ' AND ts.sport_id = :sport' : '';

// Sessions held this week
$stmt = $db->prepare("
    SELECT ts.session_id, ts.sport_id, s.sport_name, ts.session_date, ts.start_time, ts.session_type, ts.focus_area
    FROM training_sessions ts
    JOIN sports s ON s.sport_id = ts.sport_id
    WHERE ts.session_date BETWEEN :mon AND :sun {$sportClause}
    ORDER BY ts.session_date, ts.start_time
");
$params = [':mon' => $monday, ':sun' => $sunday];
if ($sportFilter > 0) {
    $params[':sport'] = $sportFilter;
}
$stmt->execute($params);
$sessions = $stmt->fetchAll();

// Per-athlete figures: this week + season to date (up to the end of the selected week)
$stmt = $db->prepare("
    SELECT ts.sport_id, s.sport_name, a.athlete_id, a.full_name, a.index_number,
           SUM(CASE WHEN ts.session_date >= :mon AND ta.status = 'Present' THEN 1 ELSE 0 END) AS wk_present,
           SUM(CASE WHEN ts.session_date >= :mon2 AND ta.status = 'Absent'  THEN 1 ELSE 0 END) AS wk_absent,
           SUM(CASE WHEN ts.session_date >= :mon3 AND ta.status = 'Excused' THEN 1 ELSE 0 END) AS wk_excused,
           SUM(CASE WHEN ta.status = 'Present' THEN 1 ELSE 0 END) AS ytd_present,
           SUM(CASE WHEN ta.status IN ('Present', 'Absent') THEN 1 ELSE 0 END) AS ytd_recorded
    FROM training_attendance ta
    JOIN training_sessions ts ON ts.session_id = ta.session_id
    JOIN sports s ON s.sport_id = ts.sport_id
    JOIN Athletic a ON a.athlete_id = ta.athlete_id
    WHERE ts.session_date BETWEEN :ystart AND :sun {$sportClause}
    GROUP BY ts.sport_id, s.sport_name, a.athlete_id, a.full_name, a.index_number
    HAVING (wk_present + wk_absent + wk_excused) > 0
    ORDER BY s.sport_name, a.full_name
");
$params = [':mon' => $monday, ':mon2' => $monday, ':mon3' => $monday, ':ystart' => $yearStart, ':sun' => $sunday];
if ($sportFilter > 0) {
    $params[':sport'] = $sportFilter;
}
$stmt->execute($params);
$rows = $stmt->fetchAll();

// Group by sport and work out rates / flags
$bySport = [];
$flagged = 0;
$weekPresent = 0;
$weekRecorded = 0;
foreach ($rows as $r) {
    $wkRecorded = (int)$r['wk_present'] + (int)$r['wk_absent'];
    $r['wk_rate']  = $wkRecorded > 0 ? round(100 * (int)$r['wk_present'] / $wkRecorded) : null;
    $r['ytd_rate'] = (int)$r['ytd_recorded'] > 0 ? round(100 * (int)$r['ytd_present'] / (int)$r['ytd_recorded']) : null;
    $r['flag']     = $r['ytd_rate'] !== null && (int)$r['ytd_recorded'] >= $minSessions && $r['ytd_rate'] < $threshold;
    if ($r['flag']) {
        $flagged++;
    }
    $weekPresent  += (int)$r['wk_present'];
    $weekRecorded += $wkRecorded;
    $bySport[$r['sport_name']][] = $r;
}
$sessionsBySport = [];
foreach ($sessions as $s) {
    $sessionsBySport[$s['sport_name']][] = $s;
}
$avgRate = $weekRecorded > 0 ? round(100 * $weekPresent / $weekRecorded) : null;
$athleteCount = count(array_unique(array_column($rows, 'athlete_id')));

$pageTitle = 'Weekly Attendance Summary';
$recipientRole = usms_role_label((string)($_SESSION['role'] ?? ''));
$qs = function (array $o) use ($monday, $sportFilter) {
    $q = array_filter(array_merge(['week' => $monday, 'sport' => $sportFilter ?: null], $o), fn($v) => $v !== null && $v !== 0);
    return 'attendance_report.php?' . http_build_query($q);
};
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Weekly Attendance Summary — USMS</title>
    <link href="https://fonts.googleapis.com/css2?family=Material+Symbols+Outlined:wght,FILL@100..700,0..1&display=block" rel="stylesheet">
    <link rel="stylesheet" href="../assets/css/dashboard.css">
    <style>
        .ar-toolbar { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: 12px; margin-bottom: 18px; }
        .ar-weeknav { display: inline-flex; align-items: center; gap: 6px; }
        .ar-weeknav a, .ar-weeknav span.is-disabled { display: inline-flex; align-items: center; gap: 4px; padding: 7px 12px; border: 1px solid var(--border); border-radius: 8px; background: #fff; color: var(--text-1); font-size: 13px; font-weight: 600; text-decoration: none; }
        .ar-weeknav span.is-disabled { color: #CBD5E1; }
        .ar-weeknav .material-symbols-outlined { font-size: 18px; }
        .ar-filter { display: flex; gap: 8px; align-items: center; }
        .ar-filter select, .ar-filter input { padding: 7px 10px; border: 1px solid var(--border); border-radius: 8px; font: inherit; font-size: 13px; background: #fff; }

        .ar-mail { max-width: 920px; margin: 0 auto; background: #fff; border: 1px solid var(--border); border-radius: 14px; box-shadow: 0 10px 30px -18px rgba(15, 23, 42, .35); overflow: hidden; }
        .ar-mail-head { padding: 18px 26px; border-bottom: 1px solid var(--border); background: #F8FAFC; font-size: 13px; color: var(--text-2); }
        .ar-mail-head div { padding: 2px 0; }
        .ar-mail-head strong { display: inline-block; width: 64px; color: var(--text-3); font-weight: 600; }
        .ar-mail-subject { font-size: 18px; font-weight: 800; color: var(--text-1); margin-top: 6px; }
        .ar-banner { background: linear-gradient(135deg, #0F766E, #134E4A); color: #fff; padding: 24px 26px; }
        .ar-banner h3 { margin: 0 0 4px; font-size: 20px; }
        .ar-banner p { margin: 0; font-size: 13px; opacity: .85; }
        .ar-body { padding: 24px 26px 28px; }
        .ar-stats { display: grid; grid-template-columns: repeat(4, 1fr); gap: 12px; margin-bottom: 22px; }
        @media (max-width: 720px) { .ar-stats { grid-template-columns: repeat(2, 1fr); } }
        .ar-stat { border: 1px solid var(--border); border-radius: 12px; padding: 14px; }
        .ar-stat span { display: block; font-size: 11px; font-weight: 700; color: var(--text-3); text-transform: uppercase; letter-spacing: .05em; }
        .ar-stat strong { display: block; font-size: 24px; color: var(--text-1); margin-top: 4px; }
        .ar-stat.is-alert { border-color: #FECACA; background: #FEF2F2; }
        .ar-stat.is-alert strong { color: #DC2626; }
        .ar-section { margin-top: 22px; }
        .ar-section h4 { display: flex; align-items: center; justify-content: space-between; gap: 10px; margin: 0 0 10px; font-size: 15px; color: var(--text-1); }
        .ar-section h4 small { font-size: 12px; font-weight: 500; color: var(--text-3); }
        .ar-table { width: 100%; border-collapse: collapse; font-size: 13px; }
        .ar-table th { text-align: left; padding: 9px 10px; background: #F8FAFC; color: var(--text-3); font-size: 11px; text-transform: uppercase; letter-spacing: .05em; border-bottom: 1px solid var(--border); }
        .ar-table td { padding: 10px; border-bottom: 1px solid #F1F5F9; color: var(--text-2); }
        .ar-table tr.is-flagged td { background: #FFF7F7; }
        .ar-rate { display: inline-flex; align-items: center; gap: 8px; min-width: 120px; }
        .ar-bar { flex: 1; height: 6px; border-radius: 3px; background: #E2E8F0; overflow: hidden; }
        .ar-bar i { display: block; height: 100%; background: #10B981; }
        .ar-bar.is-low i { background: #EF4444; }
        .ar-flag { display: inline-flex; align-items: center; gap: 4px; padding: 2px 8px; border-radius: 6px; background: #FEE2E2; color: #B91C1C; font-size: 11px; font-weight: 700; }
        .ar-ok { color: #059669; font-size: 12px; font-weight: 600; }
        .ar-sessions { display: flex; flex-wrap: wrap; gap: 6px; margin-bottom: 10px; }
        .ar-chip { padding: 3px 9px; border-radius: 999px; background: #F1F5F9; color: var(--text-2); font-size: 11.5px; }
        .ar-empty { text-align: center; padding: 40px 20px; color: var(--text-3); font-size: 13px; }
        .ar-empty .material-symbols-outlined { font-size: 40px; color: #CBD5E1; display: block; margin-bottom: 6px; }
        .ar-foot { padding: 16px 26px; border-top: 1px solid var(--border); background: #F8FAFC; font-size: 11.5px; color: var(--text-3); line-height: 1.5; }
        @media print {
            .sidebar, .header, .ar-toolbar { display: none !important; }
            .main-wrapper { margin: 0 !important; }
            .ar-mail { box-shadow: none; border: 0; }
        }
    </style>
</head>
<body class="dashboard">
<?php include __DIR__ . '/partials/role_sidebar.php'; ?>

<div class="main-wrapper">
    <?php include __DIR__ . '/partials/tic_header.php'; ?>

    <div class="page-content">
        <div class="ar-toolbar">
            <div class="ar-weeknav" aria-label="Choose week">
                <a href="<?= htmlspecialchars($qs(['week' => $prevWeek])) ?>"><span class="material-symbols-outlined">chevron_left</span> Previous week</a>
                <?php if ($isCurrentWeek): ?>
                    <span class="is-disabled">Next week <span class="material-symbols-outlined">chevron_right</span></span>
                <?php else: ?>
                    <a href="<?= htmlspecialchars($qs(['week' => $nextWeek])) ?>">Next week <span class="material-symbols-outlined">chevron_right</span></a>
                <?php endif; ?>
            </div>
            <form method="GET" class="ar-filter">
                <input type="date" name="week" value="<?= $monday ?>" aria-label="Week starting">
                <select name="sport" aria-label="Sport">
                    <option value="0">All sports</option>
                    <?php foreach ($sports as $sp): ?>
                        <option value="<?= (int)$sp['sport_id'] ?>" <?= $sportFilter === (int)$sp['sport_id'] ? 'selected' : '' ?>><?= htmlspecialchars($sp['sport_name']) ?></option>
                    <?php endforeach; ?>
                </select>
                <button type="submit" class="btn btn-teal btn-sm">Show</button>
                <button type="button" class="btn btn-outline btn-sm" onclick="window.print()"><span class="material-symbols-outlined" style="font-size:16px;">print</span> Print</button>
            </form>
        </div>

        <article class="ar-mail">
            <div class="ar-mail-head">
                <div><strong>From</strong> USMS Notifications &lt;no-reply@usms.uoc.ac.lk&gt;</div>
                <div><strong>To</strong> <?= htmlspecialchars($recipientRole) ?> · <?= htmlspecialchars($_SESSION['email'] ?? '') ?></div>
                <div><strong>Week</strong> <?= htmlspecialchars($weekLabel) ?></div>
                <div class="ar-mail-subject">Weekly attendance summary<?= $sportFilter ? ' — ' . htmlspecialchars(array_column($sports, 'sport_name', 'sport_id')[$sportFilter] ?? '') : '' ?></div>
            </div>

            <div class="ar-banner">
                <h3><?= $flagged > 0 ? "{$flagged} athlete" . ($flagged === 1 ? '' : 's') . " below {$threshold}% attendance" : 'No attendance flags this week' ?></h3>
                <p><?= count($sessions) ?> training session<?= count($sessions) === 1 ? '' : 's' ?> recorded between <?= htmlspecialchars($weekLabel) ?>.</p>
            </div>

            <div class="ar-body">
                <div class="ar-stats">
                    <div class="ar-stat"><span>Sessions</span><strong><?= count($sessions) ?></strong></div>
                    <div class="ar-stat"><span>Athletes tracked</span><strong><?= $athleteCount ?></strong></div>
                    <div class="ar-stat"><span>Week attendance</span><strong><?= $avgRate === null ? '—' : $avgRate . '%' ?></strong></div>
                    <div class="ar-stat <?= $flagged ? 'is-alert' : '' ?>"><span>Flagged (&lt;<?= $threshold ?>%)</span><strong><?= $flagged ?></strong></div>
                </div>

                <?php if (!$bySport): ?>
                    <div class="ar-empty">
                        <span class="material-symbols-outlined">event_busy</span>
                        No attendance was recorded for this week<?= $sportFilter ? ' in this sport' : '' ?>.
                        Coaches record attendance from <em>Training &amp; Attendance</em>.
                    </div>
                <?php endif; ?>

                <?php foreach ($bySport as $sportName => $athletes):
                    $sportFlags = count(array_filter($athletes, fn($a) => $a['flag'])); ?>
                    <section class="ar-section">
                        <h4>
                            <?= htmlspecialchars($sportName) ?>
                            <small><?= count($sessionsBySport[$sportName] ?? []) ?> session(s) · <?= count($athletes) ?> athlete(s)<?= $sportFlags ? " · {$sportFlags} flagged" : '' ?></small>
                        </h4>
                        <div class="ar-sessions">
                            <?php foreach ($sessionsBySport[$sportName] ?? [] as $s): ?>
                                <span class="ar-chip"><?= date('D j', strtotime($s['session_date'])) ?> · <?= htmlspecialchars($s['session_type']) ?><?= $s['focus_area'] ? ' · ' . htmlspecialchars($s['focus_area']) : '' ?></span>
                            <?php endforeach; ?>
                        </div>
                        <div style="overflow-x:auto;">
                            <table class="ar-table">
                                <thead><tr><th>Athlete</th><th>This week</th><th>Season attendance</th><th>Status</th></tr></thead>
                                <tbody>
                                <?php foreach ($athletes as $a):
                                    $low = $a['ytd_rate'] !== null && $a['ytd_rate'] < $threshold; ?>
                                    <tr class="<?= $a['flag'] ? 'is-flagged' : '' ?>">
                                        <td><strong style="color:var(--text-1);"><?= htmlspecialchars($a['full_name']) ?></strong><br><span style="font-size:11.5px; color:var(--text-3);"><?= htmlspecialchars($a['index_number']) ?></span></td>
                                        <td><?= (int)$a['wk_present'] ?> present · <?= (int)$a['wk_absent'] ?> absent<?= (int)$a['wk_excused'] ? ' · ' . (int)$a['wk_excused'] . ' excused' : '' ?></td>
                                        <td>
                                            <?php if ($a['ytd_rate'] === null): ?>
                                                <span style="color:var(--text-3);">—</span>
                                            <?php else: ?>
                                                <span class="ar-rate"><span class="ar-bar <?= $low ? 'is-low' : '' ?>"><i style="width: <?= (int)$a['ytd_rate'] ?>%"></i></span><?= (int)$a['ytd_rate'] ?>%</span>
                                                <div style="font-size:11px; color:var(--text-3);"><?= (int)$a['ytd_present'] ?>/<?= (int)$a['ytd_recorded'] ?> sessions</div>
                                            <?php endif; ?>
                                        </td>
                                        <td>
                                            <?php if ($a['flag']): ?>
                                                <span class="ar-flag"><span class="material-symbols-outlined" style="font-size:14px;">flag</span> Below <?= $threshold ?>%</span>
                                            <?php elseif ((int)$a['ytd_recorded'] < $minSessions): ?>
                                                <span style="font-size:12px; color:var(--text-3);">Too few sessions</span>
                                            <?php else: ?>
                                                <span class="ar-ok">On track</span>
                                            <?php endif; ?>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    </section>
                <?php endforeach; ?>
            </div>

            <div class="ar-foot">
                Season attendance counts Present ÷ (Present + Absent) since <?= date('M j, Y', strtotime($yearStart)) ?>; excused sessions are not counted against the athlete.
                Athletes are flagged when it falls below <?= $threshold ?>% after at least <?= $minSessions ?> recorded sessions, and they and their coaches receive an in-app alert.
            </div>
        </article>
    </div>
</div>
<script src="../assets/js/dashboard.js"></script>
</body>
</html>
