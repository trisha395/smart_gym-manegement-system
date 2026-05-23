<?php
// Admin - Workouts Management

require_once '../includes/db.php';
require_once '../includes/auth.php';

requireAdmin();

$message = '';
$action = $_GET['action'] ?? '';
$workoutId = $_GET['id'] ?? '';

// Handle Delete Workout — must happen before header.php outputs HTML
if ($_SERVER['REQUEST_METHOD'] === 'GET' && $action === 'delete' && $workoutId) {
    $workoutId = intval($workoutId);
    $rows = execute("DELETE FROM workout_plans WHERE id = ?", [$workoutId]);
    if ($rows > 0) {
        logActivity($_SESSION['user_id'], 'Delete Workout', "Workout ID: $workoutId");
        header('Location: workouts.php?deleted=1');
    } else {
        header('Location: workouts.php?error=delete');
    }
    exit;
}

require_once '../includes/header.php';

// Flash messages from redirect
if (isset($_GET['deleted'])) $message = showSuccess('Workout deleted successfully!');
if (isset($_GET['error']) && $_GET['error'] === 'delete') $message = showError('Failed to delete workout.');

// Get current workout for editing
$currentWorkout = null;
if ($action === 'edit' && $workoutId) {
    $workoutId = intval($workoutId);
    $currentWorkout = fetchOne("SELECT * FROM workout_plans WHERE id = ?", [$workoutId]);
}

// Handle Add/Edit Workout
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $title = trim($_POST['title'] ?? '');
    $description = trim($_POST['description'] ?? '');
    $exercises = trim($_POST['exercises'] ?? '');
    $sets = intval($_POST['sets'] ?? 3);
    $reps = intval($_POST['reps'] ?? 10);
    $durationDays = intval($_POST['duration_days'] ?? 30);
    // assigned_to FK → users(id) confirmed from live DB
    $assignedTo = !empty($_POST['assigned_to']) ? intval($_POST['assigned_to']) : null;
    $workoutIdPost = !empty($_POST['workout_id']) ? intval($_POST['workout_id']) : 0;

    if (empty($title) || empty($exercises)) {
        $message = showError('Title and exercises are required!');
    } else {
        $exercisesJson = json_encode(array_filter(array_map('trim', explode(',', $exercises))));

        if ($workoutIdPost > 0) {
            // Update existing workout
            $query = "UPDATE workout_plans SET title = ?, description = ?, exercises = ?, sets = ?, reps = ?, duration_days = ?, assigned_to = ? WHERE id = ?";
            $rows = execute($query, [$title, $description, $exercisesJson, $sets, $reps, $durationDays, $assignedTo, $workoutIdPost]);
            if ($rows !== false && $rows >= 0) {
                $message = showSuccess('Workout updated successfully!');
                logActivity($_SESSION['user_id'], 'Update Workout', "Updated: $title");
                $action = '';
                $currentWorkout = null;
            } else {
                $message = showError('Failed to update workout. Please try again.');
            }
        } else {
            // Insert new workout
            $query = "INSERT INTO workout_plans (title, description, exercises, sets, reps, duration_days, assigned_to, created_by) VALUES (?, ?, ?, ?, ?, ?, ?, ?)";
            $rows = execute($query, [$title, $description, $exercisesJson, $sets, $reps, $durationDays, $assignedTo, $_SESSION['user_id']]);
            if ($rows > 0) {
                $message = showSuccess('Workout created successfully!');
                logActivity($_SESSION['user_id'], 'Create Workout', "Created: $title");
            } else {
                $message = showError('Failed to save workout. Check if the selected member is valid.');
            }
        }
    }
}

// workout_plans.assigned_to FK → users(id) confirmed from live DB
$workouts = fetchAll("SELECT w.*, u.name as member_name FROM workout_plans w LEFT JOIN users u ON w.assigned_to = u.id ORDER BY w.id DESC");

// Fetch today's completion logs for all assigned workouts
$today = date('Y-m-d');
$logs = fetchAll("SELECT workout_plan_id, user_id, completed_exercises FROM workout_logs WHERE log_date = ?", [$today]);
$logMap = []; // keyed by workout_plan_id
foreach ($logs as $log) {
    $logMap[$log['workout_plan_id']] = json_decode($log['completed_exercises'], true) ?? [];
}

// Get members for assignment — value must be users.id (the actual FK target)
$members = fetchAll("SELECT m.id as member_id, u.id as user_id, u.name FROM members m JOIN users u ON m.user_id = u.id WHERE m.status = 'Active'");

echo getHeader('Manage Workouts');
?>

<div class="card">
    <div class="card-header">
        <h2><i class="fas fa-dumbbell"></i> Workout Plans</h2>
    </div>
    <div class="card-body">
        <?php if ($message) echo $message; ?>
        
        <button class="btn btn-primary mb-20" onclick="document.getElementById('workoutForm').style.display = document.getElementById('workoutForm').style.display === 'none' ? 'block' : 'none';">
            <i class="fas fa-plus"></i> <?php echo $action === 'edit' ? 'Back to List' : 'Create Workout Plan'; ?>
        </button>
        
        <!-- Add Workout Form -->
        <div id="workoutForm" style="display: <?php echo $action === 'edit' ? 'block' : 'none'; ?>; margin-bottom: 30px; padding: 20px; border: 2px solid #00ff88; border-radius: 8px;">
            <h3 style="color: #00ff88; margin-bottom: 20px;"><?php echo $action === 'edit' ? 'Edit Workout Plan' : 'Create New Workout Plan'; ?></h3>
            
            <form method="POST">
                <?php if ($currentWorkout): ?>
                <input type="hidden" name="workout_id" value="<?php echo $currentWorkout['id']; ?>">
                <?php endif; ?>
                
                <div class="form-group">
                    <label for="title">Workout Title *</label>
                    <input type="text" id="title" name="title" placeholder="e.g., Chest &amp; Arms" value="<?php echo htmlspecialchars($currentWorkout['title'] ?? ''); ?>" required>
                </div>
                
                <div class="form-group">
                    <label for="description">Description</label>
                    <textarea id="description" name="description" placeholder="Describe the workout..."><?php echo htmlspecialchars($currentWorkout['description'] ?? ''); ?></textarea>
                </div>
                
                <div class="form-group">
                    <label for="exercises">Exercises (comma separated) *</label>
                    <textarea id="exercises" name="exercises" placeholder="e.g., Bench Press, Dumbbell Flyes, Tricep Dips" required><?php 
                        if ($currentWorkout) {
                            $exercises = json_decode($currentWorkout['exercises'], true) ?? [];
                            echo htmlspecialchars(implode(', ', $exercises));
                        }
                    ?></textarea>
                </div>
                
                <div class="form-row">
                    <div class="form-group">
                        <label for="sets">Sets</label>
                        <input type="number" id="sets" name="sets" value="<?php echo $currentWorkout['sets'] ?? 3; ?>" min="1">
                    </div>
                    <div class="form-group">
                        <label for="reps">Reps</label>
                        <input type="number" id="reps" name="reps" value="<?php echo $currentWorkout['reps'] ?? 10; ?>" min="1">
                    </div>
                    <div class="form-group" style="flex: 1.5;">
                        <label for="duration_days">Duration (Days)</label>
                        <input type="number" id="duration_days" name="duration_days" value="<?php echo $currentWorkout['duration_days'] ?? 30; ?>" min="1">
                    </div>
                </div>
                
                <div class="form-group">
                    <label for="assigned_to">Assign to Member (Optional)</label>
                    <select id="assigned_to" name="assigned_to">
                        <option value="">Select a member...</option>
                        <?php foreach ($members as $member): ?>
                        <option value="<?php echo $member['user_id']; ?>" <?php echo ($currentWorkout && $currentWorkout['assigned_to'] == $member['user_id']) ? 'selected' : ''; ?>><?php echo htmlspecialchars($member['name']); ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                
                <div style="display: flex; gap: 10px;">
                    <button type="submit" class="btn btn-primary">
                        <i class="fas fa-save"></i> <?php echo $action === 'edit' ? 'Update Workout' : 'Create Workout'; ?>
                    </button>
                    <button type="button" class="btn btn-secondary" onclick="document.getElementById('workoutForm').style.display = 'none'; window.history.replaceState({}, document.title, window.location.pathname);">
                        <i class="fas fa-times"></i> Cancel
                    </button>
                </div>
            </form>
        </div>
        
        <!-- Workouts Grid -->
        <div style="display: grid; grid-template-columns: repeat(auto-fill, minmax(300px, 1fr)); gap: 20px;">
            <?php foreach ($workouts as $workout): 
                $exercises   = json_decode($workout['exercises'], true) ?? [];
                $total       = count($exercises);
                $doneList    = $logMap[$workout['id']] ?? null;
                $doneCount   = $doneList !== null ? count($doneList) : null;
                $pct         = ($total > 0 && $doneCount !== null) ? round($doneCount / $total * 100) : 0;
                $allDone     = $doneCount !== null && $doneCount === $total && $total > 0;
                $inProgress  = $doneCount !== null && $doneCount > 0 && !$allDone;
                $badgeColor  = $allDone ? '#00ff88' : ($inProgress ? '#ffb347' : '#556677');
                $badgeText   = $doneCount === null ? 'Not started today' : ($allDone ? 'All done today ✓' : "$doneCount / $total done today");
            ?>
            <div class="card" style="border-color: <?php echo $allDone ? '#00ff88' : ($inProgress ? 'rgba(255,179,71,0.5)' : '#00ccff'); ?>;">
                <div class="card-header" style="display:flex; justify-content:space-between; align-items:center;">
                    <h3 style="margin:0;"><?php echo htmlspecialchars($workout['title']); ?></h3>
                </div>
                <div class="card-body">
                    <p><strong>Exercises:</strong> <?php echo $total; ?></p>
                    <p style="color: #aaa; font-size: 12px;">
                        <?php echo implode(', ', array_slice($exercises, 0, 3)); ?>
                        <?php if ($total > 3) echo '...'; ?>
                    </p>
                    <?php if (!empty($workout['description'])): ?>
                    <p style="color: #aaa; font-size: 12px;"><?php echo htmlspecialchars($workout['description']); ?></p>
                    <?php endif; ?>
                    <?php if ($workout['member_name']): ?>
                    <p style="margin-bottom: 10px;"><strong>Assigned to:</strong> <?php echo htmlspecialchars($workout['member_name']); ?></p>
                    <!-- Today's completion status -->
                    <div style="margin-top:12px; padding:10px 12px; background:rgba(255,255,255,0.04); border-radius:8px; border:1px solid rgba(255,255,255,0.07);">
                        <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:<?php echo $doneCount !== null ? '7px' : '0'; ?>;">
                            <span style="font-size:11px; color:#8899aa; text-transform:uppercase; letter-spacing:0.5px;">Today's Progress</span>
                            <span style="font-size:12px; font-weight:600; color:<?php echo $badgeColor; ?>;"><?php echo $badgeText; ?></span>
                        </div>
                        <?php if ($doneCount !== null): ?>
                        <div style="height:5px; background:rgba(255,255,255,0.07); border-radius:99px; overflow:hidden;">
                            <div style="height:100%; width:<?php echo $pct; ?>%; border-radius:99px; background:<?php echo $allDone ? 'linear-gradient(90deg,#00ff88,#00ccff)' : 'linear-gradient(90deg,#ffb347,#ff8c00)'; ?>;"></div>
                        </div>
                        <?php endif; ?>
                    </div>
                    <?php else: ?>
                    <p style="color:#556677; font-size:12px; font-style:italic;">Unassigned</p>
                    <?php endif; ?>
                </div>
                <div class="card-footer">
                    <a href="?action=edit&id=<?php echo $workout['id']; ?>" class="btn btn-small btn-secondary">Edit</a>
                    <a href="?action=delete&id=<?php echo $workout['id']; ?>" class="btn btn-small btn-danger" data-confirm="Delete workout plan '<?php echo htmlspecialchars($workout['title'] ?? ''); ?>'? This cannot be undone.">Delete</a>
                </div>
            </div>
            <?php endforeach; ?>
        </div>
    </div>
</div>

<?php echo getFooter(); ?>
