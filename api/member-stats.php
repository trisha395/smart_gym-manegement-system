<?php
// API endpoint for member dashboard stats - returns JSON data for real-time updates

require_once '../includes/db.php';
require_once '../includes/auth.php';

header('Content-Type: application/json');

if (!isLoggedIn() || $_SESSION['role'] !== 'member') {
    http_response_code(401);
    echo json_encode(['error' => 'Unauthorized']);
    exit();
}

try {
    $memberIdResult = fetchOne("SELECT id FROM members WHERE user_id = ?", [$_SESSION['user_id']]);
    $memberId = $memberIdResult ? $memberIdResult['id'] : 0;

    if (!$memberId) {
        throw new Exception('Member not found');
    }

    $member = fetchOne("SELECT m.*, u.name, u.email FROM members m JOIN users u ON m.user_id = u.id WHERE m.id = ?", [$memberId]);

    // Use user_id directly as member_id for attendance table
    $attendanceUserId = $_SESSION['user_id'];

    // Get membership status
    $today = date('Y-m-d');
    $daysLeft = strtotime($member['expiry_date']) > time() ? ceil((strtotime($member['expiry_date']) - time()) / (60 * 60 * 24)) : 0;
    $membershipStatus = $member['expiry_date'] < $today ? 'Expired' : ($daysLeft <= 7 ? 'Expiring Soon' : 'Active');

    // Get attendance this month
    $attendanceResult = fetchOne("SELECT COUNT(*) as count FROM attendance WHERE member_id = ? AND MONTH(check_in_date) = MONTH(NOW()) AND YEAR(check_in_date) = YEAR(NOW())", [$attendanceUserId]);
    $attendanceThisMonth = $attendanceResult ? $attendanceResult['count'] : 0;

    // Get latest weight record — progress.member_id = users.id
    $progress = fetchOne("SELECT * FROM progress WHERE member_id = ? ORDER BY date DESC LIMIT 1", [$_SESSION['user_id']]);

    // Calculate BMI if weight exists
    $bmi = null;
    if ($progress && $progress['weight']) {
        // Use height from session if available, otherwise default to 170cm
        $height = isset($_SESSION['member_height']) ? floatval($_SESSION['member_height']) : 170;
        $bmi = number_format($progress['weight'] / (($height / 100) ** 2), 2);
    }

    // Get payment status
    $latestPayment = fetchOne("SELECT * FROM payments WHERE member_id = ? ORDER BY payment_date DESC LIMIT 1", [$memberId]);

    // Get assigned workout — workout_plans.assigned_to = users.id
    $workout = fetchOne("SELECT * FROM workout_plans WHERE assigned_to = ?", [$_SESSION['user_id']]);

    // diet_plans.assigned_to FK → users(id) in the live DB
    $diet = fetchOne("SELECT * FROM diet_plans WHERE assigned_to = ?", [$_SESSION['user_id']]);

    $response = [
        'success' => true,
        'data' => [
            'membership_status' => $membershipStatus,
            'days_left' => $daysLeft,
            'attendance_this_month' => $attendanceThisMonth,
            'current_weight' => $progress ? $progress['weight'] : null,
            'bmi' => $bmi,
            'latest_payment' => $latestPayment ? [
                'amount' => $latestPayment['amount'],
                'status' => $latestPayment['status'],
                'date' => $latestPayment['payment_date']
            ] : null,
            'workout_assigned' => !empty($workout),
            'diet_assigned' => !empty($diet),
            'last_updated' => date('Y-m-d H:i:s')
        ]
    ];

    echo json_encode($response);
} catch (Exception $e) {
    http_response_code(500);
    echo json_encode(['error' => $e->getMessage()]);
}
