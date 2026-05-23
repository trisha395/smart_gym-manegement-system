<?php
// API - Workout Log (server-side exercise completion tracking)

require_once '../includes/db.php';
require_once '../includes/auth.php';

header('Content-Type: application/json');

if (!isLoggedIn()) {
    echo json_encode(['success' => false, 'error' => 'Not authenticated']);
    exit;
}

$today = date('Y-m-d');
$userId = $_SESSION['user_id'];
$method = $_SERVER['REQUEST_METHOD'];

// GET: fetch today's log for a workout plan
if ($method === 'GET') {
    $planId = intval($_GET['plan_id'] ?? 0);
    if (!$planId) {
        echo json_encode(['success' => false, 'error' => 'Missing plan_id']);
        exit;
    }
    $log = fetchOne(
        "SELECT completed_exercises FROM workout_logs WHERE user_id = ? AND workout_plan_id = ? AND log_date = ?",
        [$userId, $planId, $today]
    );
    $completed = $log ? json_decode($log['completed_exercises'], true) : [];
    echo json_encode(['success' => true, 'completed' => $completed]);
    exit;
}

// POST: toggle an exercise done/undone
if ($method === 'POST') {
    $data = json_decode(file_get_contents('php://input'), true);
    $planId    = intval($data['plan_id'] ?? 0);
    $exIndex   = intval($data['exercise_index'] ?? -1);
    $markDone  = (bool)($data['done'] ?? true);

    if (!$planId || $exIndex < 0) {
        echo json_encode(['success' => false, 'error' => 'Missing fields']);
        exit;
    }

    // Fetch or create today's log
    $log = fetchOne(
        "SELECT id, completed_exercises FROM workout_logs WHERE user_id = ? AND workout_plan_id = ? AND log_date = ?",
        [$userId, $planId, $today]
    );

    $completed = $log ? json_decode($log['completed_exercises'], true) : [];

    if ($markDone && !in_array($exIndex, $completed)) {
        $completed[] = $exIndex;
    } elseif (!$markDone) {
        $completed = array_values(array_filter($completed, fn($i) => $i !== $exIndex));
    }

    $completedJson = json_encode(array_values($completed));

    if ($log) {
        execute(
            "UPDATE workout_logs SET completed_exercises = ?, updated_at = NOW() WHERE id = ?",
            [$completedJson, $log['id']]
        );
    } else {
        execute(
            "INSERT INTO workout_logs (user_id, workout_plan_id, completed_exercises, log_date) VALUES (?, ?, ?, ?)",
            [$userId, $planId, $completedJson, $today]
        );
    }

    echo json_encode(['success' => true, 'completed' => $completed, 'count' => count($completed)]);
    exit;
}

echo json_encode(['success' => false, 'error' => 'Invalid method']);
