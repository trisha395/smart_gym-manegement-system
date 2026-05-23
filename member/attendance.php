<?php
// Member - Attendance Check-in / Check-out
// NOTE: attendance table schema: id, member_id (FK→users.id), date, check_in_time (TIME), check_out_time (TIME)

require_once '../includes/db.php';
require_once '../includes/auth.php';
require_once '../includes/header.php';

requireMember();

$message  = '';
$userId   = $_SESSION['user_id']; // member_id in attendance = users.id

// Handle Check-in / Check-out
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    $action = $_POST['action'];

    if ($action === 'checkin') {
        $existing = fetchOne(
            "SELECT id FROM attendance WHERE member_id = ? AND check_in_date = CURDATE() AND check_out_time IS NULL",
            [$userId]
        );
        if (!$existing) {
            $result = execute(
                "INSERT INTO attendance (member_id, check_in_date, check_in_time) VALUES (?, CURDATE(), NOW())",
                [$userId]
            );
            if ($result) {
                header('Location: ' . rtrim(BASE_URL, '/') . '/member/attendance.php?msg=checkin_ok');
                exit;
            } else {
                $message = showError('Check-in failed. Please try again.');
            }
        } else {
            $message = showWarning('You are already checked in. Please check out first.');
        }
    } elseif ($action === 'checkout') {
        $record = fetchOne(
            "SELECT id FROM attendance WHERE member_id = ? AND check_in_date = CURDATE() AND check_out_time IS NULL",
            [$userId]
        );
        if ($record) {
            $result = execute("UPDATE attendance SET check_out_time = NOW() WHERE id = ?", [$record['id']]);
            if ($result) {
                header('Location: ' . rtrim(BASE_URL, '/') . '/member/attendance.php?msg=checkout_ok');
                exit;
            } else {
                $message = showError('Check-out failed. Please try again.');
            }
        } else {
            $message = showError('No active check-in found. Please check in first.');
        }
    }
}

// Success messages from redirect
if (isset($_GET['msg'])) {
    if ($_GET['msg'] === 'checkin_ok')  $message = showSuccess('Checked in successfully! Enjoy your workout! 💪');
    if ($_GET['msg'] === 'checkout_ok') $message = showSuccess('Checked out successfully! Great workout today! 🏆');
}

// Today's record
$todayRecord    = fetchOne(
    "SELECT * FROM attendance WHERE member_id = ? AND check_in_date = CURDATE() ORDER BY check_in_time DESC LIMIT 1",
    [$userId]
);
$isCheckedInNow = $todayRecord && empty($todayRecord['check_out_time']);
$sessionDone    = $todayRecord && !empty($todayRecord['check_out_time']);

// Button states
$canCheckIn  = !$isCheckedInNow;
$canCheckOut = $isCheckedInNow;

// History and stats
$attendance        = fetchAll(
    "SELECT * FROM attendance WHERE member_id = ? ORDER BY check_in_date DESC, check_in_time DESC LIMIT 30",
    [$userId]
);
$totalVisitsResult = fetchOne("SELECT COUNT(*) as count FROM attendance WHERE member_id = ?", [$userId]);
$totalVisits       = $totalVisitsResult ? $totalVisitsResult['count'] : 0;
$thisMonthResult   = fetchOne(
    "SELECT COUNT(*) as count FROM attendance WHERE member_id = ? AND MONTH(check_in_date) = MONTH(NOW()) AND YEAR(check_in_date) = YEAR(NOW())",
    [$userId]
);
$thisMonthVisits = $thisMonthResult ? $thisMonthResult['count'] : 0;

// Helper: format DATETIME column → g:i A
function fmtTime($t)
{
    if (!$t) return '–';
    return date('g:i A', strtotime($t));
}

echo getHeader('Attendance', 'Track your gym check-ins and check-outs');
?>

<?php if ($message): ?>
    <div class="mb-20"><?php echo $message; ?></div>
<?php endif; ?>

<!-- Stats -->
<div class="stats-grid">
    <div class="stat-card">
        <div class="stat-card-header">
            <div class="stat-icon-wrap primary"><i class="fas fa-check-double"></i></div>
        </div>
        <div class="stat-label">Total Visits</div>
        <div class="stat-value"><?php echo $totalVisits; ?></div>
    </div>
    <div class="stat-card">
        <div class="stat-card-header">
            <div class="stat-icon-wrap accent"><i class="fas fa-calendar-alt"></i></div>
        </div>
        <div class="stat-label">This Month</div>
        <div class="stat-value"><?php echo $thisMonthVisits; ?></div>
    </div>
</div>

<!-- Dual Check-in / Check-out Card -->
<div class="card attendance-status-card">
    <div class="card-header">
        <h2><i class="fas fa-clock"></i> Today's Attendance</h2>
        <?php
        $sessionsTodayResult = fetchOne("SELECT COUNT(*) as count FROM attendance WHERE member_id = ? AND check_in_date = CURDATE()", [$userId]);
        $sessionsToday = $sessionsTodayResult ? (int)$sessionsTodayResult['count'] : 0;
        ?>
        <?php if ($sessionsToday > 0): ?>
            <span class="badge badge-info" style="font-size:0.8rem;">
                <?php echo $sessionsToday; ?> session<?php echo $sessionsToday !== 1 ? 's' : ''; ?> today
            </span>
        <?php endif; ?>
    </div>
    <div class="card-body">

        <!-- Today's time summary -->
        <div class="attendance-time-summary">
            <div class="attendance-time-item">
                <span class="attendance-time-label"><i class="fas fa-sign-in-alt"></i> Check-in</span>
                <span class="attendance-time-value"><?php echo fmtTime($todayRecord['check_in_time'] ?? null); ?></span>
            </div>
            <div class="attendance-time-divider"><i class="fas fa-arrow-right"></i></div>
            <div class="attendance-time-item">
                <span class="attendance-time-label"><i class="fas fa-sign-out-alt"></i> Check-out</span>
                <span class="attendance-time-value">
                    <?php
                    if ($sessionDone) {
                        echo fmtTime($todayRecord['check_out_time']);
                    } elseif ($isCheckedInNow) {
                        echo '<span class="badge badge-info">In Gym</span>';
                    } else {
                        echo '–';
                    }
                    ?>
                </span>
            </div>
        </div>

        <!-- Status message -->
        <div class="attendance-status-text">
            <?php if ($isCheckedInNow): ?>
                <span class="attendance-status attendance-status--active">
                    <i class="fas fa-circle" style="font-size:0.55rem;animation:pulse 1.5s infinite;"></i>
                    Currently in gym – don't forget to check out!
                </span>
            <?php elseif ($sessionDone): ?>
                <span class="attendance-status attendance-status--done">
                    <i class="fas fa-check-circle"></i>
                    Session complete — check in again for another session!
                </span>
            <?php else: ?>
                <span class="attendance-status attendance-status--idle">
                    <i class="fas fa-moon"></i> Not checked in yet today
                </span>
            <?php endif; ?>
        </div>

        <!-- Dual action buttons – always both visible -->
        <div class="attendance-dual-actions">
            <form method="POST" class="attendance-action-form">
                <input type="hidden" name="action" value="checkin">
                <button type="submit"
                    class="btn btn-checkin btn-lg<?php echo !$canCheckIn ? ' btn-disabled' : ''; ?>"
                    <?php echo !$canCheckIn ? 'disabled' : ''; ?>
                    title="<?php echo !$canCheckIn ? 'You are already checked in' : 'Click to check in'; ?>">
                    <i class="fas fa-sign-in-alt"></i>
                    <span>Check In</span>
                </button>
            </form>

            <form method="POST" class="attendance-action-form">
                <input type="hidden" name="action" value="checkout">
                <button type="submit"
                    class="btn btn-checkout btn-lg<?php echo !$canCheckOut ? ' btn-disabled' : ''; ?>"
                    <?php echo !$canCheckOut ? 'disabled' : ''; ?>
                    title="<?php echo !$canCheckOut ? 'You have not checked in yet' : 'Click to check out'; ?>">
                    <i class="fas fa-sign-out-alt"></i>
                    <span>Check Out</span>
                </button>
            </form>
        </div>

    </div>
</div>

<!-- Recent Visits -->
<div class="card">
    <div class="card-header">
        <h2><i class="fas fa-history"></i> Recent Visits</h2>
    </div>
    <div class="card-body">
        <?php if (empty($attendance)): ?>
            <p style="text-align:center;color:#888;padding:20px;">No attendance records yet. Check in to get started!</p>
        <?php else: ?>
            <div class="table-responsive">
                <table>
                    <thead>
                        <tr>
                            <th>Date</th>
                            <th>Check-in</th>
                            <th>Check-out</th>
                            <th>Duration</th>
                            <th>Status</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($attendance as $record): ?>
                            <tr>
                                <td><?php echo date('D, d M Y', strtotime($record['check_in_date'])); ?></td>
                                <td><?php echo fmtTime($record['check_in_time']); ?></td>
                                <td><?php echo $record['check_out_time'] ? fmtTime($record['check_out_time']) : '<span class="text-muted">–</span>'; ?></td>
                                <td>
                                    <?php
                                    if ($record['check_out_time']) {
                                        // DATETIME columns: diff in seconds
                                        $inSec  = strtotime($record['check_in_time']);
                                        $outSec = strtotime($record['check_out_time']);
                                        $diff   = max(0, $outSec - $inSec);
                                        $h = floor($diff / 3600);
                                        $m = floor(($diff % 3600) / 60);
                                        echo $h > 0 ? $h . 'h ' . $m . 'm' : $m . ' min';
                                    } else {
                                        echo '<span class="badge badge-info">In Gym</span>';
                                    }
                                    ?>
                                </td>
                                <td>
                                    <?php if ($record['check_out_time']): ?>
                                        <span class="badge badge-success">Completed</span>
                                    <?php else: ?>
                                        <span class="badge badge-warning">Ongoing</span>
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

<style>
    .attendance-time-summary {
        display: flex;
        align-items: center;
        justify-content: center;
        gap: 24px;
        padding: 20px 0 10px;
        flex-wrap: wrap;
    }

    .attendance-time-item {
        display: flex;
        flex-direction: column;
        align-items: center;
        gap: 6px;
    }

    .attendance-time-label {
        font-size: 0.75rem;
        text-transform: uppercase;
        letter-spacing: 0.08em;
        color: var(--text-muted, #888);
    }

    .attendance-time-value {
        font-size: 1.4rem;
        font-weight: 700;
        color: var(--text-primary, #e0e0e0);
    }

    .attendance-time-divider {
        color: var(--text-muted, #888);
        font-size: 1rem;
        padding-top: 14px;
    }

    .attendance-status-text {
        text-align: center;
        margin: 8px 0 20px;
        font-size: 0.9rem;
    }

    .attendance-status {
        display: inline-flex;
        align-items: center;
        gap: 6px;
        padding: 6px 14px;
        border-radius: 20px;
        font-weight: 500;
    }

    .attendance-status--done {
        background: rgba(0, 255, 136, 0.12);
        color: #00ff88;
    }

    .attendance-status--active {
        background: rgba(255, 165, 0, 0.13);
        color: #ffa502;
    }

    .attendance-status--idle {
        background: rgba(128, 128, 128, 0.12);
        color: #aaa;
    }

    .attendance-dual-actions {
        display: flex;
        gap: 16px;
        justify-content: center;
        flex-wrap: wrap;
        padding: 8px 0 4px;
    }

    .attendance-action-form {
        flex: 1;
        min-width: 140px;
        max-width: 220px;
    }

    .btn-checkin {
        width: 100%;
        background: linear-gradient(135deg, #00c853, #00ff88);
        color: #0a0a0a;
        border: none;
        font-weight: 700;
        padding: 14px 20px;
        border-radius: 10px;
        cursor: pointer;
        display: flex;
        align-items: center;
        justify-content: center;
        gap: 8px;
        font-size: 1rem;
        transition: opacity 0.2s, transform 0.15s;
    }

    .btn-checkin:not(:disabled):hover {
        opacity: 0.88;
        transform: translateY(-2px);
    }

    .btn-checkout {
        width: 100%;
        background: linear-gradient(135deg, #d32f2f, #ff5252);
        color: #fff;
        border: none;
        font-weight: 700;
        padding: 14px 20px;
        border-radius: 10px;
        cursor: pointer;
        display: flex;
        align-items: center;
        justify-content: center;
        gap: 8px;
        font-size: 1rem;
        transition: opacity 0.2s, transform 0.15s;
    }

    .btn-checkout:not(:disabled):hover {
        opacity: 0.88;
        transform: translateY(-2px);
    }

    .btn-disabled,
    .btn-checkin:disabled,
    .btn-checkout:disabled {
        opacity: 0.32 !important;
        cursor: not-allowed !important;
        transform: none !important;
        filter: grayscale(0.4);
    }

    .badge-success {
        background: rgba(0, 255, 136, 0.18);
        color: #00ff88;
    }

    .badge-warning {
        background: rgba(255, 165, 0, 0.18);
        color: #ffa502;
    }

    @keyframes pulse {

        0%,
        100% {
            opacity: 1;
        }

        50% {
            opacity: 0.3;
        }
    }
</style>

<?php echo getFooter(); ?>