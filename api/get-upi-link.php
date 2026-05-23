<?php
// API – Get SMEPay UPI payment link for a pending payment
require_once '../includes/db.php';
require_once '../includes/auth.php';
require_once '../includes/config.php';

header('Content-Type: application/json');

if (!isLoggedIn() || $_SESSION['role'] !== 'member') {
    http_response_code(401);
    echo json_encode(['error' => 'Unauthorized']);
    exit;
}

$userId    = $_SESSION['user_id'];
$paymentId = intval($_GET['payment_id'] ?? 0);

if (!$paymentId) {
    http_response_code(400);
    echo json_encode(['error' => 'payment_id required']);
    exit;
}

// Validate this payment belongs to the logged-in user and is pending
$payment = fetchOne(
    "SELECT p.*, COALESCE(NULLIF(m.membership_type,''),'Basic') AS membership_type
     FROM payments p
     LEFT JOIN members m ON m.user_id = p.member_id
     WHERE p.id = ? AND p.member_id = ? AND p.status = 'Pending'",
    [$paymentId, $userId]
);

if (!$payment) {
    http_response_code(404);
    echo json_encode(['error' => 'Payment not found or not pending']);
    exit;
}

// Building standard UPI URI: upi://pay?pa=ADDRESS&pn=NAME&am=AMOUNT&cu=INR&tn=PAYMENT_ID
$gymUpiId = defined('GYM_UPI_ID') ? GYM_UPI_ID : 'smartgym@okaxis';
$gymName  = defined('GYM_NAME')   ? GYM_NAME   : 'Smart Gym';
$amount   = $payment['amount'];
$tn       = "PaymentID-" . $paymentId; // Transaction Note

// Build the UPI link
$upiLink = "upi://pay?pa=" . urlencode($gymUpiId) . 
           "&pn=" . urlencode($gymName) . 
           "&am=" . urlencode($amount) . 
           "&cu=INR" . 
           "&tn=" . urlencode($tn);

// Use the premium dummy QR code image
$base  = rtrim(BASE_URL, '/');
$qrUrl = $base . '/assets/images/dummy-qr.png';

echo json_encode([
    'success'      => true,
    'plan'         => $payment['membership_type'] ?? 'Basic',
    'amount'       => $amount,
    'payment_id'   => $paymentId,
    'upi_link'     => $upiLink,
    'qr_url'       => $qrUrl,
]);
