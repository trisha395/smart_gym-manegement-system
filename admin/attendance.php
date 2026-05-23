<?php
// Admin - Attendance Management
// attendance table: id, member_id (FK→users.id), date (DATE), check_in_time (TIME), check_out_time (TIME)

require_once '../includes/db.php';
require_once '../includes/auth.php';
require_once '../includes/header.php';

requireAdmin();

$base = rtrim(BASE_URL, '/');

$filterDate   = $_GET['date']   ?? date('Y-m-d');
$filterMember = $_GET['member'] ?? '';

// Fetch attendance records with user name (member_id = users.id directly)
$query  = "SELECT a.*, u.name
           FROM attendance a
           JOIN users u ON a.member_id = u.id
           WHERE a.check_in_date = ?";
$params = [$filterDate];

if ($filterMember) {
    $query  .= " AND a.member_id = ?";
    $params[] = $filterMember;
}

$query      .= " ORDER BY a.check_in_time DESC";
$attendance  = fetchAll($query, $params);

// Members for filter dropdown – all users with role = 'member'
$members = fetchAll("SELECT id, name FROM users WHERE role = 'member' ORDER BY name");

// Stats
$totalToday = count($attendance);
$allMembers = (int)(fetchOne("SELECT COUNT(*) as count FROM users WHERE role = 'member'")['count'] ?? 0);

// Avg duration (seconds between check_in_time and check_out_time as datetimes)
$avgResult  = fetchOne(
    "SELECT AVG(TIMESTAMPDIFF(SECOND, check_in_time, check_out_time)) as avg
     FROM attendance WHERE check_in_date = ? AND check_out_time IS NOT NULL",
    [$filterDate]
);
$avgSeconds  = (int)($avgResult['avg'] ?? 0);
$avgDuration = $avgSeconds > 0 ? round($avgSeconds / 60) : 0;

// Currently in gym
$ongoingResult = fetchOne(
    "SELECT COUNT(*) as count FROM attendance WHERE check_in_date = ? AND check_out_time IS NULL",
    [$filterDate]
);
$ongoingCount = (int)($ongoingResult['count'] ?? 0);

// Monthly chart data
$monthlyData = fetchAll(
    "SELECT check_in_date as date, COUNT(DISTINCT member_id) as count
     FROM attendance
     WHERE MONTH(check_in_date) = MONTH(NOW()) AND YEAR(check_in_date) = YEAR(NOW())
     GROUP BY check_in_date
     ORDER BY check_in_date ASC"
);

// Helper — format datetime or time column → g:i A
function fmtT($t)
{
    if (!$t) return '—';
    return date('g:i A', strtotime($t));
}

echo getHeader('Attendance Management', 'Monitor and review member gym attendance');
?>

<div class="stats-grid">
    <div class="stat-card">
        <div class="stat-card-header">
            <div class="stat-icon-wrap primary"><i class="fas fa-calendar-check"></i></div>
        </div>
        <div class="stat-label">Check-ins on <?php echo date('d M', strtotime($filterDate)); ?></div>
        <div class="stat-value"><?php echo $totalToday; ?></div>
    </div>
    <div class="stat-card">
        <div class="stat-card-header">
            <div class="stat-icon-wrap warning"><i class="fas fa-dumbbell"></i></div>
        </div>
        <div class="stat-label">Currently in Gym</div>
        <div class="stat-value"><?php echo $ongoingCount; ?></div>
    </div>
    <div class="stat-card">
        <div class="stat-card-header">
            <div class="stat-icon-wrap accent"><i class="fas fa-clock"></i></div>
        </div>
        <div class="stat-label">Avg. Duration</div>
        <div class="stat-value"><?php echo $avgDuration; ?> <small style="font-size:1rem;">min</small></div>
    </div>
    <div class="stat-card">
        <div class="stat-card-header">
            <div class="stat-icon-wrap primary"><i class="fas fa-percent"></i></div>
        </div>
        <div class="stat-label">Attendance %</div>
        <div class="stat-value">
            <?php echo $allMembers > 0 ? number_format(($totalToday / $allMembers) * 100, 1) : 0; ?>%
        </div>
    </div>
</div>

<!-- Monthly Chart -->
<div class="row" style="display:grid;grid-template-columns:repeat(auto-fit,minmax(480px,1fr));gap:20px;">
    <div class="card">
        <div class="card-header">
            <h2><i class="fas fa-chart-line"></i> Monthly Attendance (<?php echo date('F Y'); ?>)</h2>
        </div>
        <div class="card-body">
            <div class="chart-container">
                <canvas id="monthlyChart"></canvas>
            </div>
        </div>
    </div>
</div>

<!-- Attendance Records Table -->
<div class="card">
    <div class="card-header">
        <h2><i class="fas fa-list"></i> Attendance Records</h2>
    </div>
    <div class="card-body">

        <!-- Filters -->
        <div style="margin-bottom:20px;display:flex;gap:10px;flex-wrap:wrap;">
            <form method="GET" style="display:flex;gap:10px;flex-wrap:wrap;flex:1;">
                <input type="date"
                    name="date"
                    value="<?php echo htmlspecialchars($filterDate); ?>"
                    style="flex:1;min-width:150px;">
                <select name="member" style="flex:1;min-width:150px;">
                    <option value="">All Members</option>
                    <?php foreach ($members as $m): ?>
                        <option value="<?php echo $m['id']; ?>"
                            <?php echo $filterMember == $m['id'] ? 'selected' : ''; ?>>
                            <?php echo htmlspecialchars($m['name']); ?>
                        </option>
                    <?php endforeach; ?>
                </select>
                <button type="submit" class="btn btn-primary">
                    <i class="fas fa-filter"></i> Filter
                </button>
                <?php if ($filterDate !== date('Y-m-d') || $filterMember): ?>
                    <a href="<?php echo $base; ?>/admin/attendance.php" class="btn" style="background:transparent;border:1px solid #555;">
                        <i class="fas fa-times"></i> Clear
                    </a>
                <?php endif; ?>
            </form>
        </div>

        <div class="table-responsive">
            <table>
                <thead>
                    <tr>
                        <th>#</th>
                        <th>Member</th>
                        <th>Date</th>
                        <th>Check-in</th>
                        <th>Check-out</th>
                        <th>Duration</th>
                        <th>Status</th>
                        <th>Action</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($attendance)): ?>
                        <tr>
                            <td colspan="8" style="text-align:center;color:#888;padding:30px;">
                                <i class="fas fa-calendar-times" style="font-size:2rem;margin-bottom:10px;display:block;"></i>
                                No attendance records found for this date.
                            </td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($attendance as $i => $record): ?>
                            <tr>
                                <td style="color:#888;"><?php echo $i + 1; ?></td>
                                <td><strong><?php echo htmlspecialchars($record['name']); ?></strong></td>
                                <td><?php echo date('d M Y', strtotime($record['check_in_date'])); ?></td>
                                <td><?php echo fmtT($record['check_in_time']); ?></td>
                                <td><?php echo fmtT($record['check_out_time']); ?></td>
                                <td>
                                    <?php
                                    if ($record['check_out_time']) {
                                        $diff = strtotime($record['check_out_time'])
                                            - strtotime($record['check_in_time']);
                                        $diff = max(0, $diff);
                                        $h    = floor($diff / 3600);
                                        $m_min = floor(($diff % 3600) / 60);
                                        echo $h > 0 ? $h . 'h ' . $m_min . 'm' : $m_min . ' min';
                                    } else {
                                        echo '<span style="color:#888;">—</span>';
                                    }
                                    ?>
                                </td>
                                <td>
                                    <?php if ($record['check_out_time']): ?>
                                        <span class="attendance-badge attendance-badge--completed">
                                            <i class="fas fa-check-circle"></i> Completed
                                        </span>
                                    <?php else: ?>
                                        <span class="attendance-badge attendance-badge--ongoing" id="badge-<?php echo $record['id']; ?>">
                                            <i class="fas fa-circle" style="font-size:0.5rem;"></i> Ongoing
                                        </span>
                                    <?php endif; ?>
                                </td>
                                <td id="action-cell-<?php echo $record['id']; ?>">
                                    <?php if (!$record['check_out_time']): ?>
                                        <button class="btn btn-sm btn-checkout"
                                            onclick="adminCheckout(<?php echo $record['id']; ?>, this)"
                                            title="Manually check out this member">
                                            <i class="fas fa-sign-out-alt"></i> Checkout
                                        </button>
                                    <?php else: ?>
                                        <span style="color:#555;font-size:0.8rem;">—</span>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>

        <?php if (!empty($attendance)): ?>
            <div style="margin-top:12px;font-size:0.85rem;color:#888;">
                Showing <?php echo count($attendance); ?> record<?php echo count($attendance) !== 1 ? 's' : ''; ?>
                for <?php echo date('d F Y', strtotime($filterDate)); ?>
            </div>
        <?php endif; ?>

    </div>
</div>

<style>
    .attendance-badge {
        display: inline-flex;
        align-items: center;
        gap: 5px;
        padding: 4px 10px;
        border-radius: 20px;
        font-size: 0.78rem;
        font-weight: 600;
        white-space: nowrap;
    }

    .attendance-badge--completed {
        background: rgba(0, 255, 136, 0.15);
        color: #00e676;
        border: 1px solid rgba(0, 255, 136, 0.3);
    }

    .attendance-badge--ongoing {
        background: rgba(255, 165, 0, 0.15);
        color: #ffa502;
        border: 1px solid rgba(255, 165, 0, 0.3);
        animation: badge-pulse 2s ease-in-out infinite;
    }

    @keyframes badge-pulse {

        0%,
        100% {
            opacity: 1;
        }

        50% {
            opacity: 0.6;
        }
    }

    .btn-checkout {
        background: linear-gradient(135deg, #ff6b35, #e55a2b);
        color: #fff;
        border: none;
        padding: 5px 12px;
        border-radius: 8px;
        font-size: 0.78rem;
        font-weight: 600;
        cursor: pointer;
        transition: opacity 0.2s, transform 0.1s;
        display: inline-flex;
        align-items: center;
        gap: 5px;
    }

    .btn-checkout:hover {
        opacity: 0.85;
        transform: translateY(-1px);
    }

    .btn-checkout:disabled {
        opacity: 0.5;
        cursor: not-allowed;
        transform: none;
    }
</style>

<script>
    const monthlyCtx = document.getElementById('monthlyChart').getContext('2d');
    new Chart(monthlyCtx, {
        type: 'line',
        data: {
            labels: <?php echo json_encode(array_column($monthlyData, 'date')); ?>,
            datasets: [{
                label: 'Daily Check-ins',
                data: <?php echo json_encode(array_map('intval', array_column($monthlyData, 'count'))); ?>,
                borderColor: '#00ff88',
                backgroundColor: 'rgba(0,255,136,0.1)',
                borderWidth: 3,
                fill: true,
                tension: 0.4,
                pointBackgroundColor: '#00ff88',
                pointBorderColor: '#1a1a1a',
                pointBorderWidth: 2,
                pointRadius: 5,
                pointHoverRadius: 7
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
                },
                tooltip: {
                    callbacks: {
                        label: ctx => ' ' + ctx.parsed.y + (ctx.parsed.y !== 1 ? ' members' : ' member')
                    }
                }
            },
            scales: {
                y: {
                    beginAtZero: true,
                    ticks: {
                        color: '#e0e0e0',
                        stepSize: 1
                    },
                    grid: {
                        color: 'rgba(0,255,136,0.08)'
                    }
                },
                x: {
                    ticks: {
                        color: '#e0e0e0'
                    },
                    grid: {
                        color: 'rgba(0,255,136,0.08)'
                    }
                }
            }
        }
    });

    function adminCheckout(recordId, btn) {
        if (!confirm('Mark this member as checked out now?')) return;

        btn.disabled = true;
        btn.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Checking out...';

        const formData = new FormData();
        formData.append('action', 'admin_checkout');
        formData.append('record_id', recordId);

        fetch('<?php echo $base; ?>/api/attendance.php', {
                method: 'POST',
                body: formData
            })
            .then(r => r.json())
            .then(data => {
                if (data.success) {
                    // Update the badge to Completed
                    const badge = document.getElementById('badge-' + recordId);
                    if (badge) {
                        badge.className = 'attendance-badge attendance-badge--completed';
                        badge.style.animation = 'none';
                        badge.innerHTML = '<i class="fas fa-check-circle"></i> Completed';
                    }
                    // Update the action cell
                    const actionCell = document.getElementById('action-cell-' + recordId);
                    if (actionCell) {
                        actionCell.innerHTML = '<span style="color:#555;font-size:0.8rem;">—</span>';
                    }
                    // Update the check-out time cell (5th cell in the row)
                    const row = btn.closest('tr');
                    if (row) {
                        // Format time nicely
                        const now = new Date();
                        const h = now.getHours(),
                            m = now.getMinutes();
                        const ampm = h >= 12 ? 'PM' : 'AM';
                        const displayH = h % 12 || 12;
                        const displayM = String(m).padStart(2, '0');
                        const timeStr = displayH + ':' + displayM + ' ' + ampm;

                        const cells = row.querySelectorAll('td');
                        if (cells[4]) cells[4].textContent = timeStr; // check-out cell

                        // Compute duration from check-in cell
                        if (cells[3] && cells[5]) {
                            const inText = cells[3].textContent.trim();
                            const inDate = new Date();
                            const parts = inText.match(/(\d+):(\d+)\s*(AM|PM)/i);
                            if (parts) {
                                let ih = parseInt(parts[1]);
                                const im = parseInt(parts[2]);
                                if (parts[3].toUpperCase() === 'PM' && ih !== 12) ih += 12;
                                if (parts[3].toUpperCase() === 'AM' && ih === 12) ih = 0;
                                inDate.setHours(ih, im, 0);
                                const diffMin = Math.round((now - inDate) / 60000);
                                cells[5].textContent = diffMin >= 60 ?
                                    Math.floor(diffMin / 60) + 'h ' + (diffMin % 60) + 'm' :
                                    diffMin + ' min';
                            }
                        }
                    }
                } else {
                    alert('Error: ' + (data.error || 'Unknown error'));
                    btn.disabled = false;
                    btn.innerHTML = '<i class="fas fa-sign-out-alt"></i> Checkout';
                }
            })
            .catch(() => {
                alert('Network error. Please try again.');
                btn.disabled = false;
                btn.innerHTML = '<i class="fas fa-sign-out-alt"></i> Checkout';
            });
    }
</script>

<?php echo getFooter(); ?>