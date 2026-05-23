<?php
// Admin Dashboard
// Shows statistics and overview

require_once '../includes/db.php';
require_once '../includes/auth.php';
require_once '../includes/header.php';

requireAdmin();

$base = rtrim(BASE_URL, '/');

// Get statistics
$r1 = fetchOne("SELECT COUNT(*) as count FROM members");
$totalMembers = $r1 ? $r1['count'] : 0;

$r2 = fetchOne("SELECT COUNT(*) as count FROM members WHERE status = 'Active' AND expiry_date >= DATE(NOW())");
$activeMembers = $r2 ? $r2['count'] : 0;

$r3 = fetchOne("SELECT COUNT(*) as count FROM members WHERE expiry_date < DATE(NOW())");
$expiredMembers = $r3 ? $r3['count'] : 0;

$r4 = fetchOne("SELECT COALESCE(SUM(amount), 0) as total FROM payments WHERE MONTH(payment_date) = MONTH(NOW()) AND YEAR(payment_date) = YEAR(NOW())");
$monthlyRevenue = $r4 ? $r4['total'] : 0;

$r5 = fetchOne("SELECT COUNT(*) as count FROM attendance WHERE check_in_date = CURDATE()");
$todayAttendance = $r5 ? $r5['count'] : 0;

// Get recent members
$recentMembers = fetchAll("SELECT m.id, u.name, u.email, m.membership_type, m.status, m.start_date as created_at FROM members m JOIN users u ON m.user_id = u.id ORDER BY m.id DESC LIMIT 5");

// Get payment statistics
$r6 = fetchOne("SELECT COUNT(*) as count FROM payments WHERE MONTH(payment_date) = MONTH(NOW()) AND status = 'Paid'");
$paidThisMonth = $r6 ? $r6['count'] : 0;

$r7 = fetchOne("SELECT COUNT(*) as count FROM payments WHERE status = 'Pending'");
$pendingPayments = $r7 ? $r7['count'] : 0;

// Get payment status linked to membership expiration
// payments.member_id FK → users.id (NOT members.id)
$r8 = fetchOne("SELECT COUNT(*) as count FROM payments p JOIN users u ON p.member_id = u.id JOIN members m ON m.user_id = u.id WHERE p.status = 'Paid' AND m.expiry_date >= DATE(NOW())");
$paidActiveMemberships = $r8 ? $r8['count'] : 0;

$r9 = fetchOne("SELECT COUNT(*) as count FROM payments p JOIN users u ON p.member_id = u.id JOIN members m ON m.user_id = u.id WHERE p.status = 'Pending' AND m.expiry_date >= DATE(NOW())");
$pendingActiveMemberships = $r9 ? $r9['count'] : 0;

$r10 = fetchOne("SELECT COUNT(*) as count FROM payments p JOIN users u ON p.member_id = u.id JOIN members m ON m.user_id = u.id WHERE p.status = 'Overdue' AND m.expiry_date >= DATE(NOW())");
$overdueActiveMemberships = $r10 ? $r10['count'] : 0;

// Get members expiring soon (within 30 days) with payment status
// payments.member_id FK → users.id, so join on u.id
$expiringMemberships = fetchAll("SELECT m.id, u.name, m.expiry_date, m.membership_type, p.status as payment_status 
                                 FROM members m 
                                 JOIN users u ON m.user_id = u.id 
                                 LEFT JOIN payments p ON u.id = p.member_id 
                                 WHERE m.expiry_date >= DATE(NOW()) AND m.expiry_date <= DATE_ADD(NOW(), INTERVAL 30 DAY) 
                                 ORDER BY m.expiry_date ASC");

// Attendance this week
$attendanceThisWeek = fetchAll("SELECT check_in_date as date, COUNT(*) as count FROM attendance WHERE check_in_date >= DATE_SUB(CURDATE(), INTERVAL 7 DAY) GROUP BY check_in_date ORDER BY check_in_date DESC");

echo getHeader('Admin Dashboard', 'Overview of your gym');
?>

<div class="stats-grid">
    <div class="stat-card" data-stat="total_members">
        <div class="stat-card-header">
            <div class="stat-icon-wrap primary"><i class="fas fa-users"></i></div>
        </div>
        <div class="stat-label">Total Members</div>
        <div class="stat-value"><?php echo $totalMembers; ?></div>
    </div>
    <div class="stat-card" data-stat="active_members">
        <div class="stat-card-header">
            <div class="stat-icon-wrap primary"><i class="fas fa-check-circle"></i></div>
        </div>
        <div class="stat-label">Active Members</div>
        <div class="stat-value"><?php echo $activeMembers; ?></div>
        <div class="stat-change positive">Updated today</div>
    </div>
    <div class="stat-card" data-stat="expired_members">
        <div class="stat-card-header">
            <div class="stat-icon-wrap danger"><i class="fas fa-exclamation-circle"></i></div>
        </div>
        <div class="stat-label">Expired Memberships</div>
        <div class="stat-value"><?php echo $expiredMembers; ?></div>
    </div>
    <div class="stat-card" data-stat="monthly_revenue">
        <div class="stat-card-header">
            <div class="stat-icon-wrap accent"><i class="fas fa-credit-card"></i></div>
        </div>
        <div class="stat-label">Monthly Revenue</div>
        <div class="stat-value">₹<?php echo number_format($monthlyRevenue, 0); ?></div>
    </div>
    <div class="stat-card" data-stat="today_attendance">
        <div class="stat-card-header">
            <div class="stat-icon-wrap accent"><i class="fas fa-calendar-check"></i></div>
        </div>
        <div class="stat-label">Today's Attendance</div>
        <div class="stat-value"><?php echo $todayAttendance; ?></div>
    </div>
    <div class="stat-card" data-stat="pending_payments">
        <div class="stat-card-header">
            <div class="stat-icon-wrap warning"><i class="fas fa-hourglass-end"></i></div>
        </div>
        <div class="stat-label">Pending Payments</div>
        <div class="stat-value"><?php echo $pendingPayments; ?></div>
    </div>
</div>

<div class="quick-actions-grid">
    <a href="<?php echo $base; ?>/admin/manage_members.php" class="quick-action-card">
        <div class="qa-icon" style="background:var(--success-soft);color:var(--success);"><i class="fas fa-users"></i></div>
        <div class="qa-label">Manage Members</div>
    </a>
    <a href="<?php echo $base; ?>/admin/workouts.php" class="quick-action-card">
        <div class="qa-icon" style="background:var(--accent-soft);color:var(--accent);"><i class="fas fa-dumbbell"></i></div>
        <div class="qa-label">Manage Workouts</div>
    </a>
    <a href="<?php echo $base; ?>/admin/diets.php" class="quick-action-card">
        <div class="qa-icon" style="background:var(--warning-soft);color:var(--warning);"><i class="fas fa-apple-alt"></i></div>
        <div class="qa-label">Manage Diets</div>
    </a>
    <a href="<?php echo $base; ?>/admin/payments.php" class="quick-action-card">
        <div class="qa-icon" style="background:rgba(236,72,153,0.12);color:#ec4899;"><i class="fas fa-money-bill"></i></div>
        <div class="qa-label">Manage Payments</div>
    </a>
    <a href="<?php echo $base; ?>/admin/expired-members.php" class="quick-action-card">
        <div class="qa-icon" style="background:var(--danger-soft);color:var(--danger);"><i class="fas fa-exclamation-circle"></i></div>
        <div class="qa-label">Expired Members</div>
    </a>
</div>


<div class="dashboard-row">
    <div class="card">
        <div class="card-header">
            <h2><i class="fas fa-calendar-alt"></i> Attendance This Week</h2>
        </div>
        <div class="card-body">
            <div class="chart-container">
                <canvas id="attendanceChart"></canvas>
            </div>
        </div>
    </div>

    <div class="card">
        <div class="card-header">
            <h2><i class="fas fa-users-check"></i> Currently Active in Gym</h2>
            <span style="font-size: 12px; color: #00ff88; font-weight: bold;"><i class="fas fa-circle" style="animation: pulse 1s infinite;"></i> Live</span>
        </div>
        <div class="card-body">
            <div id="activeAttendanceContainer">
                <div style="text-align: center; padding: 20px; color: #888;">
                    <i class="fas fa-spinner fa-spin"></i> Loading active members...
                </div>
            </div>
        </div>
    </div>
</div>

<!-- Payment Status Connected to Expiration -->
<div class="dashboard-row">
    <div class="card">
        <div class="card-header">
            <h2><i class="fas fa-credit-card"></i> Payment Status by Membership Expiration</h2>
        </div>
        <div class="card-body">
            <div style="display: grid; grid-template-columns: repeat(3, 1fr); gap: 15px;">
                <div id="paidActiveCard" style="background: linear-gradient(135deg, #2ed573 0%, #1a9d3a 100%); padding: 15px; border-radius: 8px; text-align: center;">
                    <div class="payment-stat-value" style="font-size: 24px; font-weight: bold; color: white;"><?php echo $paidActiveMemberships; ?></div>
                    <div style="font-size: 12px; color: rgba(255,255,255,0.8); margin-top: 5px;">Paid (Active Members)</div>
                </div>
                <div id="pendingActiveCard" style="background: linear-gradient(135deg, #ffa502 0%, #ff7b00 100%); padding: 15px; border-radius: 8px; text-align: center;">
                    <div class="payment-stat-value" style="font-size: 24px; font-weight: bold; color: white;"><?php echo $pendingActiveMemberships; ?></div>
                    <div style="font-size: 12px; color: rgba(255,255,255,0.8); margin-top: 5px;">Pending (Active Members)</div>
                </div>
                <div id="overdueActiveCard" style="background: linear-gradient(135deg, #ff4757 0%, #cc0000 100%); padding: 15px; border-radius: 8px; text-align: center;">
                    <div class="payment-stat-value" style="font-size: 24px; font-weight: bold; color: white;"><?php echo $overdueActiveMemberships; ?></div>
                    <div style="font-size: 12px; color: rgba(255,255,255,0.8); margin-top: 5px;">Overdue (Active Members)</div>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- Memberships Expiring Soon with Payment Status -->
<div class="card">
    <div class="card-header">
        <h2><i class="fas fa-hourglass-end"></i> Memberships Expiring Soon (30 days) - Payment Status</h2>
        <a href="<?php echo $base; ?>/admin/payments.php" class="btn btn-small btn-primary">View All Payments</a>
    </div>
    <div class="card-body">
        <?php if ($expiringMemberships): ?>
            <div class="table-responsive">
                <table>
                    <thead>
                        <tr>
                            <th>Member Name</th>
                            <th>Membership Type</th>
                            <th>Expiry Date</th>
                            <th>Payment Status</th>
                            <th>Days Left</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php
                        $today = date('Y-m-d');
                        foreach ($expiringMemberships as $membership):
                            $expiryDate = $membership['expiry_date'];
                            $daysLeft = (strtotime($expiryDate) - strtotime($today)) / (60 * 60 * 24);
                            $paymentStatus = $membership['payment_status'] ?? 'No Payment';
                            $statusColor = $paymentStatus === 'Paid' ? '#2ed573' : ($paymentStatus === 'Pending' ? '#ffa502' : '#ff4757');
                        ?>
                            <tr>
                                <td><?php echo htmlspecialchars($membership['name']); ?></td>
                                <td>
                                    <span class="badge badge-info">
                                        <?php echo htmlspecialchars($membership['membership_type'] ?? '-'); ?>
                                    </span>
                                </td>
                                <td><?php echo date('d M Y', strtotime($expiryDate)); ?></td>
                                <td>
                                    <span style="color: <?php echo $statusColor; ?>; font-weight: bold;">● <?php echo $paymentStatus; ?></span>
                                </td>
                                <td>
                                    <span style="background: rgba(0,255,136,0.2); padding: 5px 10px; border-radius: 4px;">
                                        <?php echo ceil($daysLeft); ?> days
                                    </span>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php else: ?>
            <p style="color: #90caf9; text-align: center; padding: 20px;">No memberships expiring in the next 30 days.</p>
        <?php endif; ?>
    </div>
</div>

<div class="card">
    <div class="card-header">
        <h2><i class="fas fa-credit-card"></i> Recent Payments</h2>
        <a href="<?php echo $base; ?>/admin/payments.php" class="btn btn-small btn-primary">View All</a>
    </div>
    <div class="card-body">
        <div class="table-responsive">
            <table>
                <thead>
                    <tr>
                        <th>Member Name</th>
                        <th>Amount</th>
                        <th>Membership Type</th>
                        <th>Status</th>
                        <th>Payment Date</th>
                    </tr>
                </thead>
                <tbody id="recentPaymentsTable">
                    <!-- Will be populated by JavaScript -->
                </tbody>
            </table>
        </div>
    </div>
</div>

<div class="card">
    <div class="card-header">
        <h2><i class="fas fa-list"></i> Recent Members</h2>
        <a href="<?php echo $base; ?>/admin/manage_members.php" class="btn btn-small btn-primary">View All</a>
    </div>
    <div class="card-body">
        <div class="table-responsive">
            <table>
                <thead>
                    <tr>
                        <th>Name</th>
                        <th>Email</th>
                        <th>Membership Type</th>
                        <th>Status</th>
                        <th>Joined</th>
                        <th>Action</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($recentMembers as $member): ?>
                        <tr>
                            <td><?php echo htmlspecialchars($member['name']); ?></td>
                            <td><?php echo htmlspecialchars($member['email']); ?></td>
                            <td>
                                <span class="badge badge-info">
                                    <?php echo htmlspecialchars($member['membership_type'] ?? '-'); ?>
                                </span>
                            </td>
                            <td>
                                <?php
                                $statusClass = ($member['status'] ?? '') === 'Active' ? 'badge-success' : 'badge-danger';
                                ?>
                                <span class="badge <?php echo $statusClass; ?>">
                                    <?php echo htmlspecialchars($member['status'] ?? '-'); ?>
                                </span>
                            </td>
                            <td class="col-joined"><?php echo !empty($member['created_at']) ? '<span class="date-value">' . date('d M Y', strtotime($member['created_at'])) . '</span>' : '-'; ?></td>
                            <td>
                                <a href="<?php echo $base; ?>/admin/manage_members.php?view=<?php echo (int)($member['id'] ?? 0); ?>" class="btn btn-small btn-secondary">View</a>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<script>
    // Attendance Chart
    const attendanceCtx = document.getElementById('attendanceChart').getContext('2d');
    new Chart(attendanceCtx, {
        type: 'bar',
        data: {
            labels: <?php echo json_encode(array_reverse(array_column($attendanceThisWeek, 'date'))); ?>,
            datasets: [{
                label: 'Daily Attendance',
                data: <?php echo json_encode(array_reverse(array_column($attendanceThisWeek, 'count'))); ?>,
                backgroundColor: 'rgba(0, 255, 136, 0.3)',
                borderColor: '#00ff88',
                borderWidth: 2,
                borderRadius: 5,
                fill: true,
                tension: 0.4
            }]
        },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            plugins: {
                legend: {
                    labels: {
                        color: '#e0e0e0'
                    }
                }
            },
            scales: {
                y: {
                    ticks: {
                        color: '#e0e0e0'
                    },
                    grid: {
                        color: 'rgba(0, 255, 136, 0.1)'
                    }
                },
                x: {
                    ticks: {
                        color: '#e0e0e0'
                    },
                    grid: {
                        color: 'rgba(0, 255, 136, 0.1)'
                    }
                }
            }
        }
    });

    // Member Status Chart (only if canvas exists)
    const statusEl = document.getElementById('memberStatusChart');
    if (statusEl) {
        const statusCtx = statusEl.getContext('2d');
        new Chart(statusCtx, {
            type: 'doughnut',
            data: {
                labels: ['Active', 'Inactive', 'Expired'],
                datasets: [{
                    data: [<?php echo "$activeMembers, " . ($totalMembers - $activeMembers - $expiredMembers) . ", $expiredMembers"; ?>],
                    backgroundColor: ['#2ed573', '#ffa502', '#ff4757'],
                    borderColor: '#1a1a1a',
                    borderWidth: 2
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                plugins: {
                    legend: {
                        labels: {
                            color: '#e0e0e0'
                        }
                    }
                }
            }
        });
    }

    // Sync payment status with membership expiration (called every 5 seconds)
    function syncPaymentStatus() {
        fetch('<?php echo $base; ?>/api/update-payment-status.php?action=sync_memberships')
            .then(response => response.json())
            .catch(err => {
                /* silent heartbeat failure */ });
    }

    // Real-time Dashboard Updates
    function updateDashboardData() {
        // First, sync payment status with membership status
        syncPaymentStatus();

        fetch('<?php echo $base; ?>/api/admin-stats.php')
            .then(response => response.json())
            .then(data => {
                if (data.success) {
                    const stats = data.data;

                    // Update stat cards
                    document.querySelectorAll('[data-stat="pending_payments"]').forEach(el => {
                        const valueEl = el.querySelector('.stat-value');
                        if (valueEl) {
                            valueEl.textContent = stats.pending_payments;
                        }
                    });

                    document.querySelectorAll('[data-stat="total_members"]').forEach(el => {
                        const valueEl = el.querySelector('.stat-value');
                        if (valueEl) {
                            valueEl.textContent = stats.total_members;
                        }
                    });

                    document.querySelectorAll('[data-stat="active_members"]').forEach(el => {
                        const valueEl = el.querySelector('.stat-value');
                        if (valueEl) {
                            valueEl.textContent = stats.active_members;
                        }
                    });

                    document.querySelectorAll('[data-stat="expired_members"]').forEach(el => {
                        const valueEl = el.querySelector('.stat-value');
                        if (valueEl) {
                            valueEl.textContent = stats.expired_members;
                        }
                    });

                    document.querySelectorAll('[data-stat="monthly_revenue"]').forEach(el => {
                        const valueEl = el.querySelector('.stat-value');
                        if (valueEl) {
                            valueEl.textContent = '₹' + stats.monthly_revenue.toLocaleString();
                        }
                    });

                    document.querySelectorAll('[data-stat="today_attendance"]').forEach(el => {
                        const valueEl = el.querySelector('.stat-value');
                        if (valueEl) {
                            valueEl.textContent = stats.today_attendance;
                        }
                    });

                    // Update payment status cards
                    const paidCardEl = document.getElementById('paidActiveCard');
                    if (paidCardEl) {
                        paidCardEl.querySelector('.payment-stat-value').textContent = stats.paid_active_memberships;
                    }

                    const pendingCardEl = document.getElementById('pendingActiveCard');
                    if (pendingCardEl) {
                        pendingCardEl.querySelector('.payment-stat-value').textContent = stats.pending_active_memberships;
                    }

                    const overdueCardEl = document.getElementById('overdueActiveCard');
                    if (overdueCardEl) {
                        overdueCardEl.querySelector('.payment-stat-value').textContent = stats.overdue_active_memberships;
                    }

                    // Update Recent Payments Table
                    updateRecentPaymentsTable(stats.recent_payments);

                    // Update Expiring Memberships Table
                    updateExpiringMembershipsTable(stats.expiring_memberships);
                }
            })
            .catch(error => console.error('Error fetching dashboard data:', error));
    }

    function updateRecentPaymentsTable(payments) {
        const tableBody = document.getElementById('recentPaymentsTable');
        if (!tableBody) return;

        if (!payments || payments.length === 0) {
            tableBody.innerHTML = '<tr><td colspan="6" style="text-align: center; color: #90caf9; padding: 20px;">No recent payments</td></tr>';
            return;
        }

        let html = '';
        payments.forEach(payment => {
            let statusColor = '#fff';
            let statusText = 'Unknown';

            if (payment.status === 'Paid') {
                statusColor = '#2ed573';
                statusText = '✓ Paid';
            } else if (payment.status === 'Pending') {
                statusColor = '#ffa502';
                statusText = '⏳ Pending';
            } else if (payment.status === 'Overdue') {
                statusColor = '#ff4757';
                statusText = '⚠ Overdue';
            }

            const paymentDate = payment.payment_date ? new Date(payment.payment_date).toLocaleDateString() : '-';

            html += `
            <tr>
                <td>${escapeHtml(payment.name)}</td>
                <td><strong>₹${payment.amount}</strong></td>
                <td><span class="badge badge-info">${escapeHtml(payment.membership_type)}</span></td>
                <td><span style="color: ${statusColor}; font-weight: bold;">● ${statusText}</span></td>
                <td>${paymentDate}</td>
            </tr>
        `;
        });

        tableBody.innerHTML = html;
    }

    function updateExpiringMembershipsTable(memberships) {
        // Find the expiring memberships table by looking for the h2 that contains "Memberships Expiring Soon"
        const allCards = document.querySelectorAll('.card');
        let expiringTable = null;

        for (let card of allCards) {
            const header = card.querySelector('.card-header h2');
            if (header && header.textContent.includes('Memberships Expiring')) {
                expiringTable = card.querySelector('table');
                break;
            }
        }

        if (!expiringTable) return;

        const tableBody = expiringTable.querySelector('tbody');
        if (!tableBody) return;

        if (!memberships || memberships.length === 0) {
            tableBody.innerHTML = '<tr><td colspan="5" style="text-align: center; color: #90caf9; padding: 20px;">No memberships expiring in the next 30 days.</td></tr>';
            return;
        }

        let html = '';
        const today = new Date();

        memberships.forEach(membership => {
            const expiryDate = new Date(membership.expiry_date);
            const daysLeft = Math.ceil((expiryDate - today) / (1000 * 60 * 60 * 24));

            let statusColor = '#fff';
            let statusText = 'No Payment';

            if (membership.payment_status === 'Paid') {
                statusColor = '#2ed573';
                statusText = '✓ Paid';
            } else if (membership.payment_status === 'Pending') {
                statusColor = '#ffa502';
                statusText = '⏳ Pending';
            } else if (membership.payment_status === 'Overdue') {
                statusColor = '#ff4757';
                statusText = '⚠ Overdue';
            }

            html += `
            <tr>
                <td>${escapeHtml(membership.name)}</td>
                <td><span class="badge badge-info">${escapeHtml(membership.membership_type)}</span></td>
                <td>${new Date(membership.expiry_date).toLocaleDateString()}</td>
                <td><span style="color: ${statusColor}; font-weight: bold;">● ${statusText}</span></td>
                <td><span style="background: rgba(0,255,136,0.2); padding: 5px 10px; border-radius: 4px;">${daysLeft} days</span></td>
            </tr>
        `;
        });

        tableBody.innerHTML = html;
    }

    function escapeHtml(text) {
        const map = {
            '&': '&amp;',
            '<': '&lt;',
            '>': '&gt;',
            '"': '&quot;',
            "'": '&#039;'
        };
        return text.replace(/[&<>"']/g, m => map[m]);
    }

    // Load currently active members (checked in but not checked out)
    function loadActiveAttendance() {
        fetch('<?php echo $base; ?>/api/attendance.php?action=get_today_attendance')
            .then(response => response.json())
            .then(data => {
                const container = document.getElementById('activeAttendanceContainer');
                if (!container) return;

                if (!data.success) {
                    container.innerHTML = '<div style="text-align: center; color: #888; padding: 20px;">Unable to load active members</div>';
                    return;
                }

                const activeMembers = data.records.filter(r => r.status === 'ongoing');

                if (activeMembers.length === 0) {
                    container.innerHTML = '<div style="text-align: center; color: #888; padding: 20px;"><i class="fas fa-inbox"></i> No one currently in gym</div>';
                    return;
                }

                let html = '<div class="table-responsive"><table style="width: 100%; border-collapse: collapse;"><thead><tr style="border-bottom: 2px solid rgba(0,255,136,0.2);"><th style="text-align: left; padding: 10px;">Member Name</th><th style="text-align: left; padding: 10px;">Check-in Time</th><th style="text-align: left; padding: 10px;">Duration</th></tr></thead><tbody>';

                activeMembers.forEach(member => {
                    // check_in_time is a TIME string (e.g. "14:30:00") — combine with today's date
                    const todayStr = new Date().toISOString().split('T')[0];
                    const checkinTime = new Date(todayStr + 'T' + member.check_in_time);
                    const now = new Date();
                    const durationMs = now - checkinTime;
                    const durationMins = Math.max(0, Math.floor(durationMs / 60000));
                    const hours = Math.floor(durationMins / 60);
                    const mins = durationMins % 60;

                    const durationStr = hours > 0 ? `${hours}h ${mins}m` : `${mins}m`;
                    const timeStr = checkinTime instanceof Date && !isNaN(checkinTime) ?
                        checkinTime.toLocaleTimeString('en-US', {
                            hour: '2-digit',
                            minute: '2-digit',
                            hour12: true
                        }) :
                        member.check_in_time;

                    html += `<tr style="border-bottom: 1px solid rgba(0,255,136,0.1);"><td style="padding: 10px;"><i class="fas fa-user-circle" style="color: #00ff88; margin-right: 8px;"></i>${escapeHtml(member.name)}</td><td style="padding: 10px;">${timeStr}</td><td style="padding: 10px;"><span style="background: rgba(0,255,136,0.2); padding: 4px 8px; border-radius: 4px; font-size: 12px;">${durationStr}</span></td></tr>`;
                });

                html += '</tbody></table></div>';
                container.innerHTML = html;
            })
            .catch(error => {
                console.error('Error loading active attendance:', error);
                const container = document.getElementById('activeAttendanceContainer');
                if (container) {
                    container.innerHTML = '<div style="text-align: center; color: #888; padding: 20px;">Error loading active members</div>';
                }
            });
    }

    // Initialize real-time dashboard updates (refresh every 5 seconds for real-time feel)
    document.addEventListener('DOMContentLoaded', function() {
        // Initial load
        updateDashboardData();
        loadActiveAttendance();

        // Refresh every 5 seconds
        setInterval(() => {
            updateDashboardData();
            loadActiveAttendance();
        }, 5000);

        // Also refresh on visibility change (when user tabs back to this window)
        document.addEventListener('visibilitychange', function() {
            if (!document.hidden) {
                updateDashboardData();
                loadActiveAttendance();
            }
        });
    });
</script>

<?php echo getFooter(); ?>