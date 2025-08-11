<?php
/**
 * File: /badz-tedz-payroll/dashboard/admin/index.php
 * Admin Dashboard Main Page
 * Badz/Tedz Payroll System - Phase 1
 */

require_once '../../config/database.php';
require_once '../../includes/classes/Auth.php';

// Initialize authentication
$auth = new Auth();

// Require admin role
$auth->requireRole('admin');

// Get current user
$currentUser = $auth->getCurrentUser();

// Get database instance
$db = Database::getInstance();

// Get base URL
function getBaseUrl() {
    $protocol = isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on' ? 'https' : 'http';
    $host = $_SERVER['HTTP_HOST'];
    $script = $_SERVER['SCRIPT_NAME'];
    $baseUrl = $protocol . '://' . $host . dirname(dirname(dirname($script)));
    return rtrim($baseUrl, '/');
}

$baseUrl = getBaseUrl();

// Get dashboard statistics
try {
    // User statistics
    $userStats = $db->fetchAll("
        SELECT 
            r.role_name,
            COUNT(*) as count,
            SUM(CASE WHEN u.is_active = TRUE THEN 1 ELSE 0 END) as active_count
        FROM users u 
        JOIN roles r ON u.role_id = r.role_id 
        GROUP BY r.role_name, r.role_id
        ORDER BY r.role_id
    ");
    
    // Payment method statistics
    $paymentStats = $db->fetchAll("
        SELECT 
            payment_method,
            COUNT(*) as count
        FROM users u
        JOIN roles r ON u.role_id = r.role_id
        WHERE r.role_name = 'employee' AND u.is_active = TRUE
        GROUP BY payment_method
    ");
    
    // Recent activity
    $recentActivity = $db->fetchAll("
        SELECT 
            sl.action_type,
            sl.description,
            sl.timestamp,
            u.full_name,
            u.username
        FROM system_logs sl
        LEFT JOIN users u ON sl.user_id = u.user_id
        ORDER BY sl.timestamp DESC
        LIMIT 10
    ");
    
    // Branch statistics
    $branchStats = $db->fetchAll("
        SELECT 
            b.branch_name,
            b.is_house_branch,
            COUNT(uba.user_id) as assigned_users
        FROM branches b
        LEFT JOIN user_branch_assignments uba ON b.branch_id = uba.branch_id AND uba.is_active = TRUE
        WHERE b.is_active = TRUE
        GROUP BY b.branch_id, b.branch_name, b.is_house_branch
        ORDER BY b.is_house_branch DESC, b.branch_name
    ");
    
    // System health check
    $systemHealth = [
        'database' => true,
        'uploads_writable' => is_writable('../../uploads'),
        'logs_writable' => is_writable('../../logs'),
        'total_users' => array_sum(array_column($userStats, 'count')),
        'active_sessions' => $db->fetchOne("SELECT COUNT(*) as count FROM user_sessions WHERE is_active = TRUE AND expires_at > NOW()")['count']
    ];
    
} catch (Exception $e) {
    $error_message = "Error loading dashboard data: " . $e->getMessage();
    error_log($error_message);
}

// Handle session messages
$success_message = $_SESSION['success_message'] ?? '';
$error_message = $_SESSION['error_message'] ?? '';
unset($_SESSION['success_message'], $_SESSION['error_message']);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Admin Dashboard - Badz/Tedz Payroll System</title>
    <link rel="stylesheet" href="<?php echo $baseUrl; ?>/assets/css/dashboard.css">
    <meta http-equiv="X-Content-Type-Options" content="nosniff">
    <meta http-equiv="X-Frame-Options" content="DENY">
    <meta http-equiv="X-XSS-Protection" content="1; mode=block">
</head>
<body>
    <div class="dashboard-container">
        <!-- Sidebar Navigation -->
        <nav class="sidebar">
            <div class="sidebar-header">
                <h2>Admin Panel</h2>
                <p>Badz/Tedz Payroll</p>
            </div>
            
            <div class="user-info">
                <div class="user-avatar">
                    <?php echo strtoupper(substr($currentUser['full_name'], 0, 2)); ?>
                </div>
                <div class="user-details">
                    <span class="user-name"><?php echo htmlspecialchars($currentUser['full_name']); ?></span>
                    <span class="user-role">Administrator</span>
                </div>
            </div>
            
            <ul class="nav-menu">
                <li class="nav-item active">
                    <a href="<?php echo $baseUrl; ?>/dashboard/admin/" class="nav-link">
                        <span class="nav-icon">📊</span>
                        Dashboard
                    </a>
                </li>
                <li class="nav-item">
                    <a href="<?php echo $baseUrl; ?>/dashboard/admin/users/" class="nav-link">
                        <span class="nav-icon">👥</span>
                        User Management
                    </a>
                </li>
                <li class="nav-item">
                    <a href="<?php echo $baseUrl; ?>/dashboard/admin/branches/" class="nav-link">
                        <span class="nav-icon">🏢</span>
                        Branch Management
                    </a>
                </li>
                <li class="nav-item">
                    <a href="<?php echo $baseUrl; ?>/dashboard/admin/payroll/" class="nav-link">
                        <span class="nav-icon">💰</span>
                        Payroll Processing
                        <span class="nav-badge">Soon</span>
                    </a>
                </li>
                <li class="nav-item">
                    <a href="<?php echo $baseUrl; ?>/dashboard/admin/reports/" class="nav-link">
                        <span class="nav-icon">📈</span>
                        Reports & Analytics
                    </a>
                </li>
                <li class="nav-item">
                    <a href="<?php echo $baseUrl; ?>/dashboard/admin/settings/" class="nav-link">
                        <span class="nav-icon">⚙️</span>
                        System Settings
                    </a>
                </li>
            </ul>
            
            <div class="sidebar-footer">
                <a href="<?php echo $baseUrl; ?>/logout.php" class="logout-btn">
                    <span class="nav-icon">🚪</span>
                    Logout
                </a>
            </div>
        </nav>

        <!-- Main Content -->
        <main class="main-content">
            <!-- Top Header -->
            <header class="content-header">
                <div class="header-left">
                    <h1>Admin Dashboard</h1>
                    <p>Welcome back, <?php echo htmlspecialchars($currentUser['full_name']); ?>!</p>
                </div>
                <div class="header-right">
                    <div class="session-info">
                        <span class="session-time">Session expires in: <span id="sessionTimer"><?php echo $auth->getTimeUntilExpiry(); ?> min</span></span>
                    </div>
                </div>
            </header>

            <!-- Alert Messages -->
            <?php if ($success_message): ?>
                <div class="alert alert-success">
                    <strong>Success:</strong> <?php echo htmlspecialchars($success_message); ?>
                </div>
            <?php endif; ?>
            
            <?php if ($error_message): ?>
                <div class="alert alert-error">
                    <strong>Error:</strong> <?php echo htmlspecialchars($error_message); ?>
                </div>
            <?php endif; ?>

            <!-- Dashboard Content -->
            <div class="dashboard-content">
                <!-- Quick Stats Cards -->
                <div class="stats-grid">
                    <div class="stat-card">
                        <div class="stat-icon">👥</div>
                        <div class="stat-info">
                            <h3><?php echo $systemHealth['total_users'] ?? 0; ?></h3>
                            <p>Total Users</p>
                        </div>
                        <div class="stat-trend positive">
                            <span>Active System</span>
                        </div>
                    </div>
                    
                    <div class="stat-card">
                        <div class="stat-icon">💰</div>
                        <div class="stat-info">
                            <h3><?php echo array_sum(array_column($paymentStats, 'count')); ?></h3>
                            <p>Active Employees</p>
                        </div>
                        <div class="stat-trend">
                            <span>
                                Electronic: <?php echo $paymentStats[0]['count'] ?? 0; ?> | 
                                Manual: <?php echo $paymentStats[1]['count'] ?? 0; ?>
                            </span>
                        </div>
                    </div>
                    
                    <div class="stat-card">
                        <div class="stat-icon">🏢</div>
                        <div class="stat-info">
                            <h3><?php echo count($branchStats); ?></h3>
                            <p>Active Branches</p>
                        </div>
                        <div class="stat-trend">
                            <span>Including Owner House</span>
                        </div>
                    </div>
                    
                    <div class="stat-card">
                        <div class="stat-icon">🔗</div>
                        <div class="stat-info">
                            <h3><?php echo $systemHealth['active_sessions'] ?? 0; ?></h3>
                            <p>Active Sessions</p>
                        </div>
                        <div class="stat-trend positive">
                            <span>Real-time</span>
                        </div>
                    </div>
                </div>

                <!-- Main Dashboard Grid -->
                <div class="dashboard-grid">
                    <!-- User Overview -->
                    <div class="dashboard-widget">
                        <div class="widget-header">
                            <h3>User Overview</h3>
                            <a href="<?php echo $baseUrl; ?>/dashboard/admin/users/" class="widget-action">Manage Users</a>
                        </div>
                        <div class="widget-content">
                            <?php if (!empty($userStats)): ?>
                                <div class="user-stats">
                                    <?php foreach ($userStats as $stat): ?>
                                        <div class="user-stat-item">
                                            <div class="stat-label">
                                                <?php echo ucfirst($stat['role_name']); ?>s
                                            </div>
                                            <div class="stat-value">
                                                <?php echo $stat['active_count']; ?>/<?php echo $stat['count']; ?>
                                            </div>
                                            <div class="stat-bar">
                                                <div class="stat-progress" style="width: <?php echo $stat['count'] > 0 ? ($stat['active_count'] / $stat['count']) * 100 : 0; ?>%"></div>
                                            </div>
                                        </div>
                                    <?php endforeach; ?>
                                </div>
                            <?php else: ?>
                                <p>No user data available.</p>
                            <?php endif; ?>
                        </div>
                    </div>

                    <!-- Payment Methods -->
                    <div class="dashboard-widget">
                        <div class="widget-header">
                            <h3>Payment Methods</h3>
                            <span class="widget-info">Employee Distribution</span>
                        </div>
                        <div class="widget-content">
                            <?php if (!empty($paymentStats)): ?>
                                <div class="payment-distribution">
                                    <?php foreach ($paymentStats as $payment): ?>
                                        <div class="payment-item">
                                            <div class="payment-icon">
                                                <?php echo $payment['payment_method'] === 'electronic' ? '💳' : '💵'; ?>
                                            </div>
                                            <div class="payment-info">
                                                <h4><?php echo ucfirst($payment['payment_method']); ?> Payment</h4>
                                                <p><?php echo $payment['count']; ?> employees</p>
                                                <span class="payment-note">
                                                    <?php echo $payment['payment_method'] === 'electronic' ? 'Thursday RCBC Export' : 'Friday Cash Distribution'; ?>
                                                </span>
                                            </div>
                                        </div>
                                    <?php endforeach; ?>
                                </div>
                            <?php else: ?>
                                <p>No employees configured yet.</p>
                                <a href="<?php echo $baseUrl; ?>/dashboard/admin/users/create.php" class="btn btn-primary">Add Employees</a>
                            <?php endif; ?>
                        </div>
                    </div>

                    <!-- Branch Overview -->
                    <div class="dashboard-widget">
                        <div class="widget-header">
                            <h3>Branch Overview</h3>
                            <a href="<?php echo $baseUrl; ?>/dashboard/admin/branches/" class="widget-action">Manage Branches</a>
                        </div>
                        <div class="widget-content">
                            <?php if (!empty($branchStats)): ?>
                                <div class="branch-list">
                                    <?php foreach ($branchStats as $branch): ?>
                                        <div class="branch-item">
                                            <div class="branch-icon">
                                                <?php echo $branch['is_house_branch'] ? '🏠' : '🏢'; ?>
                                            </div>
                                            <div class="branch-info">
                                                <h4><?php echo htmlspecialchars($branch['branch_name']); ?></h4>
                                                <p><?php echo $branch['assigned_users']; ?> assigned users</p>
                                                <?php if ($branch['is_house_branch']): ?>
                                                    <span class="branch-badge">Main Hub</span>
                                                <?php endif; ?>
                                            </div>
                                        </div>
                                    <?php endforeach; ?>
                                </div>
                            <?php else: ?>
                                <p>No branches configured.</p>
                            <?php endif; ?>
                        </div>
                    </div>

                    <!-- Recent Activity -->
                    <div class="dashboard-widget full-width">
                        <div class="widget-header">
                            <h3>Recent System Activity</h3>
                            <a href="<?php echo $baseUrl; ?>/dashboard/admin/reports/logs.php" class="widget-action">View All Logs</a>
                        </div>
                        <div class="widget-content">
                            <?php if (!empty($recentActivity)): ?>
                                <div class="activity-list">
                                    <?php foreach ($recentActivity as $activity): ?>
                                        <div class="activity-item">
                                            <div class="activity-icon">
                                                <?php 
                                                $iconMap = [
                                                    'login' => '🔐',
                                                    'logout' => '🚪',
                                                    'user_created' => '👤',
                                                    'user_updated' => '✏️',
                                                    'password_changed' => '🔑',
                                                    'login_failed' => '⚠️'
                                                ];
                                                echo $iconMap[$activity['action_type']] ?? '📝';
                                                ?>
                                            </div>
                                            <div class="activity-info">
                                                <div class="activity-description">
                                                    <?php echo htmlspecialchars($activity['description'] ?? $activity['action_type']); ?>
                                                </div>
                                                <div class="activity-meta">
                                                    <?php if ($activity['full_name']): ?>
                                                        <span class="activity-user"><?php echo htmlspecialchars($activity['full_name']); ?></span> •
                                                    <?php endif; ?>
                                                    <span class="activity-time" data-timestamp="<?php echo $activity['timestamp']; ?>">
                                                        <?php echo date('M j, Y g:i A', strtotime($activity['timestamp'])); ?>
                                                    </span>
                                                </div>
                                            </div>
                                        </div>
                                    <?php endforeach; ?>
                                </div>
                            <?php else: ?>
                                <p>No recent activity to display.</p>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>

                <!-- Quick Actions -->
                <div class="quick-actions">
                    <h3>Quick Actions</h3>
                    <div class="action-grid">
                        <a href="<?php echo $baseUrl; ?>/dashboard/admin/users/create.php" class="action-card">
                            <div class="action-icon">➕</div>
                            <div class="action-info">
                                <h4>Add New User</h4>
                                <p>Create employee, HR, or admin accounts</p>
                            </div>
                        </a>
                        
                        <a href="<?php echo $baseUrl; ?>/dashboard/admin/branches/create.php" class="action-card">
                            <div class="action-icon">🏢</div>
                            <div class="action-info">
                                <h4>Add Branch</h4>
                                <p>Configure new store locations</p>
                            </div>
                        </a>
                        
                        <a href="<?php echo $baseUrl; ?>/dashboard/admin/users/" class="action-card">
                            <div class="action-icon">⚙️</div>
                            <div class="action-info">
                                <h4>Manage Users</h4>
                                <p>Edit accounts and payment methods</p>
                            </div>
                        </a>
                        
                        <a href="<?php echo $baseUrl; ?>/dashboard/admin/reports/" class="action-card">
                            <div class="action-icon">📊</div>
                            <div class="action-info">
                                <h4>View Reports</h4>
                                <p>System logs and user activity</p>
                            </div>
                        </a>
                    </div>
                </div>
            </div>
        </main>
    </div>

    <script>
        // Update session timer
        function updateSessionTimer() {
            const timerElement = document.getElementById('sessionTimer');
            if (timerElement) {
                fetch('<?php echo $baseUrl; ?>/includes/ajax/session_status.php')
                    .then(response => response.json())
                    .then(data => {
                        if (data.time_remaining > 0) {
                            timerElement.textContent = data.time_remaining + ' min';
                        } else {
                            timerElement.textContent = 'Expired';
                            timerElement.style.color = '#e74c3c';
                        }
                    })
                    .catch(error => {
                        console.log('Session timer update failed:', error);
                    });
            }
        }
        
        // Update timer every minute
        setInterval(updateSessionTimer, 60000);
        
        // Auto-hide alerts after 5 seconds
        document.addEventListener('DOMContentLoaded', function() {
            const alerts = document.querySelectorAll('.alert');
            alerts.forEach(alert => {
                setTimeout(() => {
                    alert.style.opacity = '0';
                    setTimeout(() => {
                        if (alert.parentNode) {
                            alert.parentNode.removeChild(alert);
                        }
                    }, 300);
                }, 5000);
            });
        });
        
        // Relative time for activity
        document.addEventListener('DOMContentLoaded', function() {
            const timeElements = document.querySelectorAll('.activity-time[data-timestamp]');
            
            function updateRelativeTime() {
                timeElements.forEach(element => {
                    const timestamp = element.getAttribute('data-timestamp');
                    const date = new Date(timestamp);
                    const now = new Date();
                    const diffMs = now - date;
                    const diffMins = Math.floor(diffMs / 60000);
                    const diffHours = Math.floor(diffMs / 3600000);
                    const diffDays = Math.floor(diffMs / 86400000);
                    
                    let relativeTime;
                    if (diffMins < 1) {
                        relativeTime = 'Just now';
                    } else if (diffMins < 60) {
                        relativeTime = diffMins + ' min ago';
                    } else if (diffHours < 24) {
                        relativeTime = diffHours + ' hour' + (diffHours !== 1 ? 's' : '') + ' ago';
                    } else {
                        relativeTime = diffDays + ' day' + (diffDays !== 1 ? 's' : '') + ' ago';
                    }
                    
                    element.textContent = relativeTime;
                });
            }
            
            updateRelativeTime();
            setInterval(updateRelativeTime, 60000); // Update every minute
        });
    </script>
</body>
</html>