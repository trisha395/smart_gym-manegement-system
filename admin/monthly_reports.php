<?php
// Admin – Individual Monthly Reports with Date Range Filters
require_once '../includes/db.php';
require_once '../includes/auth.php';
require_once '../includes/header.php';

requireAdmin();

$today = date('Y-m-d');

// ── Resolve date range ────────────────────────────────────────
$range = $_GET['range'] ?? 'this_month';

switch ($range) {
    case 'today':
        $from  = $today;
        $to    = $today;
        $label = 'Today — ' . date('d F Y');
        $shortLabel = 'Today';
        break;
    case 'last7':
        $from  = date('Y-m-d', strtotime('-6 days'));
        $to    = $today;
        $label = 'Last 7 Days (' . date('d M', strtotime($from)) . ' – ' . date('d M Y') . ')';
        $shortLabel = 'Last 7 Days';
        break;
    case 'last30':
        $from  = date('Y-m-d', strtotime('-29 days'));
        $to    = $today;
        $label = 'Last 30 Days (' . date('d M', strtotime($from)) . ' – ' . date('d M Y') . ')';
        $shortLabel = 'Last 30 Days';
        break;
    case 'last90':
        $from  = date('Y-m-d', strtotime('-89 days'));
        $to    = $today;
        $label = 'Last 90 Days (' . date('d M', strtotime($from)) . ' – ' . date('d M Y') . ')';
        $shortLabel = 'Last 90 Days';
        break;
    case 'last_month':
        $from  = date('Y-m-01', strtotime('first day of last month'));
        $to    = date('Y-m-t',  strtotime('first day of last month'));
        $label = 'Last Month — ' . date('F Y', strtotime('first day of last month'));
        $shortLabel = 'Last Month';
        break;
    case 'this_year':
        $from  = date('Y-01-01');
        $to    = $today;
        $label = 'This Year — ' . date('Y');
        $shortLabel = 'This Year';
        break;
    case 'all_time':
        $from  = '2000-01-01';
        $to    = $today;
        $label = 'All Time (up to ' . date('d F Y') . ')';
        $shortLabel = 'All Time';
        break;
    case 'custom':
        $from  = $_GET['from'] ?? $today;
        $to    = $_GET['to']   ?? $today;
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $from)) $from = $today;
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $to))   $to   = $today;
        $label = 'Custom: ' . date('d M Y', strtotime($from)) . ' – ' . date('d M Y', strtotime($to));
        $shortLabel = 'Custom Period';
        break;
    default: // this_month
        $range = 'this_month';
        $from  = date('Y-m-01');
        $to    = $today;
        $label = 'This Month — ' . date('F Y');
        $shortLabel = 'This Month';
        break;
}

$printDate  = date('d F Y, h:i A');
$fromPretty = date('d M Y', strtotime($from));
$toPretty   = date('d M Y', strtotime($to));

// ── 1. Total Revenue ──────────────────────────────────────────
$totalRevenue = fetchOne(
    "SELECT COALESCE(SUM(amount),0) AS v FROM payments WHERE status='Paid' AND payment_date BETWEEN ? AND ?",
    [$from, $to]
)['v'] ?? 0;

$paidCount = fetchOne(
    "SELECT COUNT(*) AS v FROM payments WHERE status='Paid' AND payment_date BETWEEN ? AND ?",
    [$from, $to]
)['v'] ?? 0;

$revenueRows = fetchAll(
    "SELECT u.name, p.amount, p.payment_date, p.payment_method, mem.membership_type
     FROM payments p
     JOIN users u ON u.id = p.member_id
     JOIN members mem ON mem.user_id = p.member_id
     WHERE p.status='Paid' AND p.payment_date BETWEEN ? AND ?
     ORDER BY p.payment_date DESC",
    [$from, $to]
);

// ── 2. New Members ────────────────────────────────────────────
$newMembersRows = fetchAll(
    "SELECT u.name, u.email, mem.phone, mem.membership_type, mem.gender, mem.start_date, mem.expiry_date, mem.status
     FROM members mem
     JOIN users u ON u.id = mem.user_id
     WHERE mem.start_date BETWEEN ? AND ?
     ORDER BY mem.start_date DESC",
    [$from, $to]
);
$newMembersCount = count($newMembersRows);

// ── 3. Active Members ─────────────────────────────────────────
$activeMembersRows = fetchAll(
    "SELECT u.name, u.email, mem.phone, mem.membership_type, mem.gender, mem.expiry_date
     FROM members mem
     JOIN users u ON u.id = mem.user_id
     WHERE mem.status='Active' AND mem.expiry_date >= ?
     ORDER BY mem.expiry_date ASC",
    [$today]
);
$activeCount = count($activeMembersRows);

// ── 4. Expired Members ────────────────────────────────────────
$expiredMembersRows = fetchAll(
    "SELECT u.name, u.email, mem.phone, mem.membership_type, mem.gender, mem.expiry_date
     FROM members mem
     JOIN users u ON u.id = mem.user_id
     WHERE mem.expiry_date < ? OR mem.status != 'Active'
     ORDER BY mem.expiry_date DESC",
    [$today]
);
$expiredCount = count($expiredMembersRows);

// ── 5. Total Attendance ───────────────────────────────────────
$totalAttendance = fetchOne(
    "SELECT COUNT(*) AS v FROM attendance WHERE check_in_date BETWEEN ? AND ?",
    [$from, $to]
)['v'] ?? 0;

$attendanceRows = fetchAll(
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

// ── 6. Avg Daily Visits ───────────────────────────────────────
$daysDiff = max(1, (strtotime($to) - strtotime($from)) / 86400 + 1);
$avgDaily = round($totalAttendance / $daysDiff, 1);

$dailyRows = fetchAll(
    "SELECT check_in_date AS date, COUNT(*) AS cnt
     FROM attendance WHERE check_in_date BETWEEN ? AND ?
     GROUP BY check_in_date ORDER BY check_in_date ASC",
    [$from, $to]
);

echo getHeader('Reports — ' . $shortLabel, 'Individual printable reports · ' . $label);
?>
<style>
    /* ════ Filter bar ══════════════════════════════════════════════ */
    .rpt-filter-bar {
        background: var(--bg-card);
        border: 1px solid var(--border);
        border-radius: var(--radius-lg);
        padding: 18px 22px;
        margin-bottom: 22px;
        display: flex;
        align-items: center;
        flex-wrap: wrap;
        gap: 12px;
    }

    .quick-ranges {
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
        transition: all .2s;
        text-decoration: none;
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
        font-size: 12px;
        font-family: inherit;
        cursor: pointer;
        transition: border-color .2s;
    }

    .rpt-custom-dates input[type="date"]:focus {
        outline: none;
        border-color: var(--primary);
    }

    .rpt-showing {
        font-size: 12px;
        color: var(--text-muted);
        white-space: nowrap;
        display: flex;
        align-items: center;
        gap: 5px;
    }

    .rpt-showing strong {
        color: var(--text);
    }

    /* ════ Period badge ════════════════════════════════════════════ */
    .period-chip {
        display: inline-flex;
        align-items: center;
        gap: 7px;
        background: var(--primary-soft);
        border: 1px solid var(--primary);
        color: var(--primary-light);
        border-radius: 20px;
        padding: 5px 16px;
        font-size: 12px;
        font-weight: 700;
        margin-bottom: 22px;
    }

    /* ════ Report cards grid ═══════════════════════════════════════ */
    .mr-grid {
        display: grid;
        grid-template-columns: 1fr;
        gap: 26px;
    }

    .mr-card {
        background: var(--bg-card);
        border: 1px solid var(--border);
        border-radius: var(--radius-lg);
        overflow: hidden;
        transition: box-shadow .2s;
    }

    .mr-card:hover {
        box-shadow: 0 8px 28px rgba(0, 0, 0, .22);
    }

    .mr-card.green {
        border-top: 3px solid #10b981;
    }

    .mr-card.blue {
        border-top: 3px solid #3b82f6;
    }

    .mr-card.cyan {
        border-top: 3px solid #06b6d4;
    }

    .mr-card.red {
        border-top: 3px solid #ef4444;
    }

    .mr-card.orange {
        border-top: 3px solid #f59e0b;
    }

    .mr-card.purple {
        border-top: 3px solid #8b5cf6;
    }

    /* Card header */
    .mr-card-header {
        padding: 15px 22px;
        border-bottom: 1px solid var(--border);
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 12px;
        flex-wrap: wrap;
    }

    .mr-card-title {
        display: flex;
        align-items: center;
        gap: 12px;
    }

    .mr-card-icon {
        width: 40px;
        height: 40px;
        border-radius: var(--radius);
        display: flex;
        align-items: center;
        justify-content: center;
        font-size: 1rem;
        flex-shrink: 0;
    }

    .green .mr-card-icon {
        background: rgba(16, 185, 129, .15);
        color: #10b981;
    }

    .blue .mr-card-icon {
        background: rgba(59, 130, 246, .15);
        color: #3b82f6;
    }

    .cyan .mr-card-icon {
        background: rgba(6, 182, 212, .15);
        color: #06b6d4;
    }

    .red .mr-card-icon {
        background: rgba(239, 68, 68, .15);
        color: #ef4444;
    }

    .orange .mr-card-icon {
        background: rgba(245, 158, 11, .15);
        color: #f59e0b;
    }

    .purple .mr-card-icon {
        background: rgba(139, 92, 246, .15);
        color: #8b5cf6;
    }

    .mr-card-label {
        font-size: .72rem;
        font-weight: 600;
        text-transform: uppercase;
        letter-spacing: .05em;
        color: var(--text-muted);
    }

    .mr-card-name {
        font-size: .97rem;
        font-weight: 800;
        color: var(--text);
        margin-top: 2px;
    }

    .btn-print-card {
        display: inline-flex;
        align-items: center;
        gap: 7px;
        padding: 8px 18px;
        background: linear-gradient(135deg, #10b981, #059669);
        color: #fff;
        border: none;
        border-radius: 9px;
        font-size: 12.5px;
        font-weight: 700;
        cursor: pointer;
        transition: opacity .2s, transform .1s;
        white-space: nowrap;
    }

    .btn-print-card:hover {
        opacity: .88;
    }

    .btn-print-card:active {
        transform: scale(.97);
    }

    /* Card body */
    .mr-card-body {
        padding: 18px 22px 22px;
    }

    .mr-kpi-row {
        display: flex;
        align-items: flex-end;
        gap: 16px;
        margin-bottom: 16px;
        flex-wrap: wrap;
    }

    .mr-kpi-value {
        font-size: 2.6rem;
        font-weight: 900;
        letter-spacing: -0.04em;
        line-height: 1;
    }

    .green .mr-kpi-value {
        color: #10b981;
    }

    .blue .mr-kpi-value {
        color: #3b82f6;
    }

    .cyan .mr-kpi-value {
        color: #06b6d4;
    }

    .red .mr-kpi-value {
        color: #ef4444;
    }

    .orange .mr-kpi-value {
        color: #f59e0b;
    }

    .purple .mr-kpi-value {
        color: #8b5cf6;
    }

    .mr-kpi-sub {
        font-size: 11.5px;
        color: var(--text-muted);
        line-height: 1.6;
        margin-bottom: 4px;
    }

    .mr-pills {
        display: flex;
        gap: 8px;
        flex-wrap: wrap;
        margin-bottom: 16px;
    }

    .mr-pill {
        background: var(--bg-elevated);
        border: 1px solid var(--border);
        border-radius: 8px;
        padding: 6px 13px;
        font-size: 12px;
        color: var(--text-muted);
    }

    .mr-pill strong {
        color: var(--text);
    }

    /* Tables */
    .mr-table {
        width: 100%;
        border-collapse: collapse;
        font-size: 12px;
        margin-top: 4px;
    }

    .mr-table thead th {
        text-align: left;
        padding: 9px 12px;
        font-size: 10.5px;
        font-weight: 700;
        text-transform: uppercase;
        letter-spacing: .04em;
        color: var(--text-muted);
        background: rgba(0, 0, 0, .15);
        border-bottom: 1px solid var(--border);
    }

    .mr-table tbody tr {
        border-bottom: 1px solid var(--border);
        transition: background .12s;
    }

    .mr-table tbody tr:hover {
        background: var(--primary-soft);
    }

    .mr-table td {
        padding: 8px 12px;
        color: var(--text);
        vertical-align: middle;
    }

    .mr-table tfoot td {
        padding: 9px 12px;
        font-weight: 700;
        color: var(--text);
        background: rgba(0, 0, 0, .13);
        border-top: 1px solid var(--border);
    }

    .mr-table .right {
        text-align: right;
    }

    .mr-table .center {
        text-align: center;
    }

    /* Badges */
    .bx {
        display: inline-block;
        padding: 2px 8px;
        border-radius: 12px;
        font-size: 10px;
        font-weight: 700;
        white-space: nowrap;
    }

    .bx-active {
        background: #dcfce7;
        color: #166534;
    }

    .bx-expired {
        background: #fee2e2;
        color: #991b1b;
    }

    .bx-basic {
        background: #e0f2fe;
        color: #0369a1;
    }

    .bx-premium {
        background: #f3e8ff;
        color: #6b21a8;
    }

    .bx-elite {
        background: #fef3c7;
        color: #92400e;
    }

    /* Vis bar */
    .vis-bar-bg {
        flex: 1;
        height: 8px;
        background: rgba(139, 92, 246, .15);
        border-radius: 99px;
        overflow: hidden;
        max-width: 150px;
    }

    .vis-bar-fill {
        height: 100%;
        border-radius: 99px;
        background: linear-gradient(90deg, #8b5cf6, #a78bfa);
    }

    /* Empty */
    .mr-empty {
        text-align: center;
        padding: 28px;
        color: var(--text-muted);
        font-style: italic;
        font-size: 13px;
    }

    /* ════ PRINT ═══════════════════════════════════════════════════ */
    @media print {
        body {
            background: #fff !important;
        }

        /* Hide chrome but NOT .mr-grid — hiding the parent blocks all children */
        .sidebar,
        .topbar,
        .footer,
        .rpt-filter-bar,
        .period-chip,
        .mr-page-bar,
        .btn-print-card,
        .screen-only {
            display: none !important;
        }

        /* Hide ALL individual cards first */
        .mr-card {
            display: none !important;
        }

        /* Then show ONLY the card with .printing class */
        .mr-card.printing {
            display: block !important;
            border: none !important;
            box-shadow: none !important;
            width: 100% !important;
            max-width: 100% !important;
            break-inside: avoid;
        }

        .print-only {
            display: block !important;
        }

        .main-content {
            padding: 0 !important;
        }

        .main-area {
            margin-left: 0 !important;
        }

        .mr-card.printing .mr-card-header {
            background: #fff !important;
            border-bottom: 2px solid #1e293b !important;
        }

        .mr-kpi-value,
        .mr-card-name {
            color: #1e293b !important;
        }

        .mr-card-label {
            color: #475569 !important;
        }

        .mr-kpi-sub {
            color: #475569 !important;
        }

        .mr-pill {
            background: #f1f5f9 !important;
            border-color: #cbd5e1 !important;
        }

        .mr-pill strong {
            color: #1e293b !important;
        }

        .mr-table thead th {
            background: #1e293b !important;
            color: #fff !important;
        }

        .mr-table td {
            color: #1e293b !important;
        }

        .mr-table tfoot td {
            background: #f1f5f9 !important;
            color: #1e293b !important;
        }

        /* ── Professional Print Header ── */
        .ph-wrap {
            margin-bottom: 20px;
            border-radius: 0 !important;
            overflow: hidden;
            border: 1.5px solid #cbd5e1 !important;
        }

        /* Top brand bar */
        .ph-brand {
            display: flex !important;
            align-items: center;
            justify-content: space-between;
            padding: 10px 18px;
            background: #1e293b !important;
            color: #fff !important;
        }

        .ph-brand-left {
            display: flex !important;
            align-items: center;
            gap: 10px;
        }

        .ph-brand-logo {
            width: 36px;
            height: 36px;
            background: #10b981;
            border-radius: 8px;
            display: flex !important;
            align-items: center;
            justify-content: center;
            font-size: 18px;
            font-weight: 900;
            color: #fff !important;
            flex-shrink: 0;
        }

        .ph-gym-name {
            font-size: 16px !important;
            font-weight: 900 !important;
            color: #fff !important;
            letter-spacing: -.02em;
        }

        .ph-gym-sub {
            font-size: 9px !important;
            color: #94a3b8 !important;
            text-transform: uppercase;
            letter-spacing: .1em;
        }

        .ph-brand-right {
            text-align: right;
        }

        .ph-print-date {
            font-size: 10px !important;
            color: #94a3b8 !important;
        }

        .ph-print-date strong {
            color: #e2e8f0 !important;
            font-size: 11px !important;
        }

        /* Coloured title strip */
        .ph-title-strip {
            padding: 12px 18px 10px;
            border-bottom: 1px solid #e2e8f0 !important;
        }

        .ph-report-label {
            font-size: 9.5px !important;
            font-weight: 700 !important;
            text-transform: uppercase;
            letter-spacing: .1em;
            color: #64748b !important;
            margin-bottom: 3px;
        }

        .ph-report-name {
            font-size: 18px !important;
            font-weight: 900 !important;
            color: #1e293b !important;
            letter-spacing: -.03em;
            line-height: 1.1;
        }

        /* Meta row (period, date range) */
        .ph-meta-row {
            display: flex !important;
            align-items: center;
            gap: 0;
            background: #f8fafc !important;
            border-top: 1px solid #e2e8f0 !important;
        }

        .ph-meta-cell {
            flex: 1;
            padding: 7px 18px;
            border-right: 1px solid #e2e8f0 !important;
        }

        .ph-meta-cell:last-child {
            border-right: none !important;
        }

        .ph-meta-key {
            font-size: 8.5px !important;
            font-weight: 700 !important;
            text-transform: uppercase;
            letter-spacing: .08em;
            color: #94a3b8 !important;
            margin-bottom: 1px;
        }

        .ph-meta-val {
            font-size: 11px !important;
            font-weight: 700 !important;
            color: #1e293b !important;
        }

    }

    /* Hidden print header on screen */
    .print-only {
        display: none;
    }
</style>

<!-- ── Filter bar ───────────────────────────────────────────── -->
<div class="rpt-filter-bar">
    <div class="quick-ranges">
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
        foreach ($ranges as $key => $name):
            $active = ($key === $range) ? 'active' : '';
        ?>
            <a href="monthly_reports.php?range=<?php echo $key; ?>" class="rpt-range-btn <?php echo $active; ?>">
                <?php echo $name; ?>
            </a>
        <?php endforeach; ?>
    </div>

    <!-- Custom date range -->
    <form method="GET" action="monthly_reports.php" class="rpt-custom-dates">
        <input type="hidden" name="range" value="custom">
        <label>From</label>
        <input type="date" name="from" value="<?php echo ($range === 'custom' ? $from : date('Y-m-01')); ?>">
        <label>To</label>
        <input type="date" name="to" value="<?php echo ($range === 'custom' ? $to : $today); ?>">
        <button type="submit" class="btn btn-primary" style="padding:7px 16px;font-size:12px;">
            <i class="fas fa-filter"></i> Apply
        </button>
    </form>

    <div class="rpt-showing">
        <i class="fas fa-calendar-alt" style="color:var(--primary);"></i>
        Showing: <strong><?php echo htmlspecialchars($label); ?></strong>
    </div>
</div>

<!-- ── Period badge + page bar ──────────────────────────────── -->
<div class="mr-page-bar screen-only" style="display:flex;align-items:center;justify-content:space-between;flex-wrap:wrap;gap:12px;margin-bottom:22px;">
    <div class="period-chip" style="margin-bottom:0;">
        <i class="fas fa-calendar-alt"></i>
        <?php echo htmlspecialchars($label); ?>
    </div>
    <div style="font-size:12px;color:var(--text-muted);">
        Each card below has its own <strong style="color:var(--primary-light);">Print</strong> button — click it to print only that report.
    </div>
</div>

<!-- ══════════════════════════════════════════════════════════
     6 REPORT CARDS
═══════════════════════════════════════════════════════════ -->
<div class="mr-grid">

    <!-- CARD 1 — TOTAL REVENUE ─────────────────────────────── -->
    <div class="mr-card green" id="rpt-revenue">
        <div class="print-only ph-wrap" id="ph-revenue">
            <div class="ph-brand">
                <div class="ph-brand-left">
                    <div class="ph-brand-logo">S</div>
                    <div>
                        <div class="ph-gym-name">Smart Gym</div>
                        <div class="ph-gym-sub">Gym Management System</div>
                    </div>
                </div>
                <div class="ph-brand-right">
                    <div class="ph-print-date">Printed on<br><strong><?php echo $printDate; ?></strong></div>
                </div>
            </div>
            <div class="ph-title-strip" style="border-left:5px solid #10b981;">
                <div class="ph-report-label">&#x2014; Smart Gym Report</div>
                <div class="ph-report-name">Total Revenue</div>
            </div>
            <div class="ph-meta-row">
                <div class="ph-meta-cell">
                    <div class="ph-meta-key">Period</div>
                    <div class="ph-meta-val"><?php echo htmlspecialchars($label); ?></div>
                </div>
                <div class="ph-meta-cell">
                    <div class="ph-meta-key">From</div>
                    <div class="ph-meta-val"><?php echo $fromPretty; ?></div>
                </div>
                <div class="ph-meta-cell">
                    <div class="ph-meta-key">To</div>
                    <div class="ph-meta-val"><?php echo $toPretty; ?></div>
                </div>
                <div class="ph-meta-cell">
                    <div class="ph-meta-key">Report</div>
                    <div class="ph-meta-val">1 of 6</div>
                </div>
            </div>
        </div>
        <div class="mr-card-header">
            <div class="mr-card-title">
                <div class="mr-card-icon"><i class="fas fa-rupee-sign"></i></div>
                <div>
                    <div class="mr-card-label">Report 1 of 6 &nbsp;·&nbsp; <?php echo htmlspecialchars($shortLabel); ?></div>
                    <div class="mr-card-name">Total Revenue</div>
                </div>
            </div>
            <button class="btn-print-card" onclick="printCard('rpt-revenue','ph-revenue')">
                <i class="fas fa-print"></i> Print Revenue Report
            </button>
        </div>
        <div class="mr-card-body">
            <div class="mr-kpi-row">
                <div class="mr-kpi-value">&#x20B9;<?php echo number_format($totalRevenue, 0); ?></div>
                <div class="mr-kpi-sub">Total revenue collected<br><?php echo htmlspecialchars($label); ?></div>
            </div>
            <div class="mr-pills">
                <div class="mr-pill">Paid Transactions: <strong><?php echo $paidCount; ?></strong></div>
                <div class="mr-pill">From: <strong><?php echo $fromPretty; ?></strong></div>
                <div class="mr-pill">To: <strong><?php echo $toPretty; ?></strong></div>
            </div>
            <?php if (empty($revenueRows)): ?>
                <div class="mr-empty"><i class="fas fa-info-circle"></i> No paid transactions for this period.</div>
            <?php else: ?>
                <table class="mr-table">
                    <thead>
                        <tr>
                            <th>#</th>
                            <th>Member</th>
                            <th>Plan</th>
                            <th>Amount</th>
                            <th>Date</th>
                            <th>Method</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($revenueRows as $i => $p):
                            $pt = strtolower($p['membership_type'] ?? '');
                            $bc = $pt === 'elite' ? 'bx-elite' : ($pt === 'premium' ? 'bx-premium' : 'bx-basic');
                        ?>
                            <tr>
                                <td><?php echo $i + 1; ?></td>
                                <td><strong><?php echo htmlspecialchars($p['name']); ?></strong></td>
                                <td><span class="bx <?php echo $bc; ?>"><?php echo htmlspecialchars($p['membership_type']); ?></span></td>
                                <td><strong style="color:#10b981;">&#x20B9;<?php echo number_format($p['amount'], 2); ?></strong></td>
                                <td><?php echo date('d M Y', strtotime($p['payment_date'])); ?></td>
                                <td><?php echo htmlspecialchars($p['payment_method'] ?? 'N/A'); ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                    <tfoot>
                        <tr>
                            <td colspan="3">Total Revenue</td>
                            <td colspan="3" style="color:#10b981;"><strong>&#x20B9;<?php echo number_format($totalRevenue, 2); ?></strong></td>
                        </tr>
                    </tfoot>
                </table>
            <?php endif; ?>
        </div>
    </div>

    <!-- CARD 2 — NEW MEMBERS ────────────────────────────────── -->
    <div class="mr-card blue" id="rpt-new">
        <div class="print-only ph-wrap" id="ph-new">
            <div class="ph-brand">
                <div class="ph-brand-left">
                    <div class="ph-brand-logo">S</div>
                    <div>
                        <div class="ph-gym-name">Smart Gym</div>
                        <div class="ph-gym-sub">Gym Management System</div>
                    </div>
                </div>
                <div class="ph-brand-right">
                    <div class="ph-print-date">Printed on<br><strong><?php echo $printDate; ?></strong></div>
                </div>
            </div>
            <div class="ph-title-strip" style="border-left:5px solid #3b82f6;">
                <div class="ph-report-label">&#x2014; Smart Gym Report</div>
                <div class="ph-report-name">New Members</div>
            </div>
            <div class="ph-meta-row">
                <div class="ph-meta-cell">
                    <div class="ph-meta-key">Period</div>
                    <div class="ph-meta-val"><?php echo htmlspecialchars($label); ?></div>
                </div>
                <div class="ph-meta-cell">
                    <div class="ph-meta-key">From</div>
                    <div class="ph-meta-val"><?php echo $fromPretty; ?></div>
                </div>
                <div class="ph-meta-cell">
                    <div class="ph-meta-key">To</div>
                    <div class="ph-meta-val"><?php echo $toPretty; ?></div>
                </div>
                <div class="ph-meta-cell">
                    <div class="ph-meta-key">Report</div>
                    <div class="ph-meta-val">2 of 6</div>
                </div>
            </div>
        </div>
        <div class="mr-card-header">
            <div class="mr-card-title">
                <div class="mr-card-icon"><i class="fas fa-user-plus"></i></div>
                <div>
                    <div class="mr-card-label">Report 2 of 6 &nbsp;·&nbsp; <?php echo htmlspecialchars($shortLabel); ?></div>
                    <div class="mr-card-name">New Members</div>
                </div>
            </div>
            <button class="btn-print-card" onclick="printCard('rpt-new','ph-new')">
                <i class="fas fa-print"></i> Print New Members Report
            </button>
        </div>
        <div class="mr-card-body">
            <div class="mr-kpi-row">
                <div class="mr-kpi-value"><?php echo $newMembersCount; ?></div>
                <div class="mr-kpi-sub">New members joined<br><?php echo htmlspecialchars($label); ?></div>
            </div>
            <div class="mr-pills">
                <div class="mr-pill">From: <strong><?php echo $fromPretty; ?></strong></div>
                <div class="mr-pill">To: <strong><?php echo $toPretty; ?></strong></div>
            </div>
            <?php if (empty($newMembersRows)): ?>
                <div class="mr-empty"><i class="fas fa-info-circle"></i> No new members for this period.</div>
            <?php else: ?>
                <table class="mr-table">
                    <thead>
                        <tr>
                            <th>#</th>
                            <th>Name</th>
                            <th>Contact</th>
                            <th>Plan</th>
                            <th>Gender</th>
                            <th>Join Date</th>
                            <th>Expiry</th>
                            <th class="center">Status</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($newMembersRows as $i => $m):
                            $pt = strtolower($m['membership_type'] ?? '');
                            $bc = $pt === 'elite' ? 'bx-elite' : ($pt === 'premium' ? 'bx-premium' : 'bx-basic');
                            $sc = strtolower($m['status']);
                        ?>
                            <tr>
                                <td><?php echo $i + 1; ?></td>
                                <td><strong><?php echo htmlspecialchars($m['name']); ?></strong><br><span style="font-size:10.5px;color:var(--text-muted);"><?php echo htmlspecialchars($m['email']); ?></span></td>
                                <td><?php echo htmlspecialchars($m['phone'] ?? '—'); ?></td>
                                <td><span class="bx <?php echo $bc; ?>"><?php echo htmlspecialchars($m['membership_type']); ?></span></td>
                                <td><?php echo htmlspecialchars($m['gender'] ?? '—'); ?></td>
                                <td><?php echo date('d M Y', strtotime($m['start_date'])); ?></td>
                                <td><?php echo date('d M Y', strtotime($m['expiry_date'])); ?></td>
                                <td class="center"><span class="bx <?php echo $sc === 'active' ? 'bx-active' : 'bx-expired'; ?>"><?php echo htmlspecialchars($m['status']); ?></span></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                    <tfoot>
                        <tr>
                            <td colspan="7">Total New Members</td>
                            <td class="center" style="color:#3b82f6;"><strong><?php echo $newMembersCount; ?></strong></td>
                        </tr>
                    </tfoot>
                </table>
            <?php endif; ?>
        </div>
    </div>

    <!-- CARD 3 — ACTIVE MEMBERS ─────────────────────────────── -->
    <div class="mr-card cyan" id="rpt-active">
        <div class="print-only ph-wrap" id="ph-active">
            <div class="ph-brand">
                <div class="ph-brand-left">
                    <div class="ph-brand-logo">S</div>
                    <div>
                        <div class="ph-gym-name">Smart Gym</div>
                        <div class="ph-gym-sub">Gym Management System</div>
                    </div>
                </div>
                <div class="ph-brand-right">
                    <div class="ph-print-date">Printed on<br><strong><?php echo $printDate; ?></strong></div>
                </div>
            </div>
            <div class="ph-title-strip" style="border-left:5px solid #06b6d4;">
                <div class="ph-report-label">&#x2014; Smart Gym Report</div>
                <div class="ph-report-name">Active Members</div>
            </div>
            <div class="ph-meta-row">
                <div class="ph-meta-cell">
                    <div class="ph-meta-key">Period</div>
                    <div class="ph-meta-val"><?php echo htmlspecialchars($label); ?></div>
                </div>
                <div class="ph-meta-cell">
                    <div class="ph-meta-key">As of</div>
                    <div class="ph-meta-val"><?php echo date('d M Y'); ?></div>
                </div>
                <div class="ph-meta-cell">
                    <div class="ph-meta-key">Status</div>
                    <div class="ph-meta-val">Active Only</div>
                </div>
                <div class="ph-meta-cell">
                    <div class="ph-meta-key">Report</div>
                    <div class="ph-meta-val">3 of 6</div>
                </div>
            </div>
        </div>
        <?php // closing old tag removed 
        ?>
        <div style="font-size:11px;color:#475569;">As of: <?php echo date('d F Y'); ?> &nbsp;|&nbsp; Printed: <?php echo $printDate; ?></div>
    </div>
</div>
<div class="mr-card-header">
    <div class="mr-card-title">
        <div class="mr-card-icon"><i class="fas fa-user-check"></i></div>
        <div>
            <div class="mr-card-label">Report 3 of 6 &nbsp;·&nbsp; <?php echo htmlspecialchars($shortLabel); ?></div>
            <div class="mr-card-name">Active Members</div>
        </div>
    </div>
    <button class="btn-print-card" onclick="printCard('rpt-active','ph-active')">
        <i class="fas fa-print"></i> Print Active Members Report
    </button>
</div>
<div class="mr-card-body">
    <div class="mr-kpi-row">
        <div class="mr-kpi-value"><?php echo $activeCount; ?></div>
        <div class="mr-kpi-sub">Currently active memberships<br>as of <?php echo date('d F Y'); ?></div>
    </div>
    <div class="mr-pills">
        <div class="mr-pill">Status: <strong style="color:#059669;">Active</strong></div>
        <div class="mr-pill">As of: <strong><?php echo date('d M Y'); ?></strong></div>
        <div class="mr-pill">% of Total: <strong><?php
                                                    $tot = fetchOne("SELECT COUNT(*) AS v FROM members")['v'] ?? 0;
                                                    echo $tot > 0 ? round(($activeCount / $tot) * 100, 1) : 0;
                                                    ?>%</strong></div>
    </div>
    <?php if (empty($activeMembersRows)): ?>
        <div class="mr-empty"><i class="fas fa-info-circle"></i> No active members found.</div>
    <?php else: ?>
        <table class="mr-table">
            <thead>
                <tr>
                    <th>#</th>
                    <th>Name</th>
                    <th>Phone</th>
                    <th>Plan</th>
                    <th>Gender</th>
                    <th>Expiry Date</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($activeMembersRows as $i => $m):
                    $pt = strtolower($m['membership_type'] ?? '');
                    $bc = $pt === 'elite' ? 'bx-elite' : ($pt === 'premium' ? 'bx-premium' : 'bx-basic');
                ?>
                    <tr>
                        <td><?php echo $i + 1; ?></td>
                        <td><strong><?php echo htmlspecialchars($m['name']); ?></strong><br><span style="font-size:10.5px;color:var(--text-muted);"><?php echo htmlspecialchars($m['email']); ?></span></td>
                        <td><?php echo htmlspecialchars($m['phone'] ?? '—'); ?></td>
                        <td><span class="bx <?php echo $bc; ?>"><?php echo htmlspecialchars($m['membership_type']); ?></span></td>
                        <td><?php echo htmlspecialchars($m['gender'] ?? '—'); ?></td>
                        <td><strong style="color:#059669;"><?php echo date('d M Y', strtotime($m['expiry_date'])); ?></strong></td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
            <tfoot>
                <tr>
                    <td colspan="5">Total Active Members</td>
                    <td style="color:#06b6d4;"><strong><?php echo $activeCount; ?></strong></td>
                </tr>
            </tfoot>
        </table>
    <?php endif; ?>
</div>
</div>

<!-- CARD 4 — EXPIRED MEMBERS ────────────────────────────── -->
<div class="mr-card red" id="rpt-expired">
    <div class="print-only ph-wrap" id="ph-expired">
        <div class="ph-brand">
            <div class="ph-brand-left">
                <div class="ph-brand-logo">S</div>
                <div>
                    <div class="ph-gym-name">Smart Gym</div>
                    <div class="ph-gym-sub">Gym Management System</div>
                </div>
            </div>
            <div class="ph-brand-right">
                <div class="ph-print-date">Printed on<br><strong><?php echo $printDate; ?></strong></div>
            </div>
        </div>
        <div class="ph-title-strip" style="border-left:5px solid #ef4444;">
            <div class="ph-report-label">&#x2014; Smart Gym Report</div>
            <div class="ph-report-name">Expired Members</div>
        </div>
        <div class="ph-meta-row">
            <div class="ph-meta-cell">
                <div class="ph-meta-key">Period</div>
                <div class="ph-meta-val"><?php echo htmlspecialchars($label); ?></div>
            </div>
            <div class="ph-meta-cell">
                <div class="ph-meta-key">As of</div>
                <div class="ph-meta-val"><?php echo date('d M Y'); ?></div>
            </div>
            <div class="ph-meta-cell">
                <div class="ph-meta-key">Status</div>
                <div class="ph-meta-val">Expired / Inactive</div>
            </div>
            <div class="ph-meta-cell">
                <div class="ph-meta-key">Report</div>
                <div class="ph-meta-val">4 of 6</div>
            </div>
        </div>
    </div>
    <div class="mr-card-header">
        <div class="mr-card-title">
            <div class="mr-card-icon"><i class="fas fa-user-times"></i></div>
            <div>
                <div class="mr-card-label">Report 4 of 6 &nbsp;·&nbsp; <?php echo htmlspecialchars($shortLabel); ?></div>
                <div class="mr-card-name">Expired Members</div>
            </div>
        </div>
        <button class="btn-print-card" onclick="printCard('rpt-expired','ph-expired')">
            <i class="fas fa-print"></i> Print Expired Members Report
        </button>
    </div>
    <div class="mr-card-body">
        <div class="mr-kpi-row">
            <div class="mr-kpi-value"><?php echo $expiredCount; ?></div>
            <div class="mr-kpi-sub">Expired / inactive members<br>as of <?php echo date('d F Y'); ?></div>
        </div>
        <div class="mr-pills">
            <div class="mr-pill">Status: <strong style="color:#ef4444;">Expired</strong></div>
            <div class="mr-pill">As of: <strong><?php echo date('d M Y'); ?></strong></div>
        </div>
        <?php if (empty($expiredMembersRows)): ?>
            <div class="mr-empty"><i class="fas fa-info-circle"></i> No expired members found.</div>
        <?php else: ?>
            <table class="mr-table">
                <thead>
                    <tr>
                        <th>#</th>
                        <th>Name</th>
                        <th>Phone</th>
                        <th>Plan</th>
                        <th>Gender</th>
                        <th>Expired On</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($expiredMembersRows as $i => $m):
                        $pt = strtolower($m['membership_type'] ?? '');
                        $bc = $pt === 'elite' ? 'bx-elite' : ($pt === 'premium' ? 'bx-premium' : 'bx-basic');
                    ?>
                        <tr>
                            <td><?php echo $i + 1; ?></td>
                            <td><strong><?php echo htmlspecialchars($m['name']); ?></strong><br><span style="font-size:10.5px;color:var(--text-muted);"><?php echo htmlspecialchars($m['email']); ?></span></td>
                            <td><?php echo htmlspecialchars($m['phone'] ?? '—'); ?></td>
                            <td><span class="bx <?php echo $bc; ?>"><?php echo htmlspecialchars($m['membership_type']); ?></span></td>
                            <td><?php echo htmlspecialchars($m['gender'] ?? '—'); ?></td>
                            <td><strong style="color:#ef4444;"><?php echo date('d M Y', strtotime($m['expiry_date'])); ?></strong></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
                <tfoot>
                    <tr>
                        <td colspan="5">Total Expired / Inactive</td>
                        <td style="color:#ef4444;"><strong><?php echo $expiredCount; ?></strong></td>
                    </tr>
                </tfoot>
            </table>
        <?php endif; ?>
    </div>
</div>

<!-- CARD 5 — TOTAL ATTENDANCE ───────────────────────────── -->
<div class="mr-card orange" id="rpt-attend">
    <div class="print-only ph-wrap" id="ph-attend">
        <div class="ph-brand">
            <div class="ph-brand-left">
                <div class="ph-brand-logo">S</div>
                <div>
                    <div class="ph-gym-name">Smart Gym</div>
                    <div class="ph-gym-sub">Gym Management System</div>
                </div>
            </div>
            <div class="ph-brand-right">
                <div class="ph-print-date">Printed on<br><strong><?php echo $printDate; ?></strong></div>
            </div>
        </div>
        <div class="ph-title-strip" style="border-left:5px solid #f59e0b;">
            <div class="ph-report-label">&#x2014; Smart Gym Report</div>
            <div class="ph-report-name">Total Attendance</div>
        </div>
        <div class="ph-meta-row">
            <div class="ph-meta-cell">
                <div class="ph-meta-key">Period</div>
                <div class="ph-meta-val"><?php echo htmlspecialchars($label); ?></div>
            </div>
            <div class="ph-meta-cell">
                <div class="ph-meta-key">From</div>
                <div class="ph-meta-val"><?php echo $fromPretty; ?></div>
            </div>
            <div class="ph-meta-cell">
                <div class="ph-meta-key">To</div>
                <div class="ph-meta-val"><?php echo $toPretty; ?></div>
            </div>
            <div class="ph-meta-cell">
                <div class="ph-meta-key">Report</div>
                <div class="ph-meta-val">5 of 6</div>
            </div>
        </div>
    </div>
    <div class="mr-card-header">
        <div class="mr-card-title">
            <div class="mr-card-icon"><i class="fas fa-calendar-check"></i></div>
            <div>
                <div class="mr-card-label">Report 5 of 6 &nbsp;·&nbsp; <?php echo htmlspecialchars($shortLabel); ?></div>
                <div class="mr-card-name">Total Attendance</div>
            </div>
        </div>
        <button class="btn-print-card" onclick="printCard('rpt-attend','ph-attend')">
            <i class="fas fa-print"></i> Print Attendance Report
        </button>
    </div>
    <div class="mr-card-body">
        <div class="mr-kpi-row">
            <div class="mr-kpi-value"><?php echo $totalAttendance; ?></div>
            <div class="mr-kpi-sub">Total check-ins<br><?php echo htmlspecialchars($label); ?></div>
        </div>
        <div class="mr-pills">
            <div class="mr-pill">Members Visited: <strong><?php echo count($attendanceRows); ?></strong></div>
            <div class="mr-pill">Avg Daily: <strong><?php echo $avgDaily; ?></strong></div>
            <div class="mr-pill">From: <strong><?php echo $fromPretty; ?></strong></div>
            <div class="mr-pill">To: <strong><?php echo $toPretty; ?></strong></div>
        </div>
        <?php if (empty($attendanceRows)): ?>
            <div class="mr-empty"><i class="fas fa-info-circle"></i> No attendance records for this period.</div>
        <?php else: ?>
            <table class="mr-table">
                <thead>
                    <tr>
                        <th>#</th>
                        <th>Member</th>
                        <th>Plan</th>
                        <th class="center">Visits</th>
                        <th>First Visit</th>
                        <th>Last Visit</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($attendanceRows as $i => $r):
                        $pt = strtolower($r['membership_type'] ?? '');
                        $bc = $pt === 'elite' ? 'bx-elite' : ($pt === 'premium' ? 'bx-premium' : 'bx-basic');
                    ?>
                        <tr>
                            <td><?php echo $i + 1; ?></td>
                            <td><strong><?php echo htmlspecialchars($r['name']); ?></strong></td>
                            <td><span class="bx <?php echo $bc; ?>"><?php echo htmlspecialchars($r['membership_type']); ?></span></td>
                            <td class="center"><strong style="color:#f59e0b;font-size:14px;"><?php echo $r['visits']; ?></strong></td>
                            <td><?php echo date('d M Y', strtotime($r['first_visit'])); ?></td>
                            <td><?php echo date('d M Y', strtotime($r['last_visit'])); ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
                <tfoot>
                    <tr>
                        <td colspan="3">Total Check-ins</td>
                        <td class="center" style="color:#f59e0b;"><strong><?php echo $totalAttendance; ?></strong></td>
                        <td colspan="2"></td>
                    </tr>
                </tfoot>
            </table>
        <?php endif; ?>
    </div>
</div>

<!-- CARD 6 — AVG. DAILY VISITS ─────────────────────────── -->
<div class="mr-card purple" id="rpt-avg">
    <div class="print-only" id="ph-avg">
        <div style="text-align:center;padding:16px 0 12px;border-bottom:2px solid #1e293b;margin-bottom:4px;">
            <div style="font-size:18px;font-weight:900;color:#4c1d95;">&#x1F3CB; Smart Gym</div>
            <div style="font-size:15px;font-weight:800;color:#1e293b;margin:4px 0;">Avg. Daily Visits Report</div>
            <div style="font-size:11px;color:#475569;">Period: <?php echo htmlspecialchars($label); ?> &nbsp;|&nbsp; Printed: <?php echo $printDate; ?></div>
        </div>
    </div>
    <div class="mr-card-header">
        <div class="mr-card-title">
            <div class="mr-card-icon"><i class="fas fa-chart-line"></i></div>
            <div>
                <div class="mr-card-label">Report 6 of 6 &nbsp;·&nbsp; <?php echo htmlspecialchars($shortLabel); ?></div>
                <div class="mr-card-name">Avg. Daily Visits</div>
            </div>
        </div>
        <button class="btn-print-card" onclick="printCard('rpt-avg','ph-avg')">
            <i class="fas fa-print"></i> Print Avg. Daily Visits Report
        </button>
    </div>
    <div class="mr-card-body">
        <div class="mr-kpi-row">
            <div class="mr-kpi-value"><?php echo $avgDaily; ?></div>
            <div class="mr-kpi-sub">Average per day<br><?php echo htmlspecialchars($label); ?></div>
        </div>
        <div class="mr-pills">
            <div class="mr-pill">Total Check-ins: <strong><?php echo $totalAttendance; ?></strong></div>
            <div class="mr-pill">Days in Period: <strong><?php echo (int)$daysDiff; ?></strong></div>
            <div class="mr-pill">Days with Visits: <strong><?php echo count($dailyRows); ?></strong></div>
            <?php if (!empty($dailyRows)): ?>
                <div class="mr-pill">Peak: <strong style="color:#8b5cf6;"><?php echo max(array_column($dailyRows, 'cnt')); ?> visits</strong></div>
            <?php endif; ?>
        </div>
        <?php if (empty($dailyRows)): ?>
            <div class="mr-empty"><i class="fas fa-info-circle"></i> No attendance records for this period.</div>
        <?php else:
            $maxV = max(array_column($dailyRows, 'cnt'));
        ?>
            <table class="mr-table">
                <thead>
                    <tr>
                        <th>#</th>
                        <th>Date</th>
                        <th>Day</th>
                        <th class="center">Visits</th>
                        <th>Bar</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($dailyRows as $i => $d):
                        $pct    = $maxV > 0 ? round(($d['cnt'] / $maxV) * 100) : 0;
                        $isPeak = ($d['cnt'] == $maxV);
                    ?>
                        <tr <?php if ($isPeak) echo 'style="background:rgba(139,92,246,.08);"'; ?>>
                            <td><?php echo $i + 1; ?></td>
                            <td><strong><?php echo date('d M Y', strtotime($d['date'])); ?></strong></td>
                            <td style="color:var(--text-muted);"><?php echo date('l', strtotime($d['date'])); ?></td>
                            <td class="center">
                                <strong style="color:<?php echo $isPeak ? '#8b5cf6' : 'var(--text)'; ?>;">
                                    <?php echo $d['cnt']; ?>
                                    <?php if ($isPeak): ?>
                                        <span style="font-size:9px;background:#8b5cf6;color:#fff;padding:1px 5px;border-radius:8px;margin-left:3px;">PEAK</span>
                                    <?php endif; ?>
                                </strong>
                            </td>
                            <td>
                                <div style="display:flex;align-items:center;gap:6px;">
                                    <div class="vis-bar-bg">
                                        <div class="vis-bar-fill" style="width:<?php echo $pct; ?>%;"></div>
                                    </div>
                                    <span style="font-size:10px;color:var(--text-muted);min-width:26px;"><?php echo $pct; ?>%</span>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
                <tfoot>
                    <tr>
                        <td colspan="3">Average Daily Visits</td>
                        <td class="center" style="color:#8b5cf6;"><strong><?php echo $avgDaily; ?></strong></td>
                        <td></td>
                    </tr>
                </tfoot>
            </table>
        <?php endif; ?>
    </div>
</div>

</div><!-- /mr-grid -->

<script>
    /**
     * printCard(cardId, headerId)
     * Shows only the target card + its print header,
     * triggers window.print(), then restores state.
     */
    function printCard(cardId, headerId) {
        // Clear any lingering classes
        document.querySelectorAll('.mr-card.printing').forEach(el => el.classList.remove('printing'));
        document.querySelectorAll('.print-only').forEach(el => el.style.display = '');

        const card = document.getElementById(cardId);
        const header = document.getElementById(headerId);
        if (!card) return;

        card.classList.add('printing');
        if (header) header.style.display = 'block';

        window.print();

        // Restore after dialog closes
        card.classList.remove('printing');
        if (header) header.style.display = '';
    }
</script>

<?php echo getFooter(); ?>