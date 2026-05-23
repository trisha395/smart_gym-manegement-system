<?php
// Admin - Diet Plans Management

require_once '../includes/db.php';
require_once '../includes/auth.php';

requireAdmin();

$message = '';
$action = $_GET['action'] ?? '';
$dietId = $_GET['id'] ?? '';

// Handle Delete Diet — must happen before header.php outputs HTML
if ($_SERVER['REQUEST_METHOD'] === 'GET' && $action === 'delete' && $dietId) {
    $dietId = intval($dietId);
    $rows = execute("DELETE FROM diet_plans WHERE id = ?", [$dietId]);
    if ($rows > 0) {
        logActivity($_SESSION['user_id'], 'Delete Diet Plan', "Diet ID: $dietId");
        header('Location: diets.php?deleted=1');
    } else {
        header('Location: diets.php?error=delete');
    }
    exit;
}

require_once '../includes/header.php';

// Flash messages from redirect
if (isset($_GET['deleted'])) $message = showSuccess('Diet plan deleted successfully!');
if (isset($_GET['error']) && $_GET['error'] === 'delete') $message = showError('Failed to delete diet plan.');

// Get current diet for editing
$currentDiet = null;
if ($action === 'edit' && $dietId) {
    $dietId = intval($dietId);
    $currentDiet = fetchOne("SELECT * FROM diet_plans WHERE id = ?", [$dietId]);
}

// Handle Add/Edit Diet
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $title = trim($_POST['title'] ?? '');
    $description = trim($_POST['description'] ?? '');
    $meals = trim($_POST['meals'] ?? '');
    $calories = intval($_POST['calories'] ?? 2000);
    $assignedTo = !empty($_POST['assigned_to']) ? intval($_POST['assigned_to']) : null;
    $dietIdPost = !empty($_POST['diet_id']) ? intval($_POST['diet_id']) : 0;
    
    if (empty($title) || empty($meals)) {
        $message = showError('Title and meals are required!');
    } else {
        $mealsJson = json_encode(array_filter(array_map('trim', explode("\n", $meals))));
        
        if ($dietIdPost > 0) {
            // Update existing diet (live DB has no description column)
            $query = "UPDATE diet_plans SET title = ?, meals = ?, calories = ?, assigned_to = ? WHERE id = ?";
            $rows = execute($query, [$title, $mealsJson, $calories, $assignedTo, $dietIdPost]);
            if ($rows !== false && $rows >= 0) {
                $message = showSuccess('Diet plan updated!');
                logActivity($_SESSION['user_id'], 'Update Diet Plan', "Updated: $title");
                $action = '';
                $currentDiet = null;
            } else {
                $message = showError('Failed to update diet plan. Please try again.');
            }
        } else {
            // Insert new diet (live DB: assigned_to → users.id, no description column)
            $query = "INSERT INTO diet_plans (title, meals, calories, assigned_to, created_by) VALUES (?, ?, ?, ?, ?)";
            $rows = execute($query, [$title, $mealsJson, $calories, $assignedTo, $_SESSION['user_id']]);
            if ($rows > 0) {
                $message = showSuccess('Diet plan created!');
                logActivity($_SESSION['user_id'], 'Create Diet Plan', "Created: $title");
            } else {
                $message = showError('Failed to save diet plan. Check if the selected member is valid.');
            }
        }
    }
}

// diet_plans.assigned_to FK → users(id) confirmed from live DB
$diets   = fetchAll("SELECT d.*, u.name as member_name FROM diet_plans d LEFT JOIN users u ON d.assigned_to = u.id ORDER BY d.id DESC");
$members = fetchAll("SELECT m.id as member_id, u.id as user_id, u.name FROM members m JOIN users u ON m.user_id = u.id WHERE m.status = 'Active'");

// Fetch today's meal completion logs
$today   = date('Y-m-d');
$dlogs   = fetchAll("SELECT diet_plan_id, completed_meals FROM diet_logs WHERE log_date = ?", [$today]);
$dLogMap = [];
foreach ($dlogs as $dl) {
    $dLogMap[$dl['diet_plan_id']] = json_decode($dl['completed_meals'], true) ?? [];
}

echo getHeader('Manage Diet Plans');
?>

<div class="card">
    <div class="card-header">
        <h2><i class="fas fa-apple-alt"></i> Diet Plans</h2>
    </div>
    <div class="card-body">
        <?php if ($message) echo $message; ?>
        
        <button class="btn btn-primary mb-20" onclick="document.getElementById('dietForm').style.display = document.getElementById('dietForm').style.display === 'none' ? 'block' : 'none';">
            <i class="fas fa-plus"></i> <?php echo $action === 'edit' ? 'Back to List' : 'Create Diet Plan'; ?>
        </button>
        
        <!-- Add Diet Form -->
        <div id="dietForm" style="display: <?php echo $action === 'edit' ? 'block' : 'none'; ?>; margin-bottom: 30px; padding: 20px; border: 2px solid #00ff88; border-radius: 8px;">
            <h3 style="color: #00ff88; margin-bottom: 20px;"><?php echo $action === 'edit' ? 'Edit Diet Plan' : 'Create New Diet Plan'; ?></h3>
            
            <form method="POST">
                <?php if ($currentDiet): ?>
                <input type="hidden" name="diet_id" value="<?php echo $currentDiet['id']; ?>">
                <?php endif; ?>
                
                <div class="form-group">
                    <label for="title">Diet Plan Name *</label>
                    <input type="text" id="title" name="title" placeholder="e.g., High Protein Diet" value="<?php echo htmlspecialchars($currentDiet['title'] ?? ''); ?>" required>
                </div>
                
                <div class="form-group">
                    <label for="description">Description</label>
                    <textarea id="description" name="description" placeholder="Describe the diet..."><?php echo htmlspecialchars($currentDiet['description'] ?? ''); ?></textarea>
                </div>
                
                <div class="form-group">
                    <label for="meals">Meals (one per line) *</label>
                    <textarea id="meals" name="meals" placeholder="Breakfast: Eggs, Oats&#10;Lunch: Chicken, Rice&#10;Dinner: Fish, Vegetables" required><?php 
                        if ($currentDiet) {
                            $meals = json_decode($currentDiet['meals'], true) ?? [];
                            echo htmlspecialchars(implode("\n", $meals));
                        }
                    ?></textarea>
                </div>
                
                <div class="form-row">
                    <div class="form-group">
                        <label for="calories">Daily Calories</label>
                        <input type="number" id="calories" name="calories" value="<?php echo $currentDiet['calories'] ?? 2000; ?>" min="1000" max="5000">
                    </div>
                    <div class="form-group">
                        <label for="assigned_to">Assign to Member (Optional)</label>
                        <select id="assigned_to" name="assigned_to">
                            <option value="">Select a member...</option>
                            <?php foreach ($members as $member): ?>
                            <option value="<?php echo $member['user_id']; ?>" <?php echo ($currentDiet && $currentDiet['assigned_to'] == $member['user_id']) ? 'selected' : ''; ?>><?php echo htmlspecialchars($member['name']); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>
                
                <div style="display: flex; gap: 10px;">
                    <button type="submit" class="btn btn-primary">
                        <i class="fas fa-save"></i> <?php echo $action === 'edit' ? 'Update Diet Plan' : 'Create Diet Plan'; ?>
                    </button>
                    <button type="button" class="btn btn-secondary" onclick="document.getElementById('dietForm').style.display = 'none'; window.history.replaceState({}, document.title, window.location.pathname);">
                        <i class="fas fa-times"></i> Cancel
                    </button>
                </div>
            </form>
        </div>
        
        <!-- Diets Grid -->
        <div style="display: grid; grid-template-columns: repeat(auto-fill, minmax(300px, 1fr)); gap: 20px;">
            <?php foreach ($diets as $diet):
                $meals     = json_decode($diet['meals'], true) ?? [];
                $total     = count($meals);
                $doneList  = $dLogMap[$diet['id']] ?? null;
                $doneCount = $doneList !== null ? count($doneList) : null;
                $pct       = ($total > 0 && $doneCount !== null) ? round($doneCount / $total * 100) : 0;
                $allDone   = $doneCount !== null && $doneCount === $total && $total > 0;
                $inProg    = $doneCount !== null && $doneCount > 0 && !$allDone;
                $badgeClr  = $allDone ? '#00ff88' : ($inProg ? '#ffb347' : '#556677');
                $badgeTxt  = $doneCount === null ? 'Not started today' : ($allDone ? 'All meals done ✓' : "$doneCount / $total meals today");
            ?>
            <div class="card" style="border-color: <?php echo $allDone ? '#00ff88' : ($inProg ? 'rgba(255,179,71,0.5)' : '#00ccff'); ?>;">
                <div class="card-header">
                    <h3><?php echo htmlspecialchars($diet['title']); ?></h3>
                </div>
                <div class="card-body">
                    <p><strong>Calories:</strong> <?php echo $diet['calories']; ?> cal/day</p>
                    <p><strong>Meals:</strong> <?php echo $total; ?></p>
                    <p style="color: #aaa; font-size: 12px;">
                        <?php echo htmlspecialchars(implode(', ', array_slice($meals, 0, 2))); ?>
                        <?php if ($total > 2) echo '...'; ?>
                    </p>
                    <?php if ($diet['member_name']): ?>
                    <p style="margin-bottom:10px;"><strong>Assigned to:</strong> <?php echo htmlspecialchars($diet['member_name']); ?></p>
                    <!-- Today's meal completion status -->
                    <div style="padding:10px 12px; background:rgba(255,255,255,0.04); border-radius:8px; border:1px solid rgba(255,255,255,0.07);">
                        <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:<?php echo $doneCount !== null ? '7px' : '0'; ?>;">
                            <span style="font-size:11px; color:#8899aa; text-transform:uppercase; letter-spacing:0.5px;">Today's Meals</span>
                            <span style="font-size:12px; font-weight:600; color:<?php echo $badgeClr; ?>;"><?php echo $badgeTxt; ?></span>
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
                    <a href="?action=edit&id=<?php echo $diet['id']; ?>" class="btn btn-small btn-secondary">Edit</a>
                    <a href="?action=delete&id=<?php echo $diet['id']; ?>" class="btn btn-small btn-danger" data-confirm="Delete diet plan '<?php echo htmlspecialchars($diet['title'] ?? ''); ?>'? This cannot be undone.">Delete</a>
                </div>
            </div>
            <?php endforeach; ?>
        </div>
    </div>
</div>

<?php echo getFooter(); ?>
