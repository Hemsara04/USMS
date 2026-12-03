<?php
require_once __DIR__ . '/../../config/session.php';
usms_start_session();

$headerUserId   = $_SESSION['user_id'] ?? null;
$headerUsername = $_SESSION['username'] ?? 'User';
$headerEmail    = $_SESSION['email'] ?? 'user@uoc.ac.lk';
$headerRole     = $_SESSION['role'] ?? 'TIC';
$headerPhone    = '+94 11 258 1835';
$headerFullName = ucwords(str_replace('_', ' ', $headerUsername));

if ($headerUserId) {
    try {
        require_once __DIR__ . '/../../config/db.php';
        if (!isset($headerPdo)) {
            $headerPdo = Database::connect();
        }
        $userStmt = $headerPdo->prepare("SELECT phone_number FROM user WHERE user_id = :uid LIMIT 1");
        $userStmt->execute([':uid' => $headerUserId]);
        $row = $userStmt->fetch();
        if ($row && !empty($row['phone_number'])) {
            $headerPhone = $row['phone_number'];
        }
    } catch (Exception $e) {
        // Fallback default
    }
}

?>
<header class="header">
    <div class="header-left">
        <h1 class="header-title"><?= $pageTitle ?? 'Dashboard' ?></h1>
    </div>
    <div class="header-actions">
        <!-- Platform notification bell: personal notifications + President announcements (polled every 10s) -->
        <div class="header-dropdown-wrap">
            <?php $bellButtonClass = 'icon-btn'; include __DIR__ . '/notification_bell.php'; ?>
        </div>

        <!-- User Profile Popover -->
        <div class="header-dropdown-wrap">
            <button type="button" class="icon-btn" id="profileDropdownBtn" title="Account Profile (<?= htmlspecialchars($headerFullName) ?>)" onclick="toggleHeaderDropdown('profileDropdown')" style="border-radius: 50%;">
                <span class="material-symbols-outlined" style="font-size: 22px;">account_circle</span>
            </button>
            <div class="header-dropdown-menu" id="profileDropdown">
                <div class="header-dropdown-header">
                    <span class="header-dropdown-title">Account Profile</span>
                    <span class="profile-popover-role"><?= htmlspecialchars($headerRole) ?></span>
                </div>
                <div class="header-dropdown-body">
                    <div class="profile-popover-card">
                        <div class="profile-popover-avatar-row">
                            <div class="profile-popover-avatar">
                                <?= strtoupper(substr($headerUsername, 0, 1)) ?>
                            </div>
                            <div class="profile-popover-meta">
                                <h4><?= htmlspecialchars($headerFullName) ?></h4>
                                <span style="font-size:12px; color:var(--text-3);">@<?= htmlspecialchars($headerUsername) ?></span>
                            </div>
                        </div>
                        <div class="profile-popover-details">
                            <div class="profile-detail-row">
                                <span>Official Email:</span>
                                <strong><?= htmlspecialchars($headerEmail) ?></strong>
                            </div>
                            <div class="profile-detail-row">
                                <span>Phone Number:</span>
                                <strong><?= htmlspecialchars($headerPhone) ?></strong>
                            </div>
                            <div class="profile-detail-row">
                                <span>System Role:</span>
                                <strong><?= htmlspecialchars($headerRole) ?></strong>
                            </div>
                            <div class="profile-detail-row">
                                <span>Department:</span>
                                <strong>Sports Advisory Board</strong>
                            </div>
                        </div>
                    </div>
                </div>
                <div class="profile-popover-footer" style="padding: 10px 14px; background: #F8FAFC; border-top: 1px solid var(--border); display: flex; justify-content: space-between; align-items: center;">
                    <span style="font-size:11.5px; color:var(--text-3);">University of Colombo</span>
                    <a href="profile.php" class="btn btn-teal btn-sm" style="text-decoration:none; display: inline-flex; align-items: center; gap: 4px; padding: 5px 11px; font-size: 12px; font-weight: 600;">
                        <span class="material-symbols-outlined" style="font-size:15px;">manage_accounts</span> View &amp; Edit Profile
                    </a>
                </div>
            </div>
        </div>

        <!-- Quick Logout button -->
        <a href="../controllers/AuthController.php?action=logout" class="icon-btn" title="Logout">
            <span class="material-symbols-outlined">logout</span>
        </a>
    </div>
</header>

<script>
/* Universal Header Dropdown Handler (Notifications & Profile) */
if (typeof toggleHeaderDropdown !== 'function') {
    function toggleHeaderDropdown(menuId) {
        var menu = document.getElementById(menuId);
        if (!menu) return;
        var isOpen = menu.classList.contains('active');

        // Close all header dropdowns first
        document.querySelectorAll('.header-dropdown-menu').forEach(function(m) {
            m.classList.remove('active');
        });

        if (!isOpen) {
            menu.classList.add('active');
        }
    }
}

/* Accordion toggle for Announcement / Notification items */
if (typeof toggleNotifAccordion !== 'function') {
    function toggleNotifAccordion(item) {
        var details = item.querySelector('.notif-expandable-content');
        var arrow = item.querySelector('.notif-toggle-arrow');
        if (!details) return;
        var isOpen = details.style.display === 'block';
        details.style.display = isOpen ? 'none' : 'block';
        if (arrow) {
            arrow.style.transform = isOpen ? 'rotate(0deg)' : 'rotate(180deg)';
        }
    }
}

// Close header dropdowns on outside click
document.addEventListener('click', function(e) {
    if (!e.target.closest('.header-dropdown-wrap')) {
        document.querySelectorAll('.header-dropdown-menu.active').forEach(function(m) {
            m.classList.remove('active');
        });
    }
});
</script>
