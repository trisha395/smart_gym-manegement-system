<?php
// Admin - Add Member
require_once '../includes/db.php';
require_once '../includes/auth.php';
require_once '../includes/header.php';

requireAdmin();

$message = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $name = trim($_POST['name'] ?? '');
    $email = trim($_POST['email'] ?? '');
    $phone = trim($_POST['phone'] ?? '');
    $age = intval($_POST['age'] ?? 0);
    $gender = $_POST['gender'] ?? '';
    $membershipType = $_POST['membership_type'] ?? 'Basic';
    $startDate = $_POST['start_date'] ?? '';
    $expiryDate = $_POST['expiry_date'] ?? '';
    $paymentStatus = $_POST['payment_status'] ?? 'Pending';
    $password = trim($_POST['password'] ?? '');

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

    if (empty($name) || empty($email) || empty($startDate) || empty($expiryDate) || empty($password)) {
        $message = showError('All required fields must be filled!');
    } elseif (strlen($phone) !== 10) {
        $message = showError('Phone number must be exactly 10 digits!');
    } elseif (strlen($password) < 6) {
        $message = showError('Password must be at least 6 characters!');
    } else {
        // Check if user already exists
        $existingUser = fetchOne("SELECT id FROM users WHERE email = ?", [$email]);

        if ($existingUser) {
            $message = showError('A user with this email already exists!');
        } else {
            $pdo = $GLOBALS['pdo'];
            try {
                $pdo->beginTransaction();

                // Insert user first
                $hashedPassword = password_hash($password, PASSWORD_BCRYPT);
                $userQuery = "INSERT INTO users (name, email, password, role) VALUES (?, ?, ?, 'member')";
                $stmt = $pdo->prepare($userQuery);
                $stmt->execute([$name, $email, $hashedPassword]);
                $userId = $pdo->lastInsertId();

                if (!$userId) throw new Exception("Failed to create user record.");

                // Insert member
                $memberQuery = "INSERT INTO members (user_id, age, gender, phone, membership_type, start_date, expiry_date, status) VALUES (?, ?, ?, ?, ?, ?, ?, 'Active')";
                $stmt = $pdo->prepare($memberQuery);
                $stmt->execute([$userId, $age, $gender, $phone, $membershipType, $startDate, $expiryDate]);
                $newMemberId = $pdo->lastInsertId();

                if (!$newMemberId) throw new Exception("Failed to create member profile.");

                // Insert payment
                $paymentQuery = "INSERT INTO payments (member_id, amount, payment_date, payment_method, status, description, duration_months) VALUES (?, ?, ?, ?, ?, ?, ?)";
                $description = "Initial payment for $membershipType membership ($durationMonths Months)";
                $stmt = $pdo->prepare($paymentQuery);
                $stmt->execute([$userId, $paymentAmount, $startDate, 'Cash', $paymentStatus, $description, $durationMonths]);

                $pdo->commit();

                logActivity($_SESSION['user_id'], 'Add Member', "Added new member: $name (Email: $email)");
                header("Location: manage_members.php?msg=added");
                exit;
            } catch (Exception $e) {
                $pdo->rollBack();
                error_log("Add Member Error: " . $e->getMessage());
                $message = showError('Error adding member: ' . $e->getMessage());
            }
        }
    }
}

echo getHeader('Add New Member');
?>

<div class="card">
    <div class="card-header" style="display: flex; justify-content: space-between; align-items: center;">
        <h2><i class="fas fa-user-plus"></i> Add New Member</h2>
        <a href="manage_members.php" class="btn btn-secondary btn-small"><i class="fas fa-arrow-left"></i> Back to List</a>
    </div>
    <div class="card-body">
        <?php if ($message) echo $message; ?>

        <form method="POST" autocomplete="off">
            <div class="form-row">
                <div class="form-group">
                    <label for="name">Full Name *</label>
                    <input type="text" id="name" name="name" required value="<?php echo htmlspecialchars($_POST['name'] ?? ''); ?>" placeholder="Enter full name">
                </div>
                <div class="form-group">
                    <label for="email">Email *</label>
                    <input type="email" id="email" name="email" required value="<?php echo htmlspecialchars($_POST['email'] ?? ''); ?>" placeholder="Enter email address" autocomplete="off">
                </div>
            </div>

            <div class="form-row">
                <div class="form-group">
                    <label for="phone">Phone</label>
                    <input type="tel" id="phone" name="phone" placeholder="e.g. 9876543210" value="<?php echo htmlspecialchars($_POST['phone'] ?? ''); ?>" oninput="this.value = this.value.replace(/[^0-9]/g, '').slice(0, 10);" maxlength="10" pattern="[0-9]{10}">
                </div>
                <div class="form-group">
                    <label for="age">Age</label>
                    <input type="number" id="age" name="age" min="15" max="100" value="<?php echo htmlspecialchars($_POST['age'] ?? ''); ?>" placeholder="Min 15">
                </div>
            </div>

            <div class="form-row">
                <div class="form-group">
                    <label for="membership_type">Membership Type *</label>
                    <select id="membership_type" name="membership_type" required onchange="updateMembershipPrice()">
                        <option value="Basic" <?php echo (isset($_POST['membership_type']) && $_POST['membership_type'] === 'Basic') ? 'selected' : ''; ?>>Basic</option>
                        <option value="Premium" <?php echo (isset($_POST['membership_type']) && $_POST['membership_type'] === 'Premium') ? 'selected' : ''; ?>>Premium</option>
                        <option value="Elite" <?php echo (isset($_POST['membership_type']) && $_POST['membership_type'] === 'Elite') ? 'selected' : ''; ?>>Elite</option>
                    </select>
                </div>
                <div class="form-group">
                    <label for="duration">Duration (Months) *</label>
                    <select id="duration" name="duration_months" onchange="updateExpiryDate(); updateMembershipPrice();">
                        <option value="1" <?php echo (isset($_POST['duration_months']) && $_POST['duration_months'] === '1') ? 'selected' : ''; ?>>1 Month</option>
                        <option value="3" <?php echo (isset($_POST['duration_months']) && $_POST['duration_months'] === '3') ? 'selected' : ''; ?>>3 Months</option>
                        <option value="6" <?php echo (isset($_POST['duration_months']) && $_POST['duration_months'] === '6') ? 'selected' : ''; ?>>6 Months</option>
                        <option value="12" <?php echo (isset($_POST['duration_months']) && $_POST['duration_months'] === '12') ? 'selected' : ''; ?>>1 Year</option>
                        <option value="custom" <?php echo (isset($_POST['duration_months']) && $_POST['duration_months'] === 'custom') ? 'selected' : ''; ?>>Custom (Set Expiry manually)</option>
                    </select>
                    <div id="membershipInfo" style="margin-top: 8px; padding: 8px; background: rgba(16, 185, 129, 0.1); border-left: 3px solid #10b981; border-radius: 4px; font-size: 12px; color: #10b981; font-weight: 600;">
                        Plan Cost: <span id="membershipPrice">₹1500</span>
                    </div>
                </div>
            </div>

            <div class="form-row">
                <div class="form-group">
                    <label for="gender">Gender</label>
                    <select id="gender" name="gender">
                        <option value="">Select Gender</option>
                        <option value="Male" <?php echo (isset($_POST['gender']) && $_POST['gender'] === 'Male') ? 'selected' : ''; ?>>Male</option>
                        <option value="Female" <?php echo (isset($_POST['gender']) && $_POST['gender'] === 'Female') ? 'selected' : ''; ?>>Female</option>
                        <option value="Other" <?php echo (isset($_POST['gender']) && $_POST['gender'] === 'Other') ? 'selected' : ''; ?>>Other</option>
                    </select>
                </div>
                <div class="form-group">
                    <label for="password">Account Password *</label>
                    <input type="password" id="password" name="password" required minlength="6" autocomplete="new-password" placeholder="Min. 6 characters">
                </div>
            </div>

            <div class="form-row">
                <div class="form-group">
                    <label for="start_date">Start Date *</label>
                    <input type="date" id="start_date" name="start_date" required value="<?php echo $_POST['start_date'] ?? date('Y-m-d'); ?>" onchange="updateExpiryDate()">
                </div>
                <div class="form-group">
                    <label for="expiry_date">Expiry Date *</label>
                    <input type="date" id="expiry_date" name="expiry_date" required value="<?php echo $_POST['expiry_date'] ?? ''; ?>">
                </div>
            </div>

            <div class="form-row">
                <div class="form-group">
                    <label for="payment_status">Payment Status *</label>
                    <select id="payment_status" name="payment_status" required>
                        <option value="Paid" style="color:#10b981;">✓ Paid (Received)</option>
                        <option value="Pending" selected style="color:#f59e0b;">⏳ Pending (Awaiting)</option>
                        <option value="Overdue" style="color:#ef4444;">⚠ Overdue (Past Due)</option>
                    </select>
                </div>
                <div class="form-group">
                    <label for="payment_amount">Initial Payment Amount (₹)</label>
                    <input type="number" id="payment_amount" name="payment_amount" min="0" step="0.01" placeholder="Leave blank to use plan default">
                    <div style="margin-top:6px;font-size:12px;color:#888;">Default for selected plan: <span id="defaultAmount">₹1,500</span></div>
                </div>
            </div>

            <div style="margin-top: 20px; padding: 15px; background: rgba(16, 185, 129, 0.05); border-radius: 8px; border: 1px dashed var(--border);">
                <p style="font-size: 13px; color: var(--text-muted); margin: 0;">
                    <i class="fas fa-info-circle"></i> A member account and an initial payment record will be created automatically. Initial payments are recorded as <strong>Cash</strong>.
                </p>
            </div>

            <div style="display: flex; gap: 15px; padding-top: 30px; border-top: 1px solid var(--border); margin-top: 30px;">
                <button type="submit" class="btn btn-primary" style="padding: 12px 30px;">
                    <i class="fas fa-user-plus"></i> Create Member Account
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
        const price = planPricing[duration] ? planPricing[duration][membershipType] : planPricing[1][membershipType];

        document.getElementById('membershipPrice').textContent = '₹' + price.toLocaleString('en-IN');
        document.getElementById('defaultAmount').textContent = '₹' + price.toLocaleString('en-IN');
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
        if (!document.getElementById('expiry_date').value) {
            updateExpiryDate();
        }
    });
</script>

<?php echo getFooter(); ?>