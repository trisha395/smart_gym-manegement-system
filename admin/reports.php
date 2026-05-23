<?php
// Admin – Reports & Analytics

require_once '../includes/db.php';
require_once '../includes/auth.php';
require_once '../includes/header.php';

requireAdmin();

$base = rtrim(BASE_URL, '/');

// ── Server-side initial data (This Month by default) ──────────────
$today = date('Y-m-d');
$from  = date('Y-m-01');
$to    = $today;

// KPI
$totalRevenue = fetchOne(
    "SELECT COALESCE(SUM(amount),0) AS v FROM payments WHERE status='Paid' AND payment_date BETWEEN ? AND ?",
    [$from, $to]
)['v'] ?? 0;

$newMembers = fetchOne(
    "SELECT COUNT(*) AS v FROM members WHERE start_date BETWEEN ? AND ?",
    [$from, $to]
)['v'] ?? 0;

$activeMembers = fetchOne(
    "SELECT COUNT(*) AS v FROM members WHERE status='Active' AND expiry_date >= ?",
    [$today]
)['v'] ?? 0;

$expiredMembers = fetchOne(
    "SELECT COUNT(*) AS v FROM members WHERE expiry_date < ?",
    [$today]
)['v'] ?? 0;

$totalAttendance = fetchOne(
    "SELECT COUNT(*) AS v FROM attendance WHERE check_in_date BETWEEN ? AND ?",
    [$from, $to]
)['v'] ?? 0;

$daysDiff = max(1, (strtotime($to) - strtotime($from)) / 86400 + 1);
$avgDaily = round($totalAttendance / $daysDiff, 1);

$pendingRevenue = fetchOne(
    "SELECT COALESCE(SUM(amount),0) AS v FROM payments WHERE status='Pending'",
    []
)['v'] ?? 0;

// Charts – initial data
$revenueByMonth = fetchAll(
    "SELECT DATE_FORMAT(payment_date,'%Y-%m') AS month, COALESCE(SUM(amount),0) AS revenue
     FROM payments WHERE status='Paid' AND payment_date BETWEEN ? AND ?
     GROUP BY month ORDER BY month ASC",
    [$from, $to]
);

$membershipBreakdown = fetchAll(
    "SELECT membership_type, COUNT(*) AS cnt FROM members GROUP BY membership_type ORDER BY cnt DESC"
);

$attendanceByDay = fetchAll(
    "SELECT check_in_date AS date, COUNT(*) AS cnt FROM attendance WHERE check_in_date BETWEEN ? AND ?
     GROUP BY date ORDER BY date ASC",
    [$from, $to]
);

// (Payment methods removed)


echo getHeader('Reports & Analytics', 'Insights and performance overview');
?>

<style>
    /* ── Reports page-specific styles ── */
    .rpt-filter-bar {
        background: var(--bg-card);
        border: 1px solid var(--border);
        border-radius: var(--radius-lg);
        padding: 20px 24px;
        margin-bottom: 28px;
        display: flex;
        align-items: center;
        flex-wrap: wrap;
        gap: 12px;
    }

    .rpt-filter-bar .quick-ranges {
        display: flex;
        flex-wrap: wrap;
        gap: 6px;
        flex: 1;
    }

    .rpt-range-btn {
        padding: 7px 13px;
        border: 1px solid var(--border);
        border-radius: 8px;
        background: var(--bg-elevated);
        color: var(--text-muted);
        font-size: 12px;
        font-weight: 600;
        cursor: pointer;
        transition: all 0.2s;
        white-space: nowrap;
    }

    .rpt-range-btn:hover,
    .rpt-range-btn.active {
        background: var(--primary-soft);
        border-color: var(--primary);
        color: var(--primary-light);
    }

    .rpt-custom-dates {
        display: flex;
        align-items: center;
        gap: 8px;
        flex-wrap: wrap;
    }

    .rpt-custom-dates label {
        font-size: 12px;
        color: var(--text-muted);
        font-weight: 500;
        white-space: nowrap;
    }

    .rpt-custom-dates input[type="date"] {
        background: var(--bg-elevated);
        border: 1px solid var(--border);
        border-radius: 8px;
        color: var(--text);
        padding: 7px 10px;
        font-size: 13px;
        font-family: inherit;
        cursor: pointer;
        transition: border-color 0.2s;
    }

    .rpt-custom-dates input[type="date"]:focus {
        outline: none;
        border-color: var(--primary);
    }

    .rpt-filter-showing {
        font-size: 12px;
        color: var(--text-muted);
        white-space: nowrap;
        display: flex;
        align-items: center;
        gap: 5px;
    }

    .rpt-filter-showing strong {
        color: var(--text);
    }

    /* 6 KPI cards */
    .kpi-grid {
        display: grid;
        grid-template-columns: repeat(auto-fit, minmax(190px, 1fr));
        gap: 18px;
        margin-bottom: 28px;
    }

    .kpi-card {
        background: var(--bg-card);
        border: 1px solid var(--border);
        border-radius: var(--radius-lg);
        padding: 20px 22px;
        position: relative;
        overflow: hidden;
        transition: border-color 0.2s, box-shadow 0.2s, transform 0.2s;
        cursor: pointer;
        user-select: none;
    }

    .kpi-card::before {
        content: '';
        position: absolute;
        top: 0;
        left: 0;
        right: 0;
        height: 3px;
        border-radius: var(--radius-lg) var(--radius-lg) 0 0;
    }

    .kpi-card.green::before {
        background: linear-gradient(90deg, #10b981, #34d399);
    }

    .kpi-card.blue::before {
        background: linear-gradient(90deg, #3b82f6, #60a5fa);
    }

    .kpi-card.cyan::before {
        background: linear-gradient(90deg, #06b6d4, #22d3ee);
    }

    .kpi-card.red::before {
        background: linear-gradient(90deg, #ef4444, #f87171);
    }

    .kpi-card.orange::before {
        background: linear-gradient(90deg, #f59e0b, #fbbf24);
    }

    .kpi-card.purple::before {
        background: linear-gradient(90deg, #8b5cf6, #a78bfa);
    }

    .kpi-card:hover {
        border-color: rgba(16, 185, 129, 0.3);
        box-shadow: 0 8px 24px rgba(0, 0, 0, 0.25);
        transform: translateY(-2px);
    }

    .kpi-card.selected {
        border-color: var(--primary) !important;
        box-shadow: 0 0 0 2px rgba(16, 185, 129, 0.25), 0 8px 24px rgba(0, 0, 0, 0.3);
        transform: translateY(-2px);
    }

    .kpi-click-hint {
        font-size: 10px;
        color: var(--text-dim);
        margin-top: 6px;
        display: flex;
        align-items: center;
        gap: 4px;
        opacity: 0.7;
    }

    /* Detail panel */
    .detail-panel {
        background: var(--bg-card);
        border: 1px solid var(--primary);
        border-radius: var(--radius-lg);
        margin-bottom: 28px;
        overflow: hidden;
        animation: slideDown 0.25s ease;
        box-shadow: 0 0 0 1px rgba(16, 185, 129, 0.15), 0 12px 32px rgba(0, 0, 0, 0.3);
    }

    @keyframes slideDown {
        from {
            opacity: 0;
            transform: translateY(-10px);
        }

        to {
            opacity: 1;
            transform: translateY(0);
        }
    }

    .detail-panel-header {
        padding: 16px 22px;
        border-bottom: 1px solid var(--border);
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 12px;
        background: rgba(16, 185, 129, 0.06);
    }

    .detail-panel-header h3 {
        font-size: 0.95rem;
        font-weight: 700;
        color: var(--text);
        display: flex;
        align-items: center;
        gap: 10px;
    }

    .detail-panel-header h3 i {
        color: var(--primary);
    }

    .detail-panel-close {
        background: none;
        border: 1px solid var(--border);
        border-radius: 8px;
        color: var(--text-muted);
        padding: 6px 12px;
        cursor: pointer;
        font-size: 12px;
        font-weight: 600;
        display: flex;
        align-items: center;
        gap: 6px;
        transition: all 0.2s;
    }

    .detail-panel-close:hover {
        background: var(--danger-soft);
        border-color: var(--danger);
        color: #f87171;
    }

    .detail-panel-body {
        padding: 0;
        max-height: 420px;
        overflow-y: auto;
    }

    .detail-panel-body::-webkit-scrollbar {
        width: 6px;
    }

    .detail-panel-body::-webkit-scrollbar-track {
        background: rgba(0, 0, 0, 0.1);
    }

    .detail-panel-body::-webkit-scrollbar-thumb {
        background: rgba(16, 185, 129, 0.3);
        border-radius: 3px;
    }

    .detail-loading {
        display: flex;
        align-items: center;
        justify-content: center;
        gap: 10px;
        padding: 40px;
        color: var(--text-muted);
        font-size: 14px;
    }

    .detail-empty {
        text-align: center;
        padding: 40px;
        color: var(--text-muted);
        font-size: 14px;
    }

    .detail-summary-bar {
        display: flex;
        flex-wrap: wrap;
        gap: 16px;
        padding: 14px 22px;
        background: rgba(0, 0, 0, 0.1);
        border-bottom: 1px solid var(--border);
        font-size: 13px;
    }

    .detail-summary-bar span {
        color: var(--text-muted);
    }

    .detail-summary-bar strong {
        color: var(--text);
        margin-left: 4px;
    }

    .kpi-icon {
        width: 42px;
        height: 42px;
        border-radius: var(--radius);
        display: flex;
        align-items: center;
        justify-content: center;
        font-size: 1.1rem;
        margin-bottom: 14px;
    }

    .kpi-card.green .kpi-icon {
        background: rgba(16, 185, 129, 0.15);
        color: #10b981;
    }

    .kpi-card.blue .kpi-icon {
        background: rgba(59, 130, 246, 0.15);
        color: #3b82f6;
    }

    .kpi-card.cyan .kpi-icon {
        background: rgba(6, 182, 212, 0.15);
        color: #06b6d4;
    }

    .kpi-card.red .kpi-icon {
        background: rgba(239, 68, 68, 0.15);
        color: #ef4444;
    }

    .kpi-card.orange .kpi-icon {
        background: rgba(245, 158, 11, 0.15);
        color: #f59e0b;
    }

    .kpi-card.purple .kpi-icon {
        background: rgba(139, 92, 246, 0.15);
        color: #8b5cf6;
    }

    .kpi-label {
        font-size: 12px;
        font-weight: 500;
        color: var(--text-muted);
        text-transform: uppercase;
        letter-spacing: 0.04em;
        margin-bottom: 6px;
    }

    .kpi-value {
        font-size: 1.9rem;
        font-weight: 800;
        letter-spacing: -0.03em;
        color: var(--text);
        line-height: 1;
        margin-bottom: 6px;
    }

    .kpi-sub {
        font-size: 11px;
        color: var(--text-dim);
    }

    /* Charts 2×2 grid */
    .charts-grid {
        display: grid;
        grid-template-columns: 1fr 1fr;
        gap: 24px;
        margin-bottom: 24px;
    }

    .chart-card {
        background: var(--bg-card);
        border: 1px solid var(--border);
        border-radius: var(--radius-lg);
        overflow: hidden;
        transition: border-color 0.2s, box-shadow 0.2s;
    }

    .chart-card:hover {
        border-color: rgba(16, 185, 129, 0.2);
        box-shadow: var(--shadow);
    }

    .chart-card-header {
        padding: 16px 22px;
        border-bottom: 1px solid var(--border);
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 10px;
    }

    .chart-card-header h3 {
        font-size: 0.9rem;
        font-weight: 600;
        color: var(--text);
        display: flex;
        align-items: center;
        gap: 8px;
    }

    .chart-card-header h3 i {
        color: var(--primary);
    }

    .chart-card-body {
        padding: 18px 22px;
    }

    .chart-wrap {
        position: relative;
        height: 280px;
    }

    .rpt-table {
        width: 100%;
        border-collapse: collapse;
    }

    .rpt-table thead th {
        text-align: left;
        padding: 11px 16px;
        font-size: 11px;
        font-weight: 600;
        text-transform: uppercase;
        letter-spacing: 0.05em;
        color: var(--text-muted);
        background: rgba(0, 0, 0, 0.2);
        border-bottom: 1px solid var(--border);
    }

    .rpt-table tbody tr {
        border-bottom: 1px solid var(--border);
        transition: background 0.15s;
    }

    .rpt-table tbody tr:hover {
        background: var(--primary-soft);
    }

    .rpt-table td {
        padding: 12px 16px;
        font-size: 13px;
        color: var(--text);
    }

    .rank-badge {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        width: 26px;
        height: 26px;
        border-radius: 50%;
        font-size: 11px;
        font-weight: 700;
    }

    .rank-1 {
        background: linear-gradient(135deg, #f59e0b, #d97706);
        color: #fff;
    }

    .rank-2 {
        background: linear-gradient(135deg, #94a3b8, #64748b);
        color: #fff;
    }

    .rank-3 {
        background: linear-gradient(135deg, #f97316, #ea580c);
        color: #fff;
    }

    .rank-n {
        background: var(--bg-elevated);
        color: var(--text-muted);
    }

    .progress-bar-wrap {
        display: flex;
        align-items: center;
        gap: 8px;
    }

    .progress-bar-bg {
        flex: 1;
        height: 6px;
        background: rgba(148, 163, 184, 0.12);
        border-radius: 9999px;
        overflow: hidden;
    }

    .progress-bar-fill {
        height: 100%;
        border-radius: 9999px;
        background: linear-gradient(90deg, var(--primary), var(--primary-light));
        transition: width 0.6s ease;
    }

    .rpt-actions {
        display: flex;
        gap: 10px;
        flex-wrap: wrap;
    }

    /* Two-column bottom section */
    .bottom-grid {
        display: grid;
        grid-template-columns: 1fr 1fr;
        gap: 24px;
        margin-bottom: 24px;
    }

    /* Spinner overlay */
    .chart-loading {
        position: absolute;
        inset: 0;
        display: flex;
        align-items: center;
        justify-content: center;
        background: rgba(30, 41, 59, 0.7);
        border-radius: var(--radius);
        z-index: 5;
        font-size: 1.4rem;
        color: var(--primary);
    }

    @media (max-width: 1100px) {
        .charts-grid {
            grid-template-columns: 1fr;
        }

        .bottom-grid {
            grid-template-columns: 1fr;
        }
    }

    @media (max-width: 768px) {
        .kpi-grid {
            grid-template-columns: 1fr 1fr;
            gap: 12px;
        }

        .kpi-value {
            font-size: 1.5rem;
        }

        .rpt-filter-bar {
            padding: 14px 16px;
        }

        .chart-wrap {
            height: 220px;
        }

        .rpt-actions {
            flex-direction: column;
        }

        .rpt-actions .btn {
            width: 100%;
            justify-content: center;
        }
    }

    @media (max-width: 480px) {
        .kpi-grid {
            grid-template-columns: 1fr;
        }
    }

    /* Print styles */
    @media print {

        .sidebar,
        .topbar,
        .sidebar-overlay,
        .rpt-actions,
        .rpt-filter-bar,
        .footer {
            display: none !important;
        }

        .main-area {
            margin-left: 0 !important;
        }

        .main-content {
            padding: 0 !important;
        }

        .kpi-card,
        .chart-card,
        .card {
            break-inside: avoid;
        }

        .charts-grid,
        .bottom-grid {
            grid-template-columns: 1fr 1fr !important;
        }

        body {
            background: #fff !important;
            color: #000 !important;
        }

        .kpi-value,
        .card-header h2,
        .chart-card-header h3 {
            color: #000 !important;
        }
    }
</style>

<!-- ════════════════════════════════════
     FILTER BAR
═════════════════════════════════════════ -->
<div class="rpt-filter-bar" id="filterBar">
    <div class="quick-ranges">
        <button class="rpt-range-btn" data-range="today">Today</button>
        <button class="rpt-range-btn" data-range="last7">Last 7 days</button>
        <button class="rpt-range-btn" data-range="last30">Last 30 days</button>
        <button class="rpt-range-btn" data-range="last90">Last 90 days</button>
        <button class="rpt-range-btn active" data-range="this_month">This Month</button>
        <button class="rpt-range-btn" data-range="last_month">Last Month</button>
        <button class="rpt-range-btn" data-range="this_year">This Year</button>
        <button class="rpt-range-btn" data-range="all_time">All Time</button>
    </div>

    <div class="rpt-custom-dates">
        <label>From</label>
        <input type="date" id="dateFrom" value="<?php echo $from; ?>">
        <label>To</label>
        <input type="date" id="dateTo" value="<?php echo $to; ?>">
        <button class="btn btn-primary" style="padding:7px 16px;font-size:13px;" onclick="applyCustomRange()">
            <i class="fas fa-filter"></i> Apply
        </button>
    </div>

    <div class="rpt-filter-showing">
        <i class="fas fa-calendar-alt" style="color:var(--primary);"></i>
        Showing: <strong id="showingLabel"><?php echo date('d M Y', strtotime($from)) . ' – ' . date('d M Y', strtotime($to)); ?></strong>
    </div>
</div>

<!-- ════════════════════════════════════
     ACTION BUTTONS
═════════════════════════════════════════ -->
<div class="rpt-actions" style="margin-bottom:24px;gap:10px;display:flex;flex-wrap:wrap;align-items:center;">
    <a id="printReportBtn" href="print_report.php?range=this_month" target="_blank"
        class="btn btn-primary" style="display:inline-flex;align-items:center;gap:7px;text-decoration:none;">
        <i class="fas fa-file-alt"></i>
        <span id="printReportBtnLabel">Print Full Analytics Report</span>
    </a>
    <span style="font-size:12px;color:var(--text-muted);">
        <i class="fas fa-info-circle" style="color:var(--primary);"></i>
        Click any card below to view details &amp; print that specific report
    </span>
</div>

<script>
    // Map range keys → human-readable labels
    const RANGE_PRINT_LABELS = {
        'today': "Print Today's Report",
        'last7': 'Print Last 7 Days Report',
        'last30': 'Print Last 30 Days Report',
        'last90': 'Print Last 90 Days Report',
        'this_month': 'Print This Month Report',
        'last_month': 'Print Last Month Report',
        'this_year': 'Print This Year Report',
        'all_time': 'Print All-Time Report',
        'custom': 'Print Custom Range Report',
    };

    // Friendly names for the "Print Individually" button label
    const RANGE_INDIV_LABELS = {
        'today': "Today — Print Reports Individually",
        'last7': 'Last 7 Days — Print Reports Individually',
        'last30': 'Last 30 Days — Print Reports Individually',
        'last90': 'Last 90 Days — Print Reports Individually',
        'this_month': 'This Month — Print Reports Individually',
        'last_month': 'Last Month — Print Reports Individually',
        'this_year': 'This Year — Print Reports Individually',
        'all_time': 'All Time — Print Reports Individually',
        'custom': 'Custom Range — Print Reports Individually',
    };

    function updatePrintReportBtn(range, from, to) {
        const btn = document.getElementById('printReportBtn');
        const lbl = document.getElementById('printReportBtnLabel');
        if (!btn || !lbl) return;

        let url = '<?php echo rtrim($base, '/'); ?>/admin/print_report.php?range=' + encodeURIComponent(range);
        if (range === 'custom' && from && to) url += '&from=' + from + '&to=' + to;
        btn.href = url;
        lbl.textContent = RANGE_PRINT_LABELS[range] ? RANGE_PRINT_LABELS[range].replace('Print ', 'Print Full ') : 'Print Full Analytics Report';
    }
</script>


<!-- ════════════════════════════════════
     KPI STAT CARDS
═════════════════════════════════════════ -->
<div class="kpi-grid" id="kpiGrid">
    <div class="kpi-card green" data-detail="revenue" onclick="openDetail('revenue',this)">
        <div class="kpi-icon"><i class="fas fa-rupee-sign"></i></div>
        <div class="kpi-label">Total Revenue</div>
        <div class="kpi-value" id="kpiRevenue">₹<?php echo number_format($totalRevenue, 0); ?></div>
        <div class="kpi-sub">Paid payments in period</div>
        <div class="kpi-click-hint"><i class="fas fa-table"></i> Click to view transactions</div>
    </div>
    <div class="kpi-card blue" data-detail="new_members" onclick="openDetail('new_members',this)">
        <div class="kpi-icon"><i class="fas fa-user-plus"></i></div>
        <div class="kpi-label">New Members</div>
        <div class="kpi-value" id="kpiNewMembers"><?php echo $newMembers; ?></div>
        <div class="kpi-sub">Joined in period</div>
        <div class="kpi-click-hint"><i class="fas fa-table"></i> Click to view members</div>
    </div>
    <div class="kpi-card cyan" data-detail="active" onclick="openDetail('active',this)">
        <div class="kpi-icon"><i class="fas fa-users"></i></div>
        <div class="kpi-label">Active Members</div>
        <div class="kpi-value" id="kpiActiveMembers"><?php echo $activeMembers; ?></div>
        <div class="kpi-sub">Currently active</div>
        <div class="kpi-click-hint"><i class="fas fa-table"></i> Click to view members</div>
    </div>
    <div class="kpi-card red" data-detail="expired" onclick="openDetail('expired',this)">
        <div class="kpi-icon"><i class="fas fa-user-times"></i></div>
        <div class="kpi-label">Expired Members</div>
        <div class="kpi-value" id="kpiExpiredMembers"><?php echo $expiredMembers; ?></div>
        <div class="kpi-sub">Membership lapsed</div>
        <div class="kpi-click-hint"><i class="fas fa-table"></i> Click to view members</div>
    </div>
    <div class="kpi-card orange" data-detail="attendance" onclick="openDetail('attendance',this)">
        <div class="kpi-icon"><i class="fas fa-calendar-check"></i></div>
        <div class="kpi-label">Total Attendance</div>
        <div class="kpi-value" id="kpiAttendance"><?php echo $totalAttendance; ?></div>
        <div class="kpi-sub">Check-ins in period</div>
        <div class="kpi-click-hint"><i class="fas fa-table"></i> Click to view records</div>
    </div>
    <div class="kpi-card purple" data-detail="avg_daily" onclick="openDetail('avg_daily',this)">
        <div class="kpi-icon"><i class="fas fa-chart-bar"></i></div>
        <div class="kpi-label">Avg. Daily Visits</div>
        <div class="kpi-value" id="kpiAvgDaily"><?php echo $avgDaily; ?></div>
        <div class="kpi-sub">Per day in period</div>
        <div class="kpi-click-hint"><i class="fas fa-table"></i> Click to view by day</div>
    </div>
    <div class="kpi-card" data-detail="workout_plan" onclick="openDetail('workout_plan',this)" style="border-top-color:#f97316;">
        <div class="kpi-icon" style="background:linear-gradient(135deg,rgba(249,115,22,0.2),rgba(249,115,22,0.05));color:#f97316;"><i class="fas fa-dumbbell"></i></div>
        <div class="kpi-label">Workout Plans</div>
        <div class="kpi-value" id="kpiWorkoutPlans" style="color:#f97316;"><?php echo fetchOne('SELECT COUNT(*) AS c FROM workout_plans')['c'] ?? 0; ?></div>
        <div class="kpi-sub">Total assigned plans</div>
        <div class="kpi-click-hint"><i class="fas fa-table"></i> Click to view plans</div>
    </div>
    <div class="kpi-card" data-detail="diet_plan" onclick="openDetail('diet_plan',this)" style="border-top-color:#22d3ee;">
        <div class="kpi-icon" style="background:linear-gradient(135deg,rgba(34,211,238,0.2),rgba(34,211,238,0.05));color:#22d3ee;"><i class="fas fa-apple-alt"></i></div>
        <div class="kpi-label">Diet Plans</div>
        <div class="kpi-value" id="kpiDietPlans" style="color:#22d3ee;"><?php echo fetchOne('SELECT COUNT(*) AS c FROM diet_plans')['c'] ?? 0; ?></div>
        <div class="kpi-sub">Total assigned plans</div>
        <div class="kpi-click-hint"><i class="fas fa-table"></i> Click to view plans</div>
    </div>
</div>

<!-- ════════════════════════════════════
     DETAIL DRILL-DOWN PANEL
═════════════════════════════════════════ -->
<div id="detailPanel" style="display:none;"></div>

<!-- ════════════════════════════════════
     CHARTS 2×2
═════════════════════════════════════════ -->
<div class="charts-grid">
    <!-- Revenue Trend -->
    <div class="chart-card">
        <div class="chart-card-header">
            <h3><i class="fas fa-chart-line"></i> Revenue Trend</h3>
            <span style="font-size:11px;color:var(--text-dim);">Paid payments over time</span>
        </div>
        <div class="chart-card-body">
            <div class="chart-wrap" style="position:relative;">
                <canvas id="chartRevenue"></canvas>
            </div>
        </div>
    </div>

    <!-- Membership Breakdown -->
    <div class="chart-card">
        <div class="chart-card-header">
            <h3><i class="fas fa-layer-group"></i> Membership Breakdown</h3>
            <span style="font-size:11px;color:var(--text-dim);">All-time distribution</span>
        </div>
        <div class="chart-card-body">
            <div class="chart-wrap">
                <canvas id="chartMembership"></canvas>
            </div>
        </div>
    </div>

    <!-- Attendance Trend -->
    <div class="chart-card">
        <div class="chart-card-header">
            <h3><i class="fas fa-calendar-alt"></i> Attendance Trend</h3>
            <span style="font-size:11px;color:var(--text-dim);">Daily check-ins</span>
        </div>
        <div class="chart-card-body">
            <div class="chart-wrap">
                <canvas id="chartAttendance"></canvas>
            </div>
        </div>
    </div>
</div>

<!-- ════════════════════════════════════
     BOTTOM GRID: TOP MEMBERS & REVENUE BY PLAN
═════════════════════════════════════════ -->
<div class="bottom-grid">
    <!-- Top Members by Attendance -->
    <div class="chart-card">
        <div class="chart-card-header">
            <h3><i class="fas fa-trophy"></i> Top Members</h3>
            <span style="font-size:11px;color:var(--text-dim);">Most frequent visitors in period</span>
        </div>
        <div class="chart-card-body" style="padding:0;">
            <table class="rpt-table">
                <thead>
                    <tr>
                        <th style="width:50px;">Rank</th>
                        <th>Name</th>
                        <th>Visits</th>
                        <th>Activity</th>
                    </tr>
                </thead>
                <tbody id="topMembersTbody">
                    <!-- Loaded via JS -->
                </tbody>
            </table>
        </div>
    </div>

    <!-- Revenue by Membership Plan -->
    <div class="chart-card">
        <div class="chart-card-header">
            <h3><i class="fas fa-tag"></i> Revenue by Plan</h3>
            <span style="font-size:11px;color:var(--text-dim);">Income distribution by package</span>
        </div>
        <div class="chart-card-body" style="padding:0;">
            <table class="rpt-table">
                <thead>
                    <tr>
                        <th>Plan</th>
                        <th>TXNs</th>
                        <th>Total Rev</th>
                        <th>Share</th>
                    </tr>
                </thead>
                <tbody id="revenueByPlanTbody">
                    <!-- Loaded via JS -->
                </tbody>
            </table>
        </div>
    </div>
</div>


<!-- ════════════════════════════════════
     SCRIPTS
═════════════════════════════════════════ -->
<script>
    const BASE = '<?php echo $base; ?>';

    // ── Chart.js defaults ────────────────────────────────────────────
    Chart.defaults.color = '#94a3b8';
    Chart.defaults.font.family = "'Plus Jakarta Sans', system-ui, sans-serif";

    const chartDefaults = {
        responsive: true,
        maintainAspectRatio: false,
        plugins: {
            legend: {
                labels: {
                    color: '#94a3b8',
                    font: {
                        size: 12
                    }
                }
            },
            tooltip: {
                backgroundColor: '#1e293b',
                borderColor: 'rgba(16,185,129,0.3)',
                borderWidth: 1,
                titleColor: '#f1f5f9',
                bodyColor: '#94a3b8',
                padding: 12,
                cornerRadius: 8,
            }
        },
        scales: {
            x: {
                ticks: {
                    color: '#94a3b8'
                },
                grid: {
                    color: 'rgba(148,163,184,0.06)'
                }
            },
            y: {
                ticks: {
                    color: '#94a3b8'
                },
                grid: {
                    color: 'rgba(148,163,184,0.06)'
                },
                beginAtZero: true
            }
        }
    };

    // ── Initial data from PHP ─────────────────────────────────────────
    let chartRevData = <?php echo json_encode($revenueByMonth); ?>;
    let chartMemData = <?php echo json_encode($membershipBreakdown); ?>;
    let chartAttData = <?php echo json_encode($attendanceByDay); ?>;

    // ── Chart instances ───────────────────────────────────────────────
    let revenueChart, membershipChart, attendanceChart;

    function initCharts() {
        // 1. Revenue Trend (Line)
        const rLabels = chartRevData.map(r => {
            const [y, m] = r.month.split('-');
            return new Date(y, m - 1).toLocaleString('default', {
                month: 'short',
                year: '2-digit'
            });
        });
        const rValues = chartRevData.map(r => parseFloat(r.revenue));

        const rCtx = document.getElementById('chartRevenue').getContext('2d');
        const rGrad = rCtx.createLinearGradient(0, 0, 0, 280);
        rGrad.addColorStop(0, 'rgba(16,185,129,0.35)');
        rGrad.addColorStop(1, 'rgba(16,185,129,0)');

        revenueChart = new Chart(rCtx, {
            type: 'line',
            data: {
                labels: rLabels,
                datasets: [{
                    label: 'Revenue (₹)',
                    data: rValues,
                    borderColor: '#10b981',
                    backgroundColor: rGrad,
                    borderWidth: 2.5,
                    pointBackgroundColor: '#10b981',
                    pointRadius: 4,
                    pointHoverRadius: 6,
                    fill: true,
                    tension: 0.4,
                }]
            },
            options: {
                ...chartDefaults
            }
        });

        // 2. Membership Breakdown (Doughnut)
        const mLabels = chartMemData.map(m => m.membership_type || 'Unknown');
        const mValues = chartMemData.map(m => parseInt(m.cnt));
        const mColors = ['#06b6d4', '#8b5cf6', '#f59e0b', '#ef4444'];

        membershipChart = new Chart(document.getElementById('chartMembership').getContext('2d'), {
            type: 'doughnut',
            data: {
                labels: mLabels,
                datasets: [{
                    data: mValues,
                    backgroundColor: mColors,
                    borderColor: '#1e293b',
                    borderWidth: 3,
                    hoverOffset: 8,
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                cutout: '62%',
                plugins: {
                    legend: {
                        position: 'bottom',
                        labels: {
                            color: '#94a3b8',
                            padding: 16,
                            font: {
                                size: 12
                            }
                        }
                    },
                    tooltip: {
                        ...chartDefaults.plugins.tooltip,
                        callbacks: {
                            label: function(context) {
                                let dataArr = context.chart.data.datasets[0].data;
                                let sum = dataArr.reduce((a, b) => Number(a) + Number(b), 0);
                                let value = context.raw;
                                let pct = sum > 0 ? Math.round((value * 100) / sum) + '%' : '0%';
                                return `${context.label}: ${value} (${pct})`;
                            }
                        }
                    }
                }
            }
        });

        // 3. Attendance Trend (Bar)
        const aLabels = chartAttData.map(a => {
            const d = new Date(a.date + 'T00:00:00');
            return d.toLocaleDateString('en-IN', {
                day: '2-digit',
                month: 'short'
            });
        });
        const aValues = chartAttData.map(a => parseInt(a.cnt));
        const aCtx = document.getElementById('chartAttendance').getContext('2d');
        const aGrad = aCtx.createLinearGradient(0, 0, 0, 280);
        aGrad.addColorStop(0, 'rgba(6,182,212,0.7)');
        aGrad.addColorStop(1, 'rgba(6,182,212,0.15)');

        attendanceChart = new Chart(aCtx, {
            type: 'bar',
            data: {
                labels: aLabels,
                datasets: [{
                    label: 'Check-ins',
                    data: aValues,
                    backgroundColor: aGrad,
                    borderColor: '#06b6d4',
                    borderWidth: 1.5,
                    borderRadius: 5,
                    borderSkipped: false,
                }]
            },
            options: {
                ...chartDefaults
            }
        });

        // 4. Payment Methods (REMOVED)
    }

    // ── Date Range State ──────────────────────────────────────────────
    let currentRange = 'this_month';

    document.querySelectorAll('.rpt-range-btn').forEach(btn => {
        btn.addEventListener('click', function() {
            document.querySelectorAll('.rpt-range-btn').forEach(b => b.classList.remove('active'));
            this.classList.add('active');
            currentRange = this.dataset.range;
            fetchReportData(currentRange);
            updatePrintReportBtn(currentRange);
        });
    });

    function applyCustomRange() {
        const from = document.getElementById('dateFrom').value;
        const to = document.getElementById('dateTo').value;
        if (!from || !to) return;
        if (from > to) {
            alert('Start date must be before end date.');
            return;
        }
        document.querySelectorAll('.rpt-range-btn').forEach(b => b.classList.remove('active'));
        currentRange = 'custom';
        fetchReportData('custom', from, to);
        updatePrintReportBtn('custom', from, to);
    }

    // ── Fetch & Update ────────────────────────────────────────────────
    function fetchReportData(range, from, to) {
        let url = `${BASE}/api/reports-data.php?range=${range}`;
        if (range === 'custom' && from && to) url += `&from=${from}&to=${to}`;

        // Show loading state
        document.querySelectorAll('.chart-wrap').forEach(w => {
            if (!w.querySelector('.chart-loading')) {
                const ld = document.createElement('div');
                ld.className = 'chart-loading';
                ld.innerHTML = '<i class="fas fa-spinner fa-spin"></i>';
                w.appendChild(ld);
            }
        });

        fetch(url)
            .then(r => r.json())
            .then(data => {
                if (!data.success) return;
                // Sync date inputs with resolved period so detail calls use correct dates
                document.getElementById('dateFrom').value = data.period.from;
                document.getElementById('dateTo').value = data.period.to;
                updateKPIs(data.kpi);
                updateCharts(data);
                updateTables(data);
                updateShowingLabel(data.period.from, data.period.to);
            })
            .catch(err => console.error('Reports fetch error:', err))
            .finally(() => {
                document.querySelectorAll('.chart-loading').forEach(el => el.remove());
            });
    }

    function updateKPIs(kpi) {
        document.getElementById('kpiRevenue').textContent = '₹' + kpi.total_revenue.toLocaleString('en-IN');
        document.getElementById('kpiNewMembers').textContent = kpi.new_members;
        document.getElementById('kpiActiveMembers').textContent = kpi.active_members;
        document.getElementById('kpiExpiredMembers').textContent = kpi.expired_members;
        document.getElementById('kpiAttendance').textContent = kpi.total_attendance;
        document.getElementById('kpiAvgDaily').textContent = kpi.avg_daily_attendance;
    }

    function updateCharts(data) {
        // Revenue
        const rLabels = data.revenue_by_month.map(r => {
            const [y, m] = r.month.split('-');
            return new Date(y, m - 1).toLocaleString('default', {
                month: 'short',
                year: '2-digit'
            });
        });
        revenueChart.data.labels = rLabels;
        revenueChart.data.datasets[0].data = data.revenue_by_month.map(r => parseFloat(r.revenue));
        revenueChart.update('active');

        // Membership
        membershipChart.data.labels = data.membership_breakdown.map(m => m.membership_type || 'Unknown');
        membershipChart.data.datasets[0].data = data.membership_breakdown.map(m => parseInt(m.cnt));
        membershipChart.update('active');

        // Attendance
        const aLabels = data.attendance_by_day.map(a => {
            const d = new Date(a.date + 'T00:00:00');
            return d.toLocaleDateString('en-IN', {
                day: '2-digit',
                month: 'short'
            });
        });
        attendanceChart.data.labels = aLabels;
        attendanceChart.data.datasets[0].data = data.attendance_by_day.map(a => parseInt(a.cnt));
        attendanceChart.update('active');
    }

    function updateTables(data) {
        // Top Members
        const topBody = document.getElementById('topMembersTbody');
        if (!topBody) return;
        if (!data.top_members || data.top_members.length === 0) {
            topBody.innerHTML = '<tr><td colspan="4" style="text-align:center;color:var(--text-muted);padding:24px;">No attendance records in this period.</td></tr>';
        } else {
            const maxS = data.top_members[0].sessions;
            topBody.innerHTML = data.top_members.map((m, i) => {
                const rank = i + 1;
                const rankClass = rank === 1 ? 'rank-1' : rank === 2 ? 'rank-2' : rank === 3 ? 'rank-3' : 'rank-n';
                const pct = maxS > 0 ? Math.round((m.sessions / maxS) * 100) : 0;
                return `<tr>
                <td><span class="rank-badge ${rankClass}">${rank}</span></td>
                <td>${esc(m.name)}</td>
                <td><strong>${m.sessions}</strong></td>
                <td><div class="progress-bar-wrap"><div class="progress-bar-bg"><div class="progress-bar-fill" style="width:${pct}%"></div></div><span style="font-size:11px;color:var(--text-muted);width:32px;text-align:right;">${pct}%</span></div></td>
            </tr>`;
            }).join('');
        }

        // Revenue by Plan
        const planBody = document.getElementById('revenueByPlanTbody');
        if (!planBody) return;
        const planColors = {
            'Basic': '#06b6d4',
            'Premium': '#8b5cf6',
            'Elite': '#f59e0b'
        };
        const planIcons = {
            'Basic': 'fa-star',
            'Premium': 'fa-crown',
            'Elite': 'fa-gem'
        };
        const totalRev = data.kpi.total_revenue || 1;

        if (!data.revenue_by_plan || data.revenue_by_plan.length === 0) {
            planBody.innerHTML = '<tr><td colspan="4" style="text-align:center;color:var(--text-muted);padding:24px;">No paid payments in this period.</td></tr>';
        } else {
            planBody.innerHTML = data.revenue_by_plan.map(p => {
                const share = totalRev > 0 ? Math.round((parseFloat(p.revenue) / totalRev) * 100) : 0;
                const color = planColors[p.plan] || 'var(--primary)';
                const icon = planIcons[p.plan] || 'fa-tag';
                return `<tr>
                <td><span style="display:inline-flex;align-items:center;gap:6px;"><i class="fas ${icon}" style="color:${color};"></i><strong>${esc(p.plan)}</strong></span></td>
                <td><span class="badge badge-info">${p.payments} txn</span></td>
                <td><strong style="color:var(--primary);">₹${Number(p.revenue).toLocaleString('en-IN')}</strong></td>
                <td><div class="progress-bar-wrap"><div class="progress-bar-bg"><div class="progress-bar-fill" style="width:${Math.min(100,share)}%;background:${color};"></div></div><span style="font-size:11px;color:var(--text-muted);width:32px;text-align:right;">${share}%</span></div></td>
            </tr>`;
            }).join('');
        }
    }

    function updateShowingLabel(from, to) {
        const fmt = d => new Date(d + 'T00:00:00').toLocaleDateString('en-IN', {
            day: '2-digit',
            month: 'short',
            year: 'numeric'
        });
        document.getElementById('showingLabel').textContent = fmt(from) + ' – ' + fmt(to);
    }

    // ── CSV Export ────────────────────────────────────────────────────
    function exportReportCSV() {
        // Gather KPI rows
        const kpiRows = [
            ['Metric', 'Value'],
            ['Total Revenue', document.getElementById('kpiRevenue').textContent],
            ['New Members', document.getElementById('kpiNewMembers').textContent],
            ['Active Members', document.getElementById('kpiActiveMembers').textContent],
            ['Expired Members', document.getElementById('kpiExpiredMembers').textContent],
            ['Total Attendance', document.getElementById('kpiAttendance').textContent],
            ['Avg Daily Visits', document.getElementById('kpiAvgDaily').textContent],
            ['Period', document.getElementById('showingLabel').textContent],
            [],
        ];

        // Top Members
        const topBody = document.getElementById('topMembersTbody');
        const topRows = [
            ['Rank', 'Member', 'Sessions']
        ];
        topBody.querySelectorAll('tr').forEach(tr => {
            const tds = tr.querySelectorAll('td');
            if (tds.length >= 3) {
                topRows.push([tds[0].textContent.trim(), tds[1].textContent.trim(), tds[2].textContent.trim()]);
            }
        });

        // Revenue by Plan
        const planBody = document.getElementById('revenueByPlanTbody');
        const planRows = [
            [],
            ['Plan', 'Payments', 'Revenue', 'Share']
        ];
        planBody.querySelectorAll('tr').forEach(tr => {
            const tds = tr.querySelectorAll('td');
            if (tds.length >= 4) {
                planRows.push([tds[0].textContent.trim(), tds[1].textContent.trim(), tds[2].textContent.trim(), tds[3].textContent.trim()]);
            }
        });

        const allRows = [...kpiRows, ...topRows, ...planRows];
        const csv = 'Smart Gym – Reports & Analytics\n\n' +
            allRows.map(r => r.map(c => '"' + String(c).replace(/"/g, '""') + '"').join(',')).join('\n');

        const blob = new Blob([csv], {
            type: 'text/csv;charset=utf-8;'
        });
        const url = URL.createObjectURL(blob);
        const a = document.createElement('a');
        a.href = url;
        a.download = 'smart_gym_report_' + new Date().toISOString().split('T')[0] + '.csv';
        a.click();
        URL.revokeObjectURL(url);
    }

    function esc(str) {
        return String(str).replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;');
    }

    // ── Init ──────────────────────────────────────────────────────────
    document.addEventListener('DOMContentLoaded', function() {
        initCharts();
    });

    // ════════════════════════════════════════════════════════
    // KPI DETAIL PANEL
    // ════════════════════════════════════════════════════════
    let activeDetailType = null;

    const detailConfig = {
        revenue: {
            icon: 'fas fa-rupee-sign',
            title: 'Total Revenue – Payment Details',
            color: '#10b981',
        },
        new_members: {
            icon: 'fas fa-user-plus',
            title: 'New Members – Joined in Period',
            color: '#3b82f6',
        },
        active: {
            icon: 'fas fa-users',
            title: 'Active Members',
            color: '#06b6d4',
        },
        expired: {
            icon: 'fas fa-user-times',
            title: 'Expired Members',
            color: '#ef4444',
        },
        attendance: {
            icon: 'fas fa-calendar-check',
            title: 'Attendance Records',
            color: '#f59e0b',
        },
        avg_daily: {
            icon: 'fas fa-chart-bar',
            title: 'Daily Visit Summary',
            color: '#8b5cf6',
        },
        workout_plan: {
            icon: 'fas fa-dumbbell',
            title: 'Workout Plans',
            color: '#f97316',
        },
        diet_plan: {
            icon: 'fas fa-apple-alt',
            title: 'Diet Plans',
            color: '#22d3ee',
        },
    };

    function openDetail(type, cardEl) {
        // Toggle off if same card clicked again
        if (activeDetailType === type) {
            closeDetail();
            return;
        }
        activeDetailType = type;

        // Highlight the selected card
        document.querySelectorAll('.kpi-card').forEach(c => c.classList.remove('selected'));
        cardEl.classList.add('selected');

        const panel = document.getElementById('detailPanel');
        const cfg = detailConfig[type];

        // Show panel with loading state
        const f = document.getElementById('dateFrom').value;
        const t = document.getElementById('dateTo').value;
        const printUrl = `${BASE}/admin/card_report.php?type=${type}&from=${f}&to=${t}`;
        panel.style.display = 'block';
        panel.innerHTML = `
        <div class="detail-panel">
            <div class="detail-panel-header">
                <h3><i class="${cfg.icon}" style="color:${cfg.color};"></i> ${cfg.title}</h3>
                <div style="display:flex;align-items:center;gap:8px;">
                    <a href="${printUrl}" target="_blank" id="detailPrintBtn"
                       style="display:inline-flex;align-items:center;gap:6px;padding:6px 14px;background:linear-gradient(135deg,rgba(16,185,129,.15),rgba(5,150,105,.1));border:1px solid #10b981;border-radius:8px;color:#10b981;font-size:12px;font-weight:700;text-decoration:none;transition:all .2s;"
                       onmouseover="this.style.background='rgba(16,185,129,0.25)'" onmouseout="this.style.background='linear-gradient(135deg,rgba(16,185,129,.15),rgba(5,150,105,.1))'">
                        <i class="fas fa-print"></i> Print Report
                    </a>
                    <button class="detail-panel-close" onclick="closeDetail()">
                        <i class="fas fa-times"></i> Close
                    </button>
                </div>
            </div>
            <div class="detail-panel-body">
                <div class="detail-loading"><i class="fas fa-spinner fa-spin" style="color:${cfg.color};"></i> Loading records…</div>
            </div>
        </div>`;

        // Scroll panel into view
        panel.scrollIntoView({
            behavior: 'smooth',
            block: 'nearest'
        });

        // Build URL – always pass from/to (synced by fetchReportData)
        let url = `${BASE}/api/reports-data.php?detail=${type}&range=custom&from=${f}&to=${t}`;

        fetch(url)
            .then(r => r.json())
            .then(data => {
                if (!data.success) {
                    renderDetailError(panel);
                    return;
                }
                renderDetail(panel, type, data);
            })
            .catch(() => renderDetailError(panel));
    }

    function closeDetail() {
        activeDetailType = null;
        document.querySelectorAll('.kpi-card').forEach(c => c.classList.remove('selected'));
        const panel = document.getElementById('detailPanel');
        panel.style.display = 'none';
        panel.innerHTML = '';
    }

    function renderDetailError(panel) {
        panel.querySelector('.detail-panel-body').innerHTML =
            '<div class="detail-empty"><i class="fas fa-exclamation-circle" style="color:#ef4444;"></i> Failed to load records. Please try again.</div>';
    }

    function renderDetail(panel, type, data) {
        const body = panel.querySelector('.detail-panel-body');
        const rows = data.rows || [];

        if (rows.length === 0) {
            body.innerHTML = '<div class="detail-empty"><i class="fas fa-inbox"></i> No records found for this period.</div>';
            return;
        }

        let summaryHtml = '';
        let tableHtml = '';

        if (type === 'revenue') {
            const total = rows.reduce((s, r) => s + parseFloat(r.amount), 0);
            summaryHtml = `<div class="detail-summary-bar">
            <div><span>Total Paid:</span><strong style="color:#10b981;">₹${total.toLocaleString('en-IN')}</strong></div>
            <div><span>Transactions:</span><strong>${rows.length}</strong></div>
        </div>`;
            tableHtml = `<table class="rpt-table">
            <thead><tr><th>Member</th><th>Plan</th><th>Amount</th><th>Date</th></tr></thead>
            <tbody>${rows.map(r => `<tr>
                <td><i class="fas fa-user" style="color:#10b981;margin-right:6px;"></i>${esc(r.name)}</td>
                <td><span class="badge badge-info">${esc(r.membership_type || '—')}</span></td>
                <td><strong style="color:#10b981;">₹${Number(r.amount).toLocaleString('en-IN')}</strong></td>
                <td>${r.payment_date ? fmtDate(r.payment_date) : '—'}</td>
            </tr>`).join('')}</tbody></table>`;

        } else if (type === 'new_members') {
            summaryHtml = `<div class="detail-summary-bar">
            <div><span>Total Joined:</span><strong>${rows.length}</strong></div>
        </div>`;
            tableHtml = `<table class="rpt-table">
            <thead><tr><th>Name</th><th>Email</th><th>Plan</th><th>Joined</th><th>Expiry</th><th>Status</th></tr></thead>
            <tbody>${rows.map(r => {
                const statusColor = r.status === 'Active' ? '#22c55e' : '#ef4444';
                return `<tr>
                    <td><i class="fas fa-user-circle" style="color:#3b82f6;margin-right:6px;"></i><strong>${esc(r.name)}</strong></td>
                    <td style="font-size:12px;">${esc(r.email)}</td>
                    <td><span class="badge badge-info">${esc(r.membership_type || '—')}</span></td>
                    <td>${r.start_date ? fmtDate(r.start_date) : '—'}</td>
                    <td>${r.expiry_date ? fmtDate(r.expiry_date) : '—'}</td>
                    <td><span style="color:${statusColor};font-weight:600;">● ${esc(r.status)}</span></td>
                </tr>`;
            }).join('')}</tbody></table>`;

        } else if (type === 'active') {
            summaryHtml = `<div class="detail-summary-bar">
            <div><span>Total Active:</span><strong style="color:#06b6d4;">${rows.length}</strong></div>
        </div>`;
            tableHtml = `<table class="rpt-table">
            <thead><tr><th>Name</th><th>Email</th><th>Plan</th><th>Start Date</th><th>Expiry</th><th>Days Left</th></tr></thead>
            <tbody>${rows.map(r => {
                const daysLeft = parseInt(r.days_left) || 0;
                const daysColor = daysLeft <= 7 ? '#ef4444' : daysLeft <= 30 ? '#f59e0b' : '#22c55e';
                return `<tr>
                    <td><i class="fas fa-user-circle" style="color:#06b6d4;margin-right:6px;"></i><strong>${esc(r.name)}</strong></td>
                    <td style="font-size:12px;">${esc(r.email)}</td>
                    <td><span class="badge badge-info">${esc(r.membership_type || '—')}</span></td>
                    <td>${r.start_date ? fmtDate(r.start_date) : '—'}</td>
                    <td>${r.expiry_date ? fmtDate(r.expiry_date) : '—'}</td>
                    <td><span style="color:${daysColor};font-weight:700;">${daysLeft}d</span></td>
                </tr>`;
            }).join('')}</tbody></table>`;

        } else if (type === 'expired') {
            summaryHtml = `<div class="detail-summary-bar">
            <div><span>Total Expired:</span><strong style="color:#ef4444;">${rows.length}</strong></div>
        </div>`;
            tableHtml = `<table class="rpt-table">
            <thead><tr><th>Name</th><th>Email</th><th>Plan</th><th>Expired On</th><th>Days Overdue</th><th>Total Paid</th></tr></thead>
            <tbody>${rows.map(r => `<tr>
                <td><i class="fas fa-user-times" style="color:#ef4444;margin-right:6px;"></i><strong>${esc(r.name)}</strong></td>
                <td style="font-size:12px;">${esc(r.email)}</td>
                <td><span class="badge badge-info">${esc(r.membership_type || '—')}</span></td>
                <td>${r.expiry_date ? fmtDate(r.expiry_date) : '—'}</td>
                <td><span style="color:#ef4444;font-weight:700;">${r.days_overdue}d</span></td>
                <td style="color:var(--primary);"><strong>₹${Number(r.paid_total || 0).toLocaleString('en-IN')}</strong></td>
            </tr>`).join('')}</tbody></table>`;

        } else if (type === 'attendance') {
            summaryHtml = `<div class="detail-summary-bar">
            <div><span>Total Check-ins:</span><strong style="color:#f59e0b;">${rows.length}</strong></div>
        </div>`;
            tableHtml = `<table class="rpt-table">
            <thead><tr><th>Member</th><th>Date</th><th>Check-in</th><th>Check-out</th><th>Duration</th><th>Status</th></tr></thead>
            <tbody>${rows.map(r => {
                const statusColor = r.status === 'ongoing' ? '#f59e0b' : '#22c55e';
                const statusText  = r.status === 'ongoing' ? '🟡 Ongoing' : '✅ Done';
                return `<tr>
                    <td><i class="fas fa-user" style="color:#f59e0b;margin-right:6px;"></i>${esc(r.name)}</td>
                    <td>${r.date ? fmtDate(r.date) : '—'}</td>
                    <td>${fmtTime(r.check_in_time)}</td>
                    <td>${fmtTime(r.check_out_time)}</td>
                    <td>${r.duration && r.duration !== '00:00:00' ? esc(r.duration) : '—'}</td>
                    <td><span style="color:${statusColor};font-weight:600;">${statusText}</span></td>
                </tr>`;
            }).join('')}</tbody></table>`;

        } else if (type === 'avg_daily') {
            const totalCheckins = rows.reduce((s, r) => s + parseInt(r.check_ins), 0);
            const avg = rows.length > 0 ? (totalCheckins / rows.length).toFixed(1) : 0;
            summaryHtml = `<div class="detail-summary-bar">
            <div><span>Days with Visits:</span><strong>${rows.length}</strong></div>
            <div><span>Total Check-ins:</span><strong>${totalCheckins}</strong></div>
            <div><span>Daily Average:</span><strong style="color:#8b5cf6;">${avg}</strong></div>
        </div>`;
            tableHtml = `<table class="rpt-table">
            <thead><tr><th>Date</th><th>Check-ins</th><th>Members Present</th></tr></thead>
            <tbody>${rows.map(r => `<tr>
                <td><strong>${r.date ? fmtDate(r.date) : '—'}</strong></td>
                <td><span style="background:rgba(139,92,246,0.15);color:#8b5cf6;font-weight:700;padding:3px 10px;border-radius:9999px;">${r.check_ins}</span></td>
                <td style="font-size:12px;color:var(--text-muted);">${esc(r.members_list || '—')}</td>
            </tr>`).join('')}</tbody></table>`;

        } else if (type === 'workout_plan') {
            const assigned = rows.filter(r => r.member_name).length;
            summaryHtml = `<div class="detail-summary-bar">
            <div><span>Total Plans:</span><strong style="color:#f97316;">${rows.length}</strong></div>
            <div><span>Assigned:</span><strong>${assigned}</strong></div>
            <div><span>Unassigned:</span><strong>${rows.length - assigned}</strong></div>
        </div>`;
            tableHtml = `<table class="rpt-table">
            <thead><tr><th>#</th><th>Plan Title</th><th>Exercises</th><th>Sets × Reps</th><th>Duration</th><th>Assigned To</th></tr></thead>
            <tbody>${rows.map((r, i) => `<tr>
                <td style="color:var(--text-dim);font-size:12px;">${i+1}</td>
                <td><strong>${esc(r.title)}</strong></td>
                <td title="${esc(r.exercise_list)}" style="max-width:180px;white-space:nowrap;overflow:hidden;text-overflow:ellipsis;font-size:12px;color:var(--text-muted);">${esc(r.exercise_list || '—')}</td>
                <td><span style="background:rgba(249,115,22,0.12);color:#f97316;padding:2px 8px;border-radius:9999px;font-weight:700;font-size:12px;">${r.sets}×${r.reps}</span></td>
                <td style="font-size:12px;">${r.duration_days} days</td>
                <td>${r.member_name ? `<i class="fas fa-user" style="color:#f97316;margin-right:5px;"></i>${esc(r.member_name)}` : '<span style="color:var(--text-dim);font-style:italic;">Unassigned</span>'}</td>
            </tr>`).join('')}</tbody></table>`;

        } else if (type === 'diet_plan') {
            const assigned = rows.filter(r => r.member_name).length;
            const avgCal = rows.length > 0 ? Math.round(rows.reduce((s,r) => s + parseInt(r.calories||0), 0) / rows.length) : 0;
            summaryHtml = `<div class="detail-summary-bar">
            <div><span>Total Plans:</span><strong style="color:#22d3ee;">${rows.length}</strong></div>
            <div><span>Assigned:</span><strong>${assigned}</strong></div>
            <div><span>Avg. Calories:</span><strong style="color:#22d3ee;">${avgCal} cal</strong></div>
        </div>`;
            tableHtml = `<table class="rpt-table">
            <thead><tr><th>#</th><th>Plan Title</th><th>Meals</th><th>Calories/Day</th><th>Assigned To</th></tr></thead>
            <tbody>${rows.map((r, i) => `<tr>
                <td style="color:var(--text-dim);font-size:12px;">${i+1}</td>
                <td><strong>${esc(r.title)}</strong></td>
                <td title="${esc(r.meal_list)}" style="max-width:200px;white-space:nowrap;overflow:hidden;text-overflow:ellipsis;font-size:12px;color:var(--text-muted);">${esc(r.meal_list || '—')}</td>
                <td><span style="background:rgba(34,211,238,0.12);color:#22d3ee;padding:2px 8px;border-radius:9999px;font-weight:700;font-size:12px;">${Number(r.calories||0).toLocaleString()} cal</span></td>
                <td>${r.member_name ? `<i class="fas fa-user" style="color:#22d3ee;margin-right:5px;"></i>${esc(r.member_name)}` : '<span style="color:var(--text-dim);font-style:italic;">Unassigned</span>'}</td>
            </tr>`).join('')}</tbody></table>`;
        }

        body.innerHTML = summaryHtml + `<div class="table-responsive">${tableHtml}</div>`;
    }

    function fmtDate(d) {
        const dt = new Date(d + (d.includes('T') ? '' : 'T00:00:00'));
        return dt.toLocaleDateString('en-IN', {
            day: '2-digit',
            month: 'short',
            year: 'numeric'
        });
    }

    // Extract HH:MM from a time value which may be "HH:MM:SS" or "YYYY-MM-DD HH:MM:SS"
    function fmtTime(val) {
        if (!val) return '—';
        const s = String(val);
        // Full datetime: take the time portion after the space
        const parts = s.includes(' ') ? s.split(' ')[1] : s;
        // Return HH:MM
        return parts.substring(0, 5) || '—';
    }
</script>

<?php echo getFooter(); ?>