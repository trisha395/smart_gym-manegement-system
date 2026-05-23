<?php
// Admin - Manage Members
// CRUD operations for member management

require_once '../includes/db.php';
require_once '../includes/auth.php';
require_once '../includes/header.php';

requireAdmin();

$message = '';
$action = $_GET['action'] ?? '';
$memberId = $_GET['id'] ?? '';

// Display success messages from redirects
if (isset($_GET['msg'])) {
    if ($_GET['msg'] === 'added') {
        $message = showSuccess('Member added successfully! Account created and payment recorded.');
    } elseif ($_GET['msg'] === 'updated') {
        $message = showSuccess('Member updated successfully!');
    }
}

if (isset($_GET['error']) && $_GET['error'] === 'not_found') {
    $message = showError('Member not found.');
}

// Handle Delete Member (Keep in list page for quick action)
if ($action === 'delete' && $memberId) {
    $memberData = fetchOne("SELECT u.name FROM members m JOIN users u ON m.user_id = u.id WHERE m.id = ?", [$memberId]);
    if ($memberData) {
        execute("DELETE FROM users WHERE id = (SELECT user_id FROM members WHERE id = ?)", [$memberId]);
        $message = showSuccess('Member deleted successfully!');
        logActivity($_SESSION['user_id'], 'Delete Member', "Deleted member: " . $memberData['name']);
    }
}

// Handle Activate/Deactivate
if ($action === 'toggle' && $memberId) {
    $member = fetchOne("SELECT status FROM members WHERE id = ?", [$memberId]);
    if ($member) {
        $newStatus = $member['status'] === 'Active' ? 'Inactive' : 'Active';
        execute("UPDATE members SET status = ? WHERE id = ?", [$newStatus, $memberId]);
        logActivity($_SESSION['user_id'], 'Toggle Member Status', "Status changed to: $newStatus");
        $message = showSuccess('Member status updated.');
    }
}

// Get all members
$search = $_GET['search'] ?? '';
$query = "SELECT m.id, m.user_id, m.age, m.gender, m.phone,
              COALESCE(NULLIF(m.membership_type,''), 'Basic') AS membership_type,
              m.start_date, m.expiry_date, m.status,
              u.name, u.email
          FROM members m JOIN users u ON m.user_id = u.id";
$params = [];

if ($search) {
    $query .= " WHERE u.name LIKE ? OR u.email LIKE ? OR m.phone LIKE ?";
    $searchTerm = "%$search%";
    $params = [$searchTerm, $searchTerm, $searchTerm];
}

$query .= " ORDER BY m.id DESC";
$members = fetchAll($query, $params);

echo getHeader('Manage Members');
?>

<div class="card">
    <div class="card-header" style="display: flex; justify-content: space-between; align-items: center;">
        <h2><i class="fas fa-users"></i> Manage Members</h2>
        <a href="add_member.php" class="btn btn-primary btn-action-mobile-fab">
            <i class="fas fa-plus"></i> <span class="hide-mobile-fab-text">Add New Member</span>
        </a>
    </div>
    <div class="card-body">
        <?php if ($message) echo $message; ?>

        <div style="margin-bottom: 20px;">
            <form method="GET" class="mobile-full-width-search" style="display: flex; gap: 10px; max-width: 600px;">
                <input
                    type="text"
                    name="search"
                    placeholder="Search by name, email, or phone..."
                    value="<?php echo htmlspecialchars($search); ?>"
                    style="flex: 1;">
                <button type="submit" class="btn btn-primary">Search</button>
                <?php if ($search): ?>
                    <a href="manage_members.php" class="btn btn-secondary">Clear</a>
                <?php endif; ?>
            </form>
        </div>

        <div class="table-responsive">
            <table>
                <thead>
                    <tr>
                        <th>Name</th>
                        <th>Email</th>
                        <th>Phone</th>
                        <th>Membership Type</th>
                        <th>Start Date</th>
                        <th>Expiry Date</th>
                        <th>Payment</th>
                        <th>Status</th>
                        <th>Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($members)): ?>
                        <tr>
                            <td colspan="9" style="text-align: center; padding: 30px; color: var(--text-muted);">No members found.</td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($members as $member):
                            $today = date('Y-m-d');
                            $status = $member['expiry_date'] < $today ? 'Expired' : $member['status'];
                            $statusClass = $status === 'Active' ? 'badge-success' : ($status === 'Expired' ? 'badge-danger' : 'badge-warning');
                            // Get latest payment for this member (payments.member_id = users.id)
                            $latestPayment = fetchOne(
                                "SELECT status FROM payments WHERE member_id = ? ORDER BY id DESC LIMIT 1",
                                [$member['user_id']]
                            );
                            $pStatus = $latestPayment['status'] ?? null;
                            $pBadge  = $pStatus === 'Paid' ? 'badge-success' : ($pStatus === 'Overdue' ? 'badge-danger' : ($pStatus ? 'badge-warning' : ''));
                        ?>
                            <tr>
                                <td><strong><?php echo htmlspecialchars($member['name']); ?></strong></td>
                                <td><?php echo htmlspecialchars($member['email']); ?></td>
                                <td><?php echo htmlspecialchars($member['phone']); ?></td>
                                <td><span class="badge badge-info"><?php echo $member['membership_type']; ?></span></td>
                                <td><?php echo date('d-m-Y', strtotime($member['start_date'])); ?></td>
                                <td><?php echo date('d-m-Y', strtotime($member['expiry_date'])); ?></td>
                                <td>
                                    <?php if ($pStatus): ?>
                                        <span class="badge <?php echo $pBadge; ?>"><?php echo $pStatus; ?></span>
                                    <?php else: ?>
                                        <span style="color:#555;">—</span>
                                    <?php endif; ?>
                                </td>
                                <td><span class="badge <?php echo $statusClass; ?>"><?php echo $status; ?></span></td>
                                <td>
                                    <div style="display: flex; gap: 5px;">
                                        <a href="edit_member.php?id=<?php echo $member['id']; ?>" class="btn btn-small btn-secondary" title="Edit Member">
                                            <i class="fas fa-edit"></i> Edit
                                        </a>
                                        <a href="?action=delete&id=<?php echo $member['id']; ?>" class="btn btn-small btn-danger"
                                            onclick="return confirm('Delete member \'<?php echo addslashes($member['name']); ?>\'? This will remove their user account and all related records.')" title="Delete Member">
                                            <i class="fas fa-trash"></i>
                                        </a>
                                    </div>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<?php echo getFooter(); ?>