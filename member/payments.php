<?php
// Member - Payment History and Status
require_once '../includes/db.php';
require_once '../includes/auth.php';
require_once '../includes/header.php';

requireMember();

$memberRecord = fetchOne("SELECT id FROM members WHERE user_id = ?", [$_SESSION['user_id']]);
$memberId     = $memberRecord ? $memberRecord['id'] : 0;
$userId       = $_SESSION['user_id'];

$member = fetchOne(
    "SELECT m.id, m.user_id, COALESCE(NULLIF(m.membership_type,''),'Basic') AS membership_type,
            m.start_date, m.expiry_date, m.status, u.name, u.email
     FROM members m JOIN users u ON m.user_id = u.id WHERE m.id = ?",
    [$memberId]
);

$payments = fetchAll("
    SELECT p.*,
           COALESCE(NULLIF(mm.membership_type,''), 'Basic') AS membership_type
    FROM payments p
    LEFT JOIN members mm ON mm.user_id = p.member_id
    WHERE p.member_id = ?
    ORDER BY p.id DESC
    LIMIT 100
", [$userId]);

$totalPaid    = fetchOne("SELECT COALESCE(SUM(amount),0) AS t FROM payments WHERE member_id = ? AND status='Paid'",    [$userId])['t'] ?? 0;
$totalPending = fetchOne("SELECT COALESCE(SUM(amount),0) AS t FROM payments WHERE member_id = ? AND status='Pending'", [$userId])['t'] ?? 0;
$totalOverdue = fetchOne("SELECT COALESCE(SUM(amount),0) AS t FROM payments WHERE member_id = ? AND status='Overdue'", [$userId])['t'] ?? 0;

$base = rtrim(BASE_URL, '/');

echo getHeader('Payment History', 'View your payment records');
?>

<!-- ══════════════ UPI Payment Modal ══════════════ -->
<div id="upiModal" style="display:none;position:fixed;inset:0;z-index:9999;background:rgba(0,0,0,0.78);backdrop-filter:blur(5px);align-items:center;justify-content:center;">
  <div style="background:linear-gradient(145deg,#111827,#0d1520);border:1.5px solid rgba(0,255,136,0.28);border-radius:20px;padding:36px 30px 28px;max-width:420px;width:92%;text-align:center;position:relative;box-shadow:0 24px 64px rgba(0,0,0,0.65);">

    <!-- Close -->
    <button onclick="closeUpiModal()" style="position:absolute;top:12px;right:16px;background:none;border:none;color:#6b7280;font-size:1.6rem;cursor:pointer;line-height:1;" aria-label="Close">×</button>

    <!-- Header -->
    <div style="font-size:2rem;margin-bottom:6px;">📲</div>
    <h2 id="upiModalTitle" style="color:#00ff88;font-size:1.15rem;margin:0 0 4px;font-weight:700;">Pay via UPI</h2>
    <p  id="upiModalPlan"  style="color:#64748b;font-size:0.8rem;margin:0 0 20px;"></p>

    <!-- QR Code Box -->
    <div style="background:#fff;border-radius:14px;padding:12px;display:inline-flex;align-items:center;justify-content:center;margin-bottom:18px;min-height:244px;min-width:244px;">
      <img id="upiQrImg" src="data:image/gif;base64,R0lGODlhAQABAAD/ACwAAAAAAQABAAACADs=" alt="UPI QR Code" style="width:220px;height:220px;display:block;background:rgba(255,255,255,0.05);border-radius:8px;">
    </div>

    <p style="color:#94a3b8;font-size:0.8rem;margin-bottom:14px;">
      Scan with <strong style="color:#e2e8f0;">Google Pay · PhonePe · Paytm · BHIM</strong>
    </p>

    <!-- Pay button -->
    <a id="upiDirectLink" href="upi-scanner.php" 
       style="display:block;background:linear-gradient(135deg,#00ff88,#00ccff);color:#000;font-weight:700;padding:13px 20px;border-radius:11px;text-decoration:none;font-size:0.95rem;margin-bottom:10px;transition:opacity 0.2s;"
       onmouseover="this.style.opacity=0.85" onmouseout="this.style.opacity=1"
       onclick="showHaveIPaid()">
      <i class="fas fa-external-link-alt"></i>&nbsp; Open UPI Payment Page
    </a>

    <!-- I've Paid button (appears after opening UPI link) -->
    <div id="haveIPaidSection" style="display:none;margin-bottom:10px;">
        <button id="haveIPaidBtn" onclick="reportPayment()"
            style="width:100%;background:rgba(0,255,136,0.1);border:1.5px solid rgba(0,255,136,0.45);color:#00ff88;font-weight:700;padding:11px 20px;border-radius:11px;font-size:0.9rem;cursor:pointer;transition:all 0.2s;">
            <i class="fas fa-check-circle"></i>&nbsp; I've Paid — Notify Admin
        </button>
        <p style="color:#64748b;font-size:0.72rem;margin-top:6px;margin-bottom:0;">Tap after completing the UPI payment to alert the admin for quick activation.</p>
    </div>

    <!-- Success message -->
    <div id="paymentReportedMsg" style="display:none;background:rgba(0,255,136,0.1);border:1.5px solid rgba(0,255,136,0.4);border-radius:10px;padding:12px;margin-bottom:10px;">
        <p style="color:#00ff88;font-weight:700;margin:0 0 4px;"><i class="fas fa-check-circle"></i> Notification Sent!</p>
        <p style="color:#94a3b8;font-size:0.78rem;margin:0;">The gym admin has been notified. Your membership will be activated shortly after verification.</p>
    </div>

    <p style="color:#374151;font-size:0.73rem;line-height:1.5;">
      After payment, your membership will be activated once the payment is verified.<br>
      Contact gym staff if you need immediate assistance.
    </p>
  </div>
</div>
<!-- ══ End Modal ══ -->

<div class="stats-grid">
    <div class="stat-card">
        <div class="stat-card-header"><div class="stat-icon-wrap primary"><i class="fas fa-check-circle"></i></div></div>
        <div class="stat-label">Total Paid</div>
        <div class="stat-value">₹<?php echo number_format($totalPaid, 0); ?></div>
    </div>
    <div class="stat-card">
        <div class="stat-card-header"><div class="stat-icon-wrap warning"><i class="fas fa-hourglass"></i></div></div>
        <div class="stat-label">Pending</div>
        <div class="stat-value">₹<?php echo number_format($totalPending, 0); ?></div>
    </div>
    <div class="stat-card">
        <div class="stat-card-header"><div class="stat-icon-wrap danger"><i class="fas fa-exclamation-circle"></i></div></div>
        <div class="stat-label">Overdue</div>
        <div class="stat-value">₹<?php echo number_format($totalOverdue, 0); ?></div>
    </div>
    <div class="stat-card">
        <div class="stat-card-header"><div class="stat-icon-wrap accent"><i class="fas fa-list-ol"></i></div></div>
        <div class="stat-label">Total Transactions</div>
        <div class="stat-value"><?php echo count($payments); ?></div>
    </div>
</div>

<div class="card">
    <div class="card-header">
        <h2><i class="fas fa-history"></i> All Payments</h2>
        <div style="margin-top:15px;display:flex;gap:10px;flex-wrap:wrap;">
            <button class="btn btn-small btn-primary" onclick="window.print();" title="Print">
                <i class="fas fa-print"></i> Print
            </button>
        </div>
    </div>
    <div class="card-body">
        <?php if (empty($payments)): ?>
        <div style="text-align:center;padding:40px;color:#888;">
            <i class="fas fa-receipt" style="font-size:2.5rem;margin-bottom:12px;display:block;opacity:0.4;"></i>
            No payment records yet. Your payment history will appear here once a payment is recorded.
        </div>
        <?php else: ?>
        <div class="table-responsive">
            <table style="width:100%;border-collapse:collapse;">
                <thead>
                    <tr>
                        <th style="text-align:left;padding:12px;border-bottom:2px solid #94a3b8;">Receipt #</th>
                        <th style="text-align:left;padding:12px;border-bottom:2px solid #94a3b8;">Membership</th>
                        <th style="text-align:right;padding:12px;border-bottom:2px solid #94a3b8;">Amount</th>
                        <th style="text-align:left;padding:12px;border-bottom:2px solid #94a3b8;">Date</th>
                        <th style="text-align:center;padding:12px;border-bottom:2px solid #94a3b8;">Status</th>
                        <th style="text-align:left;padding:12px;border-bottom:2px solid #94a3b8;">Method</th>
                        <th style="text-align:left;padding:12px;border-bottom:2px solid #94a3b8;">Description</th>
                        <th style="text-align:center;padding:12px;border-bottom:2px solid #94a3b8;">Action</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($payments as $payment):
                        $statusClass = $payment['status'] === 'Paid' ? 'badge-success' : ($payment['status'] === 'Overdue' ? 'badge-danger' : 'badge-warning');
                    ?>
                    <tr style="border-bottom:1px solid #1a2332;">
                        <td style="padding:12px;">#<?php echo str_pad($payment['id'], 5, '0', STR_PAD_LEFT); ?></td>
                        <td style="padding:12px;"><span class="badge badge-info"><?php echo htmlspecialchars($payment['membership_type']); ?></span></td>
                        <td style="text-align:right;padding:12px;"><strong style="color:#10b981;">₹<?php echo number_format($payment['amount'], 2); ?></strong></td>
                        <td style="padding:12px;"><?php echo $payment['payment_date'] ? date('d-m-Y', strtotime($payment['payment_date'])) : '—'; ?></td>
                        <td style="text-align:center;padding:12px;"><span class="badge <?php echo $statusClass; ?>"><?php echo $payment['status']; ?></span></td>
                        <td style="padding:12px;"><?php echo htmlspecialchars($payment['payment_method'] ?: '—'); ?></td>
                        <td style="padding:12px;color:#888;font-size:0.85rem;"><?php echo htmlspecialchars($payment['description'] ?: '—'); ?></td>
                        <td style="text-align:center;padding:12px;white-space:nowrap;">
                            <?php if ($payment['status'] === 'Paid'): ?>
                            <a href="payment-receipt.php?id=<?php echo $payment['id']; ?>"
                               class="btn btn-small btn-primary" title="View Receipt"
                               style="padding:6px 12px;font-size:12px;" target="_blank">
                                <i class="fas fa-file-pdf"></i> Receipt
                            </a>
                            <?php else: ?>
                            <button onclick="openUpiModal(<?php echo $payment['id']; ?>, '<?php echo htmlspecialchars($payment['membership_type'], ENT_QUOTES); ?>', <?php echo $payment['amount']; ?>)"
                                    style="background:linear-gradient(135deg,#10b981,#059669);color:#fff;border:none;padding:8px 14px;border-radius:8px;font-size:0.78rem;font-weight:700;cursor:pointer;display:inline-flex;align-items:center;gap:5px;">
                                <i class="fas fa-qrcode"></i> Pay via UPI
                            </button>
                            <?php endif; ?>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <?php endif; ?>
    </div>
</div>

<script>
let _currentPaymentId = 0;
const _upiApiBase = '<?php echo $base; ?>/api/get-upi-link.php';

function showHaveIPaid() {
    setTimeout(() => {
        document.getElementById('haveIPaidSection').style.display = 'block';
    }, 1200);
}

function reportPayment() {
    if (!_currentPaymentId) return;
    const btn = document.getElementById('haveIPaidBtn');
    btn.disabled = true;
    btn.textContent = 'Sending...';

    fetch('<?php echo $base; ?>/api/report-payment.php', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({ payment_id: _currentPaymentId })
    })
    .then(r => r.json())
    .then(data => {
        document.getElementById('haveIPaidSection').style.display    = 'none';
        document.getElementById('paymentReportedMsg').style.display   = 'block';
    })
    .catch(() => {
        btn.disabled    = false;
        btn.textContent = 'I\'ve Paid — Notify Admin';
        alert('Could not send notification. Please try again.');
    });
}

function openUpiModal(paymentId, plan, amount) {
    _currentPaymentId = paymentId;
    const modal = document.getElementById('upiModal');
    modal.style.display = 'flex';

    const fmt = new Intl.NumberFormat('en-IN').format(amount);
    document.getElementById('upiModalTitle').textContent = `Pay ₹${fmt} via UPI`;
    document.getElementById('upiModalPlan').textContent  = `${plan} Plan · Scan the QR or tap the button below`;
    document.getElementById('upiQrImg').src              = '';
    document.getElementById('upiDirectLink').href        = `upi-scanner.php?payment_id=${paymentId}`;

    fetch(`${_upiApiBase}?payment_id=${paymentId}`)
        .then(r => r.json())
        .then(data => {
            if (data.success) {
                document.getElementById('upiQrImg').src      = data.qr_url;
                document.getElementById('upiDirectLink').href = data.upi_link;
            } else {
                alert('Could not load payment details. Please try again.');
                modal.style.display = 'none';
            }
        })
        .catch(() => {
            alert('Network error. Please try again.');
            modal.style.display = 'none';
        });
}

function closeUpiModal() {
    document.getElementById('upiModal').style.display = 'none';
}

// Close on backdrop click
document.getElementById('upiModal').addEventListener('click', function(e) {
    if (e.target === this) closeUpiModal();
});

// Auto-open modal if ?pay=ID is in the URL
(function() {
    const params = new URLSearchParams(window.location.search);
    const payId  = parseInt(params.get('pay'), 10);
    if (!payId) return;
    // Find matching row to get plan name and amount
    document.querySelectorAll('button[onclick^="openUpiModal"]').forEach(btn => {
        const m = btn.getAttribute('onclick').match(/openUpiModal\((\d+),\s*'([^']+)',\s*([\d.]+)\)/);
        if (m && parseInt(m[1], 10) === payId) {
            btn.click();
        }
    });
    // Clean URL without reloading
    window.history.replaceState({}, '', window.location.pathname);
})();
</script>

<?php echo getFooter(); ?>
