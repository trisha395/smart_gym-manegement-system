<?php
// Login Page - Premium Split-Screen Design
require_once 'includes/config.php';
require_once 'includes/db.php';
require_once 'includes/auth.php';

$error     = '';
$success   = '';
$activeTab = 'login';

// Redirect if already logged in
if (isLoggedIn()) {
    $base = rtrim(BASE_URL, '/');
    header('Location: ' . ($base . (($_SESSION['role'] ?? '') === 'admin'
        ? '/admin/dashboard.php'
        : '/member/dashboard.php')));
    exit();
}

// Handle REGISTRATION
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'register') {
    $activeTab  = 'signup';
    $regName    = trim($_POST['reg_name']    ?? '');
    $regEmail   = trim($_POST['reg_email']   ?? '');
    $regPhone   = trim($_POST['reg_phone']   ?? '');
    $regPass    = $_POST['reg_password']     ?? '';
    $regConfirm = $_POST['reg_confirm']      ?? '';
    $regPlan    = $_POST['reg_plan']         ?? 'Basic';
    $regAge     = intval($_POST['reg_age']   ?? 0);
    $regGender  = $_POST['reg_gender']       ?? '';

    // Duration-based multiplier pricing
    $regDuration = intval($_POST['reg_duration'] ?? 1);

    $durations = [
        1  => ['Basic' => 1500,  'Premium' => 3000,  'Elite' => 5000],
        3  => ['Basic' => 4000,  'Premium' => 8000,  'Elite' => 13500],
        6  => ['Basic' => 7500,  'Premium' => 15000, 'Elite' => 26000],
        12 => ['Basic' => 14000, 'Premium' => 28000, 'Elite' => 50000]
    ];

    if (!array_key_exists($regDuration, $durations)) $regDuration = 1;
    if (!array_key_exists($regPlan, $durations[1])) $regPlan = 'Basic';

    $planAmount = $durations[$regDuration][$regPlan];

    if (empty($regName) || empty($regEmail) || empty($regPass)) {
        $error = 'Name, email, and password are required!';
    } elseif (!validateEmail($regEmail)) {
        $error = 'Invalid email format!';
    } elseif (strlen($regPass) < 6) {
        $error = 'Password must be at least 6 characters!';
    } elseif ($regPass !== $regConfirm) {
        $error = 'Passwords do not match!';
    } else {
        $existing = fetchOne("SELECT id FROM users WHERE email = ?", [$regEmail]);
        if ($existing) {
            $error = 'An account with this email already exists. Please log in.';
        } elseif (!empty($regPhone) && strlen($regPhone) !== 10) {
            $error = 'Phone number must be exactly 10 digits!';
        } else {
            $hashed = password_hash($regPass, PASSWORD_DEFAULT);
            execute(
                "INSERT INTO users (name, email, password, role) VALUES (?, ?, ?, 'member')",
                [$regName, $regEmail, $hashed]
            );
            $newUser = fetchOne("SELECT id FROM users WHERE email = ?", [$regEmail]);
            $userId  = $newUser['id'];
            // Insert member with plan, age, gender (starts Inactive, expiry will be set on payment)
            execute(
                "INSERT INTO members (user_id, phone, age, gender, membership_type, start_date, expiry_date, status) VALUES (?, ?, ?, ?, ?, CURDATE(), CURDATE(), 'Inactive')",
                [$userId, $regPhone ?: null, $regAge ?: null, $regGender ?: null, $regPlan]
            );
            // Create a pending payment
            execute(
                "INSERT INTO payments (member_id, amount, payment_date, status, payment_method, description, duration_months) VALUES (?, ?, CURDATE(), 'Pending', NULL, ?, ?)",
                [$userId, $planAmount, "Initial membership payment - {$regPlan} Plan ({$regDuration} Months) [AWAITING_VERIFICATION]", $regDuration]
            );


            // Auto-login after registration
            if (loginUser($regEmail, $regPass)) {
                regenerateSessionId();
                header('Location: ' . rtrim(BASE_URL, '/') . '/member/dashboard.php');
                exit();
            }
            $success   = 'Account created! You can now log in.';
            $activeTab = 'login';
        }
    }
}

// Handle LOGIN
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'login') {
    $email    = trim($_POST['email'] ?? '');
    $password = $_POST['password'] ?? '';
    if (empty($email) || empty($password)) {
        $error = 'Email and password are required!';
    } elseif (!validateEmail($email)) {
        $error = 'Invalid email format!';
    } else {
        if (loginUser($email, $password)) {
            regenerateSessionId();
            $base = rtrim(BASE_URL, '/');
            header('Location: ' . ($base . ($_SESSION['role'] === 'admin'
                ? '/admin/dashboard.php'
                : '/member/dashboard.php')));
            exit();
        } else {
            $error = 'Invalid email or password!';
        }
    }
}

?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Login – Smart Gym</title>
    <link rel="stylesheet" href="<?php echo htmlspecialchars(rtrim(BASE_URL, '/')); ?>/assets/css/style.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700;800;900&display=swap" rel="stylesheet">
    <style>
        *,
        *::before,
        *::after {
            box-sizing: border-box;
            margin: 0;
            padding: 0;
        }

        :root {
            --green: #00ff88;
            --cyan: #00ccff;
            --dark: #0a0d12;
            --dark2: #111520;
            --border: rgba(255, 255, 255, 0.08);
            --text: #e2eaf5;
            --muted: #8899aa;
        }

        body {
            font-family: 'Inter', sans-serif;
            background: var(--dark);
            color: var(--text);
            min-height: 100vh;
            display: flex;
        }

        /* LEFT PANEL */
        .left-panel {
            flex: 1;
            position: relative;
            overflow: hidden;
            display: flex;
            flex-direction: column;
            justify-content: center;
            align-items: flex-start;
            padding: 60px 64px;
            background:
                linear-gradient(135deg, rgba(10, 13, 18, 0.88) 0%, rgba(0, 255, 136, 0.04) 100%),
                url('<?php echo rtrim(BASE_URL, "/"); ?>/assets/gym_hero.png') center/cover no-repeat;
        }

        .left-panel::after {
            content: '';
            position: absolute;
            inset: 0;
            background: linear-gradient(to right, rgba(10, 13, 18, 0.15) 55%, rgba(10, 13, 18, 0.97) 100%);
            pointer-events: none;
        }

        .left-content {
            position: relative;
            z-index: 2;
            width: 100%;
        }

        .left-bottom {
            position: relative;
            z-index: 2;
            width: 100%;
            margin-top: 40px;
        }

        .back-link {
            display: inline-flex;
            align-items: center;
            gap: 7px;
            color: var(--muted);
            text-decoration: none;
            font-size: 0.84rem;
            font-weight: 500;
            transition: color 0.2s;
            margin-bottom: 44px;
            background: rgba(255, 255, 255, 0.05);
            border: 1px solid var(--border);
            border-radius: 20px;
            padding: 6px 14px;
        }

        .back-link:hover {
            color: var(--green);
            border-color: rgba(0, 255, 136, 0.3);
        }

        .brand {
            display: flex;
            align-items: center;
            gap: 12px;
            margin-bottom: 44px;
        }

        .brand-icon {
            width: 46px;
            height: 46px;
            border-radius: 12px;
            background: linear-gradient(135deg, var(--green), var(--cyan));
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 22px;
            color: #000;
            box-shadow: 0 0 24px rgba(0, 255, 136, 0.4);
        }

        .brand-name {
            font-size: 1.5rem;
            font-weight: 800;
        }

        .left-tagline {
            font-size: clamp(1.9rem, 3.2vw, 2.8rem);
            font-weight: 900;
            line-height: 1.1;
            letter-spacing: -1px;
            margin-bottom: 18px;
        }

        .left-tagline .accent {
            color: var(--green);
        }

        .left-sub {
            color: var(--muted);
            font-size: 0.92rem;
            line-height: 1.72;
            max-width: 390px;
            margin-bottom: 44px;
        }

        .feature-list {
            display: flex;
            flex-direction: column;
            gap: 14px;
        }

        .feat-item {
            display: flex;
            align-items: center;
            gap: 14px;
        }

        .feat-icon {
            width: 36px;
            height: 36px;
            border-radius: 9px;
            flex-shrink: 0;
            background: rgba(0, 255, 136, 0.1);
            border: 1px solid rgba(0, 255, 136, 0.22);
            display: flex;
            align-items: center;
            justify-content: center;
            color: var(--green);
            font-size: 0.88rem;
        }

        .feat-text {
            font-size: 0.88rem;
            color: #c4d4e4;
            font-weight: 500;
        }

        .mini-stats {
            display: flex;
            gap: 32px;
            flex-wrap: wrap;
            padding-top: 8px;
            border-top: 1px solid var(--border);
        }

        .mini-stat-num {
            font-size: 1.55rem;
            font-weight: 900;
            line-height: 1;
            background: linear-gradient(135deg, var(--green), var(--cyan));
            -webkit-background-clip: text;
            -webkit-text-fill-color: transparent;
            background-clip: text;
        }

        .mini-stat-lbl {
            color: var(--muted);
            font-size: 0.72rem;
            margin-top: 3px;
        }

        /* RIGHT PANEL */
        .right-panel {
            width: 440px;
            flex-shrink: 0;
            background: var(--dark2);
            border-left: 1px solid var(--border);
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 50px 44px;
            min-height: 100vh;
        }

        .login-box {
            width: 100%;
        }

        .login-heading {
            font-size: 1.6rem;
            font-weight: 800;
            letter-spacing: -0.4px;
            margin-bottom: 6px;
        }

        .login-sub {
            color: var(--muted);
            font-size: 0.87rem;
            margin-bottom: 28px;
        }

        /* Tabs — hidden by default, only shown when admin mode toggled */
        .role-tabs {
            display: flex;
            border-radius: 10px;
            overflow: hidden;
            background: rgba(255, 255, 255, 0.03);
            border: 1px solid var(--border);
            margin-bottom: 24px;
            padding: 3px;
            gap: 3px;
        }

        .role-tabs.hidden {
            display: none;
        }

        .role-tab {
            flex: 1;
            padding: 9px 10px;
            text-align: center;
            cursor: pointer;
            font-size: 0.84rem;
            font-weight: 600;
            color: var(--muted);
            border: none;
            background: transparent;
            transition: all 0.25s;
            border-radius: 7px;
            font-family: 'Inter', sans-serif;
        }

        .role-tab.active {
            background: linear-gradient(135deg, var(--green), #00cc6f);
            color: #000;
        }

        /* Form */
        .form-group {
            margin-bottom: 16px;
        }

        .form-label {
            display: flex;
            align-items: center;
            gap: 7px;
            font-size: 0.8rem;
            font-weight: 600;
            color: #9baabb;
            margin-bottom: 7px;
        }

        .form-label i {
            color: var(--green);
        }

        .form-input {
            width: 100%;
            padding: 11px 15px;
            background: rgba(255, 255, 255, 0.04);
            border: 1.5px solid rgba(255, 255, 255, 0.09);
            border-radius: 9px;
            color: var(--text);
            font-size: 0.9rem;
            transition: all 0.25s;
            font-family: 'Inter', sans-serif;
        }

        .form-input::placeholder {
            color: #3d4e60;
        }

        .form-input:focus {
            outline: none;
            border-color: var(--green);
            background: rgba(0, 255, 136, 0.03);
            box-shadow: 0 0 0 3px rgba(0, 255, 136, 0.09);
        }

        /* ── Dark-theme selects ── */
        select.form-input {
            appearance: none;
            -webkit-appearance: none;
            padding-right: 38px;
            background-image: url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' width='16' height='16' viewBox='0 0 24 24'%3E%3Cpath fill='%2300ff88' d='M7 10l5 5 5-5z'/%3E%3C/svg%3E");
            background-repeat: no-repeat;
            background-position: right 11px center;
            background-size: 20px;
            cursor: pointer;
            color-scheme: dark;
        }

        select.form-input option {
            background-color: #111827;
            color: #e2eaf5;
        }

        select.form-input option:checked {
            background-color: #0d3326;
            color: #00ff88;
        }

        .pwd-wrap {
            position: relative;
        }

        .pwd-toggle {
            position: absolute;
            right: 13px;
            top: 50%;
            transform: translateY(-50%);
            background: none;
            border: none;
            color: var(--muted);
            cursor: pointer;
            font-size: 0.88rem;
            padding: 0;
        }

        .form-extras {
            display: flex;
            align-items: center;
            justify-content: space-between;
            margin-bottom: 20px;
        }

        .remember {
            display: flex;
            align-items: center;
            gap: 7px;
            font-size: 0.82rem;
            color: var(--muted);
            cursor: pointer;
        }

        .remember input {
            accent-color: var(--green);
            cursor: pointer;
        }

        .btn-login {
            width: 100%;
            padding: 12px;
            border: none;
            border-radius: 9px;
            cursor: pointer;
            background: linear-gradient(135deg, var(--green), #00cc6f);
            color: #000;
            font-weight: 800;
            font-size: 0.95rem;
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 8px;
            transition: all 0.25s;
            letter-spacing: 0.3px;
            box-shadow: 0 0 22px rgba(0, 255, 136, 0.28);
            font-family: 'Inter', sans-serif;
        }

        .btn-login:hover {
            transform: translateY(-2px);
            box-shadow: 0 0 36px rgba(0, 255, 136, 0.45);
        }

        .btn-login:active {
            transform: none;
        }

        .alert-error {
            display: flex;
            align-items: center;
            gap: 10px;
            padding: 11px 14px;
            border-radius: 9px;
            margin-bottom: 18px;
            font-size: 0.84rem;
            background: rgba(255, 71, 87, 0.08);
            border: 1px solid rgba(255, 71, 87, 0.25);
            color: #ff6b7a;
        }

        .login-footer {
            text-align: center;
            margin-top: 24px;
            color: var(--muted);
            font-size: 0.78rem;
            line-height: 1.6;
        }

        .login-footer a {
            color: var(--green);
            text-decoration: none;
        }

        .login-footer a:hover {
            text-decoration: underline;
        }

        /* Page tabs: Login / Sign Up */
        .page-tabs {
            display: flex;
            border-radius: 10px;
            overflow: hidden;
            background: rgba(255, 255, 255, 0.03);
            border: 1px solid var(--border);
            margin-bottom: 26px;
            padding: 3px;
            gap: 3px;
        }

        .page-tab {
            flex: 1;
            padding: 10px;
            text-align: center;
            cursor: pointer;
            font-size: 0.85rem;
            font-weight: 600;
            color: var(--muted);
            border: none;
            background: transparent;
            transition: all 0.25s;
            border-radius: 7px;
            font-family: 'Inter', sans-serif;
        }

        .page-tab.active {
            background: linear-gradient(135deg, var(--green), #00cc6f);
            color: #000;
        }

        .alert-success {
            display: flex;
            align-items: center;
            gap: 10px;
            padding: 11px 14px;
            border-radius: 9px;
            margin-bottom: 18px;
            font-size: 0.84rem;
            background: rgba(0, 255, 136, 0.08);
            border: 1px solid rgba(0, 255, 136, 0.25);
            color: var(--green);
        }

        .admin-link {
            display: block;
            text-align: center;
            margin-top: 18px;
            font-size: 0.73rem;
            color: #2d3a4a;
            cursor: pointer;
            transition: color 0.2s;
            user-select: none;
        }

        .admin-link:hover {
            color: #556677;
        }

        @media (max-width: 900px) {
            body {
                flex-direction: column;
            }

            .left-panel {
                min-height: auto;
                padding: 36px 28px;
                justify-content: flex-start;
            }

            .left-tagline {
                font-size: 1.7rem;
            }

            .feature-list {
                display: none;
            }

            .left-bottom {
                margin-top: 28px;
            }

            .right-panel {
                width: 100%;
                border-left: none;
                border-top: 1px solid var(--border);
                padding: 36px 24px;
                min-height: auto;
            }
        }

        @media (max-width: 500px) {
            .left-panel {
                padding: 24px 20px;
            }

            .left-tagline {
                font-size: 1.4rem;
            }

            .left-sub {
                font-size: 0.84rem;
            }

            .mini-stats {
                gap: 20px;
            }

            .mini-stat-num {
                font-size: 1.2rem;
            }

            .right-panel {
                padding: 28px 18px;
            }

            .login-heading {
                font-size: 1.3rem;
            }

            /* Stack age + gender fields vertically on small screens */
            .age-gender-row {
                flex-direction: column !important;
                gap: 0 !important;
            }
        }

        @media (max-width: 380px) {
            .left-panel {
                display: none;
            }

            .right-panel {
                border-top: none;
                padding: 32px 16px;
                min-height: 100vh;
                justify-content: flex-start;
                padding-top: 48px;
            }

            .login-heading {
                font-size: 1.2rem;
            }
        }
    </style>
</head>

<body>

    <!-- LEFT: Branding & features -->
    <div class="left-panel">
        <div class="left-content">
            <a href="<?php echo rtrim(BASE_URL, '/'); ?>/index.php" class="back-link">
                <i class="fas fa-arrow-left"></i> Back to Home
            </a>

            <div class="brand">
                <div class="brand-icon"><i class="fas fa-dumbbell"></i></div>
                <div class="brand-name">Smart Gym</div>
            </div>

            <h1 class="left-tagline">Your Fitness<br>Journey <span class="accent">Starts</span><br>Right Here.</h1>
            <p class="left-sub">Access your personalized workout plans, diet tracking, and progress analytics — all from one beautifully designed dashboard.</p>

            <div class="feature-list">
                <div class="feat-item">
                    <div class="feat-icon"><i class="fas fa-dumbbell"></i></div>
                    <div class="feat-text">Trainer-assigned workout plans with daily tracking</div>
                </div>
                <div class="feat-item">
                    <div class="feat-icon"><i class="fas fa-apple-alt"></i></div>
                    <div class="feat-text">Custom diet & nutrition plans with meal check-off</div>
                </div>
                <div class="feat-item">
                    <div class="feat-icon"><i class="fas fa-chart-line"></i></div>
                    <div class="feat-text">Real-time progress analytics and milestone tracking</div>
                </div>
                <div class="feat-item">
                    <div class="feat-icon"><i class="fas fa-shield-alt"></i></div>
                    <div class="feat-text">Secure dashboard accessible anywhere, anytime</div>
                </div>
            </div>
        </div>

        <div class="left-bottom">
            <div class="mini-stats">
                <div class="mini-stat">
                    <div class="mini-stat-num">500+</div>
                    <div class="mini-stat-lbl">Active Members</div>
                </div>
                <div class="mini-stat">
                    <div class="mini-stat-num">50+</div>
                    <div class="mini-stat-lbl">Expert Trainers</div>
                </div>
                <div class="mini-stat">
                    <div class="mini-stat-num">98%</div>
                    <div class="mini-stat-lbl">Satisfaction Rate</div>
                </div>
            </div>
        </div>
    </div>

    <!-- RIGHT: Login form -->
    <div class="right-panel">
        <div class="login-box">
            <div class="login-heading" id="mainHeading">Member Login 👋</div>
            <div class="login-sub" id="mainSub">Sign in to access your fitness dashboard</div>

            <!-- Page-level tabs: Login / Sign Up -->
            <div class="page-tabs">
                <button type="button" class="page-tab active" id="ptab-login" onclick="switchTab('login')">
                    <i class="fas fa-sign-in-alt"></i> Login
                </button>
                <button type="button" class="page-tab" id="ptab-signup" onclick="switchTab('signup')">
                    <i class="fas fa-user-plus"></i> Sign Up
                </button>
            </div>

            <?php if ($error): ?>
                <div class="alert-error">
                    <i class="fas fa-exclamation-circle"></i>
                    <?php echo htmlspecialchars($error); ?>
                </div>
            <?php endif; ?>

            <?php if ($success): ?>
                <div class="alert-success">
                    <i class="fas fa-check-circle"></i>
                    <?php echo htmlspecialchars($success); ?>
                </div>
            <?php endif; ?>

            <!-- LOGIN FORM -->
            <div id="loginForm">
                <!-- Role tabs: hidden by default, revealed for admin -->
                <div class="role-tabs hidden" id="roleTabs">
                    <button type="button" class="role-tab" id="tab-admin" onclick="setRole('admin')">
                        <i class="fas fa-user-tie"></i> Admin
                    </button>
                    <button type="button" class="role-tab active" id="tab-member" onclick="setRole('member')">
                        <i class="fas fa-user"></i> Member
                    </button>
                </div>

                <form method="POST" action="">
                    <input type="hidden" name="action" value="login">
                    <div class="form-group">
                        <label class="form-label" for="email"><i class="fas fa-envelope"></i> Email Address</label>
                        <input type="email" id="email" name="email" class="form-input"
                            placeholder="you@example.com" required autocomplete="email">
                    </div>
                    <div class="form-group">
                        <label class="form-label" for="password"><i class="fas fa-lock"></i> Password</label>
                        <div class="pwd-wrap">
                            <input type="password" id="password" name="password" class="form-input"
                                placeholder="Enter your password" required style="padding-right:42px;">
                            <button type="button" class="pwd-toggle" onclick="togglePwd('password','eyeIcon')">
                                <i class="fas fa-eye" id="eyeIcon"></i>
                            </button>
                        </div>
                    </div>
                    <div class="form-extras">
                        <label class="remember"><input type="checkbox" name="remember"> Remember me</label>
                    </div>
                    <button type="submit" class="btn-login">
                        <i class="fas fa-sign-in-alt"></i> <span id="btnText">Login as Member</span>
                    </button>
                </form>
            </div>

            <!-- SIGN UP FORM -->
            <div id="signupForm" style="display:none;">
                <form method="POST" action="">
                    <input type="hidden" name="action" value="register">
                    <div class="form-group">
                        <label class="form-label" for="reg_name"><i class="fas fa-user"></i> Full Name</label>
                        <input type="text" id="reg_name" name="reg_name" class="form-input" placeholder="Your full name" required>
                    </div>
                    <div class="form-group">
                        <label class="form-label" for="reg_email"><i class="fas fa-envelope"></i> Email Address</label>
                        <input type="email" id="reg_email" name="reg_email" class="form-input" placeholder="you@example.com" required>
                    </div>
                    <div class="form-group">
                        <label class="form-label" for="reg_phone"><i class="fas fa-phone"></i> Phone <span style="color:var(--muted);font-weight:400;">(optional)</span></label>
                        <input type="tel" id="reg_phone" name="reg_phone" class="form-input" placeholder="e.g. 9876543210" oninput="this.value = this.value.replace(/[^0-9]/g, '').slice(0, 10);" maxlength="10" pattern="[0-9]{10}">
                    </div>
                    <div class="age-gender-row" style="display:flex;gap:10px;">
                        <div class="form-group" style="flex:1;">
                            <label class="form-label" for="reg_age"><i class="fas fa-birthday-cake"></i> Age <span style="color:var(--muted);font-weight:400;">(optional)</span></label>
                            <input type="number" id="reg_age" name="reg_age" class="form-input" placeholder="e.g. 25" min="10" max="100">
                        </div>
                        <div class="form-group" style="flex:1;">
                            <label class="form-label" for="reg_gender"><i class="fas fa-venus-mars"></i> Gender <span style="color:var(--muted);font-weight:400;">(optional)</span></label>
                            <select id="reg_gender" name="reg_gender" class="form-input">
                                <option value="">Select gender</option>
                                <option value="Male">Male</option>
                                <option value="Female">Female</option>
                                <option value="Other">Other</option>
                            </select>
                        </div>
                    </div>
                    <div class="form-group">
                        <label class="form-label" for="reg_plan"><i class="fas fa-crown"></i> Membership Plan</label>
                        <select id="reg_plan" name="reg_plan" class="form-input" onchange="updatePlanInfo()">
                            <option value="Basic">🥉 Basic</option>
                            <option value="Premium">🥈 Premium</option>
                            <option value="Elite">🥇 Elite</option>
                        </select>
                    </div>
                    <div class="form-group">
                        <label class="form-label" for="reg_duration"><i class="fas fa-calendar-alt"></i> Duration</label>
                        <select id="reg_duration" name="reg_duration" class="form-input" onchange="updatePlanInfo()">
                            <option value="1">1 Month</option>
                            <option value="3">3 Months (Save ~10%)</option>
                            <option value="6">6 Months (Save ~15%)</option>
                            <option value="12">1 Year (Save ~20%)</option>
                        </select>
                        <div id="planInfoBox" style="margin-top:8px;padding:10px 12px;border-radius:8px;background:rgba(0,255,136,0.07);border-left:3px solid var(--green);font-size:0.8rem;">
                            <span id="boxPlanName" style="color:var(--green);font-weight:700;">Basic Plan</span> &nbsp;·&nbsp;
                            <span id="boxPlanDesc" style="color:#c4d4e4;">1 Month</span>
                            <div style="color:var(--muted);margin-top:3px;">A pending payment of <strong id="planAmountPreview" style="color:var(--green);">₹1,500</strong> will be created. Pay online or at the gym.</div>
                        </div>
                    </div>
                    <div class="form-group">
                        <label class="form-label" for="reg_password"><i class="fas fa-lock"></i> Password</label>
                        <div class="pwd-wrap">
                            <input type="password" id="reg_password" name="reg_password" class="form-input"
                                placeholder="Min. 6 characters" required style="padding-right:42px;">
                            <button type="button" class="pwd-toggle" onclick="togglePwd('reg_password','eyeIcon2')">
                                <i class="fas fa-eye" id="eyeIcon2"></i>
                            </button>
                        </div>
                    </div>
                    <div class="form-group">
                        <label class="form-label" for="reg_confirm"><i class="fas fa-lock"></i> Confirm Password</label>
                        <input type="password" id="reg_confirm" name="reg_confirm" class="form-input" placeholder="Repeat your password" required>
                    </div>
                    <button type="submit" class="btn-login" style="margin-top:4px;">
                        <i class="fas fa-user-plus"></i> Create Account
                    </button>
                </form>
                <p style="text-align:center;margin-top:14px;font-size:0.78rem;color:var(--muted);">Already have an account? <a href="#" onclick="switchTab('login');return false;" style="color:var(--green);">Sign in</a></p>
            </div>

            <div class="login-footer">
                <p style="margin-top:20px;">
                    &copy; 2026 Smart Gym &bull; All rights reserved
                </p>
            </div>

            <!-- Subtle admin access link -->
            <span class="admin-link" id="adminToggle" onclick="revealAdmin()" title="Admin access">&#9679; &#9679; &#9679;</span>
        </div>
    </div>

    <script>
        function setRole(role) {
            ['admin', 'member'].forEach(r => document.getElementById('tab-' + r).classList.remove('active'));
            document.getElementById('tab-' + role).classList.add('active');
            document.getElementById('btnText').textContent = role === 'admin' ? 'Login as Admin' : 'Login as Member';
            document.getElementById('mainHeading').textContent = role === 'admin' ? 'Admin Login 🔐' : 'Member Login 👋';
        }

        function revealAdmin() {
            document.getElementById('roleTabs').classList.remove('hidden');
            document.getElementById('adminToggle').style.display = 'none';
            setRole('admin');
        }

        function togglePwd(inputId, iconId) {
            const p = document.getElementById(inputId),
                e = document.getElementById(iconId);
            if (p.type === 'password') {
                p.type = 'text';
                e.className = 'fas fa-eye-slash';
            } else {
                p.type = 'password';
                e.className = 'fas fa-eye';
            }
        }

        function switchTab(tab) {
            const isLogin = tab === 'login';
            document.getElementById('ptab-login').classList.toggle('active', isLogin);
            document.getElementById('ptab-signup').classList.toggle('active', !isLogin);
            document.getElementById('loginForm').style.display = isLogin ? '' : 'none';
            document.getElementById('signupForm').style.display = isLogin ? 'none' : '';
            document.getElementById('mainHeading').textContent = isLogin ? 'Member Login 👋' : 'Create Account ✨';
            document.getElementById('mainSub').textContent = isLogin ? 'Sign in to access your fitness dashboard' : 'Join Smart Gym — it\'s free to get started';
            // Hide admin stuff on signup tab
            if (!isLogin) {
                document.getElementById('roleTabs').classList.add('hidden');
                document.getElementById('adminToggle').style.display = 'none';
            } else {
                document.getElementById('adminToggle').style.display = '';
            }
        }

        // On load defaults
        setRole('member');
        <?php if ($activeTab === 'signup'): ?>
            switchTab('signup');
        <?php endif; ?>
        // Allow URL param ?role=admin
        if (new URLSearchParams(window.location.search).get('role') === 'admin') {
            revealAdmin();
        }
        // Allow URL param ?tab=signup&plan=Basic|Premium|Elite to pre-select signup + plan
        // (runs after planData + updatePlanInfo are defined below)
        var _urlPlan = new URLSearchParams(window.location.search).get('plan');
        var _urlTab = new URLSearchParams(window.location.search).get('tab');
        if (_urlTab === 'signup') {
            switchTab('signup');
        }

        // Plan info updater for signup
        const planPricing = {
            1: {
                'Basic': 1500,
                'Premium': 3000,
                'Elite': 5000
            },
            3: {
                'Basic': 4000,
                'Premium': 8000,
                'Elite': 13500
            },
            6: {
                'Basic': 7500,
                'Premium': 15000,
                'Elite': 26000
            },
            12: {
                'Basic': 14000,
                'Premium': 28000,
                'Elite': 50000
            }
        };

        const planLabels = {
            'Basic': 'Basic Plan',
            'Premium': 'Premium Plan',
            'Elite': 'Elite Plan'
        };
        const durationLabels = {
            1: '1 Month',
            3: '3 Months',
            6: '6 Months',
            12: '1 Year'
        };

        function updatePlanInfo() {
            const plan = document.getElementById('reg_plan').value;
            const duration = document.getElementById('reg_duration').value;
            const price = planPricing[duration][plan];

            document.getElementById('boxPlanName').textContent = planLabels[plan];
            document.getElementById('boxPlanDesc').textContent = durationLabels[duration];
            document.getElementById('planAmountPreview').textContent = '₹' + price.toLocaleString('en-IN');
        }
        // Apply URL plan pre-selection now that updatePlanInfo is defined
        if (_urlPlan && document.getElementById('reg_plan')) {
            const sel = document.getElementById('reg_plan');
            for (let i = 0; i < sel.options.length; i++) {
                if (sel.options[i].value === _urlPlan) {
                    sel.value = _urlPlan;
                    break;
                }
            }
            updatePlanInfo();
        }
    </script>
</body>

</html>