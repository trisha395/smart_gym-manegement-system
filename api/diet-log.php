<?php
// API - Diet Log (server-side meal completion tracking)

require_once '../includes/db.php';
require_once '../includes/auth.php';

header('Content-Type: application/json');

if (!isLoggedIn()) {
    echo json_encode(['success' => false, 'error' => 'Not authenticated']);
    exit;
}

$today  = date('Y-m-d');
$userId = $_SESSION['user_id'];
$method = $_SERVER['REQUEST_METHOD'];

// GET: fetch today's log for a diet plan
if ($method === 'GET') {
    $planId = intval($_GET['plan_id'] ?? 0);
    if (!$planId) { echo json_encode(['success' => false, 'error' => 'Missing plan_id']); exit; }
    $log = fetchOne(
        "SELECT completed_meals FROM diet_logs WHERE user_id = ? AND diet_plan_id = ? AND log_date = ?",
        [$userId, $planId, $today]
    );
    $completed = $log ? json_decode($log['completed_meals'], true) : [];
    echo json_encode(['success' => true, 'completed' => $completed]);
    exit;
}

// POST: toggle a meal done/undone
if ($method === 'POST') {
    $data     = json_decode(file_get_contents('php://input'), true);
    $planId   = intval($data['plan_id'] ?? 0);
    $mealIdx  = intval($data['meal_index'] ?? -1);
    $markDone = (bool)($data['done'] ?? true);

    if (!$planId || $mealIdx < 0) { echo json_encode(['success' => false, 'error' => 'Missing fields']); exit; }

    $log = fetchOne(
        "SELECT id, completed_meals FROM diet_logs WHERE user_id = ? AND diet_plan_id = ? AND log_date = ?",
        [$userId, $planId, $today]
    );
    $completed = $log ? json_decode($log['completed_meals'], true) : [];

    if ($markDone && !in_array($mealIdx, $completed)) {
        $completed[] = $mealIdx;
    } elseif (!$markDone) {
        $completed = array_values(array_filter($completed, fn($i) => $i !== $mealIdx));
    }

    $json = json_encode(array_values($completed));
    if ($log) {
        execute("UPDATE diet_logs SET completed_meals = ?, updated_at = NOW() WHERE id = ?", [$json, $log['id']]);
    } else {
        execute("INSERT INTO diet_logs (user_id, diet_plan_id, completed_meals, log_date) VALUES (?, ?, ?, ?)", [$userId, $planId, $json, $today]);
    }

    echo json_encode(['success' => true, 'completed' => $completed, 'count' => count($completed)]);
    exit;
}

echo json_encode(['success' => false, 'error' => 'Invalid method']);
