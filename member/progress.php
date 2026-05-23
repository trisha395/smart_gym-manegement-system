<?php
// Member - Progress Tracker

require_once '../includes/db.php';
require_once '../includes/auth.php';
require_once '../includes/header.php';

requireMember();

$message = '';
$userId = $_SESSION['user_id'];
$memberIdResult = fetchOne("SELECT id FROM members WHERE user_id = ?", [$userId]);
$memberId = $memberIdResult ? $memberIdResult['id'] : 0;

// Load height: prioritise DB, fallback to session, then default 170
$memberFromDb  = fetchOne("SELECT height FROM members WHERE user_id = ?", [$userId]);
$memberHeight  = ($memberFromDb && !empty($memberFromDb['height']))
    ? floatval($memberFromDb['height'])
    : floatval($_SESSION['member_height'] ?? 170);
$_SESSION['member_height'] = $memberHeight; // keep session in sync

// Handle Height Update
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'update_height') {
    $height = floatval($_POST['height'] ?? 0);
    
    if ($height > 0 && $height < 300) {
        $_SESSION['member_height'] = $height;
        $memberHeight = $height;
        // Persist to DB — only if the column exists (graceful fallback)
        execute("UPDATE members SET height = ? WHERE user_id = ?", [$height, $userId]);
        $message = showSuccess('Height updated successfully! (' . $height . ' cm)');
    } else {
        $message = showError('Please enter a valid height (1-300 cm)!');
    }
}

// Handle Add Progress
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'add_progress') {
    $weight = floatval($_POST['weight'] ?? 0);
    $notes = trim($_POST['notes'] ?? '');
    
    if ($weight > 0) {
        // Calculate BMI using member's height
        $bmi = number_format($weight / (($memberHeight/100) ** 2), 2);
        
        $query = "INSERT INTO progress (member_id, weight, bmi, notes, date) VALUES (?, ?, ?, ?, DATE(NOW()))";
        execute($query, [$userId, $weight, $bmi, $notes]);
        $message = showSuccess('Progress recorded successfully! BMI: ' . $bmi);
    } else {
        $message = showError('Please enter a valid weight!');
    }
}

// Get all progress records
$progressRecords = fetchAll("SELECT * FROM progress WHERE member_id = ? ORDER BY date DESC", [$userId]);

// Calculate progress statistics
$latestRecord = fetchOne("SELECT * FROM progress WHERE member_id = ? ORDER BY date DESC LIMIT 1", [$userId]);
$oldestRecord = fetchOne("SELECT * FROM progress WHERE member_id = ? ORDER BY date ASC LIMIT 1", [$userId]);

$weightChange = null;
$bmiChange = null;
if ($latestRecord && $oldestRecord) {
    $weightChange = $latestRecord['weight'] - $oldestRecord['weight'];
    $bmiChange = $latestRecord['bmi'] - $oldestRecord['bmi'];
}

// Get data for chart
$chartData = fetchAll("SELECT date, weight, bmi FROM progress WHERE member_id = ? ORDER BY date", [$userId]);

echo getHeader('Progress Tracker', 'Monitor your fitness transformation');
?>

<div class="card">
    <div class="card-header">
        <h2><i class="fas fa-chart-bar"></i> Track Your Progress</h2>
    </div>
    <div class="card-body">
        <?php if ($message) echo $message; ?>
        
        <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(300px, 1fr)); gap: 20px; margin-bottom: 30px;">
            <?php if ($latestRecord): ?>
            <div class="card" style="border-left: 4px solid #00ff88;">
                <div class="card-body" style="padding: 20px;">
                    <p style="color: #888; font-size: 12px; margin: 0 0 5px 0;">Current Weight</p>
                    <h3 style="color: #00ff88; margin: 0;"><?php echo $latestRecord['weight']; ?> kg</h3>
                </div>
            </div>
            
            <div class="card" style="border-left: 4px solid #00ccff;">
                <div class="card-body" style="padding: 20px;">
                    <p style="color: #888; font-size: 12px; margin: 0 0 5px 0;">Current BMI</p>
                    <h3 style="color: #00ccff; margin: 0;"><?php echo $latestRecord['bmi']; ?></h3>
                </div>
            </div>
            
            <?php if ($weightChange !== null): ?>
            <div class="card" style="border-left: 4px solid <?php echo $weightChange >= 0 ? '#ffa502' : '#2ed573'; ?>;">
                <div class="card-body" style="padding: 20px;">
                    <p style="color: #888; font-size: 12px; margin: 0 0 5px 0;">Weight Change</p>
                    <h3 style="color: <?php echo $weightChange >= 0 ? '#ffa502' : '#2ed573'; ?>; margin: 0;">
                        <?php echo ($weightChange >= 0 ? '+' : '') . number_format($weightChange, 2); ?> kg
                    </h3>
                </div>
            </div>
            
            <div class="card" style="border-left: 4px solid <?php echo $bmiChange >= 0 ? '#ff4757' : '#2ed573'; ?>;">
                <div class="card-body" style="padding: 20px;">
                    <p style="color: #888; font-size: 12px; margin: 0 0 5px 0;">BMI Change</p>
                    <h3 style="color: <?php echo $bmiChange >= 0 ? '#ff4757' : '#2ed573'; ?>; margin: 0;">
                        <?php echo ($bmiChange >= 0 ? '+' : '') . number_format($bmiChange, 2); ?>
                    </h3>
                </div>
            </div>
            <?php endif; ?>
            <?php endif; ?>
        </div>
        
        <form method="POST" style="background: rgba(0, 204, 255, 0.05); padding: 20px; border-radius: 8px; border: 1px solid rgba(0, 204, 255, 0.2); margin-bottom: 30px;">
            <h3 style="color: #00ccff; margin-top: 0;">Your Height (for BMI Calculation)</h3>
            <input type="hidden" name="action" value="update_height">
            
            <div class="form-row">
                <div class="form-group" style="flex: 0 0 200px;">
                    <label for="height">Height (cm)</label>
                    <input type="number" id="height" name="height" step="0.5" min="100" max="250" value="<?php echo htmlspecialchars($memberHeight); ?>" required placeholder="e.g., 175">
                </div>
                <div style="display: flex; align-items: flex-end;">
                    <button type="submit" class="btn btn-secondary">
                        <i class="fas fa-edit"></i> Update Height
                    </button>
                </div>
            </div>
        </form>
        
        <form method="POST" style="background: rgba(0, 255, 136, 0.05); padding: 20px; border-radius: 8px; border: 1px solid rgba(0, 255, 136, 0.2); margin-bottom: 30px;">
            <h3 style="color: #00ff88; margin-top: 0;">Record New Progress</h3>
            <input type="hidden" name="action" value="add_progress">
            
            <div class="form-row">
                <div class="form-group">
                    <label for="weight">Weight (kg) *</label>
                    <input type="number" id="weight" name="weight" step="0.1" min="30" max="300" required placeholder="e.g., 75.5">
                </div>
                <div class="form-group">
                    <label for="notes">Notes</label>
                    <input type="text" id="notes" name="notes" placeholder="How do you feel? Any comments?">
                </div>
            </div>
            
            <button type="submit" class="btn btn-primary">
                <i class="fas fa-save"></i> Save Progress
            </button>
        </form>
        
        <?php if (!empty($chartData)): ?>
        <div style="margin-bottom: 30px;">
            <div class="chart-container">
                <canvas id="progressChart"></canvas>
            </div>
        </div>
        <?php endif; ?>
    </div>
</div>

<div class="card">
    <div class="card-header">
        <h2><i class="fas fa-list"></i> Progress History</h2>
    </div>
    <div class="card-body">
        <?php if (empty($progressRecords)): ?>
        <p style="text-align: center; color: #888; padding: 40px;">
            No progress records yet. Start recording your weight to track your journey!
        </p>
        <?php else: ?>
        <div class="table-responsive">
            <table>
                <thead>
                    <tr>
                        <th>Date</th>
                        <th>Weight (kg)</th>
                        <th>BMI</th>
                        <th>BMI Status</th>
                        <th>Notes</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($progressRecords as $record): 
                        $bmiStatus = $record['bmi'] < 18.5 ? 'Underweight' : ($record['bmi'] >= 18.5 && $record['bmi'] < 25 ? 'Normal' : ($record['bmi'] >= 25 && $record['bmi'] < 30 ? 'Overweight' : 'Obese'));
                        $bmiClass = $bmiStatus === 'Normal' ? 'badge-success' : ($bmiStatus === 'Overweight' ? 'badge-warning' : ($bmiStatus === 'Underweight' ? 'badge-info' : 'badge-danger'));
                    ?>
                    <tr>
                        <td><?php echo date('d-m-Y', strtotime($record['date'])); ?></td>
                        <td><?php echo $record['weight']; ?></td>
                        <td><?php echo $record['bmi']; ?></td>
                        <td><span class="badge <?php echo $bmiClass; ?>"><?php echo $bmiStatus; ?></span></td>
                        <td><?php echo $record['notes'] ? htmlspecialchars($record['notes']) : '-'; ?></td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <?php endif; ?>
    </div>
</div>

<?php if (!empty($chartData)): ?>
<script>
const ctx = document.getElementById('progressChart').getContext('2d');
new Chart(ctx, {
    type: 'line',
    data: {
        labels: <?php echo json_encode(array_column($chartData, 'date')); ?>,
        datasets: [
            {
                label: 'Weight (kg)',
                data: <?php echo json_encode(array_column($chartData, 'weight')); ?>,
                borderColor: '#00ff88',
                backgroundColor: 'rgba(0, 255, 136, 0.1)',
                borderWidth: 3,
                fill: true,
                tension: 0.4,
                yAxisID: 'y'
            },
            {
                label: 'BMI',
                data: <?php echo json_encode(array_column($chartData, 'bmi')); ?>,
                borderColor: '#00ccff',
                backgroundColor: 'rgba(0, 204, 255, 0.1)',
                borderWidth: 3,
                fill: false,
                tension: 0.4,
                yAxisID: 'y1'
            }
        ]
    },
    options: {
        responsive: true,
        maintainAspectRatio: false,
        interaction: { mode: 'index', intersect: false },
        plugins: {
            legend: { labels: { color: document.documentElement.classList.contains('light-theme') ? '#334155' : '#e0e0e0' } }
        },
        scales: {
            y: {
                type: 'linear',
                display: true,
                position: 'left',
                ticks: { 
                    color: document.documentElement.classList.contains('light-theme') ? '#334155' : '#e0e0e0',
                    padding: 10
                },
                grid: { 
                    color: document.documentElement.classList.contains('light-theme') ? 'rgba(0, 0, 0, 0.05)' : 'rgba(0, 255, 136, 0.1)' 
                },
                grace: '10%'
            },
            y1: {
                type: 'linear',
                display: true,
                position: 'right',
                ticks: { 
                    color: document.documentElement.classList.contains('light-theme') ? '#334155' : '#e0e0e0',
                    padding: 10
                },
                grid: { drawOnChartArea: false }
            },
            x: {
                ticks: { 
                    color: document.documentElement.classList.contains('light-theme') ? '#334155' : '#e0e0e0',
                    padding: 10
                },
                grid: { 
                    color: document.documentElement.classList.contains('light-theme') ? 'rgba(0, 0, 0, 0.05)' : 'rgba(0, 255, 136, 0.1)' 
                }
            }
        }
    }
});
</script>
<?php endif; ?>

<?php echo getFooter(); ?>
