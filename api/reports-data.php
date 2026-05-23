<?php
// API: Reports & Analytics Data
// Returns JSON with all chart/table data for the selected date range
// Optional: ?detail=revenue|new_members|active|expired|attendance for drill-down records

require_once '../includes/db.php';
require_once '../includes/auth.php';

requireAdmin();

header('Content-Type: application/json');

// ── Date range ──────────────────────────────────────────────────────
$range      = $_GET['range']  ?? 'this_month';
$customFrom = $_GET['from']   ?? null;
$customTo   = $_GET['to']     ?? null;
$detail     = $_GET['detail'] ?? null;   // drill-down mode

$today = date('Y-m-d');

switch ($range) {
    case 'today':
        $from = $today;
        $to = $today;
        break;
    case 'last7':
        $from = date('Y-m-d', strtotime('-6 days'));
        $to = $today;
        break;
    case 'last30':
        $from = date('Y-m-d', strtotime('-29 days'));
        $to = $today;
        break;
    case 'last90':
        $from = date('Y-m-d', strtotime('-89 days'));
        $to = $today;
        break;
    case 'last_month':
        $from = date('Y-m-01', strtotime('first day of last month'));
        $to   = date('Y-m-t',  strtotime('last day of last month'));
        break;
    case 'this_year':
        $from = date('Y-01-01');
        $to = $today;
        break;
    case 'all_time':
        $from = '2000-01-01';
        $to = $today;
        break;
    case 'custom':
        $from = $customFrom ?: $today;
        $to = $customTo ?: $today;
        break;
    default: // this_month
        $from = date('Y-m-01');
        $to = $today;
        break;
}

// ══════════════════════════════════════
// DETAIL (drill-down) mode
// ══════════════════════════════════════
if ($detail) {
    switch ($detail) {

        // ── New Members ──────────────────────────────────────────
        case 'new_members':
            // For 'all_time' range or broad ranges, also include members with NULL start_date
            $useFrom = ($range === 'all_time') ? '1970-01-01' : $from;
            $rows = fetchAll(
                "SELECT u.name, u.email,
                        m.membership_type, m.start_date, m.expiry_date, m.status
                 FROM members m
                 JOIN users u ON m.user_id = u.id
                 WHERE (m.start_date BETWEEN ? AND ? OR (? = '1970-01-01' AND m.start_date IS NULL))
                 ORDER BY COALESCE(m.start_date, '1970-01-01') DESC",
                [$useFrom, $to, $useFrom]
            );
            // If still empty, fall back: return all members regardless of date
            if (empty($rows)) {
                $rows = fetchAll(
                    "SELECT u.name, u.email,
                            m.membership_type, m.start_date, m.expiry_date, m.status
                     FROM members m
                     JOIN users u ON m.user_id = u.id
                     ORDER BY m.id DESC"
                );
            }
            echo json_encode([
                'success' => true,
                'detail' => 'new_members',
                'period' => ['from' => $from, 'to' => $to],
                'rows' => $rows
            ]);
            exit;

            // ── Total Revenue (paid payments) ─────────────────────────
        case 'revenue':
            $rows = fetchAll(
                "SELECT u.name, u.email, m.membership_type,
                        p.amount, p.payment_date, p.payment_method, p.status, p.description
                 FROM payments p
                 JOIN users u ON p.member_id = u.id
                 LEFT JOIN members m ON m.user_id = u.id
                 WHERE p.status = 'Paid' AND p.payment_date BETWEEN ? AND ?
                 ORDER BY p.payment_date DESC",
                [$from, $to]
            );
            $total = array_sum(array_column($rows, 'amount'));
            echo json_encode([
                'success' => true,
                'detail' => 'revenue',
                'period' => ['from' => $from, 'to' => $to],
                'total' => $total,
                'rows' => $rows
            ]);
            exit;

            // ── Active Members ────────────────────────────────────────
        case 'active':
            $rows = fetchAll(
                "SELECT u.name, u.email,
                        m.membership_type, m.start_date, m.expiry_date,
                        DATEDIFF(m.expiry_date, CURDATE()) AS days_left
                 FROM members m
                 JOIN users u ON m.user_id = u.id
                 WHERE m.status = 'Active' AND m.expiry_date >= ?
                 ORDER BY m.expiry_date ASC",
                [$today]
            );
            echo json_encode([
                'success' => true,
                'detail' => 'active',
                'period' => ['from' => $from, 'to' => $to],
                'rows' => $rows
            ]);
            exit;

            // ── Expired Members ───────────────────────────────────────
        case 'expired':
            $rows = fetchAll(
                "SELECT u.name, u.email,
                        m.membership_type, m.start_date, m.expiry_date,
                        DATEDIFF(CURDATE(), m.expiry_date) AS days_overdue,
                        COALESCE(SUM(CASE WHEN p.status='Paid' THEN p.amount ELSE 0 END), 0) AS paid_total
                 FROM members m
                 JOIN users u ON m.user_id = u.id
                 LEFT JOIN payments p ON p.member_id = u.id
                 WHERE m.expiry_date < ?
                 GROUP BY m.id, u.name, u.email, m.membership_type, m.start_date, m.expiry_date
                 ORDER BY m.expiry_date DESC",
                [$today]
            );
            echo json_encode([
                'success' => true,
                'detail' => 'expired',
                'period' => ['from' => $from, 'to' => $to],
                'rows' => $rows
            ]);
            exit;

            // ── Attendance ────────────────────────────────────────────
        case 'attendance':
            $rows = fetchAll(
                "SELECT u.name, a.check_in_date as date, a.check_in_time, a.check_out_time,
                        IF(a.check_out_time IS NOT NULL,
                           TIMEDIFF(a.check_out_time, a.check_in_time), NULL) AS duration,
                        IF(a.check_out_time IS NULL, 'ongoing', 'done') AS status
                 FROM attendance a
                 JOIN users u ON a.member_id = u.id
                 WHERE a.check_in_date BETWEEN ? AND ?
                 ORDER BY a.check_in_date DESC, a.check_in_time DESC",
                [$from, $to]
            );
            echo json_encode([
                'success' => true,
                'detail' => 'attendance',
                'period' => ['from' => $from, 'to' => $to],
                'rows' => $rows
            ]);
            exit;

            // ── Avg Daily (same as attendance, grouped by date) ────────
        case 'avg_daily':
            $rows = fetchAll(
                "SELECT a.check_in_date as date, COUNT(a.id) AS check_ins,
                        GROUP_CONCAT(u.name ORDER BY u.name SEPARATOR ', ') AS members_list
                 FROM attendance a
                 JOIN users u ON a.member_id = u.id
                 WHERE a.check_in_date BETWEEN ? AND ?
                 GROUP BY a.check_in_date
                 ORDER BY a.check_in_date DESC",
                [$from, $to]
            );
            echo json_encode([
                'success' => true,
                'detail' => 'avg_daily',
                'period' => ['from' => $from, 'to' => $to],
                'rows' => $rows
            ]);
            exit;

            // ── Workout Plans ─────────────────────────────────────────
        case 'workout_plan':
            $rows = fetchAll(
                "SELECT w.title, w.exercises, w.sets, w.reps, w.duration_days,
                        u.name AS member_name, u.email AS member_email,
                        w.created_at
                 FROM workout_plans w
                 LEFT JOIN users u ON w.assigned_to = u.id
                 ORDER BY w.id DESC"
            );
            // Parse exercises JSON into count + list
            foreach ($rows as &$r) {
                $exArr = json_decode($r['exercises'], true) ?? [];
                $r['exercise_count'] = count($exArr);
                $r['exercise_list']  = implode(', ', $exArr);
            }
            unset($r);
            echo json_encode([
                'success' => true,
                'detail' => 'workout_plan',
                'period' => ['from' => $from, 'to' => $to],
                'rows' => $rows
            ]);
            exit;

            // ── Diet Plans ────────────────────────────────────────────
        case 'diet_plan':
            $rows = fetchAll(
                "SELECT d.title, d.meals, d.calories,
                        u.name AS member_name, u.email AS member_email,
                        d.created_at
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
            echo json_encode([
                'success' => true,
                'detail' => 'diet_plan',
                'period' => ['from' => $from, 'to' => $to],
                'rows' => $rows
            ]);
            exit;
    }
}

// ══════════════════════════════════════
// SUMMARY mode (charts + KPIs)
// ══════════════════════════════════════
$totalRevenue = fetchOne(
    "SELECT COALESCE(SUM(amount), 0) AS v FROM payments WHERE status='Paid' AND payment_date BETWEEN ? AND ?",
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
$avgDailyAttendance = round($totalAttendance / $daysDiff, 1);

$pendingRevenue = fetchOne(
    "SELECT COALESCE(SUM(amount), 0) AS v FROM payments WHERE status='Pending' AND created_at BETWEEN ? AND ?",
    [$from . ' 00:00:00', $to . ' 23:59:59']
)['v'] ?? 0;

$totalPayments = fetchOne(
    "SELECT COUNT(*) AS v FROM payments WHERE payment_date BETWEEN ? AND ?",
    [$from, $to]
)['v'] ?? 0;

$revenueByMonth = fetchAll(
    "SELECT DATE_FORMAT(payment_date, '%Y-%m') AS month, COALESCE(SUM(amount), 0) AS revenue
     FROM payments WHERE status='Paid' AND payment_date BETWEEN ? AND ?
     GROUP BY month ORDER BY month ASC",
    [$from, $to]
);

$membershipBreakdown = fetchAll(
    "SELECT membership_type, COUNT(*) AS cnt FROM members GROUP BY membership_type ORDER BY cnt DESC"
);

$attendanceByDay = fetchAll(
    "SELECT check_in_date as date, COUNT(*) AS cnt FROM attendance WHERE check_in_date BETWEEN ? AND ?
     GROUP BY check_in_date ORDER BY check_in_date ASC",
    [$from, $to]
);

// (Payment methods collection removed)

$topMembers = fetchAll(
    "SELECT u.name, COUNT(a.id) AS sessions
     FROM attendance a JOIN users u ON a.member_id = u.id
     WHERE a.check_in_date BETWEEN ? AND ?
     GROUP BY u.id, u.name ORDER BY sessions DESC LIMIT 10",
    [$from, $to]
);

$revenueByPlan = fetchAll(
    "SELECT m.membership_type AS plan, COUNT(p.id) AS payments, COALESCE(SUM(p.amount), 0) AS revenue
     FROM payments p
     JOIN users u ON p.member_id = u.id
     JOIN members m ON m.user_id = u.id
     WHERE p.status='Paid' AND p.payment_date BETWEEN ? AND ?
     GROUP BY m.membership_type ORDER BY revenue DESC",
    [$from, $to]
);

$newMembersByDay = fetchAll(
    "SELECT start_date AS date, COUNT(*) AS cnt FROM members WHERE start_date BETWEEN ? AND ?
     GROUP BY start_date ORDER BY start_date ASC",
    [$from, $to]
);

echo json_encode([
    'success'              => true,
    'period'               => ['from' => $from, 'to' => $to],
    'kpi' => [
        'total_revenue'        => (float)$totalRevenue,
        'new_members'          => (int)$newMembers,
        'active_members'       => (int)$activeMembers,
        'expired_members'      => (int)$expiredMembers,
        'total_attendance'     => (int)$totalAttendance,
        'avg_daily_attendance' => $avgDailyAttendance,
        'pending_revenue'      => (float)$pendingRevenue,
        'total_payments'       => (int)$totalPayments,
    ],
    'revenue_by_month'     => $revenueByMonth,
    'membership_breakdown' => $membershipBreakdown,
    'attendance_by_day'    => $attendanceByDay,
    'top_members'          => $topMembers,
    'revenue_by_plan'      => $revenueByPlan,
    'new_members_by_day'   => $newMembersByDay,
]);
