<?php
// API – Member reports they've completed a UPI payment (so admin can verify)
require_once '../includes/db.php';
require_once '../includes/auth.php';

header('Content-Type: application/json');

if (!isLoggedIn() || $_SESSION['role'] !== 'member') {
    http_response_code(401);
    echo json_encode(['error' => 'Unauthorized']);
    exit;
}

$userId    = $_SESSION['user_id'];
$data      = json_decode(file_get_contents('php://input'), true) ?? [];
$paymentId = intval($data['payment_id'] ?? $_POST['payment_id'] ?? 0);

if (!$paymentId) {
    http_response_code(400);
    echo json_encode(['error' => 'payment_id required']);
    exit;
}

// Confirm payment belongs to this member and is still pending/overdue
$payment = fetchOne(
    "SELECT * FROM payments WHERE id = ? AND member_id = ? AND status IN ('Pending','Overdue')",
    [$paymentId, $userId]
);

if (!$payment) {
    http_response_code(404);
    echo json_encode(['error' => 'Payment not found or already confirmed']);
    exit;
}

// Append a verified marker to description (no schema change needed)
$marker    = '[AWAITING_VERIFICATION:' . date('Y-m-d H:i') . ']';
$newDesc   = trim(($payment['description'] ?? '') . ' ' . $marker);

execute(
    "UPDATE payments SET description = ?, payment_method = 'UPI' WHERE id = ?",
    [$newDesc, $paymentId]
);

echo json_encode(['success' => true, 'message' => 'Admin will be notified to verify your payment.']);
