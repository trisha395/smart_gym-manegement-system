<?php
// Member - Dummy UPI Scanner Page
require_once '../includes/db.php';
require_once '../includes/auth.php';
require_once '../includes/header.php';

requireMember();

$paymentId = intval($_GET['payment_id'] ?? 0);
$userId    = $_SESSION['user_id'];

if (!$paymentId) {
    header("Location: payments.php");
    exit;
}

// Validate payment
$payment = fetchOne(
    "SELECT p.*, COALESCE(NULLIF(m.membership_type,''),'Basic') AS membership_type, u.name
     FROM payments p
     JOIN users u ON p.member_id = u.id
     LEFT JOIN members m ON m.user_id = u.id
     WHERE p.id = ? AND p.member_id = ? AND p.status IN ('Pending','Overdue')",
    [$paymentId, $userId]
);

if (!$payment) {
    echo "Payment not found or already verified.";
    exit;
}

echo getHeader('UPI Scanner', 'Complete your payment');
?>

<div style="display: flex; flex-direction: column; align-items: center; justify-content: center; min-height: 70vh; text-align: center; padding: 20px;">
    
    <div id="scannerCard" style="background: rgba(255, 255, 255, 0.03); backdrop-filter: blur(10px); border: 1.5px solid rgba(0, 255, 136, 0.2); border-radius: 24px; padding: 40px; max-width: 450px; width: 100%; box-shadow: 0 20px 50px rgba(0,0,0,0.3);">
        
        <div style="margin-bottom: 25px;">
            <div style="font-size: 2.5rem; margin-bottom: 15px;">🏁</div>
            <h2 style="color: #00ff88; margin: 0; font-size: 1.5rem;">Scan to Pay</h2>
            <p style="color: #94a3b8; font-size: 0.9rem; margin: 10px 0;">Premium Plan · ₹<?php echo number_format($payment['amount'], 0); ?></p>
        </div>

        <!-- The Scanner / QR Area -->
        <div style="position: relative; background: #fff; border-radius: 20px; padding: 15px; display: inline-block; margin-bottom: 30px; border: 4px solid #00ff88;">
            <div id="scannerOverlay" style="position: absolute; inset: 0; background: rgba(0, 255, 136, 0.1); display: flex; align-items: center; justify-content: center; overflow: hidden; border-radius: 16px;">
                <div style="width: 100%; height: 2px; background: #00ff88; box-shadow: 0 0 15px #00ff88; position: absolute; top: 0; animation: scanAnim 3s linear infinite;"></div>
            </div>
            <img id="upiQr" src="" alt="Scanner" style="width: 280px; height: 280px; display: block; filter: contrast(1.1);">
        </div>

        <!-- Timer / Notification -->
        <div id="progressSection">
            <div style="color: #fff; font-size: 0.9rem; margin-bottom: 12px;">Validating your time on page...</div>
            <div style="width: 100%; height: 8px; background: rgba(255,255,255,0.1); border-radius: 10px; overflow: hidden; margin-bottom: 15px;">
                <div id="timerBar" style="width: 0%; height: 100%; background: linear-gradient(90deg, #00ff88, #00ccff); transition: width 1s linear;"></div>
            </div>
            <div id="countdown" style="color: #00ff88; font-weight: 700; font-size: 1.2rem;">10s</div>
        </div>

        <div id="successSection" style="display: none;">
            <div style="font-size: 3rem; color: #00ff88; margin-bottom: 15px;"><i class="fas fa-check-circle"></i></div>
            <h3 style="color: #fff; margin: 0 0 10px;">Payment Reported!</h3>
            <p style="color: #94a3b8; font-size: 0.85rem; line-height: 1.6;">Your request was automatically sent to the admin. Your membership will be activated after verification.</p>
            <a href="payments.php" class="btn btn-primary" style="margin-top: 20px; display: block;">Back to Payments</a>
        </div>
    </div>

    <p style="margin-top: 30px; color: #64748b; font-size: 0.85rem;">
        <i class="fas fa-shield-alt"></i> Secure Payment Verification active.
    </p>
</div>

<style>
@keyframes scanAnim {
    0% { top: 0; }
    50% { top: 100%; }
    100% { top: 0; }
}
</style>

<script>
document.addEventListener('DOMContentLoaded', function() {
    const paymentId = <?php echo $paymentId; ?>;
    const timerBar = document.getElementById('timerBar');
    const countdown = document.getElementById('countdown');
    const progressSection = document.getElementById('progressSection');
    const successSection = document.getElementById('successSection');
    const qrImg = document.getElementById('upiQr');

    let timeLeft = 10;
    let isCompleted = false;

    // Load QR
    fetch(`../api/get-upi-link.php?payment_id=${paymentId}`)
        .then(r => r.json())
        .then(data => {
            if (data.success) {
                qrImg.src = data.qr_url;
                startTimer();
            } else {
                alert('Error loading QR. Please try again.');
                window.location.href = 'payments.php';
            }
        });

    function startTimer() {
        const interval = setInterval(() => {
            // "Not counting short screen" - ensures the user is actually looking at the page
            if (document.hidden || !document.hasFocus()) {
                countdown.innerHTML = '<span style="color: #ff9f0a;">Paused: Keep page active!</span>';
                return;
            }

            timeLeft--;
            const progress = ((10 - timeLeft) / 10) * 100;
            timerBar.style.width = progress + '%';
            countdown.innerHTML = '<i class="fas fa-clock"></i> ' + timeLeft + 's';

            if (timeLeft <= 0 && !isCompleted) {
                isCompleted = true;
                clearInterval(interval);
                reportPayment();
            }
        }, 1000);
    }

    function reportPayment() {
        countdown.textContent = 'Processing...';
        
        // Call existing report API
        fetch('../api/report-payment.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({ payment_id: paymentId })
        })
        .then(r => r.json())
        .then(data => {
            progressSection.style.display = 'none';
            successSection.style.display = 'block';
            document.getElementById('scannerOverlay').style.display = 'none';
        })
        .catch(err => {
            alert('Failed to notify admin automatically. Please try the "I have paid" button on the history page.');
        });
    }
});
</script>

<?php echo getFooter(); ?>
