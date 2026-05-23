<?php
// ============================================================
// TEMPORARY DATABASE SEEDER — DELETE AFTER USE
// Visit: https://iplmatch.blog/seed.php
// ============================================================
require_once 'includes/db.php';

$log = [];
$errors = [];

// Hash for password "member123" (bcrypt)
$hash = '$2y$10$3bWP6bQjKF1NqrCZJVLuOOt7ZNRNl7pf5KZgPR5V8XJqvMb5uJrS2';

// ---- 1. Ensure admin exists ----
$admin = fetchOne("SELECT id FROM users WHERE email = 'admin@smartgym.com'");
if (!$admin) {
    execute("INSERT INTO users (name, email, password, role) VALUES (?, ?, ?, 'admin')",
        ['Admin User', 'admin@smartgym.com', $hash]);
    $log[] = "✅ Admin user created (admin@smartgym.com / admin123)";
} else {
    $log[] = "ℹ️ Admin already exists (id={$admin['id']})";
}

// ---- 2. Sample members ----
$members = [
    ['John Doe',         'john@gmail.com',            'Male',   28, '9876543210', 'Premium', '2025-09-01', '2026-09-01'],
    ['Jane Smith',       'jane@gmail.com',             'Female', 25, '9876543211', 'Elite',   '2025-10-01', '2026-10-01'],
    ['Mike Johnson',     'mike@gmail.com',             'Male',   35, '9876543212', 'Basic',   '2025-11-01', '2026-05-01'],
    ['Rajesh Kumar',     'rajesh.kumar@gmail.com',     'Male',   28, '9876543213', 'Premium', '2025-08-01', '2026-08-01'],
    ['Priya Singh',      'priya.singh@gmail.com',      'Female', 26, '9876543214', 'Elite',   '2025-09-15', '2026-09-15'],
    ['Amit Patel',       'amit.patel@gmail.com',       'Male',   32, '9876543215', 'Basic',   '2025-10-20', '2026-04-20'],
    ['Neha Gupta',       'neha.gupta@gmail.com',       'Female', 24, '9876543216', 'Premium', '2025-11-01', '2026-11-01'],
    ['Sanjay Sharma',    'sanjay.sharma@gmail.com',    'Male',   35, '9876543217', 'Elite',   '2025-07-10', '2027-07-10'],
    ['Anjali Verma',     'anjali.verma@gmail.com',     'Female', 29, '9876543218', 'Basic',   '2025-12-01', '2026-06-01'],
    ['Vikram Singh',     'vikram.singh@gmail.com',     'Male',   31, '9876543219', 'Premium', '2025-09-05', '2026-09-05'],
    ['Sakshi Reddy',     'sakshi.reddy@gmail.com',     'Female', 27, '9876543220', 'Elite',   '2025-10-10', '2026-10-10'],
    ['Rohit Yadav',      'rohit.yadav@gmail.com',      'Male',   33, '9876543221', 'Basic',   '2025-11-15', '2026-05-15'],
    ['Divya Nair',       'divya.nair@gmail.com',       'Female', 25, '9876543222', 'Premium', '2025-12-20', '2026-12-20'],
    ['Arjun Kapoor',     'arjun.kapoor@gmail.com',     'Male',   38, '9876543223', 'Elite',   '2025-08-25', '2026-08-25'],
    ['Pooja Bhat',       'pooja.bhat@gmail.com',       'Female', 30, '9876543224', 'Basic',   '2025-09-30', '2026-03-30'],
];

$planPrices = ['Basic' => 1500, 'Premium' => 3000, 'Elite' => 5000];
$inserted = 0;
$skipped  = 0;

foreach ($members as $m) {
    [$name, $email, $gender, $age, $phone, $plan, $start, $expiry] = $m;

    // Check if user already exists
    $existing = fetchOne("SELECT id FROM users WHERE email = ?", [$email]);
    if ($existing) {
        $skipped++;
        continue;
    }

    // Insert user
    execute("INSERT INTO users (name, email, password, role) VALUES (?, ?, ?, 'member')",
        [$name, $email, $hash]);
    $userId = lastInsertId();

    // Insert member record
    execute(
        "INSERT INTO members (user_id, age, gender, phone, membership_type, start_date, expiry_date, status)
         VALUES (?, ?, ?, ?, ?, ?, ?, 'Active')",
        [$userId, $age, $gender, $phone, $plan, $start, $expiry]
    );

    // Insert payment record (member_id = users.id per app logic)
    execute(
        "INSERT INTO payments (member_id, amount, payment_date, status, payment_method, description)
         VALUES (?, ?, ?, 'Paid', 'Cash', ?)",
        [$userId, $planPrices[$plan], $start, "Initial membership - $plan Plan"]
    );

    $inserted++;
}

$log[] = "✅ Members inserted: $inserted | Skipped (already exist): $skipped";

// ---- Done ----
?>
<!DOCTYPE html>
<html>
<head>
    <title>DB Seeder</title>
    <style>
        body { font-family: monospace; background: #0f1419; color: #10b981; padding: 30px; }
        h2 { color: #fff; }
        .entry { padding: 6px 0; border-bottom: 1px solid #1e293b; }
        .warn { color: #f59e0b; }
        a { color: #00ff88; }
    </style>
</head>
<body>
    <h2>🌱 Smart Gym — Database Seeder</h2>
    <?php foreach ($log as $l): ?>
    <div class="entry"><?= htmlspecialchars($l) ?></div>
    <?php endforeach; ?>
    <?php if ($errors): ?>
    <div class="warn"><br><strong>Errors:</strong></div>
    <?php foreach ($errors as $e): ?>
    <div class="entry warn"><?= htmlspecialchars($e) ?></div>
    <?php endforeach; ?>
    <?php endif; ?>
    <br>
    <p>✅ Done! <a href="admin/manage_members.php">Go to Manage Members →</a></p>
    <p class="warn">⚠️ DELETE this file from your server after use!</p>
</body>
</html>
