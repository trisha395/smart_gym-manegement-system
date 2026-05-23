<?php
// Admin - Expired Members Management

require_once '../includes/db.php';
require_once '../includes/auth.php';
require_once '../includes/header.php';

requireAdmin();

$message = '';

// Handle renewal/status updates
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    $memberId = intval($_POST['member_id'] ?? 0);
    
    if ($action === 'renew' && $memberId) {
        $newExpiryDate = $_POST['new_expiry_date'] ?? null;
        $newStatus = $_POST['new_status'] ?? 'Active';
        
        if ($newExpiryDate) {
            $query = "UPDATE members SET expiry_date = ?, status = ? WHERE id = ?";
            execute($query, [$newExpiryDate, $newStatus, $memberId]);
            $message = showSuccess('Membership renewed successfully!');
            logActivity($_SESSION['user_id'], 'Renew Membership', "Member ID: $memberId, New Expiry: $newExpiryDate");
        } else {
            $message = showError('Please select a new expiry date!');
        }
    } elseif ($action === 'deactivate' && $memberId) {
        execute("UPDATE members SET status = 'Inactive' WHERE id = ?", [$memberId]);
        $message = showSuccess('Member deactivated!');
        logActivity($_SESSION['user_id'], 'Deactivate Member', "Member ID: $memberId");
    }
}

// Get expired memberships
$expiredMembers = fetchAll("
    SELECT m.id, m.user_id, m.membership_type, m.start_date, m.expiry_date, m.status, 
           u.name, u.email, 
           DATEDIFF(NOW(), m.expiry_date) as days_expired,
           (SELECT COUNT(*) FROM payments WHERE member_id = m.user_id AND status = 'Pending') as pending_payments
    FROM members m 
    JOIN users u ON m.user_id = u.id 
    WHERE m.expiry_date < DATE(NOW())
    ORDER BY m.expiry_date DESC
");

// Get members expiring soon (within 7 days)
$expiringMembers = fetchAll("
    SELECT m.id, m.user_id, m.membership_type, m.start_date, m.expiry_date, m.status,
           u.name, u.email,
           DATEDIFF(m.expiry_date, NOW()) as days_until_expiry
    FROM members m 
    JOIN users u ON m.user_id = u.id 
    WHERE m.expiry_date >= DATE(NOW()) AND m.expiry_date <= DATE_ADD(NOW(), INTERVAL 7 DAY) AND m.status = 'Active'
    ORDER BY m.expiry_date ASC
");

// Statistics
$totalExpired = count($expiredMembers);
$totalExpiringMembers = count($expiringMembers);
$totalRevenueLost = fetchOne("SELECT COALESCE(SUM(p.amount), 0) as total FROM payments p 
                              JOIN users u ON p.member_id = u.id 
                              JOIN members m ON m.user_id = u.id 
                              WHERE m.expiry_date < DATE(NOW()) AND p.status IN ('Pending', 'Overdue')")['total'];

echo getHeader('Expired & Expiring Memberships', 'Manage expired and soon-to-expire memberships');
?>

<div class="stats-grid">
    <div class="stat-card">
        <div class="stat-icon"><i class="fas fa-exclamation-circle"></i></div>
        <div class="stat-label">Expired Memberships</div>
        <div class="stat-value"><?php echo $totalExpired; ?></div>
        <div class="stat-change negative"><?php echo $totalExpired > 0 ? 'Action needed' : 'None'; ?></div>
    </div>
    
    <div class="stat-card">
        <div class="stat-icon"><i class="fas fa-clock"></i></div>
        <div class="stat-label">Expiring Soon (7 days)</div>
        <div class="stat-value"><?php echo $totalExpiringMembers; ?></div>
        <div class="stat-change warning">Send reminders</div>
    </div>
    
    <div class="stat-card">
        <div class="stat-icon"><i class="fas fa-money-bill"></i></div>
        <div class="stat-label">Pending Revenue</div>
        <div class="stat-value">₹<?php echo number_format($totalRevenueLost, 0); ?></div>
        <div class="stat-change">From expired members</div>
    </div>
</div>

<!-- Expiring Soon Section -->
<div class="card">
    <div class="card-header">
        <h2><i class="fas fa-clock"></i> Members Expiring Soon (Within 7 Days)</h2>
    </div>
    <div class="card-body">
        <?php if (empty($expiringMembers)): ?>
        <p style="text-align: center; color: #2ed573;">All memberships are healthy! ✓</p>
        <?php else: ?>
        <div class="table-responsive">
            <table>
                <thead>
                    <tr>
                        <th>Member</th>
                        <th>Email</th>
                        <th>Type</th>
                        <th>Expiry Date</th>
                        <th>Days Left</th>
                        <th>Action</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($expiringMembers as $member): 
                        $daysClass = $member['days_until_expiry'] <= 3 ? 'negative' : 'warning';
                    ?>
                    <tr>
                        <td><?php echo htmlspecialchars($member['name']); ?></td>
                        <td><?php echo htmlspecialchars($member['email']); ?></td>
                        <td><span class="badge badge-info"><?php echo htmlspecialchars($member['membership_type']); ?></span></td>
                        <td><?php echo date('d M Y', strtotime($member['expiry_date'])); ?></td>
                        <td style="color: #ff6b7a; font-weight: bold;"><?php echo $member['days_until_expiry']; ?> days</td>
                        <td>
                            <form method="POST" style="display: inline;">
                                <input type="hidden" name="action" value="renew">
                                <input type="hidden" name="member_id" value="<?php echo $member['id']; ?>">
                                <input type="date" name="new_expiry_date" value="<?php echo date('Y-m-d', strtotime('+1 month')); ?>" style="width: 150px; padding: 5px;">
                                <button type="submit" class="btn btn-small btn-primary">Renew</button>
                            </form>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <?php endif; ?>
    </div>
</div>

<!-- Expired Members Section -->
<div class="card">
    <div class="card-header">
        <h2><i class="fas fa-ban"></i> Expired Memberships</h2>
    </div>
    <div class="card-body">
        <?php if ($message) echo $message; ?>
        
        <?php if (empty($expiredMembers)): ?>
        <p style="text-align: center; color: #2ed573;">No expired memberships! ✓</p>
        <?php else: ?>
        <div class="table-responsive">
            <table>
                <thead>
                    <tr>
                        <th>Member</th>
                        <th>Email</th>
                        <th>Type</th>
                        <th>Expired Since</th>
                        <th>Days Expired</th>
                        <th>Pending Payments</th>
                        <th>Status</th>
                        <th>Action</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($expiredMembers as $member): ?>
                    <tr>
                        <td><?php echo htmlspecialchars($member['name']); ?></td>
                        <td><?php echo htmlspecialchars($member['email']); ?></td>
                        <td><span class="badge badge-info"><?php echo htmlspecialchars($member['membership_type']); ?></span></td>
                        <td><?php echo date('d M Y', strtotime($member['expiry_date'])); ?></td>
                        <td style="color: #ff4757; font-weight: bold;"><?php echo $member['days_expired']; ?> days</td>
                        <td>
                            <?php if ($member['pending_payments'] > 0): ?>
                            <span class="badge badge-warning"><?php echo $member['pending_payments']; ?> pending</span>
                            <?php else: ?>
                            <span class="badge badge-success">Clear</span>
                            <?php endif; ?>
                        </td>
                        <td><span class="badge <?php echo $member['status'] === 'Active' ? 'badge-warning' : 'badge-danger'; ?>"><?php echo htmlspecialchars($member['status']); ?></span></td>
                        <td>
                            <form method="POST" style="display: inline; white-space: nowrap;">
                                <input type="hidden" name="action" value="renew">
                                <input type="hidden" name="member_id" value="<?php echo $member['id']; ?>">
                                <input type="date" name="new_expiry_date" value="<?php echo date('Y-m-d', strtotime('+1 month')); ?>" style="width: 130px; padding: 4px;">
                                <select name="new_status" style="width: 80px; padding: 4px;">
                                    <option value="Active">Active</option>
                                    <option value="Inactive">Inactive</option>
                                </select>
                                <button type="submit" class="btn btn-small btn-success">Renew</button>
                            </form>
                            <form method="POST" style="display: inline;">
                                <input type="hidden" name="action" value="deactivate">
                                <input type="hidden" name="member_id" value="<?php echo $member['id']; ?>">
                                <button type="submit" class="btn btn-small btn-secondary" data-confirm="Mark this member as inactive?">Deactivate</button>
                            </form>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <?php endif; ?>
    </div>
</div>

<?php echo getFooter(); ?>
