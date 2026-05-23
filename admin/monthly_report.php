<?php
// Admin – Monthly Report (Printable)
require_once '../includes/db.php';
require_once '../includes/auth.php';

requireAdmin();

// ── Month Selection ─────────────────────────────────────────
$requestedMonth = $_GET['month'] ?? date('Y-m');
// Validate format
if (!preg_match('/^\d{4}-\d{2}$/', $requestedMonth)) {
    $requestedMonth = date('Y-m');
}

$monthStart = $requestedMonth . '-01';
$monthEnd   = date('Y-m-t', strtotime($monthStart)); // last day of month
$monthLabel = date('F Y', strtotime($monthStart));    // e.g. "March 2026"

$today = date('Y-m-d');

// ── KPI Queries ─────────────────────────────────────────────
$totalMembers = fetchOne(
    "SELECT COUNT(*) AS v FROM members"
)['v'] ?? 0;

$activeMembers = fetchOne(
    "SELECT COUNT(*) AS v FROM members WHERE status='Active'"
)['v'] ?? 0;

$expiredMembers = fetchOne(
    "SELECT COUNT(*) AS v FROM members WHERE status != 'Active'"
)['v'] ?? 0;

$newMembersThisMonth = fetchOne(
    "SELECT COUNT(*) AS v FROM members WHERE start_date BETWEEN ? AND ?",
    [$monthStart, $monthEnd]
)['v'] ?? 0;

$totalRevenue = fetchOne(
    "SELECT COALESCE(SUM(amount),0) AS v FROM payments WHERE status='Paid' AND payment_date BETWEEN ? AND ?",
    [$monthStart, $monthEnd]
)['v'] ?? 0;

$paidPaymentsCount = fetchOne(
    "SELECT COUNT(*) AS v FROM payments WHERE status='Paid' AND payment_date BETWEEN ? AND ?",
    [$monthStart, $monthEnd]
)['v'] ?? 0;

$pendingPaymentsCount = fetchOne(
    "SELECT COUNT(*) AS v FROM payments WHERE status='Pending'"
)['v'] ?? 0;

$totalAttendance = fetchOne(
    "SELECT COUNT(*) AS v FROM attendance WHERE check_in_date BETWEEN ? AND ?",
    [$monthStart, $monthEnd]
)['v'] ?? 0;

$avgDailyAttendance = 0;
$daysInMonth = (int)date('t', strtotime($monthStart));
$currentDayOfMonth = ($requestedMonth === date('Y-m')) ? (int)date('j') : $daysInMonth;
if ($currentDayOfMonth > 0) {
    $avgDailyAttendance = round($totalAttendance / $currentDayOfMonth, 1);
}

// ── Member-wise Attendance Breakdown ────────────────────────
$attendanceByMember = fetchAll(
    "SELECT u.name, COUNT(a.id) AS visits
     FROM attendance a
     JOIN users u ON u.id = a.member_id
     WHERE a.check_in_date BETWEEN ? AND ?
     GROUP BY a.member_id, u.name
     ORDER BY visits DESC
     LIMIT 10",
    [$monthStart, $monthEnd]
);

// ── Membership Type Breakdown ────────────────────────────────
$membershipBreakdown = fetchAll(
    "SELECT membership_type, COUNT(*) AS cnt FROM members GROUP BY membership_type ORDER BY cnt DESC"
);

// ── Revenue by membership type (this month) ─────────────────
$revenueByType = fetchAll(
    "SELECT m.membership_type, COALESCE(SUM(p.amount),0) AS revenue
     FROM payments p
     JOIN members m ON m.user_id = p.member_id
     WHERE p.status='Paid' AND p.payment_date BETWEEN ? AND ?
     GROUP BY m.membership_type",
    [$monthStart, $monthEnd]
);

$generatedAt = date('d F Y, h:i A');
?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Monthly Report – <?php echo htmlspecialchars($monthLabel); ?> | Smart Gym</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }

        body {
            font-family: 'Segoe UI', Arial, sans-serif;
            background: #f0f2f5;
            color: #222;
            font-size: 13px;
        }

        /* ── Screen-only toolbar ── */
        .screen-toolbar {
            background: #1e293b;
            color: #fff;
            padding: 12px 28px;
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 12px;
            flex-wrap: wrap;
        }

        .screen-toolbar h2 {
            font-size: 15px;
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

        .toolbar-controls input[type="month"] {
            padding: 7px 12px;
            border-radius: 8px;
            border: 1px solid #334155;
            background: #0f172a;
            color: #fff;
            font-size: 13px;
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
            opacity: 0.9;
        }

        .btn-back {
            padding: 8px 18px;
            background: rgba(255, 255, 255, 0.08);
            color: #cbd5e1;
            border: 1px solid #334155;
            border-radius: 8px;
            font-size: 13px;
            font-weight: 600;
            cursor: pointer;
            display: flex;
            align-items: center;
            gap: 7px;
            text-decoration: none;
            transition: background 0.2s;
        }

        .btn-back:hover {
            background: rgba(255, 255, 255, 0.14);
        }

        /* ── Report paper ── */
        .report-paper {
            max-width: 800px;
            margin: 28px auto;
            background: #fff;
            box-shadow: 0 4px 32px rgba(0, 0, 0, 0.12);
            border-radius: 6px;
            overflow: hidden;
        }

        /* ── Header ── */
        .report-header {
            background: #1565c0;
            color: #fff;
            padding: 18px 28px 14px;
            display: flex;
            justify-content: space-between;
            align-items: flex-start;
        }

        .gym-brand {
            display: flex;
            align-items: center;
            gap: 12px;
        }

        .gym-brand-icon {
            width: 48px;
            height: 48px;
            background: rgba(255, 255, 255, 0.15);
            border-radius: 10px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 22px;
        }

        .gym-name {
            font-size: 22px;
            font-weight: 800;
            letter-spacing: -0.5px;
        }

        .gym-address {
            font-size: 11px;
            color: rgba(255, 255, 255, 0.8);
            margin-top: 3px;
        }

        .gym-contact {
            text-align: right;
            font-size: 11px;
            color: rgba(255, 255, 255, 0.85);
            line-height: 1.7;
        }

        .gym-contact strong {
            color: #fff;
            font-size: 12px;
        }

        /* ── Report title ── */
        .report-title-block {
            text-align: center;
            padding: 20px 28px 4px;
            border-bottom: 2px solid #1565c0;
        }

        .report-title-block h1 {
            font-size: 20px;
            font-weight: 800;
            color: #1565c0;
            letter-spacing: -0.3px;
        }

        .report-title-block .report-month {
            font-size: 12px;
            color: #64748b;
            margin-top: 3px;
        }

        /* ── Stat boxes ── */
        .stat-grid {
            display: grid;
            grid-template-columns: repeat(3, 1fr);
            gap: 0;
            padding: 20px 28px 0;
        }

        .stat-box {
            border: 1px solid #e2e8f0;
            padding: 14px 16px;
            text-align: center;
            margin: 0 4px 8px;
            border-radius: 6px;
        }

        .stat-box.blue {
            background: #e3f2fd;
            border-color: #90caf9;
        }

        .stat-box.green {
            background: #e8f5e9;
            border-color: #a5d6a7;
        }

        .stat-box.red {
            background: #ffebee;
            border-color: #ef9a9a;
        }

        .stat-box.teal {
            background: #e0f7fa;
            border-color: #80deea;
        }

        .stat-box.orange {
            background: #fff8e1;
            border-color: #ffe082;
        }

        .stat-box.purple {
            background: #f3e5f5;
            border-color: #ce93d8;
        }

        .stat-value {
            font-size: 28px;
            font-weight: 800;
            line-height: 1;
            margin-bottom: 5px;
        }

        .stat-box.blue .stat-value {
            color: #1565c0;
        }

        .stat-box.green .stat-value {
            color: #2e7d32;
        }

        .stat-box.red .stat-value {
            color: #c62828;
        }

        .stat-box.teal .stat-value {
            color: #00695c;
        }

        .stat-box.orange .stat-value {
            color: #e65100;
        }

        .stat-box.purple .stat-value {
            color: #6a1b9a;
        }

        .stat-label {
            font-size: 11px;
            color: #475569;
            font-weight: 600;
            text-transform: uppercase;
            letter-spacing: 0.04em;
        }

        /* ── Section heading ── */
        .section-heading {
            font-size: 13px;
            font-weight: 700;
            color: #1565c0;
            padding: 18px 28px 8px;
            border-bottom: none;
        }

        /* ── Tables ── */
        .rpt-table {
            width: calc(100% - 56px);
            margin: 0 28px 18px;
            border-collapse: collapse;
            font-size: 12.5px;
        }

        .rpt-table thead th {
            background: #1565c0;
            color: #fff;
            padding: 9px 14px;
            text-align: left;
            font-size: 11.5px;
            font-weight: 700;
        }

        .rpt-table thead th:last-child {
            text-align: right;
        }

        .rpt-table tbody tr:nth-child(even) {
            background: #f8fafc;
        }

        .rpt-table tbody td {
            padding: 9px 14px;
            border-bottom: 1px solid #e2e8f0;
            color: #334155;
        }

        .rpt-table tbody td:last-child {
            text-align: right;
        }

        .rpt-table tbody tr.total-row td {
            background: #e8f5e9;
            font-weight: 700;
            color: #1b5e20;
            border-top: 2px solid #a5d6a7;
        }

        .metric-highlight {
            color: #1565c0;
            font-weight: 700;
        }

        .revenue-highlight {
            color: #2e7d32;
            font-weight: 700;
        }

        /* ── Divider ── */
        .section-divider {
            height: 1px;
            background: #e2e8f0;
            margin: 0 28px 4px;
        }

        /* ── Footer ── */
        .report-footer {
            margin: 24px 28px 0;
            padding-top: 16px;
        }

        .signature-row {
            display: grid;
            grid-template-columns: repeat(3, 1fr);
            gap: 16px;
            text-align: center;
            margin-bottom: 20px;
        }

        .signature-block {
            border-top: 1px solid #94a3b8;
            padding-top: 8px;
        }

        .signature-label {
            font-size: 11px;
            color: #64748b;
            font-weight: 600;
        }

        .report-meta {
            text-align: center;
            font-size: 11px;
            color: #64748b;
            padding: 12px 0 20px;
            border-top: 1px solid #e2e8f0;
            line-height: 1.9;
        }

        .report-meta strong {
            color: #334155;
        }

        .confidential {
            font-size: 10.5px;
            color: #94a3b8;
        }

        /* ── Print overrides ── */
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
        }

        @media (max-width: 640px) {
            .stat-grid {
                grid-template-columns: repeat(2, 1fr);
            }

            .report-header {
                flex-direction: column;
                gap: 10px;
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

    <!-- ══ SCREEN TOOLBAR (hidden on print) ══════════════════ -->
    <div class="screen-toolbar">
        <h2><i class="fas fa-file-alt"></i> Monthly Report Preview</h2>
        <div class="toolbar-controls">
            <label for="monthPicker">Month:</label>
            <input type="month" id="monthPicker" value="<?php echo htmlspecialchars($requestedMonth); ?>"
                onchange="location.href='monthly_report.php?month='+this.value">
            <button class="btn-print" onclick="window.print()">
                <i class="fas fa-print"></i> Print / Save as PDF
            </button>
            <a href="reports.php" class="btn-back">
                <i class="fas fa-arrow-left"></i> Back
            </a>
        </div>
    </div>

    <!-- ══ REPORT PAPER ══════════════════════════════════════ -->
    <div class="report-paper">

        <!-- Header -->
        <div class="report-header">
            <div class="gym-brand">
                <div class="gym-brand-icon">
                    <i class="fas fa-dumbbell"></i>
                </div>
                <div>
                    <div class="gym-name">Smart Gym</div>
                    <div class="gym-address">
                        123 Fitness Road, Health District, Pune – 411001
                    </div>
                </div>
            </div>
            <div class="gym-contact">
                <strong>+91-98765-43210 | info@smartgym.in</strong><br>
                www.smartgym.in<br>
                GST: 27AAAAA0000A1Z5
            </div>
        </div>

        <!-- Title -->
        <div class="report-title-block">
            <h1>Monthly Report</h1>
            <div class="report-month">Month: <?php echo htmlspecialchars($monthLabel); ?></div>
        </div>

        <!-- Stat Boxes Row 1 -->
        <div class="stat-grid">
            <div class="stat-box blue">
                <div class="stat-value"><?php echo $totalMembers; ?></div>
                <div class="stat-label">Total Members</div>
            </div>
            <div class="stat-box green">
                <div class="stat-value"><?php echo $activeMembers; ?></div>
                <div class="stat-label">Active Members</div>
            </div>
            <div class="stat-box red">
                <div class="stat-value"><?php echo $expiredMembers; ?></div>
                <div class="stat-label">Expired / Inactive</div>
            </div>
            <div class="stat-box teal">
                <div class="stat-value"><?php echo $newMembersThisMonth; ?></div>
                <div class="stat-label">New Joins This Month</div>
            </div>
            <div class="stat-box orange">
                <div class="stat-value">Rs.<?php echo number_format($totalRevenue, 0); ?></div>
                <div class="stat-label">Total Revenue</div>
            </div>
            <div class="stat-box purple">
                <div class="stat-value"><?php echo $pendingPaymentsCount; ?></div>
                <div class="stat-label">Pending Payments</div>
            </div>
        </div>

        <!-- ── Summary Details ─────────────────────────────── -->
        <div class="section-heading">Summary Details</div>

        <table class="rpt-table">
            <thead>
                <tr>
                    <th style="width:60%;">Metric</th>
                    <th>Value</th>
                </tr>
            </thead>
            <tbody>
                <tr>
                    <td>Report Period</td>
                    <td>Month: <?php echo htmlspecialchars($monthLabel); ?></td>
                </tr>
                <tr>
                    <td>Total Members (All-Time)</td>
                    <td><?php echo $totalMembers; ?></td>
                </tr>
                <tr>
                    <td>Active Members</td>
                    <td><?php echo $activeMembers; ?></td>
                </tr>
                <tr>
                    <td>Expired / Inactive Members</td>
                    <td><?php echo $expiredMembers; ?></td>
                </tr>
                <tr>
                    <td>New Members Joined This Month</td>
                    <td><?php echo $newMembersThisMonth; ?></td>
                </tr>
                <tr>
                    <td>Paid Payments (This Month)</td>
                    <td><?php echo $paidPaymentsCount; ?></td>
                </tr>
                <tr>
                    <td>Pending Payments (Outstanding)</td>
                    <td><?php echo $pendingPaymentsCount; ?></td>
                </tr>
                <tr>
                    <td>Total Attendance Check-ins (This Month)</td>
                    <td><?php echo $totalAttendance; ?></td>
                </tr>
                <tr>
                    <td>Avg. Daily Attendance (This Month)</td>
                    <td><?php echo $avgDailyAttendance; ?></td>
                </tr>
                <tr>
                    <td class="revenue-highlight">Total Revenue Collected (This Month)</td>
                    <td class="revenue-highlight">Rs. <?php echo number_format($totalRevenue, 2); ?></td>
                </tr>
            </tbody>
        </table>

        <div class="section-divider"></div>

        <!-- ── Member-wise Attendance Breakdown ──────────────── -->
        <div class="section-heading">Member-wise Attendance Breakdown</div>

        <table class="rpt-table">
            <thead>
                <tr>
                    <th style="width:70%;">Member Name</th>
                    <th>Visits</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($attendanceByMember)): ?>
                    <tr>
                        <td colspan="2" style="text-align:center;color:#94a3b8;padding:16px;">
                            No attendance records found for this period.
                        </td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($attendanceByMember as $row): ?>
                        <tr>
                            <td><?php echo htmlspecialchars($row['name']); ?></td>
                            <td><?php echo $row['visits']; ?></td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>

        <div class="section-divider"></div>

        <!-- ── Membership Type Breakdown ─────────────────────── -->
        <div class="section-heading">Membership Type Breakdown</div>

        <table class="rpt-table">
            <thead>
                <tr>
                    <th style="width:50%;">Membership Plan</th>
                    <th>Members</th>
                </tr>
            </thead>
            <tbody>
                <?php
                $totalMemberCount = 0;
                foreach ($membershipBreakdown as $row):
                    $totalMemberCount += $row['cnt'];
                ?>
                    <tr>
                        <td><?php echo htmlspecialchars($row['membership_type']); ?></td>
                        <td><?php echo $row['cnt']; ?></td>
                    </tr>
                <?php endforeach; ?>
                <tr class="total-row">
                    <td>Total</td>
                    <td><?php echo $totalMemberCount; ?></td>
                </tr>
            </tbody>
        </table>

        <div class="section-divider"></div>

        <!-- ── Revenue by Membership Type ─────────────────────── -->
        <?php if (!empty($revenueByType)): ?>
            <div class="section-heading">Revenue by Membership Plan (This Month)</div>

            <table class="rpt-table">
                <thead>
                    <tr>
                        <th style="width:50%;">Membership Plan</th>
                        <th>Revenue Collected</th>
                    </tr>
                </thead>
                <tbody>
                    <?php
                    $totalRevByType = 0;
                    foreach ($revenueByType as $row):
                        $totalRevByType += $row['revenue'];
                    ?>
                        <tr>
                            <td><?php echo htmlspecialchars($row['membership_type']); ?></td>
                            <td>Rs. <?php echo number_format($row['revenue'], 2); ?></td>
                        </tr>
                    <?php endforeach; ?>
                    <tr class="total-row">
                        <td>Total Revenue</td>
                        <td>Rs. <?php echo number_format($totalRevByType, 2); ?></td>
                    </tr>
                </tbody>
            </table>
        <?php endif; ?>

        <!-- ── Footer ─────────────────────────────────────────── -->
        <div class="report-footer">
            <div class="signature-row">
                <div class="signature-block">
                    <div class="signature-label">Prepared By</div>
                </div>
                <div class="signature-block">
                    <div class="signature-label">Verified By</div>
                </div>
                <div class="signature-block">
                    <div class="signature-label">Authorized By</div>
                </div>
            </div>

            <div class="report-meta">
                Generated on: <strong><?php echo $generatedAt; ?></strong><br>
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