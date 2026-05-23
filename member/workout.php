<?php
// Member - Workout Tracker (supports multiple assigned plans)

require_once '../includes/db.php';
require_once '../includes/auth.php';
require_once '../includes/header.php';

requireMember();

$base = rtrim(BASE_URL, '/');

// Fetch ALL workout plans assigned to this member (FK → users.id)
$workouts = fetchAll("SELECT * FROM workout_plans WHERE assigned_to = ? ORDER BY id ASC", [$_SESSION['user_id']]);

// Fetch today's logs for all plans in one query
$today   = date('Y-m-d');
$logMap  = [];
if ($workouts) {
    $planIds = implode(',', array_column($workouts, 'id'));
    if ($planIds) {
        $logs = fetchAll(
            "SELECT workout_plan_id, completed_exercises FROM workout_logs WHERE user_id = ? AND log_date = ?",
            [$_SESSION['user_id'], $today]
        );
        foreach ($logs as $log) {
            $logMap[$log['workout_plan_id']] = json_decode($log['completed_exercises'], true) ?? [];
        }
    }
}

echo getHeader('My Workouts', 'Track your assigned workout routines');
?>

<style>
/* ---- Workout plan section ---- */
.workout-section { margin-bottom: 36px; }

.workout-hero {
    background: linear-gradient(135deg, rgba(0,255,136,0.10) 0%, rgba(0,204,255,0.06) 100%);
    border: 1px solid rgba(0,255,136,0.22);
    border-radius: 14px;
    padding: 22px 24px 18px;
    margin-bottom: 18px;
    position: relative;
    overflow: hidden;
}
.workout-hero::before {
    content:'';
    position:absolute; top:-40%; right:-5%;
    width:220px; height:220px;
    background:radial-gradient(circle,rgba(0,255,136,0.07) 0%,transparent 70%);
    pointer-events:none;
}
.workout-title { font-size:1.35rem; font-weight:700; color:#00ff88; margin:0 0 4px; }
.workout-desc  { color:#8899aa; font-size:0.88rem; margin:0 0 16px; }

.progress-label {
    display:flex; justify-content:space-between; align-items:center; margin-bottom:8px;
}
.progress-label span { color:#aabbcc; font-size:0.82rem; }
.progress-label strong { color:#00ff88; font-size:1rem; }
.progress-track  { height:8px; background:rgba(255,255,255,0.07); border-radius:99px; overflow:hidden; }
.progress-fill   {
    height:100%; border-radius:99px;
    background:linear-gradient(90deg,#00ff88,#00ccff);
    transition:width 0.45s cubic-bezier(.4,0,.2,1); min-width:2px;
}

/* ---- Stats row ---- */
.stats-bar { display:flex; gap:12px; margin-bottom:18px; }
.stat-pill {
    flex:1; background:rgba(255,255,255,0.04);
    border:1px solid rgba(255,255,255,0.08);
    border-radius:10px; padding:12px 10px; text-align:center;
    transition:border-color 0.2s;
}
.stat-pill.done-pill { border-color:rgba(0,255,136,0.3); background:rgba(0,255,136,0.05); }
.stat-pill-value { font-size:1.4rem; font-weight:700; color:#fff; line-height:1; margin-bottom:3px; }
.stat-pill.done-pill .stat-pill-value { color:#00ff88; }
.stat-pill-label { font-size:0.7rem; color:#8899aa; text-transform:uppercase; letter-spacing:0.5px; }

/* ---- Exercise cards ---- */
.exercise-grid { display:flex; flex-direction:column; gap:10px; }
.ex-card {
    display:flex; align-items:center; gap:14px;
    padding:14px 18px;
    background:rgba(255,255,255,0.03);
    border:1.5px solid rgba(255,255,255,0.07);
    border-radius:10px;
    cursor:pointer; user-select:none;
    transition:all 0.22s ease;
}
.ex-card:hover { border-color:rgba(0,204,255,0.35); background:rgba(0,204,255,0.04); transform:translateX(3px); }
.ex-card.completed { border-color:rgba(0,255,136,0.4); background:rgba(0,255,136,0.05); opacity:0.82; }
.ex-number {
    width:32px; height:32px; border-radius:50%; flex-shrink:0;
    background:rgba(0,204,255,0.14); border:1.5px solid rgba(0,204,255,0.3);
    display:flex; align-items:center; justify-content:center;
    font-weight:700; font-size:0.82rem; color:#00ccff;
    transition:all 0.22s;
}
.ex-card.completed .ex-number { background:rgba(0,255,136,0.18); border-color:#00ff88; color:#00ff88; }
.ex-name { flex:1; font-size:0.95rem; color:#dde8f0; font-weight:500; transition:color 0.2s; }
.ex-card.completed .ex-name { color:#8899aa; text-decoration:line-through; text-decoration-color:rgba(0,255,136,0.4); }
.ex-btn {
    padding:7px 15px; border-radius:7px; border:none;
    font-size:0.8rem; font-weight:600; cursor:pointer; transition:all 0.2s;
    white-space:nowrap;
}
.ex-btn-mark { background:rgba(0,204,255,0.14); color:#00ccff; border:1px solid rgba(0,204,255,0.28); }
.ex-btn-mark:hover { background:rgba(0,204,255,0.26); }
.ex-btn-undo { background:rgba(0,255,136,0.14); color:#00ff88; border:1px solid rgba(0,255,136,0.3); }
.ex-btn-undo:hover { background:rgba(0,255,136,0.26); }

/* ---- All done banner ---- */
.all-done-banner {
    display:none; text-align:center; padding:18px;
    background:linear-gradient(135deg,rgba(0,255,136,0.1),rgba(0,204,255,0.07));
    border:1px solid rgba(0,255,136,0.28); border-radius:12px; margin-top:16px;
}
.all-done-banner.show { display:block; animation:fadeUp 0.35s ease; }
@keyframes fadeUp { from{opacity:0;transform:translateY(8px)} to{opacity:1;transform:translateY(0)} }
.pop { animation:popAnim 0.32s cubic-bezier(.36,.07,.19,.97); }
@keyframes popAnim { 0%{transform:scale(1)} 40%{transform:scale(1.1)} 100%{transform:scale(1)} }

/* ---- Divider between plans ---- */
.plan-divider { border:none; border-top:1px solid rgba(255,255,255,0.06); margin:28px 0; }

@media (max-width: 480px) {
    .stats-bar { gap: 8px; }
    .stat-pill { padding: 10px 4px; }
    .stat-pill-value { font-size: 1.15rem; }
    .workout-hero { padding: 16px 14px; }
    .ex-card { flex-wrap: wrap; padding: 14px 12px; }
    .ex-name { font-size: 0.9rem; }
    .ex-btn { width: 100%; padding: 12px; margin-top: 6px; font-size: 0.85rem; text-align: center; justify-content: center; }
}
</style>

<div class="card">
    <div class="card-header">
        <h2><i class="fas fa-dumbbell"></i> My Workout Plans</h2>
    </div>
    <div class="card-body">

    <?php if ($workouts): ?>

        <?php foreach ($workouts as $wi => $workout):
            $exercises = json_decode($workout['exercises'], true) ?? [];
            $total     = count($exercises);
            $todayLog  = $logMap[$workout['id']] ?? [];
            $doneCount = count($todayLog);
            $pct       = $total > 0 ? round($doneCount / $total * 100) : 0;
            $pid       = $workout['id'];
        ?>

        <?php if ($wi > 0): ?><hr class="plan-divider"><?php endif; ?>

        <div class="workout-section" id="plan-section-<?php echo $pid; ?>">

            <!-- Hero -->
            <div class="workout-hero">
                <div class="workout-title"><?php echo htmlspecialchars($workout['title']); ?></div>
                <?php if (!empty($workout['description'])): ?>
                <div class="workout-desc"><?php echo htmlspecialchars($workout['description']); ?></div>
                <?php endif; ?>
                <div>
                    <div class="progress-label">
                        <span>Today's Progress</span>
                        <strong id="progressText-<?php echo $pid; ?>"><?php echo $doneCount; ?> / <?php echo $total; ?> done</strong>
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
                    <div class="stat-pill-label">Total</div>
                </div>
                <div class="stat-pill done-pill">
                    <div class="stat-pill-value" id="doneCount-<?php echo $pid; ?>"><?php echo $doneCount; ?></div>
                    <div class="stat-pill-label">Done Today</div>
                </div>
                <div class="stat-pill">
                    <div class="stat-pill-value" id="remainCount-<?php echo $pid; ?>"><?php echo $total - $doneCount; ?></div>
                    <div class="stat-pill-label">Remaining</div>
                </div>
            </div>

            <!-- Exercise list -->
            <div class="exercise-grid">
            <?php foreach ($exercises as $index => $exercise):
                $isDone = in_array($index, $todayLog);
            ?>
                <div class="ex-card <?php echo $isDone ? 'completed' : ''; ?>"
                     id="ex-<?php echo $pid; ?>-<?php echo $index; ?>"
                     onclick="toggleEx(<?php echo $pid; ?>, <?php echo $index; ?>, <?php echo $total; ?>)">
                    <div class="ex-number"><?php echo $isDone ? '✓' : ($index + 1); ?></div>
                    <div class="ex-name"><?php echo htmlspecialchars($exercise); ?></div>
                    <button class="ex-btn <?php echo $isDone ? 'ex-btn-undo' : 'ex-btn-mark'; ?>"
                            id="btn-<?php echo $pid; ?>-<?php echo $index; ?>"
                            onclick="event.stopPropagation(); toggleEx(<?php echo $pid; ?>, <?php echo $index; ?>, <?php echo $total; ?>)">
                        <?php echo $isDone ? '↩ Undo' : '✓ Mark Done'; ?>
                    </button>
                </div>
            <?php endforeach; ?>
            </div>

            <!-- All done banner -->
            <div class="all-done-banner <?php echo ($doneCount === $total && $total > 0) ? 'show' : ''; ?>"
                 id="allDone-<?php echo $pid; ?>">
                <div style="font-size:2rem; margin-bottom:8px;">🎉</div>
                <div style="font-size:1.1rem; font-weight:700; color:#00ff88; margin-bottom:4px;">All done!</div>
                <div style="color:#8899aa; font-size:0.85rem;">Your trainer can see your progress.</div>
            </div>

        </div><!-- /plan-section -->

        <?php endforeach; ?>

    <?php else: ?>
        <div style="text-align:center; padding:60px 20px; color:#8899aa;">
            <i class="fas fa-dumbbell" style="font-size:52px; margin-bottom:18px; opacity:0.25;"></i>
            <p style="font-size:1.05rem; margin-bottom:8px;">No workout assigned yet</p>
            <p style="font-size:0.85rem;">Your trainer will assign a workout plan soon.</p>
        </div>
    <?php endif; ?>

    </div>
</div>

<script>
// Per-plan completion state — keyed by planId
const state = {
<?php foreach ($workouts as $workout):
    $todayLog = $logMap[$workout['id']] ?? [];
?>
    <?php echo $workout['id']; ?>: <?php echo json_encode(array_values($todayLog)); ?>,
<?php endforeach; ?>
};

async function toggleEx(planId, index, total) {
    const isDone   = state[planId].includes(index);
    const newState = !isDone;

    // Optimistic UI
    applyState(planId, index, newState, total);

    try {
        const res = await fetch('<?php echo $base; ?>/api/workout-log.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({ plan_id: planId, exercise_index: index, done: newState })
        });
        const data = await res.json();
        if (data.success) {
            state[planId] = data.completed;
            updateCounters(planId, total);
        } else {
            // Revert
            applyState(planId, index, isDone, total);
        }
    } catch(e) {
        applyState(planId, index, isDone, total);
    }
}

function applyState(planId, index, done, total) {
    const card = document.getElementById(`ex-${planId}-${index}`);
    const btn  = document.getElementById(`btn-${planId}-${index}`);
    const num  = card.querySelector('.ex-number');

    if (done) {
        card.classList.add('completed', 'pop');
        setTimeout(() => card.classList.remove('pop'), 350);
        btn.className  = 'ex-btn ex-btn-undo';
        btn.textContent = '↩ Undo';
        num.textContent = '✓';
        if (!state[planId].includes(index)) state[planId].push(index);
    } else {
        card.classList.remove('completed');
        btn.className  = 'ex-btn ex-btn-mark';
        btn.textContent = '✓ Mark Done';
        num.textContent = index + 1;
        state[planId] = state[planId].filter(i => i !== index);
    }
    updateCounters(planId, total);
}

function updateCounters(planId, total) {
    const done = state[planId].length;
    const rem  = total - done;
    const pct  = total > 0 ? Math.round(done / total * 100) : 0;

    document.getElementById(`doneCount-${planId}`).textContent   = done;
    document.getElementById(`remainCount-${planId}`).textContent = rem;
    document.getElementById(`progressText-${planId}`).textContent = `${done} / ${total} done`;
    document.getElementById(`progressFill-${planId}`).style.width = pct + '%';

    const banner = document.getElementById(`allDone-${planId}`);
    if (done === total && total > 0) banner.classList.add('show');
    else banner.classList.remove('show');
}
</script>

<?php echo getFooter(); ?>
