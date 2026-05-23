<?php
// Root index — Show landing page (or redirect if already logged in)
require_once 'includes/db.php';
require_once 'includes/auth.php';
require_once 'includes/config.php';

// Redirect logged-in users directly to their dashboard
if (isLoggedIn()) {
    $base = rtrim(BASE_URL, '/');
    if ($_SESSION['role'] === 'admin') {
        header('Location: ' . $base . '/admin/dashboard.php');
    } else {
        header('Location: ' . $base . '/member/dashboard.php');
    }
    exit();
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Smart Gym — Transform Your Body, Transform Your Life</title>
    <meta name="description" content="Smart Gym is a premium fitness management system offering personalized workout plans, diet tracking, and progress monitoring to help you achieve your fitness goals.">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700;800;900&display=swap" rel="stylesheet">
    <style>
        *, *::before, *::after { box-sizing: border-box; margin: 0; padding: 0; }

        :root {
            --green:  #00ff88;
            --cyan:   #00ccff;
            --dark:   #0a0d12;
            --dark2:  #111520;
            --dark3:  #161b27;
            --card:   rgba(255,255,255,0.04);
            --border: rgba(255,255,255,0.08);
            --text:   #e2eaf5;
            --muted:  #8899aa;
        }

        :root.light-theme {
            --green:  #00ab5b;
            --cyan:   #0088aa;
            --dark:   #f4f7fb;
            --dark2:  #ffffff;
            --dark3:  #e2e8f0;
            --card:   rgba(0,0,0,0.03);
            --border: rgba(0,0,0,0.08);
            --text:   #1e293b;
            --muted:  #64748b;
        }

        html { scroll-behavior: smooth; }

        body {
            font-family: 'Inter', sans-serif;
            background: var(--dark);
            color: var(--text);
            overflow-x: hidden;
        }

        /* ===== NAVBAR ===== */
        nav {
            position: fixed; top: 0; left: 0; right: 0; z-index: 100;
            display: flex; align-items: center; justify-content: space-between;
            padding: 18px 6%;
            background: rgba(10,13,18,0.8);
            backdrop-filter: blur(16px);
            border-bottom: 1px solid rgba(0,255,136,0.1);
            transition: background 0.3s;
        }
        .nav-logo {
            display: flex; align-items: center; gap: 10px;
            text-decoration: none;
        }
        .nav-logo .icon {
            width: 36px; height: 36px; border-radius: 8px;
            background: linear-gradient(135deg, var(--green), var(--cyan));
            display: flex; align-items: center; justify-content: center;
            font-size: 18px; color: #000;
        }
        .nav-logo span { font-size: 1.2rem; font-weight: 800; color: #fff; letter-spacing: -0.3px; }
        .nav-links { display: flex; align-items: center; gap: 32px; }
        .nav-links a {
            color: var(--muted); text-decoration: none; font-size: 0.9rem; font-weight: 500;
            transition: color 0.2s;
        }
        .nav-links a:hover { color: var(--green); }
        .btn-nav {
            padding: 9px 22px; border-radius: 8px;
            background: linear-gradient(135deg, var(--green), #00cc6f);
            color: #000 !important; font-weight: 700; font-size: 0.88rem;
            text-decoration: none; transition: all 0.25s; letter-spacing: 0.3px;
            box-shadow: 0 0 20px rgba(0,255,136,0.3);
        }
        .btn-nav:hover { transform: translateY(-2px); box-shadow: 0 0 30px rgba(0,255,136,0.5); }

        /* ===== HERO ===== */
        .hero {
            min-height: 100vh;
            display: flex; align-items: center;
            position: relative; overflow: hidden;
            padding: 120px 6% 80px;
        }
        .hero-bg {
            position: absolute; inset: 0;
            background: url('<?php echo rtrim(BASE_URL, '/'); ?>/assets/gym_hero.png') center/cover no-repeat;
            filter: brightness(0.25) saturate(1.2);
        }
        .hero-overlay {
            position: absolute; inset: 0;
            background: linear-gradient(135deg, rgba(10,13,18,0.85) 0%, rgba(0,255,136,0.04) 60%, rgba(10,13,18,0.75) 100%);
        }
        /* Animated floating particles */
        .particles { position: absolute; inset: 0; pointer-events: none; }
        .particle {
            position: absolute; width: 3px; height: 3px; border-radius: 50%;
            background: var(--green); opacity: 0;
            animation: float linear infinite;
        }
        @keyframes float {
            0%   { opacity: 0; transform: translateY(0) scale(0.5); }
            10%  { opacity: 0.7; }
            90%  { opacity: 0.4; }
            100% { opacity: 0; transform: translateY(-80vh) scale(1.2); }
        }
        .hero-content { position: relative; max-width: 680px; }
        .hero-badge {
            display: inline-flex; align-items: center; gap: 8px;
            background: rgba(0,255,136,0.1); border: 1px solid rgba(0,255,136,0.3);
            border-radius: 20px; padding: 6px 16px; font-size: 0.8rem; color: var(--green);
            font-weight: 600; margin-bottom: 28px; letter-spacing: 0.5px;
        }
        .hero-title {
            font-size: clamp(2.8rem, 6vw, 4.5rem);
            font-weight: 900; line-height: 1.08; letter-spacing: -1.5px; margin-bottom: 6px;
        }
        .hero-title .accent { color: var(--green); }
        .hero-subtitle {
            font-size: 1.05rem; color: var(--muted); line-height: 1.7;
            max-width: 520px; margin: 20px 0 44px;
        }
        .hero-cta { display: flex; align-items: center; gap: 16px; flex-wrap: wrap; }
        .btn-primary {
            display: inline-flex; align-items: center; gap: 10px;
            padding: 15px 36px; border-radius: 10px;
            background: linear-gradient(135deg, var(--green), #00cc6f);
            color: #000; font-weight: 800; font-size: 1rem;
            text-decoration: none; transition: all 0.25s;
            box-shadow: 0 0 30px rgba(0,255,136,0.35), 0 4px 20px rgba(0,0,0,0.4);
            letter-spacing: 0.2px;
        }
        .btn-primary:hover { transform: translateY(-3px); box-shadow: 0 0 50px rgba(0,255,136,0.5), 0 8px 30px rgba(0,0,0,0.5); }
        .btn-outline {
            display: inline-flex; align-items: center; gap: 8px;
            padding: 14px 30px; border-radius: 10px;
            border: 1.5px solid rgba(255,255,255,0.2); color: #fff;
            font-weight: 600; font-size: 0.95rem; text-decoration: none;
            transition: all 0.25s; background: rgba(255,255,255,0.04);
        }
        .btn-outline:hover { border-color: var(--cyan); color: var(--cyan); background: rgba(0,204,255,0.06); }

        /* ===== STATS BAR ===== */
        .stats-bar {
            background: var(--dark2);
            border-top: 1px solid var(--border); border-bottom: 1px solid var(--border);
            padding: 40px 6%;
            display: grid; grid-template-columns: repeat(4, 1fr); gap: 20px;
        }
        .stat-item { text-align: center; }
        .stat-num {
            font-size: 2.8rem; font-weight: 900; letter-spacing: -1px; line-height: 1;
            background: linear-gradient(135deg, var(--green), var(--cyan));
            -webkit-background-clip: text; -webkit-text-fill-color: transparent;
            background-clip: text;
        }
        .stat-label { color: var(--muted); font-size: 0.85rem; margin-top: 6px; font-weight: 500; }

        /* ===== SECTION SHARED ===== */
        section { padding: 100px 6%; }
        .section-badge {
            display: inline-flex; align-items: center; gap: 6px;
            background: rgba(0,204,255,0.08); border: 1px solid rgba(0,204,255,0.2);
            border-radius: 20px; padding: 5px 14px; font-size: 0.78rem; color: var(--cyan);
            font-weight: 600; margin-bottom: 16px; text-transform: uppercase; letter-spacing: 0.8px;
        }
        .section-title {
            font-size: clamp(1.8rem, 3.5vw, 2.8rem); font-weight: 800;
            letter-spacing: -0.5px; line-height: 1.15; margin-bottom: 14px;
        }
        .section-subtitle { color: var(--muted); font-size: 1rem; line-height: 1.7; max-width: 540px; }
        .section-header { margin-bottom: 64px; }

        /* ===== FEATURES ===== */
        #features { background: var(--dark2); }
        .features-grid {
            display: grid; grid-template-columns: repeat(auto-fill, minmax(280px, 1fr)); gap: 24px;
        }
        .feature-card {
            background: var(--card); border: 1px solid var(--border); border-radius: 16px;
            padding: 30px; transition: all 0.3s; position: relative; overflow: hidden;
        }
        .feature-card::before {
            content: ''; position: absolute; top: 0; left: 0; right: 0; height: 2px;
            background: linear-gradient(90deg, var(--green), var(--cyan));
            opacity: 0; transition: opacity 0.3s;
        }
        .feature-card:hover { border-color: rgba(0,255,136,0.25); transform: translateY(-4px); box-shadow: 0 12px 40px rgba(0,0,0,0.4); }
        .feature-card:hover::before { opacity: 1; }
        .feature-icon {
            width: 52px; height: 52px; border-radius: 12px; margin-bottom: 20px;
            background: linear-gradient(135deg, rgba(0,255,136,0.15), rgba(0,204,255,0.1));
            border: 1px solid rgba(0,255,136,0.2);
            display: flex; align-items: center; justify-content: center;
            font-size: 1.4rem; color: var(--green);
        }
        .feature-title { font-size: 1.1rem; font-weight: 700; margin-bottom: 10px; }
        .feature-desc { color: var(--muted); font-size: 0.9rem; line-height: 1.65; }

        /* ===== HOW IT WORKS ===== */
        #how { background: var(--dark); }
        .steps-grid { display: grid; grid-template-columns: repeat(auto-fill, minmax(240px, 1fr)); gap: 32px; }
        .step-card { text-align: center; padding: 20px; }
        .step-num {
            width: 60px; height: 60px; border-radius: 50%; margin: 0 auto 20px;
            background: linear-gradient(135deg, var(--green), var(--cyan));
            display: flex; align-items: center; justify-content: center;
            font-size: 1.4rem; font-weight: 900; color: #000;
            box-shadow: 0 0 20px rgba(0,255,136,0.3);
        }
        .step-title { font-size: 1.05rem; font-weight: 700; margin-bottom: 10px; }
        .step-desc { color: var(--muted); font-size: 0.88rem; line-height: 1.65; }

        /* ===== PLANS ===== */
        #plans { background: var(--dark2); }
        .plans-grid { display: grid; grid-template-columns: repeat(auto-fill, minmax(270px, 1fr)); gap: 24px; justify-items: center; max-width: 1100px; margin: 0 auto; }
        .plans-grid .plan-card { width: 100%; max-width: 340px; }
        .plan-card {
            background: var(--card); border: 1px solid var(--border); border-radius: 18px;
            padding: 36px 28px; text-align: center; transition: all 0.3s; position: relative; overflow: hidden;
        }
        .plan-card.featured {
            border-color: rgba(0,255,136,0.4);
            background: linear-gradient(135deg, rgba(0,255,136,0.07), rgba(0,204,255,0.04));
            box-shadow: 0 0 40px rgba(0,255,136,0.15);
        }
        .plan-badge {
            position: absolute; top: 16px; right: 16px;
            background: linear-gradient(135deg, var(--green), var(--cyan));
            color: #000; font-size: 0.72rem; font-weight: 800; padding: 4px 10px;
            border-radius: 20px; text-transform: uppercase; letter-spacing: 0.5px;
        }
        .plan-name { font-size: 0.85rem; color: var(--muted); text-transform: uppercase; letter-spacing: 1px; margin-bottom: 12px; font-weight: 600; }
        .plan-price { font-size: 2.8rem; font-weight: 900; letter-spacing: -1px; margin-bottom: 4px; }
        .plan-price span { font-size: 1rem; color: var(--muted); font-weight: 400; }
        .plan-features { list-style: none; margin: 24px 0 32px; text-align: left; }
        .plan-features li {
            display: flex; align-items: center; gap: 10px;
            font-size: 0.9rem; color: var(--muted); padding: 8px 0;
            border-bottom: 1px solid var(--border);
        }
        .plan-features li:last-child { border-bottom: none; }
        .plan-features li i { color: var(--green); font-size: 0.8rem; flex-shrink: 0; }
        .btn-plan {
            display: block; width: 100%; padding: 13px; border-radius: 9px; text-align: center;
            font-weight: 700; font-size: 0.9rem; text-decoration: none; transition: all 0.25s; letter-spacing: 0.3px;
        }
        .btn-plan-primary {
            background: linear-gradient(135deg, var(--green), #00cc6f);
            color: #000; box-shadow: 0 0 20px rgba(0,255,136,0.3);
        }
        .btn-plan-primary:hover { box-shadow: 0 0 35px rgba(0,255,136,0.5); transform: translateY(-2px); }
        .btn-plan-outline { border: 1.5px solid var(--border); color: var(--text); }
        .btn-plan-outline:hover { border-color: var(--green); color: var(--green); }

        /* ===== GALLERY ===== */
        #gallery { background: var(--dark); }
        .gallery-filter {
            padding: 8px 20px; border-radius: 20px; border: 1.5px solid var(--border);
            background: transparent; color: var(--muted); font-size: 0.85rem; font-weight: 600;
            cursor: pointer; transition: all 0.25s; font-family: 'Inter', sans-serif;
        }
        .gallery-filter.active, .gallery-filter:hover {
            background: linear-gradient(135deg, var(--green), #00cc6f);
            color: #000; border-color: transparent;
        }
        .gallery-grid {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(260px, 1fr));
            gap: 16px; border-radius: 16px; overflow: hidden;
        }
        .gallery-item {
            border-radius: 10px; overflow: hidden; position: relative; cursor: pointer;
            transition: opacity 0.4s, transform 0.4s; height: 260px;
        }
        .gallery-item.hidden { opacity: 0; transform: scale(0.95); pointer-events: none; display: none; }
        .gallery-img {
            width: 100%; height: 100%;
            object-fit: cover; transition: transform 0.5s;
        }
        .gallery-item:hover .gallery-img { transform: scale(1.05); }
        .gallery-overlay {
            position: absolute; inset: 0;
            background: linear-gradient(to top, rgba(0,0,0,0.65) 0%, transparent 55%);
        }
        .gallery-label {
            position: absolute; bottom: 14px; left: 14px;
            color: #fff; font-size: 0.85rem; font-weight: 700;
            display: flex; align-items: center; gap: 7px;
            background: rgba(0,0,0,0.35); backdrop-filter: blur(4px);
            padding: 5px 12px; border-radius: 20px;
        }
        /* ===== TESTIMONIALS ===== */
        #testimonials { background: var(--dark2); }
        .testimonials-grid {
            display: grid; grid-template-columns: repeat(auto-fill, minmax(300px, 1fr)); gap: 24px;
            justify-items: center; max-width: 1100px; margin: 0 auto;
        }
        .testimonial-card {
            background: var(--card); border: 1px solid var(--border); border-radius: 16px;
            padding: 36px 28px 28px; position: relative; transition: all 0.3s;
            text-align: center; width: 100%; max-width: 360px;
        }
        .testimonial-card::before {
            content: '\201C'; position: absolute; top: 10px; left: 50%; transform: translateX(-50%);
            font-size: 5rem; line-height: 1; color: rgba(0,255,136,0.08);
            font-family: Georgia, serif; pointer-events: none;
        }
        .testimonial-card:hover { border-color: rgba(0,255,136,0.25); transform: translateY(-4px); }
        .testimonial-quote { font-size: 0.95rem; color: var(--text); line-height: 1.7; margin-bottom: 24px; font-style: italic; position: relative; z-index: 2; }
        .testimonial-author { display: flex; flex-direction: column; align-items: center; gap: 12px; position: relative; z-index: 2; }
        .author-avatar { width: 64px; height: 64px; border-radius: 50%; object-fit: cover; border: 2px solid var(--green); box-shadow: 0 4px 16px rgba(0,255,136,0.25); }
        .author-name { font-size: 0.95rem; font-weight: 700; color: #fff; line-height: 1.2; }
        .author-title { font-size: 0.8rem; color: var(--muted); }

        /* ===== CTA ===== */
        #cta {
            background: linear-gradient(135deg, rgba(0,255,136,0.08) 0%, rgba(0,204,255,0.05) 100%);
            border-top: 1px solid rgba(0,255,136,0.15); border-bottom: 1px solid rgba(0,255,136,0.15);
            text-align: center; padding: 100px 6%;
        }
        .cta-title { font-size: clamp(2rem, 4vw, 3.2rem); font-weight: 900; letter-spacing: -0.8px; margin-bottom: 16px; }
        .cta-sub { color: var(--muted); font-size: 1rem; margin-bottom: 44px; max-width: 480px; margin-left: auto; margin-right: auto; }

        /* ===== FOOTER ===== */
        footer {
            background: var(--dark2); border-top: 1px solid var(--border);
            padding: 60px 6% 30px;
        }
        .footer-grid { display: grid; grid-template-columns: 2fr 1fr 1fr 1fr; gap: 40px; margin-bottom: 50px; }
        .footer-brand p { color: var(--muted); font-size: 0.88rem; line-height: 1.7; margin: 14px 0 20px; max-width: 280px; }
        .socials { display: flex; gap: 12px; }
        .social-icon {
            width: 36px; height: 36px; border-radius: 8px; background: var(--card);
            border: 1px solid var(--border); display: flex; align-items: center; justify-content: center;
            color: var(--muted); font-size: 0.85rem; text-decoration: none; transition: all 0.2s;
        }
        .social-icon:hover { border-color: var(--green); color: var(--green); }
        .footer-col h4 { font-size: 0.85rem; font-weight: 700; text-transform: uppercase; letter-spacing: 0.8px; color: #fff; margin-bottom: 16px; }
        .footer-col a { display: block; color: var(--muted); text-decoration: none; font-size: 0.88rem; margin-bottom: 10px; transition: color 0.2s; }
        .footer-col a:hover { color: var(--green); }
        .footer-bottom { border-top: 1px solid var(--border); padding-top: 24px; display: flex; justify-content: space-between; align-items: center; }
        .footer-bottom p { color: var(--muted); font-size: 0.82rem; }

        /* ===== RESPONSIVE ===== */
        /* Hamburger button */
        .hamburger {
            display: none;
            flex-direction: column;
            justify-content: center;
            align-items: center;
            gap: 5px;
            width: 40px; height: 40px;
            background: rgba(255,255,255,0.06);
            border: 1px solid rgba(255,255,255,0.12);
            border-radius: 8px;
            cursor: pointer;
            z-index: 201;
            flex-shrink: 0;
        }
        .hamburger span {
            display: block; width: 20px; height: 2px;
            background: #fff; border-radius: 2px;
            transition: all 0.3s;
        }
        .hamburger.open span:nth-child(1) { transform: translateY(7px) rotate(45deg); }
        .hamburger.open span:nth-child(2) { opacity: 0; }
        .hamburger.open span:nth-child(3) { transform: translateY(-7px) rotate(-45deg); }

        /* Mobile nav overlay */
        .mobile-nav {
            display: none;
            position: fixed; inset: 0; z-index: 200;
            background: rgba(10,13,18,0.97);
            flex-direction: column;
            align-items: center; justify-content: center;
            gap: 12px;
            backdrop-filter: blur(16px);
        }
        .mobile-nav.open { display: flex; }
        .mobile-nav a {
            color: #e2eaf5; text-decoration: none;
            font-size: 1.4rem; font-weight: 700;
            padding: 12px 40px; border-radius: 12px;
            transition: all 0.2s;
            width: 80%; text-align: center;
        }
        .mobile-nav a:hover { background: rgba(0,255,136,0.08); color: var(--green); }
        .mobile-nav .btn-nav-mobile {
            background: linear-gradient(135deg, var(--green), #00cc6f);
            color: #000 !important; font-weight: 800; margin-top: 8px;
            box-shadow: 0 0 24px rgba(0,255,136,0.3);
        }

        @media (max-width: 900px) {
            .stats-bar { grid-template-columns: repeat(2, 1fr); }
            .footer-grid { grid-template-columns: 1fr 1fr; }
            .gallery-grid { grid-template-columns: 1fr 1fr; grid-template-rows: auto; }
            .gallery-item:first-child { grid-row: auto; }
            nav .nav-links { display: none; }
            .hamburger { display: flex; }
        }
        @media (max-width: 600px) {
            .stats-bar { grid-template-columns: 1fr 1fr; gap: 12px; padding: 30px 5%; }
            .footer-grid { grid-template-columns: 1fr; gap: 32px; }
            .hero-cta { flex-direction: column; align-items: flex-start; width: 100%; }
            .hero-cta .btn-primary, .hero-cta .btn-outline { width: 100%; justify-content: center; text-align: center; }
            .gallery-grid { grid-template-columns: 1fr; }
            .plans-grid { grid-template-columns: 1fr; }
            nav { padding: 14px 5%; }
            .nav-logo span { font-size: 1rem; }
            .hero-title { font-size: clamp(2.2rem, 10vw, 3rem); }
            .hero-subtitle { font-size: 0.95rem; line-height: 1.5; }
            .section-title { font-size: clamp(1.8rem, 8vw, 2.2rem); }
            .footer-bottom { flex-direction: column; gap: 8px; text-align: center; }
        }
        @media (max-width: 400px) {
            .stats-bar { grid-template-columns: 1fr; }
            .footer-grid { grid-template-columns: 1fr; }
            .hero { padding: 100px 5% 60px; }
        }
    </style>
</head>
<body>

<!-- NAVBAR -->
<nav id="navbar">
    <a href="javascript:void(0)" class="nav-logo">
        <div class="icon"><i class="fas fa-dumbbell"></i></div>
        <span>Smart Gym</span>
    </a>
    <div class="nav-links">
        <a href="#features">Features</a>
        <a href="#how">How It Works</a>
        <a href="#plans">Pricing</a>
        <a href="javascript:void(0)">Gallery</a>
        <a href="<?php echo rtrim(BASE_URL, '/'); ?>/login.php" class="btn-nav"><i class="fas fa-sign-in-alt"></i> Member Login</a>
        <button class="theme-toggle" id="indexThemeToggle" aria-label="Toggle Theme" style="background:rgba(255,255,255,0.06);border:1px solid rgba(255,255,255,0.12);color:#fff;width:38px;height:38px;border-radius:8px;cursor:pointer;display:flex;align-items:center;justify-content:center;transition:all 0.2s;margin-left:10px;">
            <i class="fas fa-moon" id="indexThemeIcon"></i>
        </button>
    </div>
    <button class="hamburger" id="hamburger" aria-label="Menu">
        <span></span><span></span><span></span>
    </button>
</nav>

<!-- Mobile Nav Overlay -->
<div class="mobile-nav" id="mobileNav">
    <button class="theme-toggle" id="indexThemeToggleMobile" aria-label="Toggle Theme" style="background:rgba(255,255,255,0.06);border:1px solid rgba(255,255,255,0.12);color:#fff;width:38px;height:38px;border-radius:8px;cursor:pointer;display:flex;align-items:center;justify-content:center;transition:all 0.2s;position:absolute;top:20px;right:20px;">
        <i class="fas fa-moon" id="indexThemeIconMobile"></i>
    </button>
    <a href="#features" onclick="closeMobileNav()">Features</a>
    <a href="#how" onclick="closeMobileNav()">How It Works</a>
    <a href="#plans" onclick="closeMobileNav()">Pricing</a>
    <a href="#gallery" onclick="closeMobileNav()">Gallery</a>
    <a href="<?php echo rtrim(BASE_URL, '/'); ?>/login.php" class="btn-nav-mobile"><i class="fas fa-sign-in-alt"></i> Member Login</a>
</div>

<!-- HERO -->
<section class="hero" id="home">
    <div class="hero-bg"></div>
    <div class="hero-overlay"></div>
    <div class="particles" id="particles"></div>
    <div class="hero-content">
        <div class="hero-badge"><i class="fas fa-bolt"></i> Premium Fitness Management</div>
        <h1 class="hero-title">
            Transform Your<br>
            Body. <span class="accent">Redefine</span><br>
            Your Limits.
        </h1>
        <p class="hero-subtitle">
            Smart Gym gives you personalized workout plans, expert diet tracking, 
            real-time progress analytics, and 24/7 access to your fitness journey — all in one place.
        </p>
        <div class="hero-cta">
            <a href="<?php echo rtrim(BASE_URL, '/'); ?>/login.php" class="btn-primary">
                <i class="fas fa-rocket"></i> Get Started Now
            </a>
            <a href="#features" class="btn-outline">
                <i class="fas fa-play-circle"></i> Learn More
            </a>
        </div>
    </div>
</section>

<!-- STATS BAR -->
<div class="stats-bar">
    <div class="stat-item">
        <div class="stat-num counter" data-target="500" data-suffix="+">0+</div>
        <div class="stat-label">Active Members</div>
    </div>
    <div class="stat-item">
        <div class="stat-num counter" data-target="50" data-suffix="+">0+</div>
        <div class="stat-label">Expert Trainers</div>
    </div>
    <div class="stat-item">
        <div class="stat-num counter" data-target="1200" data-suffix="+">0+</div>
        <div class="stat-label">Workouts Completed</div>
    </div>
    <div class="stat-item">
        <div class="stat-num counter" data-target="98" data-suffix="%">0%</div>
        <div class="stat-label">Member Satisfaction</div>
    </div>
</div>

<!-- FEATURES -->
<section id="features">
    <div class="section-header">
        <div class="section-badge"><i class="fas fa-star"></i> Features</div>
        <h2 class="section-title">Everything You Need<br>to Reach Your Goals</h2>
        <p class="section-subtitle">From personalized training to nutrition tracking — Smart Gym has all the tools to power your transformation.</p>
    </div>
    <div class="features-grid">
        <div class="feature-card">
            <div class="feature-icon"><i class="fas fa-dumbbell"></i></div>
            <div class="feature-title">Personalized Workouts</div>
            <div class="feature-desc">Custom workout plans assigned by your trainer with exercise-by-exercise tracking and daily progress bars.</div>
        </div>
        <div class="feature-card">
            <div class="feature-icon"><i class="fas fa-apple-alt"></i></div>
            <div class="feature-title">Diet & Nutrition Plans</div>
            <div class="feature-desc">Trainer-assigned meal plans with calorie targets and daily meal check-off tracking. Know exactly what to eat.</div>
        </div>
        <div class="feature-card">
            <div class="feature-icon"><i class="fas fa-chart-line"></i></div>
            <div class="feature-title">Progress Analytics</div>
            <div class="feature-desc">Track weight, body measurements, and fitness milestones over time with beautiful progress visualizations.</div>
        </div>
        <div class="feature-card">
            <div class="feature-icon"><i class="fas fa-fingerprint"></i></div>
            <div class="feature-title">Smart Attendance</div>
            <div class="feature-desc">Seamless check-in and check-out tracking. View your gym attendance history and streak anytime.</div>
        </div>
        <div class="feature-card">
            <div class="feature-icon"><i class="fas fa-credit-card"></i></div>
            <div class="feature-title">Payment Management</div>
            <div class="feature-desc">Digital receipts, membership renewals, and payment history — all in one organized dashboard.</div>
        </div>
        <div class="feature-card">
            <div class="feature-icon"><i class="fas fa-user-shield"></i></div>
            <div class="feature-title">Admin Control Panel</div>
            <div class="feature-desc">Full admin dashboard to manage members, assign plans, track completion, and monitor payments effortlessly.</div>
        </div>
    </div>
</section>

<!-- HOW IT WORKS -->
<section id="how">
    <div class="section-header">
        <div class="section-badge"><i class="fas fa-route"></i> Process</div>
        <h2 class="section-title">How Smart Gym<br>Works for You</h2>
        <p class="section-subtitle">Simple, powerful, and designed to keep you on track every single day.</p>
    </div>
    <div class="steps-grid">
        <div class="step-card">
            <div class="step-num">1</div>
            <div class="step-title">Join & Get Registered</div>
            <div class="step-desc">Sign up and get added by your gym admin. Your profile is set up with your personal details and goals.</div>
        </div>
        <div class="step-card">
            <div class="step-num">2</div>
            <div class="step-title">Get Your Plan Assigned</div>
            <div class="step-desc">Your trainer assigns a custom workout and diet plan tailored specifically to your fitness goals.</div>
        </div>
        <div class="step-card">
            <div class="step-num">3</div>
            <div class="step-title">Train & Track Daily</div>
            <div class="step-desc">Check in, mark exercises done, log your meals, and watch your progress bar fill up every day.</div>
        </div>
        <div class="step-card">
            <div class="step-num">4</div>
            <div class="step-title">Achieve Your Goals</div>
            <div class="step-desc">Review your analytics, celebrate milestones, and keep pushing forward with your trainer's guidance.</div>
        </div>
    </div>
</section>

<!-- PLANS / PRICING -->
<section id="plans" style="background:var(--dark2);">
    <div class="section-header" style="text-align:center;">
        <div class="section-badge" style="margin:0 auto 16px;"><i class="fas fa-crown"></i> Membership Plans</div>
        <h2 class="section-title">Choose Your <span style="color:var(--green)">Perfect Plan</span></h2>
        <p class="section-subtitle" style="margin:0 auto;">Flexible memberships designed to fit every goal and budget. All plans include full platform access.</p>
    </div>
    <div class="plans-grid">
        <!-- BASIC -->
        <div class="plan-card">
            <div class="plan-name"><i class="fas fa-medal" style="color:#cd7f32;"></i> Basic</div>
            <div class="plan-price" style="color:var(--text);">&#8377;1,500 <span>/ month</span></div>
            <ul class="plan-features">
                <li><i class="fas fa-check-circle"></i> Full platform access</li>
                <li><i class="fas fa-check-circle"></i> Personalized workout plan</li>
                <li><i class="fas fa-check-circle"></i> Diet &amp; nutrition tracking</li>
                <li><i class="fas fa-check-circle"></i> Attendance management</li>
                <li><i class="fas fa-check-circle"></i> Progress analytics</li>
                <li><i class="fas fa-times-circle" style="color:var(--muted);"></i> <span style="color:var(--muted);">Priority trainer support</span></li>
                <li><i class="fas fa-times-circle" style="color:var(--muted);"></i> <span style="color:var(--muted);">Group classes access</span></li>
            </ul>
            <a href="<?php echo rtrim(BASE_URL, '/'); ?>/login.php?tab=signup&plan=Basic" class="btn-plan btn-plan-outline">Get Basic Plan</a>
        </div>
        <!-- PREMIUM -->
        <div class="plan-card featured">
            <div class="plan-badge">Most Popular</div>
            <div class="plan-name"><i class="fas fa-medal" style="color:#c0c0c0;"></i> Premium</div>
            <div class="plan-price" style="background:linear-gradient(135deg,var(--green),var(--cyan));-webkit-background-clip:text;-webkit-text-fill-color:transparent;background-clip:text;">&#8377;3,000 <span style="-webkit-text-fill-color:var(--muted);color:var(--muted);">/ month</span></div>
            <ul class="plan-features">
                <li><i class="fas fa-check-circle"></i> Everything in Basic</li>
                <li><i class="fas fa-check-circle"></i> Priority trainer support</li>
                <li><i class="fas fa-check-circle"></i> Group classes access</li>
                <li><i class="fas fa-check-circle"></i> Body composition analysis</li>
                <li><i class="fas fa-check-circle"></i> Monthly progress review</li>
                <li><i class="fas fa-check-circle"></i> Supplement guidance</li>
                <li><i class="fas fa-times-circle" style="color:var(--muted);"></i> <span style="color:var(--muted);">Dedicated personal trainer</span></li>
            </ul>
            <a href="<?php echo rtrim(BASE_URL, '/'); ?>/login.php?tab=signup&plan=Premium" class="btn-plan btn-plan-primary">Get Premium Plan</a>
        </div>
        <!-- ELITE -->
        <div class="plan-card">
            <div class="plan-name"><i class="fas fa-medal" style="color:#ffd700;"></i> Elite</div>
            <div class="plan-price" style="color:var(--text);">&#8377;5,000 <span>/ month</span></div>
            <ul class="plan-features">
                <li><i class="fas fa-check-circle"></i> Everything in Premium</li>
                <li><i class="fas fa-check-circle"></i> Dedicated personal trainer</li>
                <li><i class="fas fa-check-circle"></i> Custom meal prep plans</li>
                <li><i class="fas fa-check-circle"></i> Unlimited group classes</li>
                <li><i class="fas fa-check-circle"></i> Recovery zone access</li>
                <li><i class="fas fa-check-circle"></i> Priority support 24/7</li>
                <li><i class="fas fa-check-circle"></i> Sauna &amp; spa access</li>
            </ul>
            <a href="<?php echo rtrim(BASE_URL, '/'); ?>/login.php?tab=signup&plan=Elite" class="btn-plan btn-plan-outline" style="border-color:rgba(255,215,0,0.4);color:#ffd700;">Get Elite Plan</a>
        </div>
    </div>
    <p style="text-align:center;margin-top:32px;color:var(--muted);font-size:0.85rem;"><i class="fas fa-info-circle"></i> A pending payment will be created on sign-up. Pay online or at the gym counter.</p>
</section>

<!-- GALLERY -->
<section id="gallery">
    <div class="section-header">
        <div class="section-badge"><i class="fas fa-images"></i> Gallery</div>
        <h2 class="section-title">Our World-Class<br>Facilities</h2>
        <p class="section-subtitle">State-of-the-art equipment and a premium environment designed for peak performance.</p>
    </div>
    <!-- Gallery Filter Tabs -->
    <div style="display:flex;gap:10px;flex-wrap:wrap;margin-bottom:32px;">
        <button class="gallery-filter active" onclick="filterGallery('all',this)">All Areas</button>
        <button class="gallery-filter" onclick="filterGallery('weights',this)">Free Weights</button>
        <button class="gallery-filter" onclick="filterGallery('cardio',this)">Cardio</button>
        <button class="gallery-filter" onclick="filterGallery('classes',this)">Group Classes</button>
        <button class="gallery-filter" onclick="filterGallery('training',this)">Personal Training</button>
    </div>
    <div class="gallery-grid" id="galleryGrid">
        <div class="gallery-item" data-cat="weights">
            <img src="<?php echo rtrim(BASE_URL, '/'); ?>/assets/gym_main_floor.png" alt="Gym main floor" class="gallery-img">
            <div class="gallery-overlay"></div>
            <div class="gallery-label"><i class="fas fa-dumbbell"></i> Main Floor</div>
        </div>
        <div class="gallery-item" data-cat="weights">
            <img src="<?php echo rtrim(BASE_URL, '/'); ?>/assets/gym_weight_room.png" alt="Weight Room" class="gallery-img">
            <div class="gallery-overlay"></div>
            <div class="gallery-label"><i class="fas fa-weight-hanging"></i> Weight Room</div>
        </div>
        <div class="gallery-item" data-cat="weights">
            <img src="<?php echo rtrim(BASE_URL, '/'); ?>/assets/gym_crossfit.png" alt="CrossFit Zone" class="gallery-img">
            <div class="gallery-overlay"></div>
            <div class="gallery-label"><i class="fas fa-fire-alt"></i> CrossFit Area</div>
        </div>
        <div class="gallery-item" data-cat="classes">
            <img src="<?php echo rtrim(BASE_URL, '/'); ?>/assets/gym_group_class.png" alt="Group Classes" class="gallery-img">
            <div class="gallery-overlay"></div>
            <div class="gallery-label"><i class="fas fa-users"></i> Interval Classes</div>
        </div>
        <div class="gallery-item" data-cat="classes">
            <img src="<?php echo rtrim(BASE_URL, '/'); ?>/assets/gym_yoga.png" alt="Yoga Studio" class="gallery-img">
            <div class="gallery-overlay"></div>
            <div class="gallery-label"><i class="fas fa-spa"></i> Zen Studio</div>
        </div>
        <div class="gallery-item" data-cat="training">
            <img src="<?php echo rtrim(BASE_URL, '/'); ?>/assets/gym_trainer.png" alt="Personal Training" class="gallery-img">
            <div class="gallery-overlay"></div>
            <div class="gallery-label"><i class="fas fa-user-check"></i> Coaching</div>
        </div>
        <div class="gallery-item" data-cat="cardio">
            <img src="<?php echo rtrim(BASE_URL, '/'); ?>/assets/gym_cardio_machines.png" alt="Cardio Machines" class="gallery-img">
            <div class="gallery-overlay"></div>
            <div class="gallery-label"><i class="fas fa-running"></i> Cardio Deck</div>
        </div>
        <div class="gallery-item" data-cat="all" style="background:var(--card);display:flex;align-items:center;justify-content:center;border:1px solid rgba(255,179,71,0.25);">
            <img src="<?php echo rtrim(BASE_URL, '/'); ?>/assets/gym_sauna.png" alt="Sauna & Recovery" class="gallery-img" style="opacity:0.8; mix-blend-mode:luminosity;">
            <div class="gallery-overlay" style="background:linear-gradient(to top, rgba(0,0,0,0.85) 0%, rgba(0,0,0,0.4) 100%);"></div>
            <div style="position:absolute; text-align:center; padding:24px; z-index:2;">
                <i class="fas fa-hot-tub" style="font-size:3.5rem;color:#ffb347;margin-bottom:14px;display:block;"></i>
                <div style="font-weight:800;font-size:1.15rem;margin-bottom:6px;color:#fff;">Recovery Spa</div>
                <div style="color:var(--muted);font-size:0.85rem;">Saunas &amp; Cold Plunges</div>
            </div>
        </div>
    </div>
</section>

<!-- TESTIMONIALS -->
<section id="testimonials" style="background:var(--dark2);">
    <div class="section-header" style="text-align:center;">
        <div class="section-badge" style="margin:0 auto 16px;"><i class="fas fa-quote-left"></i> Testimonials</div>
        <h2 class="section-title">What Our Members<br>Are Saying</h2>
        <p class="section-subtitle" style="margin:0 auto;">Hear directly from the people whose lives we've transformed.</p>
    </div>
    <div class="testimonials-grid">
        <div class="testimonial-card">
            <div class="testimonial-quote">"Smart Gym changed my life! The personalized plans and tracking kept me motivated. I've never felt better."</div>
            <div class="testimonial-author">
                <img src="<?php echo rtrim(BASE_URL, '/'); ?>/assets/avatar_john.png" alt="John Doe" class="author-avatar">
                <div class="author-info">
                    <div class="author-name">John Doe</div>
                    <div class="author-title">Fitness Enthusiast</div>
                </div>
            </div>
        </div>
        <div class="testimonial-card">
            <div class="testimonial-quote">"As a busy professional, Smart Gym's flexible plans and easy-to-use app made fitness achievable. Highly recommend!"</div>
            <div class="testimonial-author">
                <img src="<?php echo rtrim(BASE_URL, '/'); ?>/assets/avatar_jane.png" alt="Jane Smith" class="author-avatar">
                <div class="author-info">
                    <div class="author-name">Jane Smith</div>
                    <div class="author-title">Marketing Manager</div>
                </div>
            </div>
        </div>
        <div class="testimonial-card">
            <div class="testimonial-quote">"The trainers are incredible, and the community is so supportive. Smart Gym is more than a gym, it's a family."</div>
            <div class="testimonial-author">
                <img src="<?php echo rtrim(BASE_URL, '/'); ?>/assets/avatar_mike.png" alt="Mike Brown" class="author-avatar">
                <div class="author-info">
                    <div class="author-name">Mike Brown</div>
                    <div class="author-title">Small Business Owner</div>
                </div>
            </div>
        </div>
    </div>
</section>

<!-- CTA -->
<section id="cta">
    <div class="section-badge"><i class="fas fa-fire"></i> Start Today</div>
    <h2 class="cta-title">Ready to Start Your<br><span style="color:var(--green)">Fitness Journey?</span></h2>
    <p class="cta-sub">Log into your Smart Gym account and access your personalized workout plan, diet tracking, and progress analytics.</p>
    <div style="display:flex; gap:16px; justify-content:center; flex-wrap:wrap;">
        <a href="<?php echo rtrim(BASE_URL, '/'); ?>/login.php" class="btn-primary" style="font-size:1.05rem; padding:16px 40px;">
            <i class="fas fa-sign-in-alt"></i> Login to Smart Gym
        </a>
        <a href="#features" class="btn-outline" style="font-size:1rem; padding:15px 30px;">
            <i class="fas fa-info-circle"></i> Explore Features
        </a>
    </div>
</section>

<!-- FOOTER -->
<footer>
    <div class="footer-grid">
        <div class="footer-brand">
            <a href="javascript:void(0)" class="nav-logo" style="margin-bottom:0;">
                <div class="icon"><i class="fas fa-dumbbell"></i></div>
                <span>Smart Gym</span>
            </a>
            <p>Premium fitness management system designed to help you achieve your goals with personalized plans and expert tracking.</p>
            <div class="socials">
                <a href="javascript:void(0)" class="social-icon"><i class="fab fa-instagram"></i></a>
                <a href="javascript:void(0)" class="social-icon"><i class="fab fa-facebook"></i></a>
                <a href="javascript:void(0)" class="social-icon"><i class="fab fa-youtube"></i></a>
                <a href="javascript:void(0)" class="social-icon"><i class="fab fa-twitter"></i></a>
            </div>
        </div>
        <div class="footer-col">
            <h4>Quick Links</h4>
            <a href="#features">Features</a>
            <a href="#how">How It Works</a>
            <a href="#plans">Membership</a>
        </div>
        <div class="footer-col">
            <h4>Services</h4>
            <a href="javascript:void(0)">Personal Training</a>
            <a href="javascript:void(0)">Diet Planning</a>
            <a href="javascript:void(0)">Group Classes</a>
            <a href="javascript:void(0)">Body Analysis</a>
        </div>
        <div class="footer-col">
            <h4>Contact</h4>
            <a href="javascript:void(0)"><i class="fas fa-map-marker-alt" style="width:16px;"></i> 123 Fitness St, City</a>
            <a href="javascript:void(0)"><i class="fas fa-phone" style="width:16px;"></i> +91 98765 43210</a>
            <a href="javascript:void(0)"><i class="fas fa-envelope" style="width:16px;"></i> info@smartgym.com</a>
            <a href="javascript:void(0)"><i class="fas fa-clock" style="width:16px;"></i> Mon–Sun 5AM–11PM</a>
        </div>
    </div>
    <div class="footer-bottom">
        <p>&copy; 2026 Smart Gym Management System. All rights reserved.</p>
        <p>Built with <i class="fas fa-heart" style="color:#ff4757;"></i> for fitness</p>
    </div>
</footer>

<script>
// Theme Toggle Logic
const savedTheme = localStorage.getItem('smartGymTheme') || 'dark';
const themeToggles = [
    { btn: document.getElementById('indexThemeToggle'), icon: document.getElementById('indexThemeIcon') },
    { btn: document.getElementById('indexThemeToggleMobile'), icon: document.getElementById('indexThemeIconMobile') }
];

if (savedTheme === 'light') {
    document.documentElement.classList.add('light-theme');
    themeToggles.forEach(t => { if (t.icon) t.icon.className = 'fas fa-sun'; });
}

themeToggles.forEach(t => {
    if (t.btn && t.icon) {
        t.btn.addEventListener('click', () => {
            const isNowLight = document.documentElement.classList.toggle('light-theme');
            themeToggles.forEach(t2 => { if (t2.icon) t2.icon.className = isNowLight ? 'fas fa-sun' : 'fas fa-moon'; });
            localStorage.setItem('smartGymTheme', isNowLight ? 'light' : 'dark');
            document.cookie = "sg_theme=" + (isNowLight ? 'light' : 'dark') + "; path=/; max-age=31536000";
        });
    }
});

// Mobile nav toggle
const hamburger = document.getElementById('hamburger');
const mobileNav = document.getElementById('mobileNav');
function closeMobileNav() {
    hamburger.classList.remove('open');
    mobileNav.classList.remove('open');
    document.body.style.overflow = '';
}
hamburger.addEventListener('click', function() {
    const isOpen = mobileNav.classList.contains('open');
    if (isOpen) { closeMobileNav(); }
    else {
        hamburger.classList.add('open');
        mobileNav.classList.add('open');
        document.body.style.overflow = 'hidden';
    }
});

// Animated particles in hero
(function() {
    const container = document.getElementById('particles');
    for (let i = 0; i < 30; i++) {
        const p = document.createElement('div');
        p.className = 'particle';
        p.style.left = Math.random() * 100 + '%';
        p.style.bottom = '-10px';
        p.style.animationDuration = (6 + Math.random() * 10) + 's';
        p.style.animationDelay = (Math.random() * 8) + 's';
        p.style.width = p.style.height = (2 + Math.random() * 3) + 'px';
        p.style.opacity = '0';
        container.appendChild(p);
    }
})();

// Navbar scroll effect
window.addEventListener('scroll', () => {
    const nav = document.getElementById('navbar');
    nav.style.background = window.scrollY > 60
        ? 'rgba(10,13,18,0.97)'
        : 'rgba(10,13,18,0.8)';
});

// Gallery filter
function filterGallery(cat, btn) {
    // Update active button
    document.querySelectorAll('.gallery-filter').forEach(b => b.classList.remove('active'));
    btn.classList.add('active');
    // Show/hide items
    document.querySelectorAll('.gallery-item').forEach(item => {
        const itemCat = item.getAttribute('data-cat');
        if (cat === 'all' || itemCat === cat) {
            item.classList.remove('hidden');
        } else {
            item.classList.add('hidden');
        }
    });
}

// Intersection observer for counter animation
const counters = document.querySelectorAll('.stat-num.counter');
const observer = new IntersectionObserver(entries => {
    entries.forEach(entry => {
        if (entry.isIntersecting) {
            const target = entry.target;
            target.style.opacity = '1';
            target.style.transform = 'translateY(0)';
            
            const targetValue = parseInt(target.getAttribute('data-target'));
            const suffix = target.getAttribute('data-suffix');
            const duration = 2000; // 2 seconds animation
            let startTime = null;
            
            function updateCounter(currentTime) {
                if (!startTime) startTime = currentTime;
                const elapsedTime = currentTime - startTime;
                
                if (elapsedTime < duration) {
                    // easeOutQuart curve
                    const progress = elapsedTime / duration;
                    const easeProgress = 1 - Math.pow(1 - progress, 4);
                    const currentVal = Math.floor(easeProgress * targetValue);
                    target.innerText = currentVal + suffix;
                    requestAnimationFrame(updateCounter);
                } else {
                    target.innerText = targetValue + suffix;
                }
            }
            
            requestAnimationFrame(updateCounter);
            observer.unobserve(target);
        }
    });
}, { threshold: 0.3 });
counters.forEach(c => {
    c.style.opacity = '0';
    c.style.transform = 'translateY(20px)';
    c.style.transition = 'all 0.6s ease';
    observer.observe(c);
});

// Scroll reveal for cards
const revealObserver = new IntersectionObserver(entries => {
    entries.forEach((entry, i) => {
        if (entry.isIntersecting) {
            setTimeout(() => {
                entry.target.style.opacity = '1';
                entry.target.style.transform = 'translateY(0)';
            }, entry.target.dataset.delay || 0);
            revealObserver.unobserve(entry.target);
        }
    });
}, { threshold: 0.1 });
document.querySelectorAll('.feature-card, .plan-card, .testimonial-card, .step-card').forEach((card, i) => {
    card.style.opacity = '0';
    card.style.transform = 'translateY(28px)';
    card.style.transition = 'all 0.55s ease';
    card.dataset.delay = i * 80;
    revealObserver.observe(card);
});
</script>
</body>
</html>
