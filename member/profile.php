<?php
// Member Profile & Settings
require_once '../includes/db.php';
require_once '../includes/auth.php';
require_once '../includes/header.php';

requireMember();

$userId = $_SESSION['user_id'];
$message = '';

// Handle Profile Updates
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $name = trim($_POST['name'] ?? '');
    $email = trim($_POST['email'] ?? '');
    $phone = trim($_POST['phone'] ?? '');
    $age = intval($_POST['age'] ?? 0);
    $gender = $_POST['gender'] ?? '';

    $newPassword = $_POST['new_password'] ?? '';
    $confirmPassword = $_POST['confirm_password'] ?? '';

    if (empty($name) || empty($email)) {
        $message = showError('Name and Email are required!');
    } elseif (strlen($phone) !== 10) {
        $message = showError('Phone number must be exactly 10 digits!');
    } else {
        // Update user basics
        execute("UPDATE users SET name = ?, email = ? WHERE id = ?", [$name, $email, $userId]);

        // Update member details
        execute("UPDATE members SET phone = ?, age = ?, gender = ? WHERE user_id = ?", [$phone, $age, $gender, $userId]);

        // Handle password change
        if (!empty($newPassword)) {
            if (strlen($newPassword) < 6) {
                $message .= showError('New password must be at least 6 characters.');
            } elseif ($newPassword !== $confirmPassword) {
                $message .= showError('Passwords do not match.');
            } else {
                $hashed = password_hash($newPassword, PASSWORD_BCRYPT);
                execute("UPDATE users SET password = ? WHERE id = ?", [$hashed, $userId]);
                $message .= showSuccess('Password updated successfully.');
            }
        }

        if (empty($message) || strpos($message, 'success') !== false) {
            $message = showSuccess('Profile updated successfully!') . $message;
            // Update session name if changed
            $_SESSION['name'] = $name;
        }
    }
}

// Get current data
$member = fetchOne(
    "SELECT u.name, u.email, m.phone, m.age, m.gender, m.membership_type, m.expiry_date
     FROM users u
     JOIN members m ON u.id = m.user_id
     WHERE u.id = ?",
    [$userId]
);

if (!$member) {
    // If user is a member but has no members table entry, try to create one or redirect
    logActivity($userId, 'Error', 'Member record missing for user');
    die("Your member profile is incomplete. Please contact the administrator.");
}

echo getHeader('My Profile', 'Manage your personal information and account settings');
?>

<div class="card">
    <div class="card-header">
        <h2><i class="fas fa-user-circle"></i> Edit Profile</h2>
    </div>
    <div class="card-body">
        <?php if ($message) echo $message; ?>

        <form method="POST">
            <div class="form-row">
                <div class="form-group">
                    <label for="name">Full Name *</label>
                    <input type="text" id="name" name="name" value="<?php echo htmlspecialchars($member['name']); ?>" required>
                </div>
                <div class="form-group">
                    <label for="email">Email Address *</label>
                    <input type="email" id="email" name="email" value="<?php echo htmlspecialchars($member['email']); ?>" required>
                </div>
            </div>

            <div class="form-row">
                <div class="form-group">
                    <label for="phone">Phone Number</label>
                    <input type="tel" id="phone" name="phone" value="<?php echo htmlspecialchars($member['phone']); ?>" placeholder="e.g. 9876543210" oninput="this.value = this.value.replace(/[^0-9]/g, '').slice(0, 10);" maxlength="10" pattern="[0-9]{10}">
                </div>
                <div class="form-group">
                    <label for="age">Age</label>
                    <input type="number" id="age" name="age" value="<?php echo $member['age']; ?>" min="15" max="100">
                </div>
                <div class="form-group">
                    <label for="gender">Gender</label>
                    <select id="gender" name="gender">
                        <option value="">Select Gender</option>
                        <option value="Male" <?php echo $member['gender'] === 'Male' ? 'selected' : ''; ?>>Male</option>
                        <option value="Female" <?php echo $member['gender'] === 'Female' ? 'selected' : ''; ?>>Female</option>
                        <option value="Other" <?php echo $member['gender'] === 'Other' ? 'selected' : ''; ?>>Other</option>
                    </select>
                </div>
            </div>

            <hr style="margin: 30px 0; border: none; border-top: 1px solid rgba(255,255,255,0.08);">

            <h3 style="margin-bottom: 20px; color: var(--green);"><i class="fas fa-lock"></i> Change Password</h3>
            <p style="font-size: 13px; color: #888; margin-bottom: 20px;">Leave these fields blank if you don't want to change your password.</p>

            <div class="form-row">
                <div class="form-group">
                    <label for="new_password">New Password</label>
                    <input type="password" id="new_password" name="new_password">
                </div>
                <div class="form-group">
                    <label for="confirm_password">Confirm New Password</label>
                    <input type="password" id="confirm_password" name="confirm_password">
                </div>
            </div>

            <div style="margin-top: 30px;">
                <button type="submit" class="btn btn-primary">
                    <i class="fas fa-save"></i> Save All Changes
                </button>
            </div>
        </form>
    </div>
</div>

<div class="card" style="margin-top: 30px; border-color: rgba(0,255,136,0.15);">
    <div class="card-header">
        <h2><i class="fas fa-crown"></i> Membership Info</h2>
    </div>
    <div class="card-body">
        <div style="display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 20px;">
            <div>
                <p style="color: #888; font-size: 14px; margin-bottom: 5px;">Current Plan</p>
                <span class="badge badge-success" style="font-size: 1rem; padding: 8px 16px;"><?php echo $member['membership_type']; ?></span>
            </div>
            <div>
                <p style="color: #888; font-size: 14px; margin-bottom: 5px;">Expiry Date</p>
                <div style="font-size: 1.1rem; font-weight: 700;">
                    <?php echo date('d M, Y', strtotime($member['expiry_date'])); ?>
                    <?php
                    $days = ceil((strtotime($member['expiry_date']) - time()) / 86400);
                    if ($days > 0) {
                        echo " <small style='color: var(--green); font-weight: 500;'>($days days left)</small>";
                    } else {
                        echo " <small style='color: #ef4444; font-weight: 500;'>(Expired)</small>";
                    }
                    ?>
                </div>
            </div>
            <a href="payments.php" class="btn btn-secondary">
                <i class="fas fa-history"></i> Payment History
            </a>
        </div>
    </div>
</div>

<?php echo getFooter(); ?>