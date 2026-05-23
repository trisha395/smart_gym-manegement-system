<?php
// Member - Diet Plans (supports multiple assigned plans with server-side meal tracking)

require_once '../includes/db.php';
require_once '../includes/auth.php';
require_once '../includes/header.php';

requireMember();

$base = rtrim(BASE_URL, '/');

// Fetch ALL diet plans assigned to this member (FK → users.id)
$diets = fetchAll("SELECT * FROM diet_plans WHERE assigned_to = ? ORDER BY id ASC", [$_SESSION['user_id']]);

// Fetch today's logs for all plans
$today  = date('Y-m-d');
$logMap = [];
if ($diets) {
    $logs = fetchAll(
        "SELECT diet_plan_id, completed_meals FROM diet_logs WHERE user_id = ? AND log_date = ?",
        [$_SESSION['user_id'], $today]
    );
    foreach ($logs as $log) {
        $logMap[$log['diet_plan_id']] = json_decode($log['completed_meals'], true) ?? [];
    }
}

echo getHeader('My Diet Plans', 'Follow your personalized nutrition guide');
?>

<style>
.diet-section { margin-bottom: 36px; }

.diet-hero {
    background: linear-gradient(135deg, rgba(0,204,255,0.10) 0%, rgba(0,255,136,0.06) 100%);
    border: 1px solid rgba(0,204,255,0.22);
    border-radius: 14px;
    padding: 22px 24px 18px;
    margin-bottom: 18px;
    position: relative;
    overflow: hidden;
}
.diet-hero::before {
    content:''; position:absolute; top:-40%; right:-5%;
    width:220px; height:220px;
    background:radial-gradient(circle, rgba(0,204,255,0.07) 0%, transparent 70%);
    pointer-events:none;
}
.diet-title  { font-size:1.35rem; font-weight:700; color:#00ccff; margin:0 0 4px; }
.calories-badge {
    display:inline-flex; align-items:center; gap:5px;
    background:rgba(0,255,136,0.12); border:1px solid rgba(0,255,136,0.25);
    border-radius:20px; padding:3px 10px; font-size:0.8rem; color:#00ff88;
    margin-bottom:14px;
}

.progress-label { display:flex; justify-content:space-between; align-items:center; margin-bottom:8px; }
.progress-label span { color:#aabbcc; font-size:0.82rem; }
.progress-label strong { color:#00ccff; font-size:1rem; }
.progress-track { height:8px; background:rgba(255,255,255,0.07); border-radius:99px; overflow:hidden; }
.progress-fill  {
    height:100%; border-radius:99px;
    background:linear-gradient(90deg,#00ccff,#00ff88);
    transition:width 0.45s cubic-bezier(.4,0,.2,1); min-width:2px;
}

.stats-bar { display:flex; gap:12px; margin-bottom:18px; }
.stat-pill {
    flex:1; background:rgba(255,255,255,0.04);
    border:1px solid rgba(255,255,255,0.08);
    border-radius:10px; padding:12px 10px; text-align:center;
}
.stat-pill.done-pill { border-color:rgba(0,204,255,0.3); background:rgba(0,204,255,0.05); }
.stat-pill-value { font-size:1.4rem; font-weight:700; color:#fff; line-height:1; margin-bottom:3px; }
.stat-pill.done-pill .stat-pill-value { color:#00ccff; }
.stat-pill-label { font-size:0.7rem; color:#8899aa; text-transform:uppercase; letter-spacing:0.5px; }

.meal-grid { display:flex; flex-direction:column; gap:10px; }
.meal-card {
    display:flex; align-items:center; gap:14px;
    padding:14px 18px;
    background:rgba(255,255,255,0.03);
    border:1.5px solid rgba(255,255,255,0.07);
    border-radius:10px;
    cursor:pointer; user-select:none;
    transition:all 0.22s ease;
}
.meal-card:hover { border-color:rgba(0,204,255,0.35); background:rgba(0,204,255,0.04); transform:translateX(3px); }
.meal-card.eaten { border-color:rgba(0,255,136,0.4); background:rgba(0,255,136,0.05); opacity:0.82; }
.meal-number {
    width:32px; height:32px; border-radius:50%; flex-shrink:0;
    background:rgba(0,204,255,0.14); border:1.5px solid rgba(0,204,255,0.3);
    display:flex; align-items:center; justify-content:center;
    font-weight:700; font-size:0.82rem; color:#00ccff; transition:all 0.22s;
}
.meal-card.eaten .meal-number { background:rgba(0,255,136,0.18); border-color:#00ff88; color:#00ff88; }
.meal-name { flex:1; font-size:0.95rem; color:#dde8f0; font-weight:500; }
.meal-card.eaten .meal-name { color:#8899aa; text-decoration:line-through; text-decoration-color:rgba(0,204,255,0.4); }
.meal-btn {
    padding:7px 15px; border-radius:7px; border:none;
    font-size:0.8rem; font-weight:600; cursor:pointer; transition:all 0.2s; white-space:nowrap;
}
.meal-btn-had  { background:rgba(0,204,255,0.14); color:#00ccff; border:1px solid rgba(0,204,255,0.28); }
.meal-btn-had:hover  { background:rgba(0,204,255,0.26); }
.meal-btn-undo { background:rgba(0,255,136,0.14); color:#00ff88; border:1px solid rgba(0,255,136,0.3); }
.meal-btn-undo:hover { background:rgba(0,255,136,0.26); }

.all-done-banner {
    display:none; text-align:center; padding:18px;
    background:linear-gradient(135deg,rgba(0,204,255,0.1),rgba(0,255,136,0.07));
    border:1px solid rgba(0,204,255,0.28); border-radius:12px; margin-top:16px;
}
.all-done-banner.show { display:block; animation:fadeUp 0.35s ease; }
@keyframes fadeUp { from{opacity:0;transform:translateY(8px)} to{opacity:1;transform:translateY(0)} }
.pop { animation:popAnim 0.32s cubic-bezier(.36,.07,.19,.97); }
@keyframes popAnim { 0%{transform:scale(1)} 40%{transform:scale(1.1)} 100%{transform:scale(1)} }
.plan-divider { border:none; border-top:1px solid rgba(255,255,255,0.06); margin:28px 0; }

@media (max-width: 480px) {
    .stats-bar { gap: 8px; }
    .stat-pill { padding: 10px 4px; }
    .stat-pill-value { font-size: 1.15rem; }
    .diet-hero { padding: 16px 14px; }
    .meal-card { flex-wrap: wrap; padding: 14px 12px; }
    .meal-name { font-size: 0.9rem; }
    .meal-btn { width: 100%; padding: 12px; margin-top: 6px; font-size: 0.85rem; text-align: center; justify-content: center; }
}
</style>

<div class="card">
    <div class="card-header">
        <h2><i class="fas fa-apple-alt"></i> My Diet Plans</h2>
    </div>
    <div class="card-body">

    <?php if ($diets): ?>

        <?php foreach ($diets as $di => $diet):
            $meals     = json_decode($diet['meals'], true) ?? [];
            $total     = count($meals);
            $todayLog  = $logMap[$diet['id']] ?? [];
            $doneCount = count($todayLog);
            $pct       = $total > 0 ? round($doneCount / $total * 100) : 0;
            $pid       = $diet['id'];
        ?>

        <?php if ($di > 0): ?><hr class="plan-divider"><?php endif; ?>

        <div class="diet-section" id="diet-section-<?php echo $pid; ?>">

            <!-- Hero -->
            <div class="diet-hero">
                <div class="diet-title"><?php echo htmlspecialchars($diet['title']); ?></div>
                <?php if ($diet['calories']): ?>
                <div class="calories-badge"><i class="fas fa-fire"></i> <?php echo $diet['calories']; ?> cal/day</div>
                <?php endif; ?>
                <div>
                    <div class="progress-label">
                        <span>Today's Progress</span>
                        <strong id="progressText-<?php echo $pid; ?>"><?php echo $doneCount; ?> / <?php echo $total; ?> meals</strong>
                    </div>
                    <div class="progress-track">
                        <div class="progress-fill" id="progressFill-<?php echo $pid; ?>" style="width:<?php echo $pct; ?>%"></div>
                    </div>
                </div>
            </div>

            <!-- Stats -->
            <div class="stats-bar">
                <div class="stat-pill">
                    <div class="stat-pill-value"><?php echo $total; ?></div>
                    <div class="stat-pill-label">Total Meals</div>
                </div>
                <div class="stat-pill done-pill">
                    <div class="stat-pill-value" id="doneCount-<?php echo $pid; ?>"><?php echo $doneCount; ?></div>
                    <div class="stat-pill-label">Had Today</div>
                </div>
                <div class="stat-pill">
                    <div class="stat-pill-value" id="remainCount-<?php echo $pid; ?>"><?php echo $total - $doneCount; ?></div>
                    <div class="stat-pill-label">Remaining</div>
                </div>
            </div>

            <!-- Meal list -->
            <div class="meal-grid">
            <?php foreach ($meals as $index => $meal):
                $isEaten = in_array($index, $todayLog);
            ?>
                <div class="meal-card <?php echo $isEaten ? 'eaten' : ''; ?>"
                     id="meal-<?php echo $pid; ?>-<?php echo $index; ?>"
                     onclick="toggleMeal(<?php echo $pid; ?>, <?php echo $index; ?>, <?php echo $total; ?>)">
                    <div class="meal-number"><?php echo $isEaten ? '✓' : ($index + 1); ?></div>
                    <div class="meal-name"><?php echo htmlspecialchars($meal); ?></div>
                    <button class="meal-btn <?php echo $isEaten ? 'meal-btn-undo' : 'meal-btn-had'; ?>"
                            id="mbtn-<?php echo $pid; ?>-<?php echo $index; ?>"
                            onclick="event.stopPropagation(); toggleMeal(<?php echo $pid; ?>, <?php echo $index; ?>, <?php echo $total; ?>)">
                        <?php echo $isEaten ? '↩ Undo' : '🍽 Had This'; ?>
                    </button>
                </div>
            <?php endforeach; ?>
            </div>

            <!-- All done banner -->
            <div class="all-done-banner <?php echo ($doneCount === $total && $total > 0) ? 'show' : ''; ?>"
                 id="allDone-<?php echo $pid; ?>">
                <div style="font-size:2rem; margin-bottom:8px;">🥗</div>
                <div style="font-size:1.1rem; font-weight:700; color:#00ccff; margin-bottom:4px;">All meals done!</div>
                <div style="color:#8899aa; font-size:0.85rem;">Great nutrition today. Your trainer can see your progress.</div>
            </div>

        </div>

        <?php endforeach; ?>

    <?php else: ?>
        <div style="text-align:center; padding:60px 20px; color:#8899aa;">
            <i class="fas fa-apple-alt" style="font-size:52px; margin-bottom:18px; opacity:0.25;"></i>
            <p style="font-size:1.05rem; margin-bottom:8px;">No diet plan assigned yet</p>
            <p style="font-size:0.85rem;">Your trainer will assign a diet plan soon.</p>
        </div>
    <?php endif; ?>

    </div>
</div>

<script>
const dietState = {
<?php foreach ($diets as $diet):
    $todayLog = $logMap[$diet['id']] ?? [];
?>
    <?php echo $diet['id']; ?>: <?php echo json_encode(array_values($todayLog)); ?>,
<?php endforeach; ?>
};

async function toggleMeal(planId, index, total) {
    const isEaten  = dietState[planId].includes(index);
    const newState = !isEaten;

    applyMealState(planId, index, newState, total);

    try {
        const res = await fetch('<?php echo $base; ?>/api/diet-log.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({ plan_id: planId, meal_index: index, done: newState })
        });
        const data = await res.json();
        if (data.success) {
            dietState[planId] = data.completed;
            updateDietCounters(planId, total);
        } else {
            applyMealState(planId, index, isEaten, total);
        }
    } catch(e) {
        applyMealState(planId, index, isEaten, total);
    }
}

function applyMealState(planId, index, eaten, total) {
    const card = document.getElementById(`meal-${planId}-${index}`);
    const btn  = document.getElementById(`mbtn-${planId}-${index}`);
    const num  = card.querySelector('.meal-number');

    if (eaten) {
        card.classList.add('eaten', 'pop');
        setTimeout(() => card.classList.remove('pop'), 350);
        btn.className  = 'meal-btn meal-btn-undo';
        btn.textContent = '↩ Undo';
        num.textContent = '✓';
        if (!dietState[planId].includes(index)) dietState[planId].push(index);
    } else {
        card.classList.remove('eaten');
        btn.className  = 'meal-btn meal-btn-had';
        btn.textContent = '🍽 Had This';
        num.textContent = index + 1;
        dietState[planId] = dietState[planId].filter(i => i !== index);
    }
    updateDietCounters(planId, total);
}

function updateDietCounters(planId, total) {
    const done = dietState[planId].length;
    const rem  = total - done;
    const pct  = total > 0 ? Math.round(done / total * 100) : 0;

    document.getElementById(`doneCount-${planId}`).textContent   = done;
    document.getElementById(`remainCount-${planId}`).textContent = rem;
    document.getElementById(`progressText-${planId}`).textContent = `${done} / ${total} meals`;
    document.getElementById(`progressFill-${planId}`).style.width = pct + '%';

    const banner = document.getElementById(`allDone-${planId}`);
    if (done === total && total > 0) banner.classList.add('show');
    else banner.classList.remove('show');
}
</script>

<?php echo getFooter(); ?>
