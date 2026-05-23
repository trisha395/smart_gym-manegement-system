<?php
// API endpoint to update payment status based on membership status automatically

require_once '../includes/db.php';
require_once '../includes/auth.php';

header('Content-Type: application/json');

if (!isLoggedIn() || $_SESSION['role'] !== 'admin') {
    http_response_code(401);
    echo json_encode(['error' => 'Unauthorized']);
    exit();
}

try {
    // Get the action from request
    $action = $_GET['action'] ?? $_POST['action'] ?? '';
    
    if ($action === 'sync_memberships') {
        // Sync payment status with membership status
        
        // 1. Mark payments as Overdue if they're Pending but payment date was more than 30 days ago
        execute("
            UPDATE payments SET status = 'Overdue'
            WHERE status = 'Pending'
            AND payment_date < DATE_SUB(CURDATE(), INTERVAL 30 DAY)
        ");
        
        // payments.member_id = users.id — join via users
        $paidCount = fetchOne("SELECT COUNT(*) as count FROM payments p
                              JOIN users u ON p.member_id = u.id
                              JOIN members m ON m.user_id = u.id
                              WHERE p.status = 'Paid' AND m.expiry_date >= CURDATE()")['count'] ?? 0;
        
        // 3. Auto-expire memberships if payment is overdue for more than 30 days
        // payments.member_id = users.id — join via users
        $overdueMembers = fetchAll("
            SELECT DISTINCT m.id, m.user_id, u.name FROM members m
            JOIN users u ON m.user_id = u.id
            JOIN payments p ON p.member_id = u.id
            WHERE p.status = 'Overdue'
            AND p.payment_date < DATE_SUB(CURDATE(), INTERVAL 30 DAY)
            AND m.status = 'Active'
        ");
        
        $expiredCount = 0;
        foreach ($overdueMembers as $member) {
            // Only auto-expire if they have overdue payments for more than 30 days
            $lastPaymentDate = fetchOne("
                SELECT payment_date FROM payments
                WHERE member_id = ? AND status = 'Overdue'
                ORDER BY payment_date DESC LIMIT 1
            ", [$member['user_id']])['payment_date'] ?? null;
            
            if ($lastPaymentDate && strtotime($lastPaymentDate) < strtotime('-30 days')) {
                execute("UPDATE members SET status = 'Inactive' WHERE id = ?", [$member['id']]);
                logActivity($_SESSION['user_id'], 'Auto-Expire Member', "Member " . $member['name'] . " auto-expired due to overdue payments");
                $expiredCount++;
            }
        }
        
        echo json_encode([
            'success' => true,
            'message' => 'Payment status synced successfully',
            'paid_count' => $paidCount,
            'expired_count' => $expiredCount,
            'updated_at' => date('Y-m-d H:i:s')
        ]);
        
    } elseif ($action === 'mark_payment_paid') {
        // Mark a specific payment as paid
        $paymentId = intval($_POST['payment_id'] ?? 0);
        
        if (!$paymentId) {
            http_response_code(400);
            echo json_encode(['error' => 'Payment ID required']);
            exit();
        }
        
        $result = execute("UPDATE payments SET status = 'Paid' WHERE id = ?", [$paymentId]);
        
        if ($result) {
            // Get payment details for logging and activation
            $payment = fetchOne("SELECT member_id, amount, duration_months FROM payments WHERE id = ?", [$paymentId]);
            
            $duration = ($payment && !empty($payment['duration_months'])) ? intval($payment['duration_months']) : 1;
            $expiryDate = date('Y-m-d', strtotime("+$duration month"));
            
            execute("UPDATE members SET status = 'Active', start_date = CURDATE(), expiry_date = ? WHERE user_id = ?", [$expiryDate, $payment['member_id']]);
            
            logActivity($_SESSION['user_id'], 'Mark Payment Paid', "Payment ID: $paymentId, Amount: ₹" . $payment['amount']);
            
            echo json_encode([
                'success' => true,
                'message' => 'Payment marked as paid and membership activated for ' . $duration . ' month(s).',
                'payment_id' => $paymentId
            ]);
        } else {
            http_response_code(500);
            echo json_encode(['error' => 'Failed to update payment']);
        }
        
    } elseif ($action === 'get_member_payments') {
        // Get all payments for a member
        $memberId = intval($_GET['member_id'] ?? 0);
        
        if (!$memberId) {
            http_response_code(400);
            echo json_encode(['error' => 'Member ID required']);
            exit();
        }
        
        // payments.member_id = users.id — get membership_type via users JOIN members
        $payments = fetchAll("
            SELECT p.*, m.membership_type
            FROM payments p
            JOIN users u ON p.member_id = u.id
            JOIN members m ON m.user_id = u.id
            WHERE p.member_id = ?
            ORDER BY p.payment_date DESC
        ", [$memberId]);
        
        echo json_encode([
            'success' => true,
            'payments' => $payments,
            'count' => count($payments)
        ]);
        
    } elseif ($action === 'get_payment_report') {
        // Get payment report statistics
        
        $totalRevenue = fetchOne("SELECT COALESCE(SUM(amount), 0) as total FROM payments WHERE status = 'Paid'")['total'] ?? 0;
        $pendingAmount = fetchOne("SELECT COALESCE(SUM(amount), 0) as total FROM payments WHERE status = 'Pending'")['total'] ?? 0;
        $overdueAmount = fetchOne("SELECT COALESCE(SUM(amount), 0) as total FROM payments WHERE status = 'Overdue'")['total'] ?? 0;
        
        $membersPaid = fetchOne("SELECT COUNT(DISTINCT member_id) as count FROM payments WHERE status = 'Paid'")['count'] ?? 0;
        $membersPending = fetchOne("SELECT COUNT(DISTINCT member_id) as count FROM payments WHERE status = 'Pending'")['count'] ?? 0;
        $membersOverdue = fetchOne("SELECT COUNT(DISTINCT member_id) as count FROM payments WHERE status = 'Overdue'")['count'] ?? 0;
        
        echo json_encode([
            'success' => true,
            'revenue' => [
                'total_revenue' => (float)$totalRevenue,
                'pending_amount' => (float)$pendingAmount,
                'overdue_amount' => (float)$overdueAmount
            ],
            'members' => [
                'paid_count' => (int)$membersPaid,
                'pending_count' => (int)$membersPending,
                'overdue_count' => (int)$membersOverdue
            ],
            'last_updated' => date('Y-m-d H:i:s')
        ]);
        
    } else {
        http_response_code(400);
        echo json_encode(['error' => 'Invalid action']);
    }
    
} catch (Exception $e) {
    http_response_code(500);
    echo json_encode(['error' => $e->getMessage()]);
}
?>
