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
    // Get member ID
    $memberId = fetchOne("SELECT id FROM members WHERE user_id = ?", [$_SESSION['user_id']])['id'];
    
    if (!$memberId) {
        http_response_code(404);
        echo json_encode(['error' => 'Member not found']);
        exit();
    }
    
    // Get membership information
    $member = fetchOne("SELECT m.*, u.name, u.email FROM members m JOIN users u ON m.user_id = u.id WHERE m.id = ?", [$memberId]);
    
    // Get payment statistics (payments.member_id = users.id)
    $userId = $_SESSION['user_id'];
    $totalPaid = fetchOne("SELECT COALESCE(SUM(amount), 0) as total FROM payments WHERE member_id = ? AND status = 'Paid'", [$userId])['total'] ?? 0;
    $totalPending = fetchOne("SELECT COALESCE(SUM(amount), 0) as total FROM payments WHERE member_id = ? AND status = 'Pending'", [$userId])['total'] ?? 0;
    $totalOverdue = fetchOne("SELECT COALESCE(SUM(amount), 0) as total FROM payments WHERE member_id = ? AND status = 'Overdue'", [$userId])['total'] ?? 0;
    
    // Get recent payments
    $recentPayments = fetchAll("
        SELECT p.* FROM payments p 
        WHERE p.member_id = ? 
        ORDER BY p.payment_date DESC 
        LIMIT 5
    ", [$userId]);
    
    // Get all payments count
    $totalPayments = fetchOne("SELECT COUNT(*) as count FROM payments WHERE member_id = ?", [$userId])['count'] ?? 0;
    
    // Get next pending/overdue payment
    $nextDue = fetchOne("
        SELECT p.* FROM payments p 
        WHERE p.member_id = ? AND (p.status = 'Pending' OR p.status = 'Overdue')
        ORDER BY p.payment_date ASC 
        LIMIT 1
    ", [$userId]);
    
    $response = [
        'success' => true,
        'data' => [
            'member' => [
                'id' => $member['id'],
                'name' => $member['name'],
                'membership_type' => $member['membership_type'],
                'start_date' => $member['start_date'],
                'expiry_date' => $member['expiry_date'],
                'status' => $member['status']
            ],
            'payments' => [
                'total_paid' => (float)$totalPaid,
                'total_pending' => (float)$totalPending,
                'total_overdue' => (float)$totalOverdue,
                'total_count' => (int)$totalPayments
            ],
            'recent_payments' => $recentPayments,
            'next_due' => $nextDue,
            'last_updated' => date('Y-m-d H:i:s')
        ]
    ];

    echo json_encode($response);
    
} catch (Exception $e) {
    http_response_code(500);
    echo json_encode(['error' => $e->getMessage()]);
}
?>
