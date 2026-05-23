<?php
// Admin - Payment Receipt/Slip for Printing
// payments.member_id FK → users.id (NOT members.id)
// Real schema: id, member_id, amount, payment_date, payment_method(ENUM), status(ENUM), description

require_once '../includes/db.php';
require_once '../includes/auth.php';

requireAdmin();

$paymentId = isset($_GET['id']) ? intval($_GET['id']) : 0;

if (!$paymentId) {
    die('Invalid payment ID');
}

// Correct JOIN: payments.member_id = users.id directly
// Then LEFT JOIN members for membership_type and phone
$payment = fetchOne("
    SELECT 
        p.*,
        u.name  as member_name,
        u.email as member_email,
        m.phone,
        m.membership_type,
        m.start_date,
        m.expiry_date,
        m.id    as members_table_id
    FROM payments p
    JOIN users    u ON p.member_id = u.id
    LEFT JOIN members m ON m.user_id = u.id
    WHERE p.id = ?
", [$paymentId]);

if (!$payment) {
    die('Payment not found');
}

$paymentDate = $payment['payment_date'] ? date('d M Y', strtotime($payment['payment_date'])) : '—';
$generatedAt = date('d M Y, h:i A');
$receiptNo   = '#' . str_pad($payment['id'], 5, '0', STR_PAD_LEFT);
?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Payment Receipt <?php echo $receiptNo; ?> — <?php echo htmlspecialchars($payment['member_name']); ?></title>
    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }

        body {
            font-family: 'Segoe UI', Arial, sans-serif;
            background: #f0f2f5;
            padding: 30px 20px;
            color: #1a1a2e;
        }

        .receipt-container {
            max-width: 780px;
            margin: 0 auto;
            background: #fff;
            border-radius: 12px;
            overflow: hidden;
            box-shadow: 0 8px 32px rgba(0, 0, 0, 0.12);
        }

        /* ── Header band ── */
        .receipt-header {
            background: linear-gradient(135deg, #0f172a 0%, #1e3a5f 100%);
            color: #fff;
            padding: 36px 40px 28px;
            display: flex;
            justify-content: space-between;
            align-items: flex-start;
        }

        .gym-brand {
            display: flex;
            align-items: center;
            gap: 12px;
        }

        .gym-logo {
            font-size: 38px;
        }

        .gym-name {
            font-size: 26px;
            font-weight: 800;
            letter-spacing: 1px;
            color: #10b981;
        }

        .gym-sub {
            font-size: 12px;
            color: #94a3b8;
            margin-top: 3px;
        }

        .receipt-meta {
            text-align: right;
        }

        .receipt-label {
            font-size: 11px;
            text-transform: uppercase;
            letter-spacing: 1px;
            color: #94a3b8;
        }

        .receipt-no {
            font-size: 22px;
            font-weight: 700;
            color: #10b981;
            margin: 4px 0;
        }

        .receipt-date {
            font-size: 12px;
            color: #cbd5e1;
        }

        /* ── Status banner ── */
        .status-banner {
            padding: 14px 40px;
            font-weight: 700;
            font-size: 13px;
            letter-spacing: 0.5px;
            text-transform: uppercase;
            display: flex;
            align-items: center;
            gap: 8px;
        }

        .status-paid {
            background: #d1fae5;
            color: #065f46;
        }

        .status-pending {
            background: #fef3c7;
            color: #92400e;
        }

        .status-overdue {
            background: #fee2e2;
            color: #991b1b;
        }

        /* ── Body ── */
        .receipt-body {
            padding: 36px 40px;
        }

        .two-col {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 24px;
            margin-bottom: 28px;
        }

        .info-block {}

        .info-block-title {
            font-size: 10px;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 1.2px;
            color: #10b981;
            margin-bottom: 12px;
            padding-bottom: 6px;
            border-bottom: 2px solid #d1fae5;
        }

        .info-row {
            display: flex;
            justify-content: space-between;
            align-items: center;
            padding: 8px 0;
            border-bottom: 1px solid #f1f5f9;
            font-size: 13.5px;
        }

        .info-row:last-child {
            border-bottom: none;
        }

        .info-label {
            color: #64748b;
            font-weight: 500;
        }

        .info-value {
            color: #1e293b;
            font-weight: 600;
            text-align: right;
        }

        /* ── Amount box ── */
        .amount-box {
            background: linear-gradient(135deg, #0f172a, #1e3a5f);
            color: #fff;
            border-radius: 10px;
            padding: 24px 32px;
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin: 28px 0;
        }

        .amount-box-label {
            font-size: 13px;
            color: #94a3b8;
            margin-bottom: 4px;
        }

        .amount-box-value {
            font-size: 38px;
            font-weight: 800;
            color: #10b981;
            letter-spacing: -1px;
        }

        .amount-box-plan {
            font-size: 13px;
            color: #cbd5e1;
            background: rgba(255, 255, 255, 0.08);
            padding: 5px 12px;
            border-radius: 20px;
        }

        /* ── Description ── */
        .desc-box {
            background: #f8fafc;
            border-left: 4px solid #10b981;
            border-radius: 0 6px 6px 0;
            padding: 14px 18px;
            font-size: 13px;
            color: #475569;
            margin-bottom: 28px;
        }

        .desc-title {
            font-size: 10px;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 1px;
            color: #10b981;
            margin-bottom: 6px;
        }

        /* ── Stamp ── */
        .stamp-wrapper {
            display: flex;
            justify-content: flex-end;
            margin-bottom: 24px;
        }

        .stamp {
            width: 100px;
            height: 100px;
            border-radius: 50%;
            border: 4px solid;
            display: flex;
            flex-direction: column;
            align-items: center;
            justify-content: center;
            font-weight: 900;
            font-size: 14px;
            letter-spacing: 1px;
            text-transform: uppercase;
            transform: rotate(-12deg);
        }

        .stamp-paid {
            border-color: #10b981;
            color: #10b981;
        }

        .stamp-pending {
            border-color: #f59e0b;
            color: #f59e0b;
        }

        .stamp-overdue {
            border-color: #ef4444;
            color: #ef4444;
        }

        .stamp .stamp-icon {
            font-size: 22px;
            margin-bottom: 2px;
        }

        /* ── Footer ── */
        .receipt-footer {
            background: #f8fafc;
            border-top: 1px solid #e2e8f0;
            padding: 20px 40px;
            display: flex;
            justify-content: space-between;
            align-items: center;
            font-size: 12px;
            color: #94a3b8;
        }

        .receipt-footer strong {
            color: #475569;
        }

        /* ── Action buttons ── */
        .action-buttons {
            text-align: center;
            margin-top: 28px;
            display: flex;
            gap: 12px;
            justify-content: center;
        }

        .btn {
            padding: 13px 28px;
            border: none;
            border-radius: 8px;
            font-size: 14px;
            font-weight: 700;
            cursor: pointer;
            transition: all 0.2s;
            display: inline-flex;
            align-items: center;
            gap: 8px;
            text-decoration: none;
        }

        .btn-print {
            background: #10b981;
            color: #fff;
        }

        .btn-print:hover {
            background: #059669;
            transform: translateY(-1px);
        }

        .btn-back {
            background: #64748b;
            color: #fff;
        }

        .btn-back:hover {
            background: #475569;
            transform: translateY(-1px);
        }

        /* ── Print styles ── */
        @media print {
            body {
                background: #fff;
                padding: 0;
            }

            .receipt-container {
                box-shadow: none;
                border-radius: 0;
            }

            .action-buttons {
                display: none !important;
            }

            * {
                -webkit-print-color-adjust: exact !important;
                print-color-adjust: exact !important;
            }
        }
    </style>
</head>

<body>
    <div class="receipt-container">

        <!-- Header -->
        <div class="receipt-header">
            <div class="gym-brand">
                <div class="gym-logo">💪</div>
                <div>
                    <div class="gym-name">SMART GYM</div>
                    <div class="gym-sub">Your Fitness Partner</div>
                </div>
            </div>
            <div class="receipt-meta">
                <div class="receipt-label">Payment Receipt</div>
                <div class="receipt-no"><?php echo $receiptNo; ?></div>
                <div class="receipt-date"><?php echo $generatedAt; ?></div>
            </div>
        </div>

        <!-- Status Banner -->
        <div class="status-banner status-<?php echo strtolower($payment['status']); ?>">
            <?php
            $icons = ['Paid' => '✅', 'Pending' => '⏳', 'Overdue' => '⚠️'];
            echo ($icons[$payment['status']] ?? '●') . ' ' . strtoupper($payment['status']) . ' — Payment ' . ($payment['status'] === 'Paid' ? 'Successfully Received' : ($payment['status'] === 'Pending' ? 'Awaiting Confirmation' : 'Past Due Date'));
            ?>
        </div>

        <!-- Body -->
        <div class="receipt-body">

            <!-- Amount -->
            <div class="amount-box">
                <div>
                    <div class="amount-box-label">Amount <?php echo $payment['status'] === 'Paid' ? 'Paid' : ($payment['status'] === 'Pending' ? 'Due' : 'Overdue'); ?></div>
                    <div class="amount-box-value">₹<?php echo number_format($payment['amount'], 2); ?></div>
                </div>
                <div style="text-align:right;">
                    <?php if ($payment['membership_type']): ?>
                        <div class="amount-box-plan"><?php echo htmlspecialchars($payment['membership_type']); ?> Plan</div>
                    <?php endif; ?>
                    <!-- payment method removed -->
                </div>
            </div>

            <!-- Stamp -->
            <div class="stamp-wrapper">
                <div class="stamp stamp-<?php echo strtolower($payment['status']); ?>">
                    <div class="stamp-icon"><?php echo $payment['status'] === 'Paid' ? '✓' : ($payment['status'] === 'Pending' ? '⏳' : '!'); ?></div>
                    <?php echo strtoupper($payment['status']); ?>
                </div>
            </div>

            <!-- Two-column info -->
            <div class="two-col">
                <!-- Member Info -->
                <div class="info-block">
                    <div class="info-block-title">Member Information</div>
                    <div class="info-row">
                        <span class="info-label">Full Name</span>
                        <span class="info-value"><?php echo htmlspecialchars($payment['member_name']); ?></span>
                    </div>
                    <div class="info-row">
                        <span class="info-label">Email</span>
                        <span class="info-value" style="font-size:12px;"><?php echo htmlspecialchars($payment['member_email']); ?></span>
                    </div>
                    <div class="info-row">
                        <span class="info-label">Phone</span>
                        <span class="info-value"><?php echo htmlspecialchars($payment['phone'] ?: 'N/A'); ?></span>
                    </div>
                    <?php if ($payment['membership_type']): ?>
                        <div class="info-row">
                            <span class="info-label">Membership</span>
                            <span class="info-value"><?php echo htmlspecialchars($payment['membership_type']); ?></span>
                        </div>
                    <?php endif; ?>
                    <?php if ($payment['expiry_date']): ?>
                        <div class="info-row">
                            <span class="info-label">Valid Until</span>
                            <span class="info-value"><?php echo date('d M Y', strtotime($payment['expiry_date'])); ?></span>
                        </div>
                    <?php endif; ?>
                </div>

                <!-- Payment Details -->
                <div class="info-block">
                    <div class="info-block-title">Payment Details</div>
                    <div class="info-row">
                        <span class="info-label">Receipt No.</span>
                        <span class="info-value"><?php echo $receiptNo; ?></span>
                    </div>
                    <div class="info-row">
                        <span class="info-label">Payment Date</span>
                        <span class="info-value"><?php echo $paymentDate; ?></span>
                    </div>
                    <!-- payment method removed -->
                    <div class="info-row">
                        <span class="info-label">Status</span>
                        <span class="info-value">
                            <?php echo htmlspecialchars($payment['status']); ?>
                        </span>
                    </div>
                    <div class="info-row">
                        <span class="info-label">Amount</span>
                        <span class="info-value" style="color:#10b981;">₹<?php echo number_format($payment['amount'], 2); ?></span>
                    </div>
                </div>
            </div>

            <!-- Description -->
            <?php if (!empty($payment['description'])): ?>
                <div class="desc-box">
                    <div class="desc-title">Note / Description</div>
                    <?php echo htmlspecialchars($payment['description']); ?>
                </div>
            <?php endif; ?>

        </div><!-- /receipt-body -->

        <!-- Footer -->
        <div class="receipt-footer">
            <div>Thank you for your payment! 🙏 <strong>Smart Gym</strong></div>
            <div>Generated: <?php echo $generatedAt; ?></div>
        </div>

    </div><!-- /receipt-container -->

    <!-- Action Buttons -->
    <div class="action-buttons">
        <button class="btn btn-print" onclick="window.print();">
            🖨️ Print / Save as PDF
        </button>
        <button class="btn btn-back" onclick="window.history.back();">
            ← Back
        </button>
    </div>

</body>

</html>