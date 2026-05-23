<?php
// Common Header – Sidebar + Main layout
require_once __DIR__ . '/config.php';

// Helper function to determine if a nav link should be active
function isNavActive($navPath)
{
    $baseName = basename($_SERVER['PHP_SELF']);
    $navBaseName = basename($navPath);

    if ($baseName !== $navBaseName) {
        return false;
    }

    // Also check the directory context to avoid admin/workout matching member/workout
    $currentDir = dirname($_SERVER['PHP_SELF']);
    $navDir = dirname($navPath);

    return $currentDir === $navDir || (
        basename($currentDir) === 'member' && strpos($navPath, 'member') !== false
    ) || (
        basename($currentDir) === 'admin' && strpos($navPath, 'admin') !== false
    );
}

function getHeader($pageTitle = 'Smart Gym Tracker', $subtitle = '')
{
    $isLoggedIn = isset($_SESSION['user_id']);
    $role = $_SESSION['role'] ?? null;
    $userName = $_SESSION['name'] ?? 'User';
    $base = defined('BASE_URL') ? rtrim(BASE_URL, '/') : '';
    $assets = $base . '/assets';

    ob_start();
?>
    <!DOCTYPE html>
    <html lang="en">

    <head>
        <meta charset="UTF-8">
        <meta name="viewport" content="width=device-width, initial-scale=1.0">
        <title><?php echo htmlspecialchars($pageTitle); ?> – Smart Gym</title>
        <link rel="stylesheet" href="<?php echo htmlspecialchars($assets); ?>/css/style.css">
        <?php if (strpos($_SERVER['PHP_SELF'], '/member/') !== false): ?>
            <link rel="stylesheet" href="<?php echo htmlspecialchars($assets); ?>/css/member-dashboard.css">
        <?php endif; ?>
        <?php if (strpos($_SERVER['PHP_SELF'], '/admin/') !== false): ?>
            <link rel="stylesheet" href="<?php echo $base; ?>/admin/style.css">
        <?php endif; ?>
        <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
        <script src="https://cdn.jsdelivr.net/npm/chart.js@3.9.1/dist/chart.min.js"></script>

        <!-- Pre-load Theme to prevent flashing -->
        <script>
            const savedTheme = localStorage.getItem('smartGymTheme') || 'dark';
            if (savedTheme === 'light') {
                document.documentElement.classList.add('light-theme');
            }
            // Global Base URL for JS API calls
            window.SmartGymBase = '<?php echo $base; ?>';
        </script>
    </head>

    <body class="<?php echo !empty($_COOKIE['sg_theme']) && $_COOKIE['sg_theme'] === 'light' ? 'light-theme' : ''; ?>">
        <?php if ($isLoggedIn): ?>
            <div class="app-wrap">
                <div class="sidebar" id="sidebar">
                    <div class="sidebar-brand">
                        <div class="sidebar-brand-icon"><i class="fas fa-dumbbell"></i></div>
                        <span class="sidebar-brand-text">Smart Gym</span>
                    </div>

                    <nav class="sidebar-nav">
                        <div class="sidebar-nav-section">
                            <div class="sidebar-nav-label"><?php echo $role === 'admin' ? 'Admin' : 'Menu'; ?></div>
                            <?php if ($role === 'admin'): ?>
                                <a href="<?php echo $base; ?>/admin/dashboard.php" class="nav-link <?php echo isNavActive('/admin/dashboard.php') ? 'active' : ''; ?>">
                                    <i class="fas fa-chart-line"></i> Dashboard
                                </a>
                                <!-- Manage Members -->
                                <a href="<?php echo $base; ?>/admin/manage_members.php" class="nav-link <?php echo isNavActive('/admin/manage_members.php') ? 'active' : ''; ?>">
                                    <i class="fas fa-users"></i> Members
                                </a>
                                <a href="<?php echo $base; ?>/admin/workouts.php" class="nav-link <?php echo isNavActive('/admin/workouts.php') ? 'active' : ''; ?>">
                                    <i class="fas fa-dumbbell"></i> Workouts
                                </a>
                                <a href="<?php echo $base; ?>/admin/diets.php" class="nav-link <?php echo isNavActive('/admin/diets.php') ? 'active' : ''; ?>">
                                    <i class="fas fa-apple-alt"></i> Diets
                                </a>
                                <a href="<?php echo $base; ?>/admin/attendance.php" class="nav-link <?php echo isNavActive('/admin/attendance.php') ? 'active' : ''; ?>">
                                    <i class="fas fa-clipboard-list"></i> Attendance
                                </a>
                                <a href="<?php echo $base; ?>/admin/payments.php" class="nav-link <?php echo isNavActive('/admin/payments.php') ? 'active' : ''; ?>">
                                    <i class="fas fa-credit-card"></i> Payments
                                </a>
                                <a href="<?php echo $base; ?>/admin/expired-members.php" class="nav-link <?php echo isNavActive('/admin/expired-members.php') ? 'active' : ''; ?>">
                                    <i class="fas fa-exclamation-circle"></i> Expired Members
                                </a>
                                <a href="<?php echo $base; ?>/admin/reports.php" class="nav-link <?php echo isNavActive('/admin/reports.php') ? 'active' : ''; ?>">
                                    <i class="fas fa-chart-pie"></i> Reports &amp; Analytics
                                </a>
                            <?php else: ?>
                                <a href="<?php echo $base; ?>/member/dashboard.php" class="nav-link <?php echo isNavActive('/member/dashboard.php') ? 'active' : ''; ?>">
                                    <i class="fas fa-home"></i> Home
                                </a>
                                <a href="<?php echo $base; ?>/member/workout.php" class="nav-link <?php echo isNavActive('/member/workout.php') ? 'active' : ''; ?>">
                                    <i class="fas fa-dumbbell"></i> Workouts
                                </a>
                                <a href="<?php echo $base; ?>/member/diet.php" class="nav-link <?php echo isNavActive('/member/diet.php') ? 'active' : ''; ?>">
                                    <i class="fas fa-apple-alt"></i> Diet
                                </a>
                                <a href="<?php echo $base; ?>/member/attendance.php" class="nav-link <?php echo isNavActive('/member/attendance.php') ? 'active' : ''; ?>">
                                    <i class="fas fa-check-circle"></i> Attendance
                                </a>
                                <a href="<?php echo $base; ?>/member/progress.php" class="nav-link <?php echo isNavActive('/member/progress.php') ? 'active' : ''; ?>">
                                    <i class="fas fa-chart-bar"></i> Progress
                                </a>
                                <a href="<?php echo $base; ?>/member/payments.php" class="nav-link <?php echo isNavActive('/member/payments.php') ? 'active' : ''; ?>">
                                    <i class="fas fa-credit-card"></i> Payments
                                </a>
                                <a href="<?php echo $base; ?>/member/profile.php" class="nav-link <?php echo isNavActive('/member/profile.php') ? 'active' : ''; ?>">
                                    <i class="fas fa-user-circle"></i> My Profile
                                </a>
                            <?php endif; ?>
                        </div>
                    </nav>

                    <div class="sidebar-user">
                        <div class="sidebar-user-avatar">
                            <?php echo strtoupper(mb_substr($userName, 0, 1)); ?>
                        </div>
                        <div class="sidebar-user-info">
                            <div class="sidebar-user-name"><?php echo htmlspecialchars($userName); ?></div>
                            <div class="sidebar-user-role"><?php echo ucfirst($role ?? ''); ?></div>
                        </div>
                        <a href="<?php echo $base; ?>/logout.php" class="btn-logout" style="margin-top:8px;">
                            <i class="fas fa-sign-out-alt"></i> Logout
                        </a>
                    </div>
                </div>

                <main class="main-area">
                    <header class="topbar">
                        <div style="flex:1;">
                            <h1 class="page-title"><?php echo htmlspecialchars($pageTitle); ?></h1>
                            <?php if ($subtitle !== ''): ?>
                                <p class="page-subtitle"><?php echo htmlspecialchars($subtitle); ?></p>
                            <?php endif; ?>
                        </div>
                        <div style="display:flex;align-items:center;gap:12px;">
                            <!-- Theme Toggle Button -->
                            <button type="button" class="theme-toggle" id="themeToggleBtn" aria-label="Toggle Theme" style="background:rgba(255,255,255,0.05);border:1px solid var(--border);color:var(--text);width:40px;height:40px;border-radius:50%;cursor:pointer;display:flex;align-items:center;justify-content:center;transition:all 0.2s;">
                                <i class="fas fa-moon" id="themeIcon"></i>
                            </button>

                            <div style="text-align:right;">
                                <div style="font-size:13px;font-weight:600;color:var(--text);"><?php echo htmlspecialchars($userName); ?></div>
                                <div class="topbar-greeting"><?php echo ucfirst($role ?? ''); ?> Account</div>
                            </div>
                            <div style="width:40px;height:40px;border-radius:50%;background:linear-gradient(135deg,#10b981,#059669);display:flex;align-items:center;justify-content:center;font-size:16px;font-weight:700;color:#fff;flex-shrink:0;cursor:default;border:2px solid rgba(16,185,129,0.3);" title="<?php echo htmlspecialchars($userName); ?> (<?php echo $role; ?>)">
                                <?php echo strtoupper(mb_substr($userName, 0, 1)); ?>
                            </div>
                        </div>
                    </header>
                    <div class="main-content">

                    <?php endif; ?>
                <?php
                return ob_get_clean();
            }

            function getFooter()
            {
                $base = defined('BASE_URL') ? rtrim(BASE_URL, '/') : '';
                $jsSrc = $base . '/assets/js/main.js';
                $mobileJsSrc = $base . '/assets/js/mobile.js';
                ob_start();
                ?>
                    </div>
                </main>

            </div>
            <footer class="footer">
                <p>&copy; <?php echo date('Y'); ?> Smart Gym Management System. All rights reserved.</p>
                <p>Built with <i class="fas fa-heart"></i> for fitness</p>
            </footer>
            <script src="<?php echo htmlspecialchars($jsSrc); ?>"></script>
    </body>

    </html>
<?php
                return ob_get_clean();
            }

            function showSuccess($message)
            {
                return '<div class="alert alert-success"><i class="fas fa-check-circle"></i> ' . htmlspecialchars($message) . '</div>';
            }

            function showError($message)
            {
                return '<div class="alert alert-error"><i class="fas fa-exclamation-circle"></i> ' . htmlspecialchars($message) . '</div>';
            }

            function showWarning($message)
            {
                return '<div class="alert alert-warning"><i class="fas fa-exclamation-triangle"></i> ' . htmlspecialchars($message) . '</div>';
            }

            function showInfo($message)
            {
                return '<div class="alert alert-info"><i class="fas fa-info-circle"></i> ' . htmlspecialchars($message) . '</div>';
            }
