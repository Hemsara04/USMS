<?php
/**
 * Picks the sidebar for the signed-in role, for shared pages (profile, notifications, reports)
 * that use the staff dashboard layout (dashboard.css).
 */
$sidebarRole = $_SESSION['role'] ?? '';

if ($sidebarRole === 'Coach') {
    include __DIR__ . '/coach_sidebar.php';
} elseif ($sidebarRole === 'TIC') {
    include __DIR__ . '/tic_sidebar.php';
} elseif ($sidebarRole === 'Medical_Officer' || $sidebarRole === 'Physiotherapist') {
    include __DIR__ . '/med_sidebar.php';
} elseif ($sidebarRole === 'President') {
    include __DIR__ . '/pres_sidebar.php';
} else {
    // Athletes and administrators have their own portal shells; give them a compact way back.
    $isAdminRole = in_array($sidebarRole, ['System_Admin', 'Admin'], true);
    $backHref  = $sidebarRole === 'Athlete' ? 'athletic_regestration.php' : ($isAdminRole ? 'admin_user_management.php' : 'login.php');
    $backLabel = $sidebarRole === 'Athlete' ? 'Athlete Portal' : ($isAdminRole ? 'Admin Console' : 'Return to Portal');
    $sidebarPage = basename($_SERVER['PHP_SELF']);
?>
    <aside class="sidebar">
        <div class="sidebar-logo">
            <span class="material-symbols-outlined" style="color:var(--accent); font-size:24px;"><?= $isAdminRole ? 'admin_panel_settings' : 'sports_handball' ?></span>
            <span>USMS Portal</span>
        </div>
        <nav class="sidebar-nav">
            <a href="<?= $backHref ?>" class="sidebar-link">
                <span class="material-symbols-outlined">arrow_back</span>
                <?= $backLabel ?>
            </a>
            <div class="sidebar-section-label" style="margin-top: 18px;">My Account</div>
            <a href="notifications.php" class="sidebar-link <?= $sidebarPage === 'notifications.php' ? 'active' : '' ?>">
                <span class="material-symbols-outlined">notifications</span>
                Notifications
            </a>
            <?php if ($isAdminRole): ?>
                <a href="attendance_report.php" class="sidebar-link <?= $sidebarPage === 'attendance_report.php' ? 'active' : '' ?>">
                    <span class="material-symbols-outlined">summarize</span>
                    Attendance Report
                </a>
            <?php endif; ?>
            <a href="profile.php" class="sidebar-link <?= $sidebarPage === 'profile.php' ? 'active' : '' ?>">
                <span class="material-symbols-outlined">manage_accounts</span>
                Profile &amp; Security
            </a>
        </nav>
    </aside>
<?php } ?>
