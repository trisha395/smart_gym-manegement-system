<?php
// Member Dashboard

require_once '../includes/db.php';
require_once '../includes/auth.php';
require_once '../includes/header.php';

requireMember();

$base = rtrim(BASE_URL, '/');

// Get member profile
$memberIdResult = fetchOne("SELECT id FROM members WHERE user_id = ?", [$_SESSION['user_id']]);
$memberId = $memberIdResult ? $memberIdResult['id'] : 0;
$userId   = $_SESSION['user_id']; // users.id — used for payments, progress, workout FKs
$member = fetchOne(
    "SELECT m.id, m.user_id, m.age, m.gender, m.phone,
            COALESCE(NULLIF(m.membership_type,''), 'Basic') AS membership_type,
            m.start_date,
            COALESCE(m.expiry_date, DATE_ADD(m.start_date, INTERVAL 6 MONTH), CURDATE()) AS expiry_date,
            m.status, u.name, u.email
     FROM members m JOIN users u ON m.user_id = u.id WHERE m.id = ?",
    [$memberId]
);

// Initialize member height in session if not set
if (!isset($_SESSION['member_height'])) {
    $_SESSION['member_height'] = 170; // Default height
}
$memberHeight = floatval($_SESSION['member_height']);

if (!$member) {
    echo getHeader('Dashboard Error');
    echo '<div class="alert alert-error">Your member profile record is missing. Please contact support.</div>';
    echo getFooter();
    exit;
}

// Get membership status
$today = date('Y-m-d');
$daysLeft = strtotime($member['expiry_date']) > time() ? ceil((strtotime($member['expiry_date']) - time()) / (60 * 60 * 24)) : 0;
if ($member['status'] === 'Inactive') {
    $membershipStatus = 'Inactive';
} else {
    $membershipStatus = $member['expiry_date'] < $today ? 'Expired' : ($daysLeft <= 7 ? 'Expiring Soon' : 'Active');
}

// Get attendance this month
$attendanceResult = fetchOne("SELECT COUNT(*) as count FROM attendance WHERE member_id = ? AND MONTH(check_in_date) = MONTH(NOW()) AND YEAR(check_in_date) = YEAR(NOW())", [$_SESSION['user_id']]);
$attendanceThisMonth = $attendanceResult ? $attendanceResult['count'] : 0;

// Get assigned workout
$workout = fetchOne("SELECT * FROM workout_plans WHERE assigned_to = ?", [$userId]);

// diet_plans.assigned_to FK → users(id) in the live DB
$diet = fetchOne("SELECT * FROM diet_plans WHERE assigned_to = ?", [$_SESSION['user_id']]);

// Get latest weight record
$progress = fetchOne("SELECT * FROM progress WHERE member_id = ? ORDER BY date DESC LIMIT 1", [$userId]);

// Calculate BMI if weight exists
$bmi = null;
if ($progress && $progress['weight']) {
    $bmi = number_format($progress['weight'] / (($memberHeight / 100) ** 2), 2);
}

// Get latest payment
$latestPayment = fetchOne("
    SELECT p.*,
           COALESCE(NULLIF(mm.membership_type,''), 'Basic') AS membership_type
    FROM payments p
    LEFT JOIN members mm ON mm.user_id = p.member_id
    WHERE p.member_id = ?
    ORDER BY p.id DESC
    LIMIT 1
", [$userId]);


// Get attendance chart data
$attendanceData = fetchAll("SELECT check_in_date as date, COUNT(*) as count FROM attendance WHERE member_id = ? AND check_in_date >= DATE_SUB(CURDATE(), INTERVAL 30 DAY) GROUP BY check_in_date ORDER BY check_in_date DESC", [$_SESSION['user_id']]);

// Get today's check-in status
$todayRecord = fetchOne("SELECT * FROM attendance WHERE member_id = ? AND check_in_date = CURDATE() ORDER BY check_in_time DESC LIMIT 1", [$_SESSION['user_id']]);
$isCheckedInNow = $todayRecord && empty($todayRecord['check_out_time']);

echo getHeader('Member Dashboard', 'Your fitness overview');
?>

<?php if ($latestPayment && $latestPayment['status'] === 'Pending'): ?>
    <!-- Pending Payment Alert Banner -->
    <div style="
    background: linear-gradient(135deg, rgba(245,158,11,0.15), rgba(245,158,11,0.08));
    border: 1.5px solid rgba(245,158,11,0.45);
    border-radius: 12px;
    padding: 16px 20px;
    margin-bottom: 24px;
    display: flex;
    align-items: center;
    gap: 16px;
    flex-wrap: wrap;
">
        <div style="width:42px;height:42px;border-radius:50%;background:rgba(245,158,11,0.2);border:2px solid rgba(245,158,11,0.5);display:flex;align-items:center;justify-content:center;flex-shrink:0;">
            <i class="fas fa-exclamation-triangle" style="color:#f59e0b;font-size:1.1rem;"></i>
        </div>
        <div style="flex:1;min-width:200px;">
            <div style="font-weight:700;color:#fbbf24;font-size:0.95rem;margin-bottom:3px;">
                Payment Pending &mdash; &#8377;<?php echo number_format($latestPayment['amount'], 0); ?>
            </div>
            <div style="color:#94a3b8;font-size:0.82rem;">
                <?php echo htmlspecialchars($member['membership_type']); ?> Plan &nbsp;&middot;&nbsp;
                Complete your membership payment to unlock full access.
            </div>
        </div>
        <div style="display: flex; gap: 10px; flex-wrap: wrap; width: 100%; margin-top: 8px;">
            <!-- Pay via UPI button -->
            <a href="<?php echo $base; ?>/member/payments.php?pay=<?php echo $latestPayment['id']; ?>" class="btn-primary"
                style="flex: 1; padding: 12px 18px; border-radius: 9px; font-size: 0.9rem; font-weight: 700; text-decoration: none; display: inline-flex; align-items: center; justify-content: center; gap: 8px; box-shadow: 0 0 16px rgba(16,185,129,0.35);">
                <i class="fas fa-qrcode"></i> Pay via UPI
            </a>
            <a href="<?php echo $base; ?>/member/payments.php" class="btn-outline"
                style="flex: 1; padding: 12px 18px; border-radius: 9px; font-size: 0.9rem; font-weight: 600; text-decoration: none; display: inline-flex; align-items: center; justify-content: center; gap: 8px;">
                <i class="fas fa-credit-card"></i> View Payments
            </a>
        </div>
    </div>
<?php endif; ?>

<!-- Quick Check-in/Check-out Widget -->
<div class="card" style="margin-bottom: 30px; border: 2px solid rgba(0, 255, 136, 0.3); background: rgba(0, 255, 136, 0.05);">
    <div class="card-header">
        <h2><i class="fas fa-clock"></i> Today's Attendance</h2>
        <?php
        // Count completed sessions today
        $sessionsTodayResult = fetchOne("SELECT COUNT(*) as count FROM attendance WHERE member_id = ? AND check_in_date = CURDATE()", [$_SESSION['user_id']]);
        $sessionsToday = $sessionsTodayResult ? (int)$sessionsTodayResult['count'] : 0;
        ?>
        <?php if ($sessionsToday > 0): ?>
            <span class="badge badge-info" style="font-size:0.8rem;">
                <?php echo $sessionsToday; ?> session<?php echo $sessionsToday !== 1 ? 's' : ''; ?> today
            </span>
        <?php endif; ?>
    </div>
    <div class="card-body" style="text-align: center;">
        <?php if ($isCheckedInNow): ?>
            <div style="padding: 20px;">
                <p style="color: #00ff88; margin-bottom: 10px; font-size: 14px;"><i class="fas fa-circle" style="color: #00ff88; animation: pulse 1s infinite;"></i> You're checked in</p>
                <p style="color: #a0a0a0; margin-bottom: 15px; font-size: 13px;">Since <?php echo date('g:i A', strtotime($todayRecord['check_in_time'])); ?></p>
                <form method="POST" action="<?php echo $base; ?>/member/attendance.php" style="display: inline;">
                    <input type="hidden" name="action" value="checkout">
                    <button type="submit" class="btn btn-danger btn-lg">
                        <i class="fas fa-sign-out-alt"></i> Check Out
                    </button>
                </form>
            </div>
        <?php else: ?>
            <div style="padding: 20px;">
                <?php if ($sessionsToday > 0 && $todayRecord): ?>
                    <p style="color: #00ff88; margin-bottom: 6px; font-size: 13px;">
                        <i class="fas fa-check-circle"></i> Last session: <?php echo date('g:i A', strtotime($todayRecord['check_in_time'])); ?> – <?php echo date('g:i A', strtotime($todayRecord['check_out_time'])); ?>
                    </p>
                    <p style="color: #a0a0a0; margin-bottom: 15px; font-size: 13px;">Ready for another session?</p>
                <?php else: ?>
                    <p style="color: #fff; margin-bottom: 15px; font-size: 16px;">Ready to work out?</p>
                <?php endif; ?>
                <form method="POST" action="<?php echo $base; ?>/member/attendance.php" style="display: inline;">
                    <input type="hidden" name="action" value="checkin">
                    <button type="submit" class="btn btn-primary btn-lg" style="background: #00ff88; color: #000; font-weight: bold;">
                        <i class="fas fa-sign-in-alt"></i> Check In
                    </button>
                </form>
            </div>
        <?php endif; ?>
    </div>
</div>

<div class="stats-grid">
    <div class="stat-card" data-stat="membership_status">
        <div class="stat-card-header">
            <div class="stat-icon-wrap <?php echo $membershipStatus === 'Active' ? 'primary' : ($membershipStatus === 'Expired' ? 'danger' : 'warning'); ?>"><i class="fas fa-calendar-check"></i></div>
        </div>
        <div class="stat-label">Membership Status</div>
        <div class="stat-value"><?php echo htmlspecialchars($membershipStatus); ?></div>
        <div class="stat-change <?php echo $membershipStatus === 'Inactive' ? 'warning' : ($daysLeft <= 0 ? 'negative' : ''); ?>">
            <?php echo $membershipStatus === 'Inactive' ? 'Awaiting Payment' : ($daysLeft > 0 ? $daysLeft . ' days left' : 'Expired'); ?>
        </div>
    </div>
    <div class="stat-card" data-stat="attendance">
        <div class="stat-card-header">
            <div class="stat-icon-wrap accent"><i class="fas fa-calendar-alt"></i></div>
        </div>
        <div class="stat-label">Attendance This Month</div>
        <div class="stat-value"><?php echo $attendanceThisMonth; ?></div>
    </div>
    <div class="stat-card" data-stat="weight">
        <div class="stat-card-header">
            <div class="stat-icon-wrap primary"><i class="fas fa-weight"></i></div>
        </div>
        <div class="stat-label">Current Weight</div>
        <div class="stat-value"><?php echo $progress ? $progress['weight'] . ' kg' : '–'; ?></div>
        <div class="stat-change"><?php echo $bmi ? 'BMI: ' . $bmi : ''; ?></div>
    </div>
    <div class="stat-card" data-stat="payment">
        <div class="stat-card-header">
            <div class="stat-icon-wrap accent"><i class="fas fa-credit-card"></i></div>
        </div>
        <div class="stat-label">Latest Payment</div>
        <?php
        $displayAmount = '–';
        $displayStatus = '';
        $statusClass = '';

        if ($latestPayment) {
            $displayAmount = '₹' . number_format($latestPayment['amount'], 2);
            $displayStatus = $latestPayment['status'];
            $statusClass = $displayStatus === 'Paid' ? 'badge-success' : ($displayStatus === 'Overdue' ? 'badge-danger' : 'badge-warning');
        } else {
            // Fallback for members with no payment records yet (like old inactive accounts)
            $planPrices = ['Basic' => 1500, 'Premium' => 3000, 'Elite' => 5000];
            $memType = $member['membership_type'] ?? 'Basic';
            $fallbackAmount = $planPrices[$memType] ?? 1500;
            $displayAmount = '₹' . number_format($fallbackAmount, 2);
            $displayStatus = 'PENDING';
            $statusClass = 'badge-warning';
        }
        ?>
        <div class="stat-value"><?php echo $displayAmount; ?></div>
        <?php if ($displayStatus): ?>
            <span class="badge <?php echo $statusClass; ?>"><?php echo htmlspecialchars($displayStatus); ?></span>
        <?php endif; ?>
    </div>
</div>

<div class="dashboard-row">
    <div class="card">
        <div class="card-header">
            <h2><i class="fas fa-user"></i> Profile</h2>
        </div>
        <div class="card-body">
            <div class="profile-grid">
                <div class="profile-item"><strong>Name</strong> <?php echo htmlspecialchars($member['name']); ?></div>
                <div class="profile-item"><strong>Email</strong> <?php echo htmlspecialchars($member['email']); ?></div>
                <div class="profile-item"><strong>Phone</strong> <?php echo $member['phone'] ?: '–'; ?></div>
                <div class="profile-item"><strong>Age</strong> <?php echo $member['age'] ?: '–'; ?></div>
                <div class="profile-item"><strong>Gender</strong> <?php echo $member['gender'] ?: '–'; ?></div>
                <div class="profile-item"><strong>Plan</strong> <span class="badge badge-info"><?php echo htmlspecialchars($member['membership_type']); ?></span></div>
                <div class="profile-item"><strong>Start</strong> <?php echo date('d M Y', strtotime($member['start_date'])); ?></div>
                <div class="profile-item"><strong>Expires</strong> <?php echo date('d M Y', strtotime($member['expiry_date'])); ?></div>
            </div>
        </div>
    </div>

    <div class="card">
        <div class="card-header">
            <h2><i class="fas fa-chart-line"></i> 30-Day Attendance</h2>
        </div>
        <div class="card-body">
            <div class="chart-container">
                <canvas id="attendanceChart"></canvas>
            </div>
        </div>
    </div>

    <div class="card">
        <div class="card-header">
            <h2><i class="fas fa-credit-card"></i> Payment Information</h2>
            <a href="<?php echo $base; ?>/member/payments.php" class="btn btn-small btn-primary">View History</a>
        </div>
        <div class="card-body">
            <?php
            if (!$latestPayment) {
                // Determine fallback if no payment records exist
                $planPrices = ['Basic' => 1500, 'Premium' => 3000, 'Elite' => 5000];
                $memType = $member['membership_type'] ?? 'Basic';
                $latestPayment = [
                    'amount' => $planPrices[$memType] ?? 1500,
                    'status' => 'Pending',
                    'payment_date' => null,
                    'id' => 0
                ];
            }
            ?>
            <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 15px;">
                <div style="padding: 15px; background: rgba(16, 185, 129, 0.1); border-radius: 8px; border-left: 4px solid #10b981;">
                    <div style="font-size: 12px; color: #94a3b8; margin-bottom: 5px;">Latest Payment</div>
                    <div style="font-size: 20px; font-weight: bold; color: #10b981;">₹<?php echo number_format($latestPayment['amount'], 2); ?></div>
                    <div style="font-size: 12px; color: #94a3b8; margin-top: 5px;"><?php echo $latestPayment['payment_date'] ? date('d M Y', strtotime($latestPayment['payment_date'])) : 'Date N/A'; ?></div>
                </div>
                <div style="padding: 15px; background: rgba(6, 182, 212, 0.1); border-radius: 8px; border-left: 4px solid #06b6d4;">
                    <div style="font-size: 12px; color: #94a3b8; margin-bottom: 5px;">Membership Plan</div>
                    <div style="font-size: 16px; font-weight: bold; color: #06b6d4;"><?php echo htmlspecialchars($member['membership_type']); ?></div>
                    <span class="badge <?php echo $latestPayment['status'] === 'Paid' ? 'badge-success' : ($latestPayment['status'] === 'Overdue' ? 'badge-danger' : 'badge-warning'); ?>" style="font-size: 11px; margin-top: 8px; display: inline-block;">
                        <?php echo htmlspecialchars(strtoupper($latestPayment['status'])); ?>
                    </span>
                </div>
            </div>
            <div style="margin-top: 15px; padding-top: 15px; border-top: 1px solid rgba(148, 163, 184, 0.2);">
                <?php if ($latestPayment['status'] === 'Paid' && !empty($latestPayment['id'])): ?>
                    <a href="payment-receipt.php?id=<?php echo $latestPayment['id']; ?>" class="btn btn-small btn-primary" style="display: inline-block;" target="_blank">
                        <i class="fas fa-download"></i> Print Receipt
                    </a>
                <?php else: ?>
                    <span style="font-size: 0.85rem; color: #94a3b8;"><i class="fas fa-info-circle"></i> Receipt available after payment</span>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>

<?php if ($workout): ?>
    <div class="card">
        <div class="card-header">
            <h2><i class="fas fa-dumbbell"></i> Your Assigned Workout</h2>
            <a href="<?php echo $base; ?>/member/workout.php" class="btn btn-small btn-primary">View Details</a>
        </div>
        <div class="card-body">
            <h3><?php echo htmlspecialchars($workout['title']); ?></h3>
            <p><?php echo htmlspecialchars($workout['description']); ?></p>
            <p><strong>Sets:</strong> <?php echo $workout['sets']; ?> × <?php echo $workout['reps']; ?> reps</p>
            <p><strong>Duration:</strong> <?php echo $workout['duration_days']; ?> days</p>
        </div>
    </div>
<?php endif; ?>

<?php if ($diet): ?>
    <div class="card">
        <div class="card-header">
            <h2><i class="fas fa-apple-alt"></i> Your Assigned Diet Plan</h2>
            <a href="<?php echo $base; ?>/member/diet.php" class="btn btn-small btn-primary">View Details</a>
        </div>
        <div class="card-body">
            <h3><?php echo htmlspecialchars($diet['title']); ?></h3>
            <p><?php echo htmlspecialchars($diet['description']); ?></p>
            <p><strong>Daily Calories:</strong> <?php echo $diet['calories']; ?> cal</p>
        </div>
    </div>
<?php endif; ?>

<script>
    const attendanceCtx = document.getElementById('attendanceChart').getContext('2d');
    new Chart(attendanceCtx, {
        type: 'bar',
        data: {
            labels: <?php echo json_encode(array_reverse(array_column($attendanceData, 'date'))); ?>,
            datasets: [{
                label: 'Daily Visits',
                data: <?php echo json_encode(array_reverse(array_column($attendanceData, 'count'))); ?>,
                backgroundColor: 'rgba(0, 255, 136, 0.3)',
                borderColor: '#00ff88',
                borderWidth: 2,
                borderRadius: 5
            }]
        },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            plugins: {
                legend: {
                    labels: {
                        color: '#e0e0e0'
                    }
                }
            },
            scales: {
                y: {
                    ticks: {
                        color: '#e0e0e0'
                    },
                    grid: {
                        color: 'rgba(0, 255, 136, 0.1)'
                    }
                },
                x: {
                    ticks: {
                        color: '#e0e0e0'
                    },
                    grid: {
                        color: 'rgba(0, 255, 136, 0.1)'
                    }
                }
            }
        }
    });

    // Initialize real-time dashboard updates (refresh every 30 seconds)
    document.addEventListener('DOMContentLoaded', function() {
        SmartGym.refreshMemberDashboard(30000);
    });
</script>

<?php echo getFooter(); ?>