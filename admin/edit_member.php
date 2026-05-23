<?php
// Admin - Edit Member
require_once '../includes/db.php';
require_once '../includes/auth.php';
require_once '../includes/header.php';

requireAdmin();

$message = '';
$memberId = $_GET['id'] ?? '';

if (!$memberId) {
    header("Location: manage_members.php");
    exit;
}

// Get member details
$editMember = fetchOne(
    "SELECT m.id, m.user_id, m.age, m.gender, m.phone,
            COALESCE(NULLIF(m.membership_type,''), 'Basic') AS membership_type,
            m.start_date, m.expiry_date, m.status,
            u.name, u.email
     FROM members m JOIN users u ON m.user_id = u.id WHERE m.id = ?",
    [$memberId]
);

if (!$editMember) {
    header("Location: manage_members.php?error=not_found");
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $name = trim($_POST['name'] ?? '');
    $email = trim($_POST['email'] ?? '');
    $phone = trim($_POST['phone'] ?? '');
    $age = intval($_POST['age'] ?? 0);
    $gender = $_POST['gender'] ?? '';
    $membershipType = $_POST['membership_type'] ?? 'Basic';
    $startDate = $_POST['start_date'] ?? '';
    $expiryDate = $_POST['expiry_date'] ?? '';
    $password = trim($_POST['password'] ?? '');

    if (empty($name) || empty($email) || empty($startDate) || empty($expiryDate)) {
        $message = showError('Required fields are missing!');
    } elseif (strlen($phone) !== 10) {
        $message = showError('Phone number must be exactly 10 digits!');
    } else {
        // Update existing member details
        $query = "UPDATE members SET age = ?, gender = ?, phone = ?, membership_type = ?, start_date = ?, expiry_date = ? WHERE id = ?";
        execute($query, [$age, $gender, $phone, $membershipType, $startDate, $expiryDate, $memberId]);

        // Update user name/email
        if ($password !== '') {
            $hashed = password_hash($password, PASSWORD_BCRYPT);
            $query = "UPDATE users SET email = ?, name = ?, password = ? WHERE id = (SELECT user_id FROM members WHERE id = ?)";
            execute($query, [$email, $name, $hashed, $memberId]);
        } else {
            $query = "UPDATE users SET email = ?, name = ? WHERE id = (SELECT user_id FROM members WHERE id = ?)";
            execute($query, [$email, $name, $memberId]);
        }

        // Sync payment amount only if a pending payment exists
        $durationMonths = (isset($_POST['duration_months']) && $_POST['duration_months'] === 'custom') ? 1 : intval($_POST['duration_months'] ?? 1);
        $durations = [
            1  => ['Basic' => 1500,  'Premium' => 3000,  'Elite' => 5000],
            3  => ['Basic' => 4000,  'Premium' => 8000,  'Elite' => 13500],
            6  => ['Basic' => 7500,  'Premium' => 15000, 'Elite' => 26000],
            12 => ['Basic' => 14000, 'Premium' => 28000, 'Elite' => 50000]
        ];
        $basePaymentAmount = isset($durations[$durationMonths]) ? $durations[$durationMonths][$membershipType] : 1500;
        $submittedAmount = floatval($_POST['payment_amount'] ?? 0);
        $paymentAmount = $submittedAmount > 0 ? $submittedAmount : $basePaymentAmount;

        $userId = $editMember['user_id'];
        $oldPayment = fetchOne(
            "SELECT * FROM payments WHERE member_id = ? AND status = 'Pending' ORDER BY id ASC LIMIT 1",
            [$userId]
        );
        if ($oldPayment) {
            $newDesc = "Initial membership payment - {$membershipType} Plan (updated by admin)";
            execute(
                "UPDATE payments SET amount = ?, description = ? WHERE id = ?",
                [$paymentAmount, $newDesc, $oldPayment['id']]
            );
        }

        logActivity($_SESSION['user_id'], 'Update Member', "Updated member: $name (ID: $memberId)");
        header("Location: manage_members.php?msg=updated");
        exit;
    }
}

echo getHeader('Edit Member');
?>

<div class="card">
    <div class="card-header" style="display: flex; justify-content: space-between; align-items: center;">
        <h2><i class="fas fa-user-edit"></i> Edit Member: <?php echo htmlspecialchars($editMember['name']); ?></h2>
        <a href="manage_members.php" class="btn btn-secondary btn-small"><i class="fas fa-arrow-left"></i> Back to List</a>
    </div>
    <div class="card-body">
        <?php if ($message) echo $message; ?>

        <form method="POST">
            <div class="form-row">
                <div class="form-group">
                    <label for="name">Full Name *</label>
                    <input type="text" id="name" name="name" required value="<?php echo htmlspecialchars($editMember['name']); ?>">
                </div>
                <div class="form-group">
                    <label for="email">Email *</label>
                    <input type="email" id="email" name="email" required value="<?php echo htmlspecialchars($editMember['email']); ?>">
                </div>
            </div>

            <div class="form-row">
                <div class="form-group">
                    <label for="phone">Phone</label>
                    <input type="tel" id="phone" name="phone" placeholder="e.g. 9876543210" value="<?php echo htmlspecialchars($editMember['phone']); ?>" oninput="this.value = this.value.replace(/[^0-9]/g, '').slice(0, 10);" maxlength="10" pattern="[0-9]{10}">
                </div>
                <div class="form-group">
                    <label for="age">Age</label>
                    <input type="number" id="age" name="age" min="15" max="100" value="<?php echo $editMember['age']; ?>">
                </div>
            </div>

            <div class="form-row">
                <div class="form-group">
                    <label for="membership_type">Membership Type *</label>
                    <select id="membership_type" name="membership_type" required onchange="updateMembershipPrice()">
                        <option value="Basic" <?php echo $editMember['membership_type'] === 'Basic' ? 'selected' : ''; ?>>Basic</option>
                        <option value="Premium" <?php echo $editMember['membership_type'] === 'Premium' ? 'selected' : ''; ?>>Premium</option>
                        <option value="Elite" <?php echo $editMember['membership_type'] === 'Elite' ? 'selected' : ''; ?>>Elite</option>
                    </select>
                </div>
                <div class="form-group">
                    <label for="duration">Duration (Ref. for Price Calculation)</label>
                    <select id="duration" name="duration_months" onchange="updateExpiryDate(); updateMembershipPrice();">
                        <option value="1">1 Month</option>
                        <option value="3">3 Months</option>
                        <option value="6">6 Months</option>
                        <option value="12">1 Year</option>
                        <option value="custom" selected>Custom (Current Expiry)</option>
                    </select>
                    <div id="membershipInfo" style="margin-top: 8px; padding: 8px; background: rgba(16, 185, 129, 0.1); border-left: 3px solid #10b981; border-radius: 4px; font-size: 12px; color: #10b981; font-weight: 600;">
                        Estimated Plan Cost: <span id="membershipPrice">₹1500</span>
                    </div>
                </div>
            </div>

            <div class="form-row">
                <div class="form-group">
                    <label for="gender">Gender</label>
                    <select id="gender" name="gender">
                        <option value="">Select Gender</option>
                        <option value="Male" <?php echo $editMember['gender'] === 'Male' ? 'selected' : ''; ?>>Male</option>
                        <option value="Female" <?php echo $editMember['gender'] === 'Female' ? 'selected' : ''; ?>>Female</option>
                        <option value="Other" <?php echo $editMember['gender'] === 'Other' ? 'selected' : ''; ?>>Other</option>
                    </select>
                </div>
                <div class="form-group">
                    <label for="password">New Password (Leave blank to keep current)</label>
                    <input type="password" id="password" name="password" autocomplete="new-password">
                </div>
            </div>

            <div class="form-row">
                <div class="form-group">
                    <label for="start_date">Start Date *</label>
                    <input type="date" id="start_date" name="start_date" required value="<?php echo $editMember['start_date']; ?>" onchange="updateExpiryDate()">
                </div>
                <div class="form-group">
                    <label for="expiry_date">Expiry Date *</label>
                    <input type="date" id="expiry_date" name="expiry_date" required value="<?php echo $editMember['expiry_date']; ?>">
                </div>
            </div>

            <?php
            // Only show payment override if there's a pending payment
            $pendingPayment = fetchOne("SELECT amount FROM payments WHERE member_id = ? AND status = 'Pending' ORDER BY id ASC LIMIT 1", [$editMember['user_id']]);
            if ($pendingPayment): ?>
                <div class="form-row">
                    <div class="form-group">
                        <label for="payment_amount">Pending Payment Amount (₹)</label>
                        <input type="number" id="payment_amount" name="payment_amount" min="0" step="0.01" placeholder="Leave blank to use plan default">
                        <div style="margin-top:6px;font-size:12px;color:#888;">Current Pending Amount: ₹<?php echo number_format($pendingPayment['amount'], 2); ?>. Set to override.</div>
                    </div>
                    <div class="form-group">
                        <label>&nbsp;</label>
                        <div style="padding:12px;background:rgba(245,158,11,0.08);border-left:3px solid #f59e0b;border-radius:4px;font-size:12px;color:#999;">
                            Changing Plan or Duration only updates the <strong>Pending</strong> registration payment.
                        </div>
                    </div>
                </div>
            <?php endif; ?>

            <div style="display: flex; gap: 15px; padding-top: 30px; border-top: 1px solid var(--border); margin-top: 30px;">
                <button type="submit" class="btn btn-primary" style="padding: 12px 30px;">
                    <i class="fas fa-save"></i> Save Changes
                </button>
                <a href="manage_members.php" class="btn btn-secondary" style="padding: 12px 30px;">
                    <i class="fas fa-times"></i> Cancel
                </a>
            </div>
        </form>
    </div>
</div>

<script>
    const planPricing = {
        1: {
            'Basic': 1500,
            'Premium': 3000,
            'Elite': 5000
        },
        3: {
            'Basic': 4000,
            'Premium': 8000,
            'Elite': 13500
        },
        6: {
            'Basic': 7500,
            'Premium': 15000,
            'Elite': 26000
        },
        12: {
            'Basic': 14000,
            'Premium': 28000,
            'Elite': 50000
        }
    };

    function updateMembershipPrice() {
        const membershipType = document.getElementById('membership_type').value;
        const duration = document.getElementById('duration').value;
        if (duration === 'custom') return;

        const price = planPricing[duration] ? planPricing[duration][membershipType] : planPricing[1][membershipType];
        document.getElementById('membershipPrice').textContent = '₹' + price.toLocaleString('en-IN');
    }

    function updateExpiryDate() {
        const startStr = document.getElementById('start_date').value;
        const duration = document.getElementById('duration').value;
        if (duration === 'custom' || !startStr) return;

        const start = new Date(startStr);
        start.setMonth(start.getMonth() + parseInt(duration));

        const y = start.getFullYear();
        const m = String(start.getMonth() + 1).padStart(2, '0');
        const d = String(start.getDate()).padStart(2, '0');

        document.getElementById('expiry_date').value = `${y}-${m}-${d}`;
    }

    document.addEventListener('DOMContentLoaded', () => {
        updateMembershipPrice();
    });
</script>

<?php echo getFooter(); ?>