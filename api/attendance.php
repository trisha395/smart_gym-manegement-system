<?php
// API endpoint for real-time attendance operations
// attendance table: id, member_id (FK→users.id), date (DATE), check_in_time (TIME), check_out_time (TIME)

require_once '../includes/db.php';
require_once '../includes/auth.php';

header('Content-Type: application/json');

if (!isLoggedIn()) {
    http_response_code(401);
    echo json_encode(['success' => false, 'error' => 'Unauthorized']);
    exit();
}

try {
    $action = $_GET['action'] ?? $_POST['action'] ?? null;

    if (!$action) {
        http_response_code(400);
        echo json_encode(['success' => false, 'error' => 'No action specified']);
        exit();
    }

    // MEMBER ACTIONS — member_id in attendance = users.id
    if ($_SESSION['role'] === 'member') {
        $userId = $_SESSION['user_id'];  // direct FK to users.id

        if ($action === 'get_today_status') {
            $todayRecord = fetchOne(
                "SELECT * FROM attendance WHERE member_id = ? AND check_in_date = CURDATE() ORDER BY check_in_time DESC LIMIT 1",
                [$userId]
            );

            if ($todayRecord) {
                $isCheckedIn = empty($todayRecord['check_out_time']);
                echo json_encode([
                    'success'        => true,
                    'checked_in'     => $isCheckedIn,
                    'check_in_time'  => $todayRecord['check_in_time'],
                    'check_out_time' => $todayRecord['check_out_time'],
                    'record_id'      => $todayRecord['id']
                ]);
            } else {
                echo json_encode([
                    'success'        => true,
                    'checked_in'     => false,
                    'check_in_time'  => null,
                    'check_out_time' => null,
                    'record_id'      => null
                ]);
            }
            exit();
        }

        if ($action === 'get_monthly_stats') {
            $thisMonthResult = fetchOne(
                "SELECT COUNT(*) as count FROM attendance WHERE member_id = ? AND MONTH(check_in_date) = MONTH(NOW()) AND YEAR(check_in_date) = YEAR(NOW())",
                [$userId]
            );
            $thisMonthCount = $thisMonthResult ? $thisMonthResult['count'] : 0;

            $totalResult = fetchOne("SELECT COUNT(*) as count FROM attendance WHERE member_id = ?", [$userId]);
            $totalCount  = $totalResult ? $totalResult['count'] : 0;

            echo json_encode([
                'success'    => true,
                'this_month' => (int)$thisMonthCount,
                'total'      => (int)$totalCount
            ]);
            exit();
        }
    }

    // ADMIN ACTIONS
    if ($_SESSION['role'] === 'admin') {
        if ($action === 'get_today_attendance') {
            $filterDate   = $_GET['date']   ?? date('Y-m-d');
            $filterMember = $_GET['member'] ?? null;

            // Join with users directly (member_id = users.id)
            $query  = "SELECT a.*, u.name FROM attendance a
                       JOIN users u ON a.member_id = u.id
                       WHERE a.check_in_date = ?";
            $params = [$filterDate];

            if ($filterMember) {
                $query  .= " AND a.member_id = ?";
                $params[] = $filterMember;
            }

            $query     .= " ORDER BY a.check_in_time DESC";
            $attendance = fetchAll($query, $params);

            $records = [];
            foreach ($attendance as $record) {
                $duration = null;
                if ($record['check_out_time']) {
                    $diff     = max(0, strtotime($record['check_out_time']) - strtotime($record['check_in_time']));
                    $h        = floor($diff / 3600);
                    $m        = floor(($diff % 3600) / 60);
                    $duration = $h > 0 ? $h . 'h ' . $m . 'm' : $m . ' min';
                }

                $records[] = [
                    'id'             => $record['id'],
                    'member_id'      => $record['member_id'],
                    'name'           => $record['name'],
                    'check_in_time'  => $record['check_in_time'],
                    'check_out_time' => $record['check_out_time'],
                    'duration'       => $duration,
                    'status'         => empty($record['check_out_time']) ? 'ongoing' : 'completed'
                ];
            }

            echo json_encode([
                'success' => true,
                'date'    => $filterDate,
                'total'   => count($records),
                'records' => $records
            ]);
            exit();
        }

        if ($action === 'admin_checkout') {
            // Admin manually checks out a member by attendance record id
            $recordId = (int)($_POST['record_id'] ?? 0);
            if (!$recordId) {
                http_response_code(400);
                echo json_encode(['success' => false, 'error' => 'record_id required']);
                exit();
            }

            // Make sure it's actually an ongoing record (no check_out yet)
            $record = fetchOne("SELECT id, check_out_time FROM attendance WHERE id = ?", [$recordId]);
            if (!$record) {
                http_response_code(404);
                echo json_encode(['success' => false, 'error' => 'Record not found']);
                exit();
            }
            if (!empty($record['check_out_time'])) {
                echo json_encode(['success' => false, 'error' => 'Member already checked out']);
                exit();
            }

            execute(
                "UPDATE attendance SET check_out_time = NOW() WHERE id = ?",
                [$recordId]
            );

            echo json_encode([
                'success'        => true,
                'message'        => 'Member checked out successfully',
                'check_out_time' => date('H:i:s')
            ]);
            exit();
        }

        if ($action === 'get_attendance_stats') {
            $filterDate = $_GET['date'] ?? date('Y-m-d');

            $r1 = fetchOne("SELECT COUNT(*) as count FROM attendance WHERE check_in_date = ?", [$filterDate]);
            $totalToday = $r1 ? $r1['count'] : 0;

            $r2 = fetchOne("SELECT COUNT(*) as count FROM users WHERE role = 'member'");
            $activeMembers = $r2 ? $r2['count'] : 0;

            $r3 = fetchOne(
                "SELECT AVG(TIMESTAMPDIFF(SECOND, check_in_time, check_out_time)) as avg FROM attendance WHERE check_in_date = ? AND check_out_time IS NOT NULL",
                [$filterDate]
            );
            $avgDuration = $r3 ? round($r3['avg'] / 60) : 0;

            $attendancePercentage = $activeMembers > 0 ? round(($totalToday / $activeMembers) * 100, 1) : 0;

            echo json_encode([
                'success'              => true,
                'date'                 => $filterDate,
                'today_check_ins'      => (int)$totalToday,
                'active_members'       => (int)$activeMembers,
                'avg_duration_minutes' => (int)$avgDuration,
                'attendance_percentage' => (float)$attendancePercentage
            ]);
            exit();
        }
    }

    http_response_code(400);
    echo json_encode(['success' => false, 'error' => 'Invalid action or insufficient permissions']);
} catch (Exception $e) {
    http_response_code(500);
    echo json_encode(['success' => false, 'error' => $e->getMessage()]);
}
