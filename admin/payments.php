<?php
// Admin - Payments Management
// Real payments table schema: id, member_id (FK→members.id), amount, payment_date (DATE, nullable),
// payment_method ENUM('Cash','Card','UPI','Bank Transfer'), status ENUM('Paid','Pending','Overdue'),
// description (text), created_at

require_once '../includes/db.php';
require_once '../includes/auth.php';
require_once '../includes/header.php';

requireAdmin();

$base = rtrim(BASE_URL, '/');

$message = '';

// Pre-fill form for editing
$editPayment = null;

// Handle Delete Payment
if ($_SERVER['REQUEST_METHOD'] === 'GET' && isset($_GET['action'])) {
    if ($_GET['action'] === 'delete' && isset($_GET['id'])) {
        $paymentId = intval($_GET['id']);
        execute("DELETE FROM payments WHERE id = ?", [$paymentId]);
        $message = showSuccess('Payment deleted successfully!');
        logActivity($_SESSION['user_id'], 'Delete Payment', "Payment ID: $paymentId");
    } elseif ($_GET['action'] === 'edit' && isset($_GET['id'])) {
        $editPayment = fetchOne("SELECT * FROM payments WHERE id = ?", [intval($_GET['id'])]);
    }
}

// Handle Add/Update Payment
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $paymentId     = isset($_POST['payment_id']) ? intval($_POST['payment_id']) : 0;
    $memberId      = intval($_POST['member_id'] ?? 0);
    $amount        = floatval($_POST['amount'] ?? 0);
    $paymentDate   = $_POST['payment_date'] ?: date('Y-m-d');
    $status        = $_POST['status'] ?? 'Pending';
    $paymentMethod = 'Cash'; // Default to Cash, removing from UI
    $description   = trim($_POST['description'] ?? '');

    if ($memberId && $amount > 0) {
        if ($paymentId > 0) {
            $query = "UPDATE payments SET member_id = ?, amount = ?, payment_date = ?, payment_method = ?, status = ?, description = ? WHERE id = ?";
            execute($query, [$memberId, $amount, $paymentDate, $paymentMethod, $status, $description, $paymentId]);
            $message = showSuccess('Payment updated successfully!');
            logActivity($_SESSION['user_id'], 'Update Payment', "Payment ID: $paymentId, Amount: ₹$amount");
        } else {
            $query = "INSERT INTO payments (member_id, amount, payment_date, payment_method, status, description) VALUES (?, ?, ?, ?, ?, ?)";
            execute($query, [$memberId, $amount, $paymentDate, $paymentMethod, $status, $description]);
            $message = showSuccess('Payment recorded successfully!');
        }

        // If payment is marked Paid, activate the membership based on plan duration (all plans = 1 month)
        if ($status === 'Paid') {
            // All membership plans are 1 month
            $expiryDate = date('Y-m-d', strtotime("$paymentDate +1 month"));
            execute("UPDATE members SET status = 'Active', start_date = ?, expiry_date = ? WHERE user_id = ?", [$paymentDate, $expiryDate, $memberId]);
        }

        header('Location: ' . rtrim(BASE_URL, '/') . '/admin/payments.php?msg=saved');
        exit;
    } else {
        $message = showError('Member and amount are required!');
    }
}

if (isset($_GET['msg']) && $_GET['msg'] === 'saved' && !$message) {
    $message = showSuccess('Payment saved successfully!');
}

// Statistics
$totalRevenue  = fetchOne("SELECT COALESCE(SUM(amount), 0) as total FROM payments WHERE status = 'Paid'")['total'] ?? 0;
$pendingAmount = fetchOne("SELECT COALESCE(SUM(amount), 0) as total FROM payments WHERE status = 'Pending'")['total'] ?? 0;
$overdueAmount = fetchOne("SELECT COALESCE(SUM(amount), 0) as total FROM payments WHERE status = 'Overdue'")['total'] ?? 0;

// IMPORTANT: payments.member_id FK → users.id
// So we join payments → users directly, then users → members for membership_type
$payments = fetchAll("
    SELECT p.*, u.name, m.membership_type
    FROM payments p
    JOIN users   u ON p.member_id = u.id
    LEFT JOIN members m ON m.user_id = u.id
    ORDER BY p.id DESC LIMIT 100
");

// Members for dropdown (payments.member_id = users.id, so use user_id as value)
$members = fetchAll("SELECT m.id as member_id, u.id as user_id, u.name, m.membership_type, m.status FROM members m JOIN users u ON m.user_id = u.id ORDER BY u.name");

// Members with overdue/pending (join payments → users directly)
$dueMembers = fetchAll("
    SELECT DISTINCT u.id, u.name, SUM(p.amount) as due_amount
    FROM payments p
    JOIN users u ON p.member_id = u.id
    WHERE p.status IN ('Pending','Overdue')
    GROUP BY u.id, u.name
    ORDER BY due_amount DESC
");

// Payments where member reported they've paid (awaiting admin verification)
$awaitingVerification = fetchAll("
    SELECT p.*, u.name, m.membership_type
    FROM payments p
    JOIN users   u ON p.member_id = u.id
    LEFT JOIN members m ON m.user_id = u.id
    WHERE p.description LIKE '%[AWAITING_VERIFICATION:%]%'
    AND p.status IN ('Pending','Overdue')
    ORDER BY p.id DESC
");

echo getHeader('Payment Management');
?>

<div class="stats-grid">
    <div class="stat-card">
        <div class="stat-icon"><i class="fas fa-money-bill"></i></div>
        <div class="stat-label">Total Revenue (Paid)</div>
        <div class="stat-value">₹<?php echo number_format($totalRevenue, 0); ?></div>
    </div>
    <div class="stat-card">
        <div class="stat-icon"><i class="fas fa-hourglass"></i></div>
        <div class="stat-label">Pending Payments</div>
        <div class="stat-value">₹<?php echo number_format($pendingAmount, 0); ?></div>
    </div>
    <div class="stat-card">
        <div class="stat-icon"><i class="fas fa-exclamation-circle"></i></div>
        <div class="stat-label">Overdue Amount</div>
        <div class="stat-value">₹<?php echo number_format($overdueAmount, 0); ?></div>
    </div>
    <div class="stat-card">
        <div class="stat-icon"><i class="fas fa-users"></i></div>
        <div class="stat-label">Members with Due</div>
        <div class="stat-value"><?php echo count($dueMembers); ?></div>
    </div>
</div>

<?php if (!empty($awaitingVerification)): ?>
    <!-- ═══════════ UPI Verification Alert ═══════════ -->
    <div style="background:linear-gradient(135deg,rgba(245,158,11,0.13),rgba(245,158,11,0.06));border:2px solid rgba(245,158,11,0.5);border-radius:14px;padding:20px 24px;margin-bottom:24px;box-shadow:0 0 24px rgba(245,158,11,0.12);">
        <div style="display:flex;align-items:center;gap:12px;margin-bottom:16px;">
            <div style="background:rgba(245,158,11,0.2);border-radius:50%;width:40px;height:40px;display:flex;align-items:center;justify-content:center;flex-shrink:0;">
                <i class="fas fa-bell" style="color:#f59e0b;font-size:1.1rem;"></i>
            </div>
            <div>
                <strong style="color:#fbbf24;font-size:1rem;">
                    <?php echo count($awaitingVerification); ?> UPI Payment<?php echo count($awaitingVerification) > 1 ? 's' : ''; ?> Awaiting Verification
                </strong>
                <div style="color:#94a3b8;font-size:0.8rem;">Members have reported completing these payments. Confirm to activate their memberships.</div>
            </div>
        </div>
        <div style="display:flex;flex-direction:column;gap:10px;">
            <?php foreach ($awaitingVerification as $av):
                // Extract reported time from marker
                preg_match('/\[AWAITING_VERIFICATION:([^\]]+)\]/', $av['description'] ?? '', $m2);
                $reportedAt = $m2[1] ?? 'recently';
            ?>
                <div style="background:rgba(0,0,0,0.25);border-radius:10px;padding:14px 18px;display:flex;align-items:center;gap:14px;flex-wrap:wrap;">
                    <div style="flex:1;min-width:200px;">
                        <div style="font-weight:700;color:#e2e8f0;font-size:0.9rem;">
                            <?php echo htmlspecialchars($av['name']); ?>
                            <span class="badge badge-info" style="margin-left:6px;font-size:0.7rem;"><?php echo htmlspecialchars($av['membership_type']); ?></span>
                        </div>
                        <div style="color:#94a3b8;font-size:0.78rem;margin-top:2px;">
                            ₹<?php echo number_format($av['amount'], 0); ?> &nbsp;·&nbsp; Reported at <?php echo htmlspecialchars($reportedAt); ?>
                        </div>
                    </div>
                    <button onclick="confirmPayment(<?php echo $av['id']; ?>, this)"
                        style="background:linear-gradient(135deg,#10b981,#059669);color:#fff;border:none;padding:9px 20px;border-radius:9px;font-weight:700;font-size:0.83rem;cursor:pointer;white-space:nowrap;display:inline-flex;align-items:center;gap:6px;">
                        <i class="fas fa-check-circle"></i> Confirm &amp; Activate
                    </button>
                </div>
            <?php endforeach; ?>
        </div>
    </div>
<?php endif; ?>
<!-- ═══ End Verification Alert ═══ -->

<div class="row" style="display: grid; grid-template-columns: repeat(auto-fit, minmax(480px, 1fr)); gap: 20px;">
    <!-- Record/Edit Payment Form -->
    <div class="card">
        <div class="card-header">
            <h2>
                <i class="fas fa-<?php echo $editPayment ? 'edit' : 'plus'; ?>"></i>
                <?php echo $editPayment ? 'Edit Payment #' . str_pad($editPayment['id'], 5, '0', STR_PAD_LEFT) : 'Record Payment'; ?>
            </h2>
        </div>
        <div class="card-body">
            <?php if ($message) echo $message; ?>

            <form method="POST">
                <?php if ($editPayment): ?>
                    <input type="hidden" name="payment_id" value="<?php echo $editPayment['id']; ?>">
                <?php endif; ?>

                <div class="form-group">
                    <label for="member_id">Member *</label>
                    <select id="member_id" name="member_id" required onchange="autoFillAmount()">
                        <option value="">Select Member</option>
                        <?php foreach ($members as $m): ?>
                            <option value="<?php echo $m['user_id']; ?>"
                                data-membership="<?php echo htmlspecialchars($m['membership_type']); ?>"
                                <?php echo ($editPayment && $editPayment['member_id'] == $m['user_id']) ? 'selected' : ''; ?>>
                                <?php echo htmlspecialchars($m['name']); ?> (<?php echo $m['status'] !== 'Active' ? 'Inactive - ' : ''; ?><?php echo htmlspecialchars($m['membership_type']); ?>)
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="form-group">
                    <label for="amount">Amount (₹) *</label>
                    <input type="number" id="amount" name="amount" step="0.01" min="0" required
                        value="<?php echo $editPayment ? $editPayment['amount'] : ''; ?>">
                </div>

                <div class="form-row">
                    <div class="form-group">
                        <label for="payment_date">Payment Date *</label>
                        <input type="date" id="payment_date" name="payment_date"
                            value="<?php echo $editPayment ? $editPayment['payment_date'] : date('Y-m-d'); ?>" required>
                    </div>
                    <div class="form-group">
                        <label for="status">Status</label>
                        <select id="status" name="status">
                            <?php foreach (['Paid', 'Pending', 'Overdue'] as $s): ?>
                                <option value="<?php echo $s; ?>" <?php echo (!$editPayment && $s === 'Pending') || ($editPayment && $editPayment['status'] === $s) ? 'selected' : ''; ?>><?php echo $s; ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>

                <!-- Payment method removed -->

                <div class="form-group">
                    <label for="description">Description / Notes</label>
                    <textarea id="description" name="description" placeholder="Optional notes..."><?php echo $editPayment ? htmlspecialchars($editPayment['description']) : ''; ?></textarea>
                </div>

                <div style="display:flex;gap:10px;">
                    <button type="submit" class="btn btn-primary">
                        <i class="fas fa-save"></i> <?php echo $editPayment ? 'Update Payment' : 'Record Payment'; ?>
                    </button>
                    <?php if ($editPayment): ?>
                        <a href="<?php echo $base; ?>/admin/payments.php" class="btn btn-secondary">
                            <i class="fas fa-times"></i> Cancel
                        </a>
                    <?php endif; ?>
                </div>
            </form>
        </div>
    </div>

    <!-- Members with Due Payments -->
    <div class="card">
        <div class="card-header">
            <h2><i class="fas fa-users"></i> Members with Due Payments</h2>
        </div>
        <div class="card-body">
            <?php if (empty($dueMembers)): ?>
                <p style="text-align: center; color: #2ed573;">All members are up to date! ✓</p>
            <?php else: ?>
                <div class="table-responsive">
                    <table>
                        <thead>
                            <tr>
                                <th>Member</th>
                                <th>Due Amount</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($dueMembers as $member): ?>
                                <tr>
                                    <td><?php echo htmlspecialchars($member['name']); ?></td>
                                    <td style="color: #ff4757;">₹<?php echo number_format($member['due_amount'], 2); ?></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </div>
    </div>
</div>

<!-- All Payments Table -->
<div class="card">
    <div class="card-header">
        <h2><i class="fas fa-history"></i> Payment History</h2>
        <div style="margin-top: 15px; display: flex; gap: 10px; flex-wrap: wrap;">
            <button class="btn btn-small btn-primary" onclick="window.print();" title="Print">
                <i class="fas fa-print"></i> Print
            </button>
            <button class="btn btn-small btn-secondary" onclick="exportToCSV();">
                <i class="fas fa-download"></i> Export CSV
            </button>
        </div>
    </div>
    <div class="card-body">
        <?php if (empty($payments)): ?>
            <p style="text-align:center;color:#888;padding:30px;">
                <i class="fas fa-info-circle"></i> No payment records yet. Add a member or record a payment above.
            </p>
        <?php else: ?>
            <div class="table-responsive">
                <table style="width: 100%; border-collapse: collapse;">
                    <thead>
                        <tr>
                            <th style="text-align:left;padding:12px;border-bottom:2px solid #94a3b8;">Receipt #</th>
                            <th style="text-align:left;padding:12px;border-bottom:2px solid #94a3b8;">Member</th>
                            <th style="text-align:left;padding:12px;border-bottom:2px solid #94a3b8;">Plan</th>
                            <th style="text-align:right;padding:12px;border-bottom:2px solid #94a3b8;">Amount</th>
                            <th style="text-align:left;padding:12px;border-bottom:2px solid #94a3b8;">Date</th>
                            <th style="text-align:center;padding:12px;border-bottom:2px solid #94a3b8;">Status</th>
                            <th style="text-align:center;padding:12px;border-bottom:2px solid #94a3b8;">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($payments as $payment):
                            $statusClass = $payment['status'] === 'Paid' ? 'badge-success' : ($payment['status'] === 'Overdue' ? 'badge-danger' : 'badge-warning');
                        ?>
                            <?php
                            // Build Generic UPI link for this payment's plan (manual qr)
                            $upiLink = "../member/upi-scanner.php?payment_id=" . $payment['id'];
                            ?>
                            <tr style="border-bottom:1px solid #1a2332;">
                                <td style="padding:12px;">#<?php echo str_pad($payment['id'], 5, '0', STR_PAD_LEFT); ?></td>
                                <td style="padding:12px;"><?php echo htmlspecialchars($payment['name']); ?></td>
                                <td style="padding:12px;"><span class="badge badge-info"><?php echo htmlspecialchars($payment['membership_type']); ?></span></td>
                                <td style="text-align:right;padding:12px;"><strong style="color:#10b981;">₹<?php echo number_format($payment['amount'], 2); ?></strong></td>
                                <td style="padding:12px;"><?php echo $payment['payment_date'] ? date('d-m-Y', strtotime($payment['payment_date'])) : '—'; ?></td>
                                <td style="text-align:center;padding:12px;"><span class="badge <?php echo $statusClass; ?>"><?php echo $payment['status']; ?></span></td>
                                <td style="text-align:center;padding:12px;white-space:nowrap;">
                                    <a href="payment-receipt.php?id=<?php echo $payment['id']; ?>" class="btn btn-small btn-primary" target="_blank" title="Receipt" style="padding:6px 10px;font-size:12px;display:inline-block;margin-right:4px;">
                                        <i class="fas fa-file-pdf"></i>
                                    </a>
                                    <?php if ($payment['status'] !== 'Paid' && !empty($upiLink)): ?>
                                        <a href="<?php echo htmlspecialchars($upiLink); ?>" target="_blank" rel="noopener"
                                            title="Open UPI Payment Page (<?php echo htmlspecialchars($payment['membership_type']); ?> Plan)"
                                            style="padding:6px 10px;font-size:12px;display:inline-block;margin-right:4px;background:linear-gradient(135deg,#10b981,#059669);color:#fff;border-radius:5px;text-decoration:none;">
                                            <i class="fas fa-qrcode"></i>
                                        </a>
                                    <?php endif; ?>
                                    <a href="?action=edit&id=<?php echo $payment['id']; ?>" class="btn btn-small btn-secondary" title="Edit" style="padding:6px 10px;font-size:12px;display:inline-block;margin-right:4px;">
                                        <i class="fas fa-edit"></i>
                                    </a>
                                    <a href="?action=delete&id=<?php echo $payment['id']; ?>" class="btn btn-small btn-danger" data-confirm="Delete payment #<?php echo str_pad($payment['id'], 5, '0', STR_PAD_LEFT); ?>? This cannot be undone." style="padding:6px 10px;font-size:12px;display:inline-block;">
                                        <i class="fas fa-trash"></i>
                                    </a>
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
    const membershipPrices = {
        'Basic': 1500,
        'Premium': 3000,
        'Elite': 5000
    };

    function autoFillAmount() {
        const sel = document.getElementById('member_id');
        const membership = sel.options[sel.selectedIndex]?.getAttribute('data-membership');
        const amtField = document.getElementById('amount');
        if (membership && membershipPrices[membership] && !amtField.value) {
            amtField.value = membershipPrices[membership];
        }
    }

    function exportToCSV() {
        let csv = 'Receipt,Member,Plan,Amount,Date,Status\n';
        document.querySelectorAll('table tbody tr').forEach(row => {
            const cells = row.querySelectorAll('td');
            const rowData = Array.from(cells).slice(0, 6)
                .map(cell => '"' + cell.textContent.trim().replace(/"/g, '""') + '"').join(',');
            csv += rowData + '\n';
        });
        const blob = new Blob([csv], {
            type: 'text/csv'
        });
        const url = window.URL.createObjectURL(blob);
        const a = document.createElement('a');
        a.href = url;
        a.download = 'payments_' + new Date().toISOString().split('T')[0] + '.csv';
        a.click();
        window.URL.revokeObjectURL(url);
    }

    function confirmPayment(paymentId, btn) {
        btn.disabled = true;
        btn.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Activating...';

        fetch('<?php echo $base; ?>/api/confirm-payment.php', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json'
                },
                body: JSON.stringify({
                    payment_id: paymentId
                })
            })
            .then(r => r.json())
            .then(data => {
                if (data.success) {
                    // Remove the row from the notification panel
                    const row = btn.closest('div[style*="background:rgba(0,0,0"]');
                    if (row) {
                        row.style.transition = 'opacity 0.4s';
                        row.style.opacity = '0';
                        setTimeout(() => row.remove(), 400);
                    }
                    // Show a toast-like confirmation
                    const toast = document.createElement('div');
                    toast.innerHTML = '<i class="fas fa-check-circle"></i> Membership activated! Expires: ' + (data.expiry_date || '');
                    toast.style.cssText = 'position:fixed;bottom:24px;right:24px;background:#10b981;color:#fff;padding:14px 22px;border-radius:12px;font-weight:700;font-size:0.9rem;z-index:9999;box-shadow:0 8px 24px rgba(16,185,129,0.4);';
                    document.body.appendChild(toast);
                    setTimeout(() => {
                        toast.style.opacity = '0';
                        toast.style.transition = 'opacity 0.5s';
                        setTimeout(() => toast.remove(), 500);
                    }, 4000);
                    // Reload table after 1.5s to update status
                    setTimeout(() => location.reload(), 1500);
                } else {
                    btn.disabled = false;
                    btn.innerHTML = '<i class="fas fa-check-circle"></i> Confirm & Activate';
                    alert(data.error || 'Failed to confirm payment.');
                }
            })
            .catch(() => {
                btn.disabled = false;
                btn.innerHTML = '<i class="fas fa-check-circle"></i> Confirm & Activate';
                alert('Network error. Please try again.');
            });
    }
</script>

<?php echo getFooter(); ?>