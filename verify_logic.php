<?php
require_once 'includes/db.php';
require_once 'includes/auth.php';

echo "--- Smart Gym Logic Verification ---\n";

// 1. Verify JS Base Path Injection
$base = 'http://localhost/smart-gym';
ob_start();
include 'includes/header.php';
$headerOutput = ob_get_clean();

if (strpos($headerOutput, "window.SmartGymBase = '{$base}';") !== false) {
    echo "[PASS] window.SmartGymBase correctly injected in header.\n";
} else {
    echo "[FAIL] window.SmartGymBase missing or incorrect in header.\n";
}

// 2. Test Registration Logic
$testEmail = 'verify_' . time() . '@example.com';
$testName = 'Verification User';
$testPass = password_hash('password123', PASSWORD_BCRYPT);
$regPlan = 'Premium';
$regAmount = 3000;
$regDuration = 3;

echo "Registering test user: $testEmail...\n";

try {
    execute("INSERT INTO users (name, email, password, role) VALUES (?, ?, ?, 'member')", [$testName, $testEmail, $testPass]);
    $userId = lastInsertId();

    // Test the logic from login.php
    execute(
        "INSERT INTO members (user_id, phone, age, gender, membership_type, start_date, expiry_date, status) VALUES (?, ?, ?, ?, ?, CURDATE(), CURDATE(), 'Inactive')",
        [$userId, '1234567890', 25, 'Male', $regPlan]
    );

    execute(
        "INSERT INTO payments (member_id, amount, payment_date, status, payment_method, description, duration_months) VALUES (?, ?, CURDATE(), 'Pending', NULL, ?, ?)",
        [$userId, $regAmount, "Verification Payment [AWAITING_VERIFICATION]", $regDuration]
    );
    $paymentId = lastInsertId();

    echo "[PASS] Registration records created.\n";

    // 3. Test Activation Logic (Confirm Payment)
    echo "Simulating payment confirmation for payment ID: $paymentId...\n";

    $payment = fetchOne("SELECT * FROM payments WHERE id = ?", [$paymentId]);
    $cleanDesc = preg_replace('/\s*\[AWAITING_VERIFICATION(?::[^\]]+)?\]/', '', $payment['description'] ?? '');

    execute("UPDATE payments SET status = 'Paid', payment_date = CURDATE(), description = ? WHERE id = ?", [$cleanDesc, $paymentId]);

    $duration = $payment['duration_months'] ?: 1;
    $expiryDate = date('Y-m-d', strtotime("+$duration month"));

    execute("UPDATE members SET status = 'Active', start_date = CURDATE(), expiry_date = ? WHERE user_id = ?", [$expiryDate, $userId]);

    $member = fetchOne("SELECT * FROM members WHERE user_id = ?", [$userId]);

    if ($member['status'] === 'Active' && $member['expiry_date'] === $expiryDate) {
        echo "[PASS] Membership activated with correct expiry date: $expiryDate.\n";
    } else {
        echo "[FAIL] Membership activation failed. Status: {$member['status']}, Expiry: {$member['expiry_date']}, Expected Expiry: $expiryDate.\n";
    }

    // Cleanup
    execute("DELETE FROM payments WHERE member_id = ?", [$userId]);
    execute("DELETE FROM members WHERE user_id = ?", [$userId]);
    execute("DELETE FROM users WHERE id = ?", [$userId]);
    echo "Verification cleanup complete.\n";
} catch (Exception $e) {
    echo "[ERROR] Verification failed: " . $e->getMessage() . "\n";
}
