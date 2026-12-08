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

$portalMap = [
    'System_Admin'    => 'Admin Console',
    'Admin'           => 'Admin Console',
    'TIC'             => 'TIC Operations',
    'Coach'           => 'Coach Portal',
    'Athlete'         => 'Athlete Portal',
    'Medical_Officer' => 'Medical Center',
    'Physiotherapist' => 'Medical Center',
    'President'       => 'President Dashboard'
];
$portalLabel = $portalMap[$headerRole] ?? 'Portal';
?>
<header class="header">
    <div class="header-left">
        <div class="header-breadcrumb" style="display: flex; align-items: center; gap: 8px; font-size: 13.5px;">
            <span class="header-badge" style="font-weight: 700; font-size: 11px; text-transform: uppercase; letter-spacing: 0.05em; padding: 3px 8px; border-radius: 6px; background: rgba(0, 153, 171, 0.1); color: var(--teal);"><?= htmlspecialchars($portalLabel) ?></span>
            <span style="color: var(--text-3); opacity: 0.4;">/</span>
            <span style="font-weight: 600; color: var(--text-2); font-size: 13.5px;"><?= htmlspecialchars($pageTitle ?? 'Overview') ?></span>
        </div>
    </div>
    <div class="header-actions">
        <!-- Platform notification bell: personal notifications + President announcements (polled every 10s) -->
        <div class="header-dropdown-wrap">
            <?php $bellButtonClass = 'icon-btn'; include __DIR__ . '/notification_bell.php'; ?>
        </div>

        <!-- User Profile Popover (Athlete-Style Pill) -->
        <div class="header-dropdown-wrap">
            <div class="user-profile" id="profileDropdownBtn" onclick="toggleHeaderDropdown('profileDropdown')" role="button" tabindex="0" title="Account Profile (<?= htmlspecialchars($headerFullName) ?>)">
                <div class="user-info">
                    <span class="user-name"><?= htmlspecialchars($headerFullName) ?></span>
                    <span class="user-role"><?= htmlspecialchars($headerRole) ?></span>
                </div>
                <img src="https://ui-avatars.com/api/?name=<?= urlencode($headerFullName) ?>&background=0099ab&color=fff&size=40" alt="Avatar" class="avatar">
            </div>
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

/* Universal USMS Toast Notification System & Alert Override */
if (typeof showToast !== 'function') {
    function showToast(message, type, title) {
        if (!type) type = 'warning';
        var container = document.getElementById('usmsToastContainer');
        if (!container) {
            container = document.createElement('div');
            container.id = 'usmsToastContainer';
            document.body.appendChild(container);
        }

        var toast = document.createElement('div');
        var toastType = (type === 'error' || type === 'warn' || type === 'warning') ? 'warning' : (type === 'success' ? 'success' : 'info');
        toast.className = 'usms-toast usms-toast-' + toastType;

        var defaultTitle = 'Notice';
        var iconName = 'info';
        if (toastType === 'warning') {
            defaultTitle = title || 'Validation Alert';
            iconName = 'warning';
        } else if (toastType === 'success') {
            defaultTitle = title || 'Success';
            iconName = 'check_circle';
        } else {
            defaultTitle = title || 'Information';
            iconName = 'info';
        }

        var safeTitle = document.createElement('div');
        safeTitle.textContent = defaultTitle;
        var safeMsg = document.createElement('div');
        safeMsg.textContent = message;

        toast.innerHTML = 
            '<div class="usms-toast-icon-wrap">' +
                '<span class="material-symbols-outlined" style="font-size: 20px;">' + iconName + '</span>' +
            '</div>' +
            '<div class="usms-toast-body">' +
                '<div class="usms-toast-title">' + safeTitle.innerHTML + '</div>' +
                '<div class="usms-toast-msg">' + safeMsg.innerHTML + '</div>' +
            '</div>' +
            '<button type="button" class="usms-toast-close" aria-label="Close notification">✕</button>';

        function dismiss() {
            if (toast.classList.contains('hide')) return;
            toast.classList.add('hide');
            setTimeout(function() {
                if (toast.parentElement) toast.remove();
            }, 300);
        }

        var closeBtn = toast.querySelector('.usms-toast-close');
        if (closeBtn) {
            closeBtn.addEventListener('click', dismiss);
        }

        container.appendChild(toast);

        // Auto dismiss after 4.5 seconds
        setTimeout(dismiss, 4500);
    }
}

// Global safety override: convert any alert() calls across the system into sleek non-red popup toasts
window.alert = function(msg) {
    showToast(msg, 'warning');
};
</script>

