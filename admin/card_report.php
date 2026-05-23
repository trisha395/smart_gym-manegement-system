<?php
// card_report.php – Printable report for a single KPI card

require_once '../includes/db.php';
require_once '../includes/auth.php';

date_default_timezone_set('Asia/Kolkata'); // IST (+5:30)

requireAdmin();

$base = rtrim(BASE_URL, '/');

// ── Input validation ─────────────────────────────────────────────────
$allowedTypes = ['revenue', 'new_members', 'active', 'expired', 'attendance', 'avg_daily', 'workout_plan', 'diet_plan'];
$type = in_array($_GET['type'] ?? '', $allowedTypes) ? $_GET['type'] : 'revenue';

$today = date('Y-m-d');
$from  = !empty($_GET['from']) ? $_GET['from'] : date('Y-m-01');
$to    = !empty($_GET['to'])   ? $_GET['to']   : $today;

// Basic sanity: from must be <= to
if ($from > $to) { $from = $to; }

// ── Config per type ──────────────────────────────────────────────────
$typeConfig = [
    'revenue' => [
        'title'   => 'Total Revenue Report',
        'icon'    => '₹',
        'color'   => '#10b981',
    ],
    'new_members' => [
        'title'   => 'New Members Report',
        'icon'    => '👤',
        'color'   => '#3b82f6',
    ],
    'active' => [
        'title'   => 'Active Members Report',
        'icon'    => '✅',
        'color'   => '#06b6d4',
    ],
    'expired' => [
        'title'   => 'Expired Members Report',
        'icon'    => '⚠️',
        'color'   => '#ef4444',
    ],
    'attendance' => [
        'title'   => 'Attendance Report',
        'icon'    => '📅',
        'color'   => '#f59e0b',
    ],
    'avg_daily' => [
        'title'   => 'Daily Visit Summary Report',
        'icon'    => '📊',
        'color'   => '#8b5cf6',
    ],
    'workout_plan' => [
        'title'   => 'Workout Plans Report',
        'icon'    => '🏋️',
        'color'   => '#f97316',
    ],
    'diet_plan' => [
        'title'   => 'Diet Plans Report',
        'icon'    => '🥗',
        'color'   => '#22d3ee',
    ],
];

$cfg = $typeConfig[$type];

// ── Data queries ─────────────────────────────────────────────────────
$rows    = [];
$summary = [];

if ($type === 'revenue') {
    $rows = fetchAll(
        "SELECT u.name, m.membership_type, p.amount, p.payment_date
         FROM payments p
         JOIN users u ON p.member_id = u.id
         JOIN members m ON m.user_id = u.id
         WHERE p.status='Paid' AND p.payment_date BETWEEN ? AND ?
         ORDER BY p.payment_date DESC",
        [$from, $to]
    );
    $total = array_sum(array_column($rows, 'amount'));
    $summary = ['Total Revenue' => '₹' . number_format($total, 0), 'Transactions' => count($rows)];

} elseif ($type === 'new_members') {
    $rows = fetchAll(
        "SELECT u.name, u.email, m.membership_type, m.start_date, m.expiry_date, m.status
         FROM members m
         JOIN users u ON m.user_id = u.id
         WHERE m.start_date BETWEEN ? AND ?
         ORDER BY m.start_date DESC",
        [$from, $to]
    );
    $summary = ['Total Joined' => count($rows)];

} elseif ($type === 'active') {
    $rows = fetchAll(
        "SELECT u.name, u.email, m.membership_type, m.start_date, m.expiry_date,
                DATEDIFF(m.expiry_date, CURDATE()) AS days_left
         FROM members m
         JOIN users u ON m.user_id = u.id
         WHERE m.status='Active' AND m.expiry_date >= ?
         ORDER BY m.expiry_date ASC",
        [$today]
    );
    $summary = ['Total Active' => count($rows)];

} elseif ($type === 'expired') {
    $rows = fetchAll(
        "SELECT u.name, u.email, m.membership_type, m.expiry_date,
                DATEDIFF(CURDATE(), m.expiry_date) AS days_overdue,
                COALESCE((SELECT SUM(p2.amount) FROM payments p2 WHERE p2.member_id = u.id AND p2.status='Paid'),0) AS paid_total
         FROM members m
         JOIN users u ON m.user_id = u.id
         WHERE m.expiry_date < ?
         ORDER BY m.expiry_date DESC",
        [$today]
    );
    $summary = ['Total Expired' => count($rows)];

} elseif ($type === 'attendance') {
    $rows = fetchAll(
        "SELECT u.name, a.check_in_date AS date,
                TIME(a.check_in_time)  AS check_in_time,
                TIME(a.check_out_time) AS check_out_time,
                IF(a.check_out_time IS NOT NULL,
                   TIMEDIFF(a.check_out_time, a.check_in_time), NULL) AS duration,
                IF(a.check_out_time IS NULL, 'ongoing', 'done') AS status
         FROM attendance a
         JOIN users u ON a.member_id = u.id
         WHERE a.check_in_date BETWEEN ? AND ?
         ORDER BY a.check_in_date DESC, a.check_in_time DESC",
        [$from, $to]
    );
    $summary = ['Total Check-ins' => count($rows)];

} elseif ($type === 'avg_daily') {
    $rows = fetchAll(
        "SELECT a.check_in_date AS date, COUNT(a.id) AS check_ins,
                GROUP_CONCAT(u.name ORDER BY u.name SEPARATOR ', ') AS members_list
         FROM attendance a
         JOIN users u ON a.member_id = u.id
         WHERE a.check_in_date BETWEEN ? AND ?
         GROUP BY a.check_in_date
         ORDER BY a.check_in_date DESC",
        [$from, $to]
    );
    $totalCheckins = array_sum(array_column($rows, 'check_ins'));
    $avg = count($rows) > 0 ? round($totalCheckins / count($rows), 1) : 0;
    $summary = [
        'Days with Visits' => count($rows),
        'Total Check-ins'  => $totalCheckins,
        'Daily Average'    => $avg,
    ];

} elseif ($type === 'workout_plan') {
    $rows = fetchAll(
        "SELECT w.title, w.exercises, w.sets, w.reps, w.duration_days,
                u.name AS member_name
         FROM workout_plans w
         LEFT JOIN users u ON w.assigned_to = u.id
         ORDER BY w.id DESC"
    );
    foreach ($rows as &$r) {
        $exArr = json_decode($r['exercises'], true) ?? [];
        $r['exercise_count'] = count($exArr);
        $r['exercise_list']  = implode(', ', $exArr);
    }
    unset($r);
    $assigned = count(array_filter($rows, fn($r) => !empty($r['member_name'])));
    $summary  = [
        'Total Plans' => count($rows),
        'Assigned'    => $assigned,
        'Unassigned'  => count($rows) - $assigned,
    ];

} elseif ($type === 'diet_plan') {
    $rows = fetchAll(
        "SELECT d.title, d.meals, d.calories,
                u.name AS member_name
         FROM diet_plans d
         LEFT JOIN users u ON d.assigned_to = u.id
         ORDER BY d.id DESC"
    );
    foreach ($rows as &$r) {
        $mArr = json_decode($r['meals'], true) ?? [];
        $r['meal_count'] = count($mArr);
        $r['meal_list']  = implode(' | ', array_slice($mArr, 0, 3)) . (count($mArr) > 3 ? '…' : '');
    }
    unset($r);
    $assigned = count(array_filter($rows, fn($r) => !empty($r['member_name'])));
    $avgCal   = count($rows) > 0 ? round(array_sum(array_column($rows, 'calories')) / count($rows)) : 0;
    $summary  = [
        'Total Plans'    => count($rows),
        'Assigned'       => $assigned,
        'Avg. Calories'  => $avgCal . ' cal/day',
    ];
}

// Format dates for display
$fromDisplay = date('d M Y', strtotime($from));
$toDisplay   = date('d M Y', strtotime($to));
$dateRange   = ($from === $to) ? $fromDisplay : "$fromDisplay – $toDisplay";
$printedAt   = date('d M Y, g:i A');
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo htmlspecialchars($cfg['title']); ?> – Smart Gym</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        /* ── Base Reset ── */
        *, *::before, *::after { box-sizing: border-box; margin: 0; padding: 0; }

        body {
            font-family: 'Segoe UI', system-ui, -apple-system, sans-serif;
            background: #f0f4f8;
            color: #1a202c;
            min-height: 100vh;
            padding: 20px;
        }

        /* ── Print Page Wrapper ── */
        .report-page {
            max-width: 900px;
            margin: 0 auto;
            background: #fff;
            border-radius: 12px;
            box-shadow: 0 4px 24px rgba(0,0,0,0.1);
            overflow: hidden;
        }

        /* ── Header Banner ── */
        .report-header {
            background: linear-gradient(135deg, #0f172a 0%, #1e293b 100%);
            padding: 32px 36px;
            color: #fff;
            position: relative;
            overflow: hidden;
        }

        .report-header::before {
            content: '';
            position: absolute;
            top: -40px; right: -40px;
            width: 200px; height: 200px;
            background: radial-gradient(circle, rgba(16,185,129,0.15) 0%, transparent 70%);
        }

        .gym-logo-row {
            display: flex;
            align-items: center;
            gap: 12px;
            margin-bottom: 20px;
        }

        .gym-icon {
            width: 44px; height: 44px;
            background: linear-gradient(135deg, #10b981, #059669);
            border-radius: 10px;
            display: flex; align-items: center; justify-content: center;
            font-size: 20px;
        }

        .gym-name {
            font-size: 20px;
            font-weight: 800;
            letter-spacing: 0.5px;
        }

        .gym-tagline {
            font-size: 12px;
            color: rgba(255,255,255,0.55);
            font-weight: 400;
        }

        .report-title {
            font-size: 26px;
            font-weight: 800;
            color: #fff;
            margin-bottom: 8px;
        }

        .report-meta {
            display: flex;
            flex-wrap: wrap;
            gap: 20px;
            font-size: 13px;
            color: rgba(255,255,255,0.65);
        }

        .report-meta span {
            display: flex;
            align-items: center;
            gap: 6px;
        }

        .report-meta strong {
            color: rgba(255,255,255,0.9);
        }

        /* ── Summary Bar ── */
        .summary-bar {
            display: flex;
            flex-wrap: wrap;
            gap: 0;
            border-bottom: 1px solid #e2e8f0;
        }

        .summary-item {
            flex: 1;
            min-width: 120px;
            padding: 18px 24px;
            border-right: 1px solid #e2e8f0;
            text-align: center;
        }

        .summary-item:last-child { border-right: none; }

        .summary-label {
            font-size: 11px;
            font-weight: 600;
            text-transform: uppercase;
            letter-spacing: 0.05em;
            color: #64748b;
            margin-bottom: 4px;
        }

        .summary-value {
            font-size: 22px;
            font-weight: 800;
            color: <?php echo $cfg['color']; ?>;
        }

        /* ── Table ── */
        .table-wrap {
            padding: 0;
            overflow-x: auto;
        }

        table {
            width: 100%;
            border-collapse: collapse;
        }

        thead th {
            background: #f8fafc;
            padding: 12px 16px;
            text-align: left;
            font-size: 11px;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 0.05em;
            color: #475569;
            border-bottom: 2px solid #e2e8f0;
            white-space: nowrap;
        }

        tbody tr {
            border-bottom: 1px solid #f1f5f9;
            transition: background 0.1s;
        }

        tbody tr:hover { background: #f8fafc; }
        tbody tr:last-child { border-bottom: none; }

        tbody td {
            padding: 11px 16px;
            font-size: 13px;
            color: #334155;
            vertical-align: middle;
        }

        .badge {
            display: inline-block;
            padding: 3px 9px;
            border-radius: 9999px;
            font-size: 11px;
            font-weight: 700;
            background: #e0f2fe;
            color: #0369a1;
        }

        .badge-active { background: #dcfce7; color: #16a34a; }
        .badge-expired { background: #fef2f2; color: #dc2626; }
        .badge-ongoing { background: #fef3c7; color: #d97706; }
        .badge-done { background: #dcfce7; color: #16a34a; }

        .no-data {
            text-align: center;
            padding: 48px;
            color: #94a3b8;
            font-size: 15px;
        }

        /* ── Footer ── */
        .report-footer {
            padding: 14px 24px;
            background: #f8fafc;
            border-top: 1px solid #e2e8f0;
            font-size: 11px;
            color: #94a3b8;
            display: flex;
            justify-content: space-between;
            align-items: center;
        }

        /* ── Print Action Bar (screen only) ── */
        .print-bar {
            max-width: 900px;
            margin: 0 auto 16px;
            display: flex;
            align-items: center;
            gap: 10px;
            flex-wrap: wrap;
        }

        .btn-print {
            display: inline-flex;
            align-items: center;
            gap: 8px;
            padding: 10px 22px;
            background: linear-gradient(135deg, #10b981, #059669);
            color: #fff;
            font-size: 14px;
            font-weight: 700;
            border: none;
            border-radius: 8px;
            cursor: pointer;
            text-decoration: none;
            transition: opacity 0.2s;
        }

        .btn-print:hover { opacity: 0.88; }

        .btn-back {
            display: inline-flex;
            align-items: center;
            gap: 8px;
            padding: 10px 20px;
            background: #fff;
            color: #475569;
            font-size: 14px;
            font-weight: 600;
            border: 1px solid #e2e8f0;
            border-radius: 8px;
            cursor: pointer;
            text-decoration: none;
            transition: background 0.2s;
        }

        .btn-back:hover { background: #f1f5f9; }

        /* ── Filter Bar (screen only) ── */
        .filter-bar {
            max-width: 900px;
            margin: 0 auto 16px;
            background: #fff;
            border: 1px solid #e2e8f0;
            border-radius: 10px;
            padding: 14px 18px;
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            gap: 10px;
            box-shadow: 0 1px 6px rgba(0,0,0,0.06);
        }

        .filter-label {
            font-size: 12px;
            font-weight: 700;
            color: #64748b;
            text-transform: uppercase;
            letter-spacing: 0.05em;
            white-space: nowrap;
        }

        .quick-ranges {
            display: flex;
            flex-wrap: wrap;
            gap: 5px;
            flex: 1;
        }

        .range-btn {
            padding: 5px 12px;
            border: 1px solid #e2e8f0;
            border-radius: 6px;
            background: #f8fafc;
            color: #475569;
            font-size: 12px;
            font-weight: 600;
            cursor: pointer;
            transition: all 0.15s;
            white-space: nowrap;
        }

        .range-btn:hover {
            background: #dcfce7;
            border-color: #10b981;
            color: #059669;
        }

        .range-btn.active {
            background: linear-gradient(135deg, #10b981, #059669);
            border-color: #059669;
            color: #fff;
        }

        .custom-dates {
            display: flex;
            align-items: center;
            gap: 6px;
            flex-wrap: wrap;
        }

        .custom-dates label {
            font-size: 12px;
            color: #64748b;
            font-weight: 500;
        }

        .custom-dates input[type="date"] {
            border: 1px solid #e2e8f0;
            border-radius: 6px;
            padding: 5px 9px;
            font-size: 12px;
            color: #334155;
            background: #f8fafc;
            cursor: pointer;
        }

        .custom-dates input[type="date"]:focus {
            outline: none;
            border-color: #10b981;
        }

        .btn-apply {
            padding: 5px 14px;
            background: linear-gradient(135deg, #10b981, #059669);
            color: #fff;
            border: none;
            border-radius: 6px;
            font-size: 12px;
            font-weight: 700;
            cursor: pointer;
            transition: opacity 0.15s;
        }

        .btn-apply:hover { opacity: 0.85; }

        /* ── Print Media ── */
        @media print {
            body { background: #fff !important; padding: 0; }
            .print-bar, .filter-bar { display: none !important; }
            .report-page {
                box-shadow: none !important;
                border-radius: 0 !important;
                max-width: 100% !important;
            }
            .report-header {
                background: #0f172a !important;
                -webkit-print-color-adjust: exact;
                print-color-adjust: exact;
            }
            tbody tr:hover { background: transparent; }
            table { page-break-inside: auto; }
            thead { display: table-header-group; }
            tr { page-break-inside: avoid; }
        }

        @media (max-width: 640px) {
            .report-header { padding: 20px; }
            .report-title { font-size: 20px; }
            tbody td, thead th { padding: 9px 12px; font-size: 12px; }
        }
    </style>
</head>
<body>

<!-- Screen-only action bar -->
<div class="print-bar">
    <button class="btn-print" onclick="window.print()">
        <i class="fas fa-print"></i> Print Report
    </button>
    <button class="btn-back" onclick="window.close()">
        <i class="fas fa-times"></i> Close Tab
    </button>
    <span style="font-size:12px;color:#64748b;margin-left:4px;">
        <i class="fas fa-info-circle"></i> Use <strong>Ctrl+P</strong> or click Print to print / save as PDF
    </span>
</div>

<!-- Filter Bar (screen only) -->
<div class="filter-bar">
    <span class="filter-label"><i class="fas fa-filter" style="color:#10b981;"></i> Filter</span>
    <div class="quick-ranges">
        <button class="range-btn" data-range="today">Today</button>
        <button class="range-btn" data-range="last7">Last 7 days</button>
        <button class="range-btn" data-range="last30">Last 30 days</button>
        <button class="range-btn" data-range="last90">Last 90 days</button>
        <button class="range-btn" data-range="this_month">This Month</button>
        <button class="range-btn" data-range="last_month">Last Month</button>
        <button class="range-btn" data-range="this_year">This Year</button>
        <button class="range-btn" data-range="all_time">All Time</button>
    </div>
    <div class="custom-dates">
        <label>From</label>
        <input type="date" id="filterFrom" value="<?php echo htmlspecialchars($from); ?>">
        <label>To</label>
        <input type="date" id="filterTo" value="<?php echo htmlspecialchars($to); ?>">
        <button class="btn-apply" onclick="applyCustomFilter()">
            <i class="fas fa-check"></i> Apply
        </button>
    </div>
</div>

<div class="report-page">

    <!-- Header -->
    <div class="report-header">
        <div class="gym-logo-row">
            <div class="gym-icon"><i class="fas fa-dumbbell" style="color:#fff;"></i></div>
            <div>
                <div class="gym-name">Smart Gym</div>
                <div class="gym-tagline">Management System</div>
            </div>
        </div>
        <div class="report-title"><?php echo htmlspecialchars($cfg['title']); ?></div>
        <div class="report-meta">
            <span><i class="fas fa-calendar-alt"></i> Period: <strong><?php echo htmlspecialchars($dateRange); ?></strong></span>
            <span><i class="fas fa-clock"></i> Generated: <strong><?php echo $printedAt; ?></strong></span>
        </div>
    </div>

    <!-- Summary Bar -->
    <?php if (!empty($summary)): ?>
    <div class="summary-bar">
        <?php foreach ($summary as $label => $value): ?>
        <div class="summary-item">
            <div class="summary-label"><?php echo htmlspecialchars($label); ?></div>
            <div class="summary-value"><?php echo htmlspecialchars($value); ?></div>
        </div>
        <?php endforeach; ?>
    </div>
    <?php endif; ?>

    <!-- Data Table -->
    <div class="table-wrap">
        <?php if (empty($rows)): ?>
            <div class="no-data">
                <i class="fas fa-inbox" style="font-size:32px;display:block;margin-bottom:10px;opacity:0.4;"></i>
                No records found for the selected period.
            </div>
        <?php else: ?>
        <table>
            <?php if ($type === 'revenue'): ?>
            <thead><tr>
                <th>#</th><th>Member Name</th><th>Membership Plan</th><th>Amount</th><th>Payment Date</th>
            </tr></thead>
            <tbody>
                <?php foreach ($rows as $i => $r): ?>
                <tr>
                    <td style="color:#94a3b8;font-size:12px;"><?php echo $i+1; ?></td>
                    <td><strong><?php echo htmlspecialchars($r['name']); ?></strong></td>
                    <td><span class="badge"><?php echo htmlspecialchars($r['membership_type'] ?? '—'); ?></span></td>
                    <td><strong style="color:#10b981;">₹<?php echo number_format($r['amount'], 0); ?></strong></td>
                    <td><?php echo $r['payment_date'] ? date('d M Y', strtotime($r['payment_date'])) : '—'; ?></td>
                </tr>
                <?php endforeach; ?>
                <tr style="background:#f0fdf4;font-weight:700;">
                    <td colspan="3" style="text-align:right;color:#64748b;">TOTAL</td>
                    <td style="color:#10b981;">₹<?php echo number_format(array_sum(array_column($rows,'amount')), 0); ?></td>
                    <td></td>
                </tr>
            </tbody>

            <?php elseif ($type === 'new_members'): ?>
            <thead><tr>
                <th>#</th><th>Name</th><th>Email</th><th>Plan</th><th>Join Date</th><th>Expiry</th><th>Status</th>
            </tr></thead>
            <tbody>
                <?php foreach ($rows as $i => $r): ?>
                <tr>
                    <td style="color:#94a3b8;font-size:12px;"><?php echo $i+1; ?></td>
                    <td><strong><?php echo htmlspecialchars($r['name']); ?></strong></td>
                    <td style="font-size:12px;color:#64748b;"><?php echo htmlspecialchars($r['email']); ?></td>
                    <td><span class="badge"><?php echo htmlspecialchars($r['membership_type'] ?? '—'); ?></span></td>
                    <td><?php echo $r['start_date'] ? date('d M Y', strtotime($r['start_date'])) : '—'; ?></td>
                    <td><?php echo $r['expiry_date'] ? date('d M Y', strtotime($r['expiry_date'])) : '—'; ?></td>
                    <td>
                        <?php $s = ($r['status'] ?? ''); $sc = $s === 'Active' ? 'badge-active' : 'badge-expired'; ?>
                        <span class="badge <?php echo $sc; ?>"><?php echo htmlspecialchars($s ?: '—'); ?></span>
                    </td>
                </tr>
                <?php endforeach; ?>
            </tbody>

            <?php elseif ($type === 'active'): ?>
            <thead><tr>
                <th>#</th><th>Name</th><th>Email</th><th>Plan</th><th>Start Date</th><th>Expiry Date</th><th>Days Left</th>
            </tr></thead>
            <tbody>
                <?php foreach ($rows as $i => $r): ?>
                <?php
                    $daysLeft = (int)($r['days_left'] ?? 0);
                    $dc = $daysLeft <= 7 ? '#ef4444' : ($daysLeft <= 30 ? '#d97706' : '#16a34a');
                ?>
                <tr>
                    <td style="color:#94a3b8;font-size:12px;"><?php echo $i+1; ?></td>
                    <td><strong><?php echo htmlspecialchars($r['name']); ?></strong></td>
                    <td style="font-size:12px;color:#64748b;"><?php echo htmlspecialchars($r['email']); ?></td>
                    <td><span class="badge"><?php echo htmlspecialchars($r['membership_type'] ?? '—'); ?></span></td>
                    <td><?php echo $r['start_date'] ? date('d M Y', strtotime($r['start_date'])) : '—'; ?></td>
                    <td><?php echo $r['expiry_date'] ? date('d M Y', strtotime($r['expiry_date'])) : '—'; ?></td>
                    <td><strong style="color:<?php echo $dc; ?>;"><?php echo $daysLeft; ?> days</strong></td>
                </tr>
                <?php endforeach; ?>
            </tbody>

            <?php elseif ($type === 'expired'): ?>
            <thead><tr>
                <th>#</th><th>Name</th><th>Email</th><th>Plan</th><th>Expired On</th><th>Days Overdue</th><th>Total Paid</th>
            </tr></thead>
            <tbody>
                <?php foreach ($rows as $i => $r): ?>
                <tr>
                    <td style="color:#94a3b8;font-size:12px;"><?php echo $i+1; ?></td>
                    <td><strong><?php echo htmlspecialchars($r['name']); ?></strong></td>
                    <td style="font-size:12px;color:#64748b;"><?php echo htmlspecialchars($r['email']); ?></td>
                    <td><span class="badge"><?php echo htmlspecialchars($r['membership_type'] ?? '—'); ?></span></td>
                    <td><?php echo $r['expiry_date'] ? date('d M Y', strtotime($r['expiry_date'])) : '—'; ?></td>
                    <td><strong style="color:#ef4444;"><?php echo (int)($r['days_overdue'] ?? 0); ?> days</strong></td>
                    <td style="color:#10b981;font-weight:700;">₹<?php echo number_format($r['paid_total'] ?? 0, 0); ?></td>
                </tr>
                <?php endforeach; ?>
            </tbody>

            <?php elseif ($type === 'attendance'): ?>
            <thead><tr>
                <th>#</th><th>Member</th><th>Date</th><th>Check-in</th><th>Check-out</th><th>Duration</th><th>Status</th>
            </tr></thead>
            <tbody>
                <?php foreach ($rows as $i => $r): ?>
                <?php
                    $st = $r['status'] ?? '';
                    $sc2 = $st === 'ongoing' ? 'badge-ongoing' : 'badge-done';
                    $stText = $st === 'ongoing' ? 'Ongoing' : 'Completed';
                    $dur = ($r['duration'] && $r['duration'] !== '00:00:00') ? $r['duration'] : '—';
                ?>
                <tr>
                    <td style="color:#94a3b8;font-size:12px;"><?php echo $i+1; ?></td>
                    <td><strong><?php echo htmlspecialchars($r['name']); ?></strong></td>
                    <td><?php echo $r['date'] ? date('d M Y', strtotime($r['date'])) : '—'; ?></td>
                    <td><?php echo htmlspecialchars($r['check_in_time'] ?? '—'); ?></td>
                    <td><?php echo htmlspecialchars($r['check_out_time'] ?? '—'); ?></td>
                    <td><?php echo htmlspecialchars($dur); ?></td>
                    <td><span class="badge <?php echo $sc2; ?>"><?php echo $stText; ?></span></td>
                </tr>
                <?php endforeach; ?>
            </tbody>

            <?php elseif ($type === 'avg_daily'): ?>
            <thead><tr>
                <th>#</th><th>Date</th><th>Check-ins</th><th>Members Present</th>
            </tr></thead>
            <tbody>
                <?php foreach ($rows as $i => $r): ?>
                <tr>
                    <td style="color:#94a3b8;font-size:12px;"><?php echo $i+1; ?></td>
                    <td><strong><?php echo $r['date'] ? date('d M Y', strtotime($r['date'])) : '—'; ?></strong></td>
                    <td><strong style="color:#8b5cf6;"><?php echo (int)$r['check_ins']; ?></strong></td>
                    <td style="font-size:12px;color:#64748b;"><?php echo htmlspecialchars($r['members_list'] ?? '—'); ?></td>
                </tr>
                <?php endforeach; ?>
            </tbody>

            <?php elseif ($type === 'workout_plan'): ?>
            <thead><tr>
                <th>#</th><th>Plan Title</th><th>Exercises</th><th>Sets × Reps</th><th>Duration</th><th>Assigned To</th>
            </tr></thead>
            <tbody>
                <?php foreach ($rows as $i => $r): ?>
                <tr>
                    <td style="color:#94a3b8;font-size:12px;"><?php echo $i+1; ?></td>
                    <td><strong><?php echo htmlspecialchars($r['title']); ?></strong></td>
                    <td style="font-size:12px;color:#64748b;max-width:200px;"><?php echo htmlspecialchars($r['exercise_list'] ?: '—'); ?></td>
                    <td><span class="badge" style="background:rgba(249,115,22,0.12);color:#f97316;"><?php echo (int)$r['sets']; ?>×<?php echo (int)$r['reps']; ?></span></td>
                    <td style="font-size:12px;"><?php echo (int)$r['duration_days']; ?> days</td>
                    <td><?php echo !empty($r['member_name']) ? htmlspecialchars($r['member_name']) : '<em style="color:#94a3b8;">Unassigned</em>'; ?></td>
                </tr>
                <?php endforeach; ?>
            </tbody>

            <?php elseif ($type === 'diet_plan'): ?>
            <thead><tr>
                <th>#</th><th>Plan Title</th><th>Meals</th><th>Calories/Day</th><th>Assigned To</th>
            </tr></thead>
            <tbody>
                <?php foreach ($rows as $i => $r): ?>
                <tr>
                    <td style="color:#94a3b8;font-size:12px;"><?php echo $i+1; ?></td>
                    <td><strong><?php echo htmlspecialchars($r['title']); ?></strong></td>
                    <td style="font-size:12px;color:#64748b;max-width:220px;"><?php echo htmlspecialchars($r['meal_list'] ?: '—'); ?></td>
                    <td><span class="badge" style="background:rgba(34,211,238,0.12);color:#22d3ee;"><?php echo number_format((int)$r['calories']); ?> cal</span></td>
                    <td><?php echo !empty($r['member_name']) ? htmlspecialchars($r['member_name']) : '<em style="color:#94a3b8;">Unassigned</em>'; ?></td>
                </tr>
                <?php endforeach; ?>
            </tbody>
            <?php endif; ?>
        </table>
        <?php endif; ?>
    </div>

    <!-- Footer -->
    <div class="report-footer">
        <span><i class="fas fa-dumbbell"></i> Smart Gym Management System</span>
        <span>Report generated on <?php echo $printedAt; ?></span>
    </div>

</div>

<script>
    const TYPE = '<?php echo $type; ?>';
    const TODAY = '<?php echo $today; ?>';

    // ── Compute date range from a named preset ────────────────────────
    function rangeFromPreset(preset) {
        const d = new Date();
        const pad = n => String(n).padStart(2, '0');
        const fmt = dt => `${dt.getFullYear()}-${pad(dt.getMonth()+1)}-${pad(dt.getDate())}`;
        const todayStr = fmt(d);

        switch (preset) {
            case 'today':      return { from: todayStr, to: todayStr };
            case 'last7': {
                const f = new Date(d); f.setDate(d.getDate() - 6);
                return { from: fmt(f), to: todayStr };
            }
            case 'last30': {
                const f = new Date(d); f.setDate(d.getDate() - 29);
                return { from: fmt(f), to: todayStr };
            }
            case 'last90': {
                const f = new Date(d); f.setDate(d.getDate() - 89);
                return { from: fmt(f), to: todayStr };
            }
            case 'this_month': {
                const f = new Date(d.getFullYear(), d.getMonth(), 1);
                return { from: fmt(f), to: todayStr };
            }
            case 'last_month': {
                const first = new Date(d.getFullYear(), d.getMonth() - 1, 1);
                const last  = new Date(d.getFullYear(), d.getMonth(), 0);
                return { from: fmt(first), to: fmt(last) };
            }
            case 'this_year': {
                return { from: `${d.getFullYear()}-01-01`, to: todayStr };
            }
            case 'all_time':   return { from: '2000-01-01', to: todayStr };
            default:           return { from: todayStr, to: todayStr };
        }
    }

    function applyFilter(from, to) {
        const url = new URL(window.location.href);
        url.searchParams.set('type', TYPE);
        url.searchParams.set('from', from);
        url.searchParams.set('to', to);
        window.location.href = url.toString();
    }

    function applyCustomFilter() {
        const from = document.getElementById('filterFrom').value;
        const to   = document.getElementById('filterTo').value;
        if (!from || !to) { alert('Please select both From and To dates.'); return; }
        if (from > to) { alert('From date must be before To date.'); return; }
        applyFilter(from, to);
    }

    // Quick-range buttons
    document.querySelectorAll('.range-btn').forEach(btn => {
        // Highlight the button matching the current range
        const r = rangeFromPreset(btn.dataset.range);
        if (r.from === '<?php echo $from; ?>' && r.to === '<?php echo $to; ?>') {
            btn.classList.add('active');
        }
        btn.addEventListener('click', function () {
            const range = rangeFromPreset(this.dataset.range);
            applyFilter(range.from, range.to);
        });
    });

    // Auto-print when page first loads (not on filter reload)
    if (!new URL(window.location.href).searchParams.has('noprint')) {
        window.addEventListener('load', function () {
            setTimeout(function () { window.print(); }, 400);
        });
    }
</script>
</body>
</html>
