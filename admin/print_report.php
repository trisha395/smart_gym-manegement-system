<?php
// Admin – Universal Print Report (All Ranges)
require_once '../includes/db.php';
require_once '../includes/auth.php';

requireAdmin();

// ── Resolve date range ────────────────────────────────────────
$range = $_GET['range'] ?? 'this_month';
$today = date('Y-m-d');

switch ($range) {
    case 'today':
        $from  = $today;
        $to    = $today;
        $label = 'Today – ' . date('d F Y');
        break;
    case 'last7':
        $from  = date('Y-m-d', strtotime('-6 days'));
        $to    = $today;
        $label = 'Last 7 Days (' . date('d M', strtotime($from)) . ' – ' . date('d M Y') . ')';
        break;
    case 'last30':
        $from  = date('Y-m-d', strtotime('-29 days'));
        $to    = $today;
        $label = 'Last 30 Days (' . date('d M', strtotime($from)) . ' – ' . date('d M Y') . ')';
        break;
    case 'last90':
        $from  = date('Y-m-d', strtotime('-89 days'));
        $to    = $today;
        $label = 'Last 90 Days (' . date('d M', strtotime($from)) . ' – ' . date('d M Y') . ')';
        break;
    case 'this_month':
        $from  = date('Y-m-01');
        $to    = $today;
        $label = 'This Month – ' . date('F Y');
        break;
    case 'last_month':
        $from  = date('Y-m-01', strtotime('first day of last month'));
        $to    = date('Y-m-t', strtotime('first day of last month'));
        $label = 'Last Month – ' . date('F Y', strtotime('first day of last month'));
        break;
    case 'this_year':
        $from  = date('Y-01-01');
        $to    = $today;
        $label = 'This Year – ' . date('Y');
        break;
    case 'all_time':
        $from  = '2000-01-01';
        $to    = $today;
        $label = 'All Time (Up to ' . date('d F Y') . ')';
        break;
    case 'custom':
        $from  = $_GET['from'] ?? $today;
        $to    = $_GET['to']   ?? $today;
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $from)) $from = $today;
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $to))   $to   = $today;
        $label = 'Custom Period (' . date('d M Y', strtotime($from)) . ' – ' . date('d M Y', strtotime($to)) . ')';
        break;
    default:
        $from  = date('Y-m-01');
        $to    = $today;
        $label = 'This Month – ' . date('F Y');
}

// ── KPI Queries ───────────────────────────────────────────────
$totalMembers = fetchOne("SELECT COUNT(*) AS v FROM members")['v'] ?? 0;
$activeMembers = fetchOne("SELECT COUNT(*) AS v FROM members WHERE status='Active' AND expiry_date >= ?", [$today])['v'] ?? 0;
$expiredMembers = fetchOne("SELECT COUNT(*) AS v FROM members WHERE expiry_date < ? OR status != 'Active'", [$today])['v'] ?? 0;

$newMembersCount = fetchOne(
    "SELECT COUNT(*) AS v FROM members WHERE start_date BETWEEN ? AND ?",
    [$from, $to]
)['v'] ?? 0;

$totalRevenue = fetchOne(
    "SELECT COALESCE(SUM(amount),0) AS v FROM payments WHERE status='Paid' AND payment_date BETWEEN ? AND ?",
    [$from, $to]
)['v'] ?? 0;

$paidCount = fetchOne(
    "SELECT COUNT(*) AS v FROM payments WHERE status='Paid' AND payment_date BETWEEN ? AND ?",
    [$from, $to]
)['v'] ?? 0;

$pendingCount = fetchOne(
    "SELECT COUNT(*) AS v FROM payments WHERE status='Pending'",
    []
)['v'] ?? 0;

$pendingAmount = fetchOne(
    "SELECT COALESCE(SUM(amount),0) AS v FROM payments WHERE status='Pending'",
    []
)['v'] ?? 0;

$totalAttendance = fetchOne(
    "SELECT COUNT(*) AS v FROM attendance WHERE check_in_date BETWEEN ? AND ?",
    [$from, $to]
)['v'] ?? 0;

$daysDiff = max(1, (strtotime($to) - strtotime($from)) / 86400 + 1);
$avgDaily = round($totalAttendance / $daysDiff, 1);

// ── Revenue Transactions (Period) ─────────────────────────────
$paymentDetails = fetchAll(
    "SELECT u.name, p.amount, p.payment_date, p.due_date, p.status,
            p.payment_method, mem.membership_type, p.description
     FROM payments p
     JOIN users u ON u.id = p.member_id
     JOIN members mem ON mem.user_id = p.member_id
     WHERE p.status='Paid' AND p.payment_date BETWEEN ? AND ?
     ORDER BY p.payment_date DESC",
    [$from, $to]
);

// ── All Members Detail ────────────────────────────────────────
$allMembersDetail = fetchAll(
    "SELECT u.name, u.email, mem.phone, mem.membership_type, mem.gender, mem.age,
            mem.start_date, mem.expiry_date, mem.status
     FROM members mem
     JOIN users u ON u.id = mem.user_id
     ORDER BY u.name ASC"
);

// ── Active Members Detail ─────────────────────────────────────
$activeMembersDetail = fetchAll(
    "SELECT u.name, u.email, mem.phone, mem.membership_type, mem.gender,
            mem.start_date, mem.expiry_date
     FROM members mem
     JOIN users u ON u.id = mem.user_id
     WHERE mem.status='Active' AND mem.expiry_date >= ?
     ORDER BY mem.expiry_date ASC",
    [$today]
);

// ── Expired Members Detail ────────────────────────────────────
$expiredMembersDetail = fetchAll(
    "SELECT u.name, u.email, mem.phone, mem.membership_type, mem.gender,
            mem.start_date, mem.expiry_date
     FROM members mem
     JOIN users u ON u.id = mem.user_id
     WHERE mem.expiry_date < ? OR mem.status != 'Active'
     ORDER BY mem.expiry_date DESC",
    [$today]
);

// ── Attendance – all records in period ────────────────────────
$attendanceRecords = fetchAll(
    "SELECT u.name, mem.membership_type, COUNT(a.id) AS visits,
            MIN(a.check_in_date) AS first_visit, MAX(a.check_in_date) AS last_visit
     FROM attendance a
     JOIN users u ON u.id = a.member_id
     JOIN members mem ON mem.user_id = a.member_id
     WHERE a.check_in_date BETWEEN ? AND ?
     GROUP BY a.member_id, u.name, mem.membership_type
     ORDER BY visits DESC",
    [$from, $to]
);

// ── Avg Daily Visits – daily breakdown ────────────────────────
$dailyVisits = fetchAll(
    "SELECT check_in_date AS date, COUNT(*) AS cnt
     FROM attendance
     WHERE check_in_date BETWEEN ? AND ?
     GROUP BY check_in_date
     ORDER BY check_in_date ASC",
    [$from, $to]
);

$generatedAt = date('d F Y, h:i A');
?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Smart Gym Report – <?php echo htmlspecialchars($label); ?></title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        *,
        *::before,
        *::after {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }

        body {
            font-family: 'Segoe UI', Arial, sans-serif;
            background: #eef2f7;
            color: #1e293b;
            font-size: 12.5px;
            line-height: 1.5;
        }

        /* ════ SCREEN TOOLBAR ════ */
        .screen-toolbar {
            background: #0f172a;
            color: #fff;
            padding: 12px 32px;
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 12px;
            flex-wrap: wrap;
            position: sticky;
            top: 0;
            z-index: 100;
            box-shadow: 0 2px 12px rgba(0, 0, 0, 0.4);
        }

        .screen-toolbar h2 {
            font-size: 14px;
            font-weight: 700;
            display: flex;
            align-items: center;
            gap: 8px;
        }

        .screen-toolbar h2 i {
            color: #10b981;
        }

        .toolbar-controls {
            display: flex;
            align-items: center;
            gap: 10px;
            flex-wrap: wrap;
        }

        .toolbar-controls label {
            font-size: 12px;
            color: #94a3b8;
        }

        .toolbar-controls select {
            padding: 7px 12px;
            border-radius: 8px;
            border: 1px solid #334155;
            background: #1e293b;
            color: #fff;
            font-size: 12px;
            cursor: pointer;
        }

        .btn-print {
            padding: 8px 20px;
            background: linear-gradient(135deg, #10b981, #059669);
            color: #fff;
            border: none;
            border-radius: 8px;
            font-size: 13px;
            font-weight: 600;
            cursor: pointer;
            display: flex;
            align-items: center;
            gap: 7px;
            transition: opacity 0.2s;
        }

        .btn-print:hover {
            opacity: 0.88;
        }

        .btn-back {
            padding: 8px 18px;
            background: rgba(255, 255, 255, 0.07);
            color: #cbd5e1;
            border: 1px solid #334155;
            border-radius: 8px;
            font-size: 12px;
            font-weight: 600;
            cursor: pointer;
            display: flex;
            align-items: center;
            gap: 7px;
            text-decoration: none;
            transition: background 0.2s;
        }

        .btn-back:hover {
            background: rgba(255, 255, 255, 0.13);
        }

        /* ════ REPORT PAPER ════ */
        .report-paper {
            max-width: 900px;
            margin: 28px auto 48px;
            background: #fff;
            box-shadow: 0 8px 40px rgba(0, 0, 0, 0.14);
            border-radius: 8px;
            overflow: hidden;
        }

        /* ════ HEADER BAND ════ */
        .rpt-header {
            background: linear-gradient(135deg, #0d47a1 0%, #1565c0 60%, #1976d2 100%);
            color: #fff;
            padding: 22px 32px 18px;
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 16px;
            flex-wrap: wrap;
        }

        .gym-brand {
            display: flex;
            align-items: center;
            gap: 14px;
        }

        .gym-icon {
            width: 52px;
            height: 52px;
            background: rgba(255, 255, 255, 0.18);
            border-radius: 12px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 24px;
            flex-shrink: 0;
            border: 1.5px solid rgba(255, 255, 255, 0.3);
        }

        .gym-name {
            font-size: 24px;
            font-weight: 800;
            letter-spacing: -0.5px;
        }

        .gym-tagline {
            font-size: 10.5px;
            color: rgba(255, 255, 255, 0.75);
            margin-top: 2px;
        }

        .gym-contact {
            text-align: right;
            font-size: 11px;
            color: rgba(255, 255, 255, 0.85);
            line-height: 1.85;
        }

        .gym-contact strong {
            color: #fff;
            font-size: 12px;
        }

        /* ════ TITLE STRIP ════ */
        .rpt-title-strip {
            background: #fff;
            text-align: center;
            padding: 18px 32px 10px;
            border-bottom: 3px solid #1565c0;
        }

        .rpt-title-strip h1 {
            font-size: 20px;
            font-weight: 800;
            color: #1565c0;
        }

        .rpt-title-strip .period-label {
            font-size: 12px;
            color: #64748b;
            margin-top: 3px;
            font-weight: 500;
        }

        /* ════ KPI SUMMARY GRID ════ */
        .kpi-summary-grid {
            display: grid;
            grid-template-columns: repeat(3, 1fr);
            gap: 0;
            padding: 20px 24px 10px;
            background: #f8fafc;
            border-bottom: 2px solid #e2e8f0;
        }

        .kpi-sum-box {
            text-align: center;
            padding: 16px 10px;
            margin: 4px;
            border-radius: 10px;
            border: 2px solid transparent;
            position: relative;
            overflow: hidden;
        }

        .kpi-sum-box::before {
            content: '';
            position: absolute;
            top: 0;
            left: 0;
            right: 0;
            height: 4px;
        }

        .kpi-sum-box.revenue {
            background: #f0fdf4;
            border-color: #a5d6a7;
        }

        .kpi-sum-box.revenue::before {
            background: linear-gradient(90deg, #15803d, #22c55e);
        }

        .kpi-sum-box.revenue .kpi-sum-val {
            color: #14532d;
        }

        .kpi-sum-box.members {
            background: #eff6ff;
            border-color: #93c5fd;
        }

        .kpi-sum-box.members::before {
            background: linear-gradient(90deg, #1d4ed8, #60a5fa);
        }

        .kpi-sum-box.members .kpi-sum-val {
            color: #1e3a8a;
        }

        .kpi-sum-box.active {
            background: #ecfdf5;
            border-color: #6ee7b7;
        }

        .kpi-sum-box.active::before {
            background: linear-gradient(90deg, #059669, #34d399);
        }

        .kpi-sum-box.active .kpi-sum-val {
            color: #065f46;
        }

        .kpi-sum-box.expired {
            background: #fef2f2;
            border-color: #fca5a5;
        }

        .kpi-sum-box.expired::before {
            background: linear-gradient(90deg, #dc2626, #f87171);
        }

        .kpi-sum-box.expired .kpi-sum-val {
            color: #7f1d1d;
        }

        .kpi-sum-box.attendance {
            background: #fff7ed;
            border-color: #fbbf24;
        }

        .kpi-sum-box.attendance::before {
            background: linear-gradient(90deg, #d97706, #fcd34d);
        }

        .kpi-sum-box.attendance .kpi-sum-val {
            color: #78350f;
        }

        .kpi-sum-box.avg-daily {
            background: #faf5ff;
            border-color: #c084fc;
        }

        .kpi-sum-box.avg-daily::before {
            background: linear-gradient(90deg, #7c3aed, #a78bfa);
        }

        .kpi-sum-box.avg-daily .kpi-sum-val {
            color: #4c1d95;
        }

        .kpi-sum-val {
            font-size: 28px;
            font-weight: 900;
            line-height: 1;
            margin-bottom: 5px;
        }

        .kpi-sum-label {
            font-size: 10px;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 0.06em;
            color: #475569;
        }

        .kpi-sum-sub {
            font-size: 10px;
            color: #94a3b8;
            margin-top: 3px;
        }

        /* ════ REPORT SECTION ════ */
        .report-section {
            border-top: 3px solid #e2e8f0;
            margin-top: 0;
        }

        .section-banner {
            display: flex;
            align-items: center;
            gap: 12px;
            padding: 14px 28px;
            color: #fff;
            font-size: 13.5px;
            font-weight: 800;
            letter-spacing: 0.02em;
        }

        .section-banner i {
            font-size: 16px;
        }

        .section-banner.green {
            background: linear-gradient(90deg, #15803d, #16a34a);
        }

        .section-banner.blue {
            background: linear-gradient(90deg, #1d4ed8, #2563eb);
        }

        .section-banner.cyan {
            background: linear-gradient(90deg, #0e7490, #0891b2);
        }

        .section-banner.red {
            background: linear-gradient(90deg, #b91c1c, #dc2626);
        }

        .section-banner.orange {
            background: linear-gradient(90deg, #b45309, #d97706);
        }

        .section-banner.purple {
            background: linear-gradient(90deg, #6d28d9, #7c3aed);
        }

        .section-body {
            padding: 16px 28px 20px;
        }

        .section-stat-row {
            display: flex;
            gap: 12px;
            flex-wrap: wrap;
            margin-bottom: 16px;
        }

        .section-stat-pill {
            display: flex;
            align-items: center;
            gap: 8px;
            background: #f1f5f9;
            border: 1px solid #e2e8f0;
            border-radius: 8px;
            padding: 8px 14px;
            font-size: 12px;
        }

        .section-stat-pill strong {
            font-size: 18px;
            font-weight: 800;
        }

        .section-stat-pill .sp-label {
            color: #475569;
            font-size: 11px;
        }

        /* ════ TABLES ════ */
        .rpt-table {
            width: 100%;
            border-collapse: collapse;
            font-size: 12px;
            margin-bottom: 8px;
        }

        .rpt-table thead th {
            background: #1e293b;
            color: #e2e8f0;
            padding: 9px 12px;
            text-align: left;
            font-size: 11px;
            font-weight: 700;
            letter-spacing: 0.03em;
        }

        .rpt-table thead th.green-hd {
            background: #15803d;
        }

        .rpt-table thead th.blue-hd {
            background: #1d4ed8;
        }

        .rpt-table thead th.cyan-hd {
            background: #0e7490;
        }

        .rpt-table thead th.red-hd {
            background: #b91c1c;
        }

        .rpt-table thead th.orange-hd {
            background: #b45309;
        }

        .rpt-table thead th.purple-hd {
            background: #6d28d9;
        }

        .rpt-table tbody tr:nth-child(even) {
            background: #f8fafc;
        }

        .rpt-table tbody tr:hover {
            background: #eff6ff;
        }

        .rpt-table tbody td {
            padding: 8px 12px;
            border-bottom: 1px solid #e2e8f0;
            color: #334155;
            vertical-align: middle;
        }

        .rpt-table tfoot td {
            padding: 9px 12px;
            font-weight: 700;
            color: #1e293b;
            border-top: 2px solid #cbd5e1;
            background: #f1f5f9;
        }

        .rpt-table .right {
            text-align: right;
        }

        .rpt-table .center {
            text-align: center;
        }

        /* Badges */
        .badge {
            display: inline-block;
            padding: 2px 8px;
            border-radius: 12px;
            font-size: 10px;
            font-weight: 700;
            white-space: nowrap;
        }

        .badge-active {
            background: #dcfce7;
            color: #166534;
        }

        .badge-expired {
            background: #fee2e2;
            color: #991b1b;
        }

        .badge-paid {
            background: #dcfce7;
            color: #166534;
        }

        .badge-pending {
            background: #fef9c3;
            color: #854d0e;
        }

        .badge-basic {
            background: #e0f2fe;
            color: #0369a1;
        }

        .badge-premium {
            background: #f3e8ff;
            color: #6b21a8;
        }

        .badge-elite {
            background: #fef3c7;
            color: #92400e;
        }

        .val-green {
            color: #15803d;
            font-weight: 700;
        }

        .val-red {
            color: #b91c1c;
            font-weight: 700;
        }

        .val-blue {
            color: #1d4ed8;
            font-weight: 700;
        }

        /* ════ SECTION DIVIDER ════ */
        .section-divider {
            height: 1px;
            background: linear-gradient(90deg, transparent, #cbd5e1, transparent);
            margin: 4px 28px;
        }

        /* ════ EMPTY MSG ════ */
        .empty-msg {
            padding: 16px 0;
            color: #94a3b8;
            font-style: italic;
            text-align: center;
        }

        /* ════ FOOTER ════ */
        .rpt-footer {
            margin: 24px 28px 0;
            padding-top: 16px;
        }

        .signature-row {
            display: grid;
            grid-template-columns: repeat(3, 1fr);
            gap: 16px;
            text-align: center;
            margin-bottom: 22px;
        }

        .signature-block {
            border-top: 1.5px solid #94a3b8;
            padding-top: 8px;
        }

        .signature-label {
            font-size: 11px;
            color: #64748b;
            font-weight: 600;
        }

        .signature-space {
            height: 36px;
        }

        .rpt-meta {
            text-align: center;
            font-size: 11px;
            color: #64748b;
            padding: 12px 0 22px;
            border-top: 1px solid #e2e8f0;
            line-height: 2;
        }

        .rpt-meta strong {
            color: #334155;
        }

        .rpt-meta .confidential {
            font-size: 10.5px;
            color: #94a3b8;
        }

        /* ════ PRINT STYLES ════ */
        @media print {
            body {
                background: #fff;
            }

            .screen-toolbar {
                display: none !important;
            }

            .report-paper {
                max-width: 100%;
                margin: 0;
                box-shadow: none;
                border-radius: 0;
            }

            .report-section {
                page-break-inside: avoid;
            }

            .rpt-table tbody tr:hover {
                background: transparent;
            }

            a {
                text-decoration: none;
                color: inherit;
            }
        }

        @media (max-width: 640px) {
            .kpi-summary-grid {
                grid-template-columns: repeat(2, 1fr);
            }

            .rpt-header {
                flex-direction: column;
            }

            .gym-contact {
                text-align: left;
            }

            .signature-row {
                grid-template-columns: 1fr;
                gap: 20px;
            }
        }
    </style>
</head>

<body>

    <!-- ══ SCREEN TOOLBAR ══════════════════════════════════════ -->
    <div class="screen-toolbar">
        <h2><i class="fas fa-file-alt"></i> Report Preview</h2>
        <div class="toolbar-controls">
            <label>Period:</label>
            <select onchange="location.href='print_report.php?range='+this.value">
                <?php
                $ranges = [
                    'today'      => 'Today',
                    'last7'      => 'Last 7 Days',
                    'last30'     => 'Last 30 Days',
                    'last90'     => 'Last 90 Days',
                    'this_month' => 'This Month',
                    'last_month' => 'Last Month',
                    'this_year'  => 'This Year',
                    'all_time'   => 'All Time',
                ];
                foreach ($ranges as $key => $name) {
                    $sel = ($key === $range) ? 'selected' : '';
                    echo "<option value=\"" . htmlspecialchars($key) . "\" $sel>" . htmlspecialchars($name) . "</option>";
                }
                ?>
            </select>
            <button class="btn-print" onclick="window.print()">
                <i class="fas fa-print"></i> Print / Save PDF
            </button>
            <a href="reports.php" class="btn-back">
                <i class="fas fa-arrow-left"></i> Back to Reports
            </a>
        </div>
    </div>

    <!-- ══ REPORT PAPER ════════════════════════════════════════ -->
    <div class="report-paper">

        <!-- HEADER -->
        <div class="rpt-header">
            <div class="gym-brand">
                <div class="gym-icon"><i class="fas fa-dumbbell"></i></div>
                <div>
                    <div class="gym-name">Smart Gym</div>
                    <div class="gym-tagline">123 Fitness Road, Health District, Pune – 411001</div>
                </div>
            </div>
            <div class="gym-contact">
                <strong>+91-98765-43210 | info@smartgym.in</strong><br>
                www.smartgym.in &nbsp;|&nbsp; GST: 27AAAAA0000A1Z5<br>
                <span style="font-size:10px;opacity:0.8;">Est. 2020 | SEHAT FITNESS Pvt. Ltd.</span>
            </div>
        </div>

        <!-- TITLE -->
        <div class="rpt-title-strip">
            <h1><i class="fas fa-chart-bar" style="font-size:18px;margin-right:8px;"></i>Monthly Performance Report</h1>
            <div class="period-label">Period: <?php echo htmlspecialchars($label); ?> &nbsp;|&nbsp; Generated: <?php echo $generatedAt; ?></div>
        </div>

        <!-- ══ KPI SUMMARY OVERVIEW ═══════════════════════════════ -->
        <div style="text-align:center;font-size:10px;font-weight:800;color:#64748b;text-transform:uppercase;letter-spacing:0.1em;padding:14px 28px 4px;">
            &#9733; Report Overview — <?php echo htmlspecialchars($label); ?> &#9733;
        </div>
        <div class="kpi-summary-grid">
            <div class="kpi-sum-box revenue">
                <div class="kpi-sum-val">&#x20B9;<?php echo number_format($totalRevenue, 0); ?></div>
                <div class="kpi-sum-label">Total Revenue</div>
                <div class="kpi-sum-sub"><?php echo $paidCount; ?> paid transactions</div>
            </div>
            <div class="kpi-sum-box members">
                <div class="kpi-sum-val"><?php echo $totalMembers; ?></div>
                <div class="kpi-sum-label">Total Members</div>
                <div class="kpi-sum-sub"><?php echo $newMembersCount; ?> new joins in period</div>
            </div>
            <div class="kpi-sum-box active">
                <div class="kpi-sum-val"><?php echo $activeMembers; ?></div>
                <div class="kpi-sum-label">Active Members</div>
                <div class="kpi-sum-sub">Currently active memberships</div>
            </div>
            <div class="kpi-sum-box expired">
                <div class="kpi-sum-val"><?php echo $expiredMembers; ?></div>
                <div class="kpi-sum-label">Expired Members</div>
                <div class="kpi-sum-sub">Lapsed or inactive</div>
            </div>
            <div class="kpi-sum-box attendance">
                <div class="kpi-sum-val"><?php echo $totalAttendance; ?></div>
                <div class="kpi-sum-label">Total Attendance</div>
                <div class="kpi-sum-sub">Check-ins in period</div>
            </div>
            <div class="kpi-sum-box avg-daily">
                <div class="kpi-sum-val"><?php echo $avgDaily; ?></div>
                <div class="kpi-sum-label">Avg. Daily Visits</div>
                <div class="kpi-sum-sub">Per day in period</div>
            </div>
        </div>

        <!-- ══════════════════════════════════════════════════════════
             SECTION 1 — TOTAL REVENUE
        ═══════════════════════════════════════════════════════════ -->
        <div class="report-section">
            <div class="section-banner green">
                <i class="fas fa-rupee-sign"></i>
                SECTION 1 &nbsp;—&nbsp; TOTAL REVENUE
                <span style="margin-left:auto;font-size:11px;font-weight:600;opacity:0.85;">Period: <?php echo htmlspecialchars($label); ?></span>
            </div>
            <div class="section-body">
                <div class="section-stat-row">
                    <div class="section-stat-pill">
                        <div>
                            <div class="sp-label">Total Revenue Collected</div>
                            <strong class="val-green">&#x20B9;<?php echo number_format($totalRevenue, 2); ?></strong>
                        </div>
                    </div>
                    <div class="section-stat-pill">
                        <div>
                            <div class="sp-label">Paid Transactions</div>
                            <strong class="val-blue"><?php echo $paidCount; ?></strong>
                        </div>
                    </div>
                    <div class="section-stat-pill">
                        <div>
                            <div class="sp-label">Pending Amount (Outstanding)</div>
                            <strong class="val-red">&#x20B9;<?php echo number_format($pendingAmount, 2); ?></strong>
                        </div>
                    </div>
                    <div class="section-stat-pill">
                        <div>
                            <div class="sp-label">Pending Payments Count</div>
                            <strong style="color:#b45309;"><?php echo $pendingCount; ?></strong>
                        </div>
                    </div>
                </div>

                <?php if (empty($paymentDetails)): ?>
                    <div class="empty-msg">No paid transactions found for this period.</div>
                <?php else: ?>
                    <table class="rpt-table">
                        <thead>
                            <tr>
                                <th class="green-hd">#</th>
                                <th class="green-hd">Member Name</th>
                                <th class="green-hd">Plan</th>
                                <th class="green-hd">Amount</th>
                                <th class="green-hd">Payment Date</th>
                                <th class="green-hd">Method</th>
                                <th class="green-hd center">Status</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($paymentDetails as $i => $p): ?>
                                <tr>
                                    <td><?php echo $i + 1; ?></td>
                                    <td><strong><?php echo htmlspecialchars($p['name']); ?></strong></td>
                                    <td>
                                        <?php
                                        $pt = strtolower($p['membership_type'] ?? '');
                                        $bc = $pt === 'elite' ? 'badge-elite' : ($pt === 'premium' ? 'badge-premium' : 'badge-basic');
                                        ?>
                                        <span class="badge <?php echo $bc; ?>"><?php echo htmlspecialchars($p['membership_type']); ?></span>
                                    </td>
                                    <td class="val-green">&#x20B9; <?php echo number_format($p['amount'], 2); ?></td>
                                    <td><?php echo date('d M Y', strtotime($p['payment_date'])); ?></td>
                                    <td><?php echo htmlspecialchars($p['payment_method'] ?? 'N/A'); ?></td>
                                    <td class="center"><span class="badge badge-paid">Paid</span></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                        <tfoot>
                            <tr>
                                <td colspan="3"><strong>Total Revenue (Period)</strong></td>
                                <td colspan="4" class="val-green"><strong>&#x20B9; <?php echo number_format($totalRevenue, 2); ?></strong></td>
                            </tr>
                        </tfoot>
                    </table>
                <?php endif; ?>
            </div>
        </div>

        <!-- ══════════════════════════════════════════════════════════
             SECTION 2 — TOTAL MEMBERS
        ═══════════════════════════════════════════════════════════ -->
        <div class="report-section">
            <div class="section-banner blue">
                <i class="fas fa-users"></i>
                SECTION 2 &nbsp;—&nbsp; TOTAL MEMBERS
                <span style="margin-left:auto;font-size:11px;font-weight:600;opacity:0.85;">All-Time</span>
            </div>
            <div class="section-body">
                <div class="section-stat-row">
                    <div class="section-stat-pill">
                        <div>
                            <div class="sp-label">Total Members (All-Time)</div>
                            <strong class="val-blue"><?php echo $totalMembers; ?></strong>
                        </div>
                    </div>
                    <div class="section-stat-pill">
                        <div>
                            <div class="sp-label">New Joins This Period</div>
                            <strong style="color:#0e7490;"><?php echo $newMembersCount; ?></strong>
                        </div>
                    </div>
                    <div class="section-stat-pill">
                        <div>
                            <div class="sp-label">Active</div>
                            <strong class="val-green"><?php echo $activeMembers; ?></strong>
                        </div>
                    </div>
                    <div class="section-stat-pill">
                        <div>
                            <div class="sp-label">Expired / Inactive</div>
                            <strong class="val-red"><?php echo $expiredMembers; ?></strong>
                        </div>
                    </div>
                </div>

                <?php if (empty($allMembersDetail)): ?>
                    <div class="empty-msg">No members found.</div>
                <?php else: ?>
                    <table class="rpt-table">
                        <thead>
                            <tr>
                                <th class="blue-hd">#</th>
                                <th class="blue-hd">Member Name</th>
                                <th class="blue-hd">Contact</th>
                                <th class="blue-hd">Plan</th>
                                <th class="blue-hd">Gender</th>
                                <th class="blue-hd">Join Date</th>
                                <th class="blue-hd">Expiry Date</th>
                                <th class="blue-hd center">Status</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($allMembersDetail as $i => $m): ?>
                                <tr>
                                    <td><?php echo $i + 1; ?></td>
                                    <td>
                                        <strong><?php echo htmlspecialchars($m['name']); ?></strong><br>
                                        <span style="font-size:10.5px;color:#94a3b8;"><?php echo htmlspecialchars($m['email']); ?></span>
                                    </td>
                                    <td><?php echo htmlspecialchars($m['phone'] ?? '—'); ?></td>
                                    <td>
                                        <?php
                                        $pt = strtolower($m['membership_type'] ?? '');
                                        $bc = $pt === 'elite' ? 'badge-elite' : ($pt === 'premium' ? 'badge-premium' : 'badge-basic');
                                        ?>
                                        <span class="badge <?php echo $bc; ?>"><?php echo htmlspecialchars($m['membership_type']); ?></span>
                                    </td>
                                    <td><?php echo htmlspecialchars($m['gender'] ?? '—'); ?></td>
                                    <td><?php echo date('d M Y', strtotime($m['start_date'])); ?></td>
                                    <td><?php echo date('d M Y', strtotime($m['expiry_date'])); ?></td>
                                    <td class="center">
                                        <?php
                                        $sc = strtolower($m['status']);
                                        $bc2 = $sc === 'active' ? 'badge-active' : 'badge-expired';
                                        ?>
                                        <span class="badge <?php echo $bc2; ?>"><?php echo htmlspecialchars($m['status']); ?></span>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                        <tfoot>
                            <tr>
                                <td colspan="7"><strong>Total Members</strong></td>
                                <td class="val-blue"><strong><?php echo $totalMembers; ?></strong></td>
                            </tr>
                        </tfoot>
                    </table>
                <?php endif; ?>
            </div>
        </div>

        <!-- ══════════════════════════════════════════════════════════
             SECTION 3 — ACTIVE MEMBERS
        ═══════════════════════════════════════════════════════════ -->
        <div class="report-section">
            <div class="section-banner cyan">
                <i class="fas fa-user-check"></i>
                SECTION 3 &nbsp;—&nbsp; ACTIVE MEMBERS
                <span style="margin-left:auto;font-size:11px;font-weight:600;opacity:0.85;">Currently Active</span>
            </div>
            <div class="section-body">
                <div class="section-stat-row">
                    <div class="section-stat-pill">
                        <div>
                            <div class="sp-label">Active Members</div>
                            <strong class="val-green"><?php echo $activeMembers; ?></strong>
                        </div>
                    </div>
                    <div class="section-stat-pill">
                        <div>
                            <div class="sp-label">% of Total Members</div>
                            <strong class="val-blue">
                                <?php echo $totalMembers > 0 ? round(($activeMembers / $totalMembers) * 100, 1) : 0; ?>%
                            </strong>
                        </div>
                    </div>
                </div>

                <?php if (empty($activeMembersDetail)): ?>
                    <div class="empty-msg">No active members found.</div>
                <?php else: ?>
                    <table class="rpt-table">
                        <thead>
                            <tr>
                                <th class="cyan-hd">#</th>
                                <th class="cyan-hd">Member Name</th>
                                <th class="cyan-hd">Phone</th>
                                <th class="cyan-hd">Plan</th>
                                <th class="cyan-hd">Gender</th>
                                <th class="cyan-hd">Join Date</th>
                                <th class="cyan-hd">Expiry Date</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($activeMembersDetail as $i => $m): ?>
                                <tr>
                                    <td><?php echo $i + 1; ?></td>
                                    <td>
                                        <strong><?php echo htmlspecialchars($m['name']); ?></strong><br>
                                        <span style="font-size:10.5px;color:#94a3b8;"><?php echo htmlspecialchars($m['email']); ?></span>
                                    </td>
                                    <td><?php echo htmlspecialchars($m['phone'] ?? '—'); ?></td>
                                    <td>
                                        <?php
                                        $pt = strtolower($m['membership_type'] ?? '');
                                        $bc = $pt === 'elite' ? 'badge-elite' : ($pt === 'premium' ? 'badge-premium' : 'badge-basic');
                                        ?>
                                        <span class="badge <?php echo $bc; ?>"><?php echo htmlspecialchars($m['membership_type']); ?></span>
                                    </td>
                                    <td><?php echo htmlspecialchars($m['gender'] ?? '—'); ?></td>
                                    <td><?php echo date('d M Y', strtotime($m['start_date'])); ?></td>
                                    <td><strong style="color:#059669;"><?php echo date('d M Y', strtotime($m['expiry_date'])); ?></strong></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                        <tfoot>
                            <tr>
                                <td colspan="6"><strong>Total Active Members</strong></td>
                                <td class="val-green"><strong><?php echo $activeMembers; ?></strong></td>
                            </tr>
                        </tfoot>
                    </table>
                <?php endif; ?>
            </div>
        </div>

        <!-- ══════════════════════════════════════════════════════════
             SECTION 4 — EXPIRED MEMBERS
        ═══════════════════════════════════════════════════════════ -->
        <div class="report-section">
            <div class="section-banner red">
                <i class="fas fa-user-times"></i>
                SECTION 4 &nbsp;—&nbsp; EXPIRED MEMBERS
                <span style="margin-left:auto;font-size:11px;font-weight:600;opacity:0.85;">Lapsed / Inactive</span>
            </div>
            <div class="section-body">
                <div class="section-stat-row">
                    <div class="section-stat-pill">
                        <div>
                            <div class="sp-label">Expired / Inactive Members</div>
                            <strong class="val-red"><?php echo $expiredMembers; ?></strong>
                        </div>
                    </div>
                    <div class="section-stat-pill">
                        <div>
                            <div class="sp-label">% of Total Members</div>
                            <strong class="val-red">
                                <?php echo $totalMembers > 0 ? round(($expiredMembers / $totalMembers) * 100, 1) : 0; ?>%
                            </strong>
                        </div>
                    </div>
                </div>

                <?php if (empty($expiredMembersDetail)): ?>
                    <div class="empty-msg">No expired members found.</div>
                <?php else: ?>
                    <table class="rpt-table">
                        <thead>
                            <tr>
                                <th class="red-hd">#</th>
                                <th class="red-hd">Member Name</th>
                                <th class="red-hd">Phone</th>
                                <th class="red-hd">Plan</th>
                                <th class="red-hd">Gender</th>
                                <th class="red-hd">Join Date</th>
                                <th class="red-hd">Expired On</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($expiredMembersDetail as $i => $m): ?>
                                <tr>
                                    <td><?php echo $i + 1; ?></td>
                                    <td>
                                        <strong><?php echo htmlspecialchars($m['name']); ?></strong><br>
                                        <span style="font-size:10.5px;color:#94a3b8;"><?php echo htmlspecialchars($m['email']); ?></span>
                                    </td>
                                    <td><?php echo htmlspecialchars($m['phone'] ?? '—'); ?></td>
                                    <td>
                                        <?php
                                        $pt = strtolower($m['membership_type'] ?? '');
                                        $bc = $pt === 'elite' ? 'badge-elite' : ($pt === 'premium' ? 'badge-premium' : 'badge-basic');
                                        ?>
                                        <span class="badge <?php echo $bc; ?>"><?php echo htmlspecialchars($m['membership_type']); ?></span>
                                    </td>
                                    <td><?php echo htmlspecialchars($m['gender'] ?? '—'); ?></td>
                                    <td><?php echo date('d M Y', strtotime($m['start_date'])); ?></td>
                                    <td><strong class="val-red"><?php echo date('d M Y', strtotime($m['expiry_date'])); ?></strong></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                        <tfoot>
                            <tr>
                                <td colspan="6"><strong>Total Expired / Inactive</strong></td>
                                <td class="val-red"><strong><?php echo $expiredMembers; ?></strong></td>
                            </tr>
                        </tfoot>
                    </table>
                <?php endif; ?>
            </div>
        </div>

        <!-- ══════════════════════════════════════════════════════════
             SECTION 5 — TOTAL ATTENDANCE
        ═══════════════════════════════════════════════════════════ -->
        <div class="report-section">
            <div class="section-banner orange">
                <i class="fas fa-calendar-check"></i>
                SECTION 5 &nbsp;—&nbsp; TOTAL ATTENDANCE
                <span style="margin-left:auto;font-size:11px;font-weight:600;opacity:0.85;">Period: <?php echo htmlspecialchars($label); ?></span>
            </div>
            <div class="section-body">
                <div class="section-stat-row">
                    <div class="section-stat-pill">
                        <div>
                            <div class="sp-label">Total Check-ins</div>
                            <strong style="color:#d97706;"><?php echo $totalAttendance; ?></strong>
                        </div>
                    </div>
                    <div class="section-stat-pill">
                        <div>
                            <div class="sp-label">Avg. Daily Visits</div>
                            <strong style="color:#7c3aed;"><?php echo $avgDaily; ?></strong>
                        </div>
                    </div>
                    <div class="section-stat-pill">
                        <div>
                            <div class="sp-label">Days in Period</div>
                            <strong class="val-blue"><?php echo (int)$daysDiff; ?></strong>
                        </div>
                    </div>
                    <div class="section-stat-pill">
                        <div>
                            <div class="sp-label">Members Visited</div>
                            <strong class="val-green"><?php echo count($attendanceRecords); ?></strong>
                        </div>
                    </div>
                </div>

                <?php if (empty($attendanceRecords)): ?>
                    <div class="empty-msg">No attendance records found for this period.</div>
                <?php else: ?>
                    <table class="rpt-table">
                        <thead>
                            <tr>
                                <th class="orange-hd">#</th>
                                <th class="orange-hd">Member Name</th>
                                <th class="orange-hd">Plan</th>
                                <th class="orange-hd center">Total Visits</th>
                                <th class="orange-hd">First Visit</th>
                                <th class="orange-hd">Last Visit</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($attendanceRecords as $i => $row): ?>
                                <tr>
                                    <td><?php echo $i + 1; ?></td>
                                    <td><strong><?php echo htmlspecialchars($row['name']); ?></strong></td>
                                    <td>
                                        <?php
                                        $pt = strtolower($row['membership_type'] ?? '');
                                        $bc = $pt === 'elite' ? 'badge-elite' : ($pt === 'premium' ? 'badge-premium' : 'badge-basic');
                                        ?>
                                        <span class="badge <?php echo $bc; ?>"><?php echo htmlspecialchars($row['membership_type']); ?></span>
                                    </td>
                                    <td class="center"><strong style="color:#d97706;font-size:14px;"><?php echo $row['visits']; ?></strong></td>
                                    <td><?php echo date('d M Y', strtotime($row['first_visit'])); ?></td>
                                    <td><?php echo date('d M Y', strtotime($row['last_visit'])); ?></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                        <tfoot>
                            <tr>
                                <td colspan="3"><strong>Total Check-ins (Period)</strong></td>
                                <td class="center" style="color:#d97706;"><strong><?php echo $totalAttendance; ?></strong></td>
                                <td colspan="2"></td>
                            </tr>
                        </tfoot>
                    </table>
                <?php endif; ?>
            </div>
        </div>

        <!-- ══════════════════════════════════════════════════════════
             SECTION 6 — AVG. DAILY VISITS
        ═══════════════════════════════════════════════════════════ -->
        <div class="report-section">
            <div class="section-banner purple">
                <i class="fas fa-chart-line"></i>
                SECTION 6 &nbsp;—&nbsp; AVG. DAILY VISITS
                <span style="margin-left:auto;font-size:11px;font-weight:600;opacity:0.85;">Day-by-Day Breakdown</span>
            </div>
            <div class="section-body">
                <div class="section-stat-row">
                    <div class="section-stat-pill">
                        <div>
                            <div class="sp-label">Average Daily Visits</div>
                            <strong style="color:#7c3aed;"><?php echo $avgDaily; ?></strong>
                        </div>
                    </div>
                    <div class="section-stat-pill">
                        <div>
                            <div class="sp-label">Total Check-ins</div>
                            <strong style="color:#d97706;"><?php echo $totalAttendance; ?></strong>
                        </div>
                    </div>
                    <div class="section-stat-pill">
                        <div>
                            <div class="sp-label">Days with Visits</div>
                            <strong class="val-blue"><?php echo count($dailyVisits); ?></strong>
                        </div>
                    </div>
                    <div class="section-stat-pill">
                        <div>
                            <div class="sp-label">Peak Day Visits</div>
                            <strong class="val-green">
                                <?php
                                if (!empty($dailyVisits)) {
                                    $max = max(array_column($dailyVisits, 'cnt'));
                                    echo $max;
                                } else {
                                    echo '0';
                                }
                                ?>
                            </strong>
                        </div>
                    </div>
                </div>

                <?php if (empty($dailyVisits)): ?>
                    <div class="empty-msg">No attendance records found for this period.</div>
                <?php else: ?>
                    <?php
                    $maxVisits = max(array_column($dailyVisits, 'cnt'));
                    ?>
                    <table class="rpt-table">
                        <thead>
                            <tr>
                                <th class="purple-hd">#</th>
                                <th class="purple-hd">Date</th>
                                <th class="purple-hd">Day</th>
                                <th class="purple-hd center">Visits</th>
                                <th class="purple-hd">Visit Bar</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($dailyVisits as $i => $day): ?>
                                <?php
                                $barPct = $maxVisits > 0 ? round(($day['cnt'] / $maxVisits) * 100) : 0;
                                $isPeak = $day['cnt'] == $maxVisits;
                                ?>
                                <tr <?php if ($isPeak) echo 'style="background:#faf5ff;"'; ?>>
                                    <td><?php echo $i + 1; ?></td>
                                    <td><strong><?php echo date('d M Y', strtotime($day['date'])); ?></strong></td>
                                    <td style="color:#64748b;"><?php echo date('l', strtotime($day['date'])); ?></td>
                                    <td class="center">
                                        <strong style="color:<?php echo $isPeak ? '#7c3aed' : '#334155'; ?>;font-size:13px;">
                                            <?php echo $day['cnt']; ?>
                                            <?php if ($isPeak): ?>
                                                <span style="font-size:9px;background:#7c3aed;color:#fff;padding:1px 5px;border-radius:8px;margin-left:4px;">PEAK</span>
                                            <?php endif; ?>
                                        </strong>
                                    </td>
                                    <td>
                                        <div style="display:flex;align-items:center;gap:6px;">
                                            <div style="flex:1;height:8px;background:#e9d5ff;border-radius:99px;overflow:hidden;">
                                                <div style="width:<?php echo $barPct; ?>%;height:100%;background:linear-gradient(90deg,#7c3aed,#a78bfa);border-radius:99px;"></div>
                                            </div>
                                            <span style="font-size:10px;color:#9ca3af;min-width:28px;"><?php echo $barPct; ?>%</span>
                                        </div>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                        <tfoot>
                            <tr>
                                <td colspan="3"><strong>Average Daily Visits</strong></td>
                                <td class="center" style="color:#7c3aed;"><strong><?php echo $avgDaily; ?></strong></td>
                                <td></td>
                            </tr>
                        </tfoot>
                    </table>
                <?php endif; ?>
            </div>
        </div>

        <!-- ══ FOOTER ═════════════════════════════════════════════ -->
        <div class="rpt-footer">
            <div class="signature-row">
                <div class="signature-block">
                    <div class="signature-space"></div>
                    <div class="signature-label">Prepared By</div>
                </div>
                <div class="signature-block">
                    <div class="signature-space"></div>
                    <div class="signature-label">Verified By</div>
                </div>
                <div class="signature-block">
                    <div class="signature-space"></div>
                    <div class="signature-label">Authorized By</div>
                </div>
            </div>

            <div class="rpt-meta">
                Generated on: <strong><?php echo $generatedAt; ?></strong><br>
                Period Covered: <strong><?php echo htmlspecialchars($label); ?></strong><br>
                <span class="confidential">
                    This is a system-generated report. No signature required for digital copies.<br>
                    Smart Gym Management System | Confidential – For Internal Use Only
                </span>
            </div>
        </div>

    </div><!-- .report-paper -->

    <?php if (isset($_GET['print']) && $_GET['print'] == '1'): ?>
        <script>
            window.onload = function() {
                window.print();
            };
        </script>
    <?php endif; ?>
</body>

</html>