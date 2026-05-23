<?php
// API endpoint for admin dashboard stats - returns JSON data for real-time updates

require_once '../includes/db.php';
require_once '../includes/auth.php';

header('Content-Type: application/json');

if (!isLoggedIn() || $_SESSION['role'] !== 'admin') {
    http_response_code(401);
    echo json_encode(['error' => 'Unauthorized']);
    exit();
}

try {
    // Get statistics
    $r1 = fetchOne("SELECT COUNT(*) as count FROM members");
    $totalMembers = $r1 ? $r1['count'] : 0;

    $r2 = fetchOne("SELECT COUNT(*) as count FROM members WHERE status = 'Active' AND expiry_date >= DATE(NOW())");
    $activeMembers = $r2 ? $r2['count'] : 0;

    $r3 = fetchOne("SELECT COUNT(*) as count FROM members WHERE expiry_date < DATE(NOW())");
    $expiredMembers = $r3 ? $r3['count'] : 0;

    $r4 = fetchOne("SELECT COALESCE(SUM(amount), 0) as total FROM payments WHERE MONTH(payment_date) = MONTH(NOW()) AND YEAR(payment_date) = YEAR(NOW())");
    $monthlyRevenue = $r4 ? $r4['total'] : 0;

    $r5 = fetchOne("SELECT COUNT(*) as count FROM attendance WHERE check_in_date = CURDATE()");
    $todayAttendance = $r5 ? $r5['count'] : 0;

    // Get payment statistics
    $r6 = fetchOne("SELECT COUNT(*) as count FROM payments WHERE MONTH(payment_date) = MONTH(NOW()) AND status = 'Paid'");
    $paidThisMonth = $r6 ? $r6['count'] : 0;

    $r7 = fetchOne("SELECT COUNT(*) as count FROM payments WHERE status = 'Pending'");
    $pendingPayments = $r7 ? $r7['count'] : 0;

    // payments.member_id = users.id, so JOIN payments → users → members for expiry_date
    $r8 = fetchOne("SELECT COUNT(*) as count FROM payments p JOIN users u ON p.member_id = u.id JOIN members m ON m.user_id = u.id WHERE p.status = 'Paid' AND m.expiry_date >= DATE(NOW())");
    $paidActiveMemberships = $r8 ? $r8['count'] : 0;

    $r9 = fetchOne("SELECT COUNT(*) as count FROM payments p JOIN users u ON p.member_id = u.id JOIN members m ON m.user_id = u.id WHERE p.status = 'Pending' AND m.expiry_date >= DATE(NOW())");
    $pendingActiveMemberships = $r9 ? $r9['count'] : 0;

    $r10 = fetchOne("SELECT COUNT(*) as count FROM payments p JOIN users u ON p.member_id = u.id JOIN members m ON m.user_id = u.id WHERE p.status = 'Overdue' AND m.expiry_date >= DATE(NOW())");
    $overdueActiveMemberships = $r10 ? $r10['count'] : 0;

    // Get recent payments — payments.member_id = users.id (NOT members.id)
    $recentPayments = fetchAll("SELECT p.id, p.amount, p.status, p.payment_date, u.name, m.membership_type
                                FROM payments p
                                JOIN users u ON p.member_id = u.id
                                JOIN members m ON m.user_id = u.id
                                ORDER BY p.id DESC LIMIT 10");

    // Get memberships expiring soon — payments.member_id = users.id
    $expiringMemberships = fetchAll("SELECT m.id, u.name, m.expiry_date, m.membership_type, p.status as payment_status
                                     FROM members m
                                     JOIN users u ON m.user_id = u.id
                                     LEFT JOIN payments p ON u.id = p.member_id
                                     WHERE m.expiry_date >= DATE(NOW()) AND m.expiry_date <= DATE_ADD(NOW(), INTERVAL 30 DAY)
                                     GROUP BY m.id
                                     ORDER BY m.expiry_date ASC");

    $response = [
        'success' => true,
        'data' => [
            'total_members' => (int)$totalMembers,
            'active_members' => (int)$activeMembers,
            'expired_members' => (int)$expiredMembers,
            'monthly_revenue' => (int)$monthlyRevenue,
            'today_attendance' => (int)$todayAttendance,
            'paid_this_month' => (int)$paidThisMonth,
            'pending_payments' => (int)$pendingPayments,
            'paid_active_memberships' => (int)$paidActiveMemberships,
            'pending_active_memberships' => (int)$pendingActiveMemberships,
            'overdue_active_memberships' => (int)$overdueActiveMemberships,
            'recent_payments' => $recentPayments,
            'expiring_memberships' => $expiringMemberships,
            'last_updated' => date('Y-m-d H:i:s')
        ]
    ];

    echo json_encode($response);
} catch (Exception $e) {
    http_response_code(500);
    echo json_encode(['error' => $e->getMessage()]);
}
