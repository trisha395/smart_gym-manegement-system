<?php
// API – Admin confirms a member's UPI payment directly from the dashboard
require_once '../includes/db.php';
require_once '../includes/auth.php';

header('Content-Type: application/json');

if (!isLoggedIn() || $_SESSION['role'] !== 'admin') {
    http_response_code(401);
    echo json_encode(['error' => 'Unauthorized']);
    exit;
}

$data      = json_decode(file_get_contents('php://input'), true) ?? [];
$paymentId = intval($data['payment_id'] ?? 0);

if (!$paymentId) {
    http_response_code(400);
    echo json_encode(['error' => 'payment_id required']);
    exit;
}

$payment = fetchOne("SELECT * FROM payments WHERE id = ?", [$paymentId]);
if (!$payment) {
    http_response_code(404);
    echo json_encode(['error' => 'Payment not found']);
    exit;
}

// Remove the marker from description so it's clean
$cleanDesc = preg_replace('/\s*\[AWAITING_VERIFICATION(?::[^\]]+)?\]/', '', $payment['description'] ?? '');
$cleanDesc = trim($cleanDesc);
if (empty($cleanDesc)) $cleanDesc = 'UPI payment verified by admin';

// Mark as Paid
execute(
    "UPDATE payments SET status = 'Paid', payment_date = CURDATE(), description = ? WHERE id = ?",
    [$cleanDesc, $paymentId]
);

$duration = ($payment && !empty($payment['duration_months'])) ? intval($payment['duration_months']) : 1;
$expiryDate = date('Y-m-d', strtotime("+$duration month"));

execute(
    "UPDATE members SET status = 'Active', start_date = CURDATE(), expiry_date = ? WHERE user_id = ?",
    [$expiryDate, $payment['member_id']]
);

logActivity($_SESSION['user_id'], 'Confirm UPI Payment', "Payment ID: {$paymentId} confirmed via admin panel");

echo json_encode([
    'success'     => true,
    'message'     => 'Payment confirmed and membership activated.',
    'expiry_date' => $expiryDate,
]);
