<?php
/**
 * File: /badz-tedz-payroll/dashboard/admin/users/view.php
 * User View Details Page
 * Badz/Tedz Payroll System - Phase 2A
 */

require_once '../../../config/database.php';
require_once '../../../includes/classes/Auth.php';

// Initialize authentication
$auth = new Auth();
$auth->requireRole('admin');

// Get current user and database
$currentUser = $auth->getCurrentUser();
$db = Database::getInstance();

// Get base URL
$protocol = isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on' ? 'https' : 'http';
$host = $_SERVER['HTTP_HOST'];
$baseUrl = $protocol . '://' . $host . '/badz-and-tedz-2';

// Get user ID from URL
$userId = (int)($_GET['id'] ?? 0);
if (!$userId) {
    $_SESSION['error_message'] = 'Invalid user ID.';
    header("Location: {$baseUrl}/dashboard/admin/users/index.php");
    exit;
}

try {
    // Load user details
    $user = $db->fetchOne("
        SELECT u.*, r.role_name, r.description as role_description, 
               b.branch_name as primary_branch_name, b.location as primary_branch_location,
               creator.full_name as created_by_name
        FROM users u 
        JOIN roles r ON u.role_id = r.role_id 
        LEFT JOIN branches b ON u.primary_branch_id = b.branch_id 
        LEFT JOIN users creator ON u.created_by_user_id = creator.user_id
        WHERE u.user_id = :user_id
    ", ['user_id' => $userId]);

    if (!$user) {
        $_SESSION['error_message'] = 'User not found.';
        header("Location: {$baseUrl}/dashboard/admin/users/index.php");
        exit;
    }

    // Load branch assignments
    $branchAssignments = $db->fetchAll("
        SELECT b.branch_name, b.location, b.is_house_branch, uba.assigned_date, uba.is_active,
               assigner.full_name as assigned_by_name
        FROM user_branch_assignments uba
        JOIN branches b ON uba.branch_id = b.branch_id
        LEFT JOIN users assigner ON uba.assigned_by_user_id = assigner.user_id
        WHERE uba.user_id = :user_id
        ORDER BY uba.assigned_date DESC
    ", ['user_id' => $userId]);

    // Load recent activity logs
    $activityLogs = $db->fetchAll("
        SELECT action_type, description, timestamp, ip_address, old_values, new_values
        FROM system_logs 
        WHERE user_id = :user_id 
        ORDER BY timestamp DESC 
        LIMIT 20
    ", ['user_id' => $userId]);

    // Load login history
    $loginHistory = $db->fetchAll("
        SELECT created_at as login_time, ip_address, user_agent, is_active,
               CASE WHEN expires_at < NOW() THEN 'expired'
                    WHEN is_active = FALSE THEN 'logged_out'
                    ELSE 'active' END as session_status
        FROM user_sessions 
        WHERE user_id = :user_id 
        ORDER BY created_at DESC 
        LIMIT 15
    ", ['user_id' => $userId]);

    // Get user statistics
    $stats = [
        'total_logins' => $db->fetchOne("SELECT COUNT(*) as count FROM user_sessions WHERE user_id = :user_id", ['user_id' => $userId])['count'],
        'active_sessions' => $db->fetchOne("SELECT COUNT(*) as count FROM user_sessions WHERE user_id = :user_id AND is_active = TRUE AND expires_at > NOW()", ['user_id' => $userId])['count'],
        'last_activity' => $db->fetchOne("SELECT MAX(timestamp) as last_activity FROM system_logs WHERE user_id = :user_id", ['user_id' => $userId])['last_activity'],
        'failed_attempts' => $user['failed_login_attempts']
    ];

} catch (Exception $e) {
    $_SESSION['error_message'] = 'Error loading user data: ' . $e->getMessage();
    header("Location: {$baseUrl}/dashboard/admin/users/index.php");
    exit;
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
    <title>User Details: <?php echo htmlspecialchars($user['full_name']); ?> - Admin Dashboard</title>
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
                <li class="nav-item">
                    <a href="<?php echo $baseUrl; ?>/dashboard/admin/index.php" class="nav-link">
                        <span class="nav-icon">📊</span>
                        Dashboard
                    </a>
                </li>
                <li class="nav-item active">
                    <a href="<?php echo $baseUrl; ?>/dashboard/admin/users/index.php" class="nav-link">
                        <span class="nav-icon">👥</span>
                        User Management
                    </a>
                </li>
                <li class="nav-item">
                    <a href="<?php echo $baseUrl; ?>/dashboard/admin/branches/index.php" class="nav-link">
                        <span class="nav-icon">🏢</span>
                        Branch Management
                    </a>
                </li>
                <li class="nav-item">
                    <a href="<?php echo $baseUrl; ?>/dashboard/admin/payroll/index.php" class="nav-link">
                        <span class="nav-icon">💰</span>
                        Payroll Processing
                    </a>
                </li>
                <li class="nav-item">
                    <a href="<?php echo $baseUrl; ?>/dashboard/admin/reports/index.php" class="nav-link">
                        <span class="nav-icon">📈</span>
                        Reports & Analytics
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
                    <h1><?php echo htmlspecialchars($user['full_name']); ?></h1>
                    <p>User Details & Activity</p>
                </div>
                <div class="header-right">
                    <a href="<?php echo $baseUrl; ?>/dashboard/admin/users/edit.php?id=<?php echo $userId; ?>" class="btn btn-primary">
                        ✏️ Edit User
                    </a>
                    <a href="<?php echo $baseUrl; ?>/dashboard/admin/users/index.php" class="btn btn-secondary">
                        ← Back to Users
                    </a>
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

            <!-- User Details Content -->
            <div class="dashboard-content">
                <!-- User Overview -->
                <div class="stats-grid">
                    <div class="stat-card">
                        <div class="stat-icon">
                            <?php 
                            $icons = ['owner' => '👑', 'admin' => '⚙️', 'hr' => '📋', 'employee' => '👤'];
                            echo $icons[$user['role_name']] ?? '👤';
                            ?>
                        </div>
                        <div class="stat-info">
                            <h3><?php echo ucfirst($user['role_name']); ?></h3>
                            <p>User Role</p>
                        </div>
                        <div class="stat-trend <?php echo $user['is_active'] ? 'positive' : ''; ?>">
                            <span><?php echo $user['is_active'] ? 'Active' : 'Inactive'; ?></span>
                        </div>
                    </div>
                    
                    <div class="stat-card">
                        <div class="stat-icon">🔐</div>
                        <div class="stat-info">
                            <h3><?php echo $stats['total_logins']; ?></h3>
                            <p>Total Logins</p>
                        </div>
                        <div class="stat-trend">
                            <span><?php echo $stats['active_sessions']; ?> active sessions</span>
                        </div>
                    </div>
                    
                    <div class="stat-card">
                        <div class="stat-icon">
                            <?php echo $user['payment_method'] === 'electronic' ? '💳' : '💵'; ?>
                        </div>
                        <div class="stat-info">
                            <h3><?php echo ucfirst($user['payment_method']); ?></h3>
                            <p>Payment Method</p>
                        </div>
                        <div class="stat-trend">
                            <span>
                                <?php echo $user['payment_method'] === 'electronic' ? 'Thursday RCBC' : 'Friday Cash'; ?>
                            </span>
                        </div>
                    </div>
                    
                    <div class="stat-card">
                        <div class="stat-icon">⚠️</div>
                        <div class="stat-info">
                            <h3><?php echo $stats['failed_attempts']; ?></h3>
                            <p>Failed Attempts</p>
                        </div>
                        <div class="stat-trend <?php echo $stats['failed_attempts'] == 0 ? 'positive' : ''; ?>">
                            <span><?php echo $user['locked_until'] ? 'Account Locked' : 'Normal'; ?></span>
                        </div>
                    </div>
                </div>

                <div class="dashboard-grid">
                    <!-- Basic Information -->
                    <div class="dashboard-widget">
                        <div class="widget-header">
                            <h3>Basic Information</h3>
                        </div>
                        <div class="widget-content">
                            <div class="user-details-grid">
                                <div class="detail-item">
                                    <label>Username:</label>
                                    <value><?php echo htmlspecialchars($user['username']); ?></value>
                                </div>
                                <div class="detail-item">
                                    <label>Full Name:</label>
                                    <value><?php echo htmlspecialchars($user['full_name']); ?></value>
                                </div>
                                <div class="detail-item">
                                    <label>Employee ID:</label>
                                    <value><?php echo htmlspecialchars($user['employee_id'] ?: 'Not set'); ?></value>
                                </div>
                                <div class="detail-item">
                                    <label>Role:</label>
                                    <value>
                                        <span class="role-badge role-<?php echo $user['role_name']; ?>">
                                            <?php echo ucfirst($user['role_name']); ?>
                                        </span>
                                        <small><?php echo htmlspecialchars($user['role_description']); ?></small>
                                    </value>
                                </div>
                                <div class="detail-item">
                                    <label>Email:</label>
                                    <value><?php echo htmlspecialchars($user['email'] ?: 'Not provided'); ?></value>
                                </div>
                                <div class="detail-item">
                                    <label>Phone:</label>
                                    <value><?php echo htmlspecialchars($user['phone'] ?: 'Not provided'); ?></value>
                                </div>
                                <div class="detail-item">
                                    <label>Account Status:</label>
                                    <value>
                                        <span class="status-badge <?php echo $user['is_active'] ? 'status-active' : 'status-inactive'; ?>">
                                            <?php echo $user['is_active'] ? 'Active' : 'Inactive'; ?>
                                        </span>
                                    </value>
                                </div>
                                <div class="detail-item">
                                    <label>Created:</label>
                                    <value>
                                        <?php echo date('M j, Y g:i A', strtotime($user['created_at'])); ?>
                                        <?php if ($user['created_by_name']): ?>
                                            <small>by <?php echo htmlspecialchars($user['created_by_name']); ?></small>
                                        <?php endif; ?>
                                    </value>
                                </div>
                                <div class="detail-item">
                                    <label>Last Login:</label>
                                    <value>
                                        <?php if ($user['last_login']): ?>
                                            <?php echo date('M j, Y g:i A', strtotime($user['last_login'])); ?>
                                        <?php else: ?>
                                            Never logged in
                                        <?php endif; ?>
                                    </value>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- Payment Information -->
                    <?php if ($user['role_name'] === 'employee'): ?>
                    <div class="dashboard-widget">
                        <div class="widget-header">
                            <h3>Payment Information</h3>
                        </div>
                        <div class="widget-content">
                            <div class="payment-info-card">
                                <div class="payment-method-display">
                                    <div class="payment-icon">
                                        <?php echo $user['payment_method'] === 'electronic' ? '💳' : '💵'; ?>
                                    </div>
                                    <div class="payment-details">
                                        <h4><?php echo ucfirst($user['payment_method']); ?> Payment</h4>
                                        <p>
                                            <?php if ($user['payment_method'] === 'electronic'): ?>
                                                Digital signing → RCBC bank transfer (Thursday deadline)
                                            <?php else: ?>
                                                Physical signing → Cash distribution at owner's house (Friday)
                                            <?php endif; ?>
                                        </p>
                                    </div>
                                </div>
                                
                                <?php if ($user['payment_method'] === 'electronic'): ?>
                                <div class="bank-details">
                                    <div class="detail-item">
                                        <label>Bank:</label>
                                        <value><?php echo htmlspecialchars($user['bank_name'] ?: 'RCBC'); ?></value>
                                    </div>
                                    <div class="detail-item">
                                        <label>Account Number:</label>
                                        <value>
                                            <?php if ($user['bank_account_number']): ?>
                                                <?php echo htmlspecialchars('****' . substr($user['bank_account_number'], -4)); ?>
                                            <?php else: ?>
                                                Not provided
                                            <?php endif; ?>
                                        </value>
                                    </div>
                                </div>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>
                    <?php endif; ?>

                    <!-- Branch Assignments -->
                    <div class="dashboard-widget">
                        <div class="widget-header">
                            <h3>Branch Assignments</h3>
                        </div>
                        <div class="widget-content">
                            <?php if ($user['primary_branch_name']): ?>
                                <div class="primary-branch">
                                    <h4>Primary Branch</h4>
                                    <div class="branch-item primary">
                                        <span class="branch-icon">🏠</span>
                                        <div class="branch-info">
                                            <strong><?php echo htmlspecialchars($user['primary_branch_name']); ?></strong>
                                            <?php if ($user['primary_branch_location']): ?>
                                                <small><?php echo htmlspecialchars($user['primary_branch_location']); ?></small>
                                            <?php endif; ?>
                                        </div>
                                        <span class="branch-badge">Primary</span>
                                    </div>
                                </div>
                            <?php endif; ?>

                            <?php if (!empty($branchAssignments)): ?>
                                <div class="branch-assignments">
                                    <h4>All Branch Access</h4>
                                    <?php foreach ($branchAssignments as $assignment): ?>
                                        <div class="branch-item <?php echo $assignment['is_active'] ? 'active' : 'inactive'; ?>">
                                            <span class="branch-icon">
                                                <?php echo $assignment['is_house_branch'] ? '🏠' : '🏢'; ?>
                                            </span>
                                            <div class="branch-info">
                                                <strong><?php echo htmlspecialchars($assignment['branch_name']); ?></strong>
                                                <?php if ($assignment['location']): ?>
                                                    <small><?php echo htmlspecialchars($assignment['location']); ?></small>
                                                <?php endif; ?>
                                                <div class="assignment-meta">
                                                    Assigned: <?php echo date('M j, Y', strtotime($assignment['assigned_date'])); ?>
                                                    <?php if ($assignment['assigned_by_name']): ?>
                                                        by <?php echo htmlspecialchars($assignment['assigned_by_name']); ?>
                                                    <?php endif; ?>
                                                </div>
                                            </div>
                                            <span class="status-badge <?php echo $assignment['is_active'] ? 'status-active' : 'status-inactive'; ?>">
                                                <?php echo $assignment['is_active'] ? 'Active' : 'Inactive'; ?>
                                            </span>
                                        </div>
                                    <?php endforeach; ?>
                                </div>
                            <?php else: ?>
                                <p class="no-data">No branch assignments found.</p>
                            <?php endif; ?>
                        </div>
                    </div>

                    <!-- Recent Activity -->
                    <div class="dashboard-widget full-width">
                        <div class="widget-header">
                            <h3>Recent Activity</h3>
                            <span class="widget-info">Last 20 actions</span>
                        </div>
                        <div class="widget-content">
                            <?php if (!empty($activityLogs)): ?>
                                <div class="activity-timeline">
                                    <?php foreach ($activityLogs as $log): ?>
                                        <div class="activity-item">
                                            <div class="activity-icon">
                                                <?php 
                                                $iconMap = [
                                                    'login' => '🔐',
                                                    'logout' => '🚪',
                                                    'password_changed' => '🔑',
                                                    'user_updated' => '✏️',
                                                    'login_failed' => '⚠️'
                                                ];
                                                echo $iconMap[$log['action_type']] ?? '📝';
                                                ?>
                                            </div>
                                            <div class="activity-content">
                                                <div class="activity-description">
                                                    <?php echo htmlspecialchars($log['description'] ?: ucwords(str_replace('_', ' ', $log['action_type']))); ?>
                                                </div>
                                                <div class="activity-meta">
                                                    <span class="activity-time" data-timestamp="<?php echo $log['timestamp']; ?>">
                                                        <?php echo date('M j, Y g:i A', strtotime($log['timestamp'])); ?>
                                                    </span>
                                                    <?php if ($log['ip_address']): ?>
                                                        • <span class="activity-ip">IP: <?php echo htmlspecialchars($log['ip_address']); ?></span>
                                                    <?php endif; ?>
                                                </div>
                                                <?php if ($log['old_values'] || $log['new_values']): ?>
                                                    <div class="activity-changes">
                                                        <?php 
                                                        $oldValues = $log['old_values'] ? json_decode($log['old_values'], true) : [];
                                                        $newValues = $log['new_values'] ? json_decode($log['new_values'], true) : [];
                                                        if (!empty($newValues)):
                                                        ?>
                                                            <small>Changes: <?php echo htmlspecialchars(implode(', ', array_keys($newValues))); ?></small>
                                                        <?php endif; ?>
                                                    </div>
                                                <?php endif; ?>
                                            </div>
                                        </div>
                                    <?php endforeach; ?>
                                </div>
                            <?php else: ?>
                                <p class="no-data">No activity records found.</p>
                            <?php endif; ?>
                        </div>
                    </div>

                    <!-- Login History -->
                    <div class="dashboard-widget full-width">
                        <div class="widget-header">
                            <h3>Login History</h3>
                            <span class="widget-info">Recent sessions</span>
                        </div>
                        <div class="widget-content">
                            <?php if (!empty($loginHistory)): ?>
                                <div class="table-container">
                                    <table class="table">
                                        <thead>
                                            <tr>
                                                <th>Login Time</th>
                                                <th>IP Address</th>
                                                <th>Device/Browser</th>
                                                <th>Status</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            <?php foreach ($loginHistory as $session): ?>
                                                <tr>
                                                    <td><?php echo date('M j, Y g:i A', strtotime($session['login_time'])); ?></td>
                                                    <td><?php echo htmlspecialchars($session['ip_address']); ?></td>
                                                    <td>
                                                        <?php 
                                                        $userAgent = $session['user_agent'];
                                                        $browser = 'Unknown';
                                                        if (strpos($userAgent, 'Chrome') !== false) $browser = 'Chrome';
                                                        elseif (strpos($userAgent, 'Firefox') !== false) $browser = 'Firefox';
                                                        elseif (strpos($userAgent, 'Safari') !== false) $browser = 'Safari';
                                                        elseif (strpos($userAgent, 'Edge') !== false) $browser = 'Edge';
                                                        
                                                        $os = 'Unknown';
                                                        if (strpos($userAgent, 'Windows') !== false) $os = 'Windows';
                                                        elseif (strpos($userAgent, 'Mac') !== false) $os = 'macOS';
                                                        elseif (strpos($userAgent, 'Linux') !== false) $os = 'Linux';
                                                        elseif (strpos($userAgent, 'Android') !== false) $os = 'Android';
                                                        elseif (strpos($userAgent, 'iOS') !== false) $os = 'iOS';
                                                        
                                                        echo htmlspecialchars($browser . ' on ' . $os);
                                                        ?>
                                                    </td>
                                                    <td>
                                                        <span class="status-badge <?php 
                                                            echo $session['session_status'] === 'active' ? 'status-active' : 
                                                                ($session['session_status'] === 'expired' ? 'status-inactive' : 'status-pending'); 
                                                        ?>">
                                                            <?php echo ucfirst($session['session_status']); ?>
                                                        </span>
                                                    </td>
                                                </tr>
                                            <?php endforeach; ?>
                                        </tbody>
                                    </table>
                                </div>
                            <?php else: ?>
                                <p class="no-data">No login history found.</p>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
            </div>
        </main>
    </div>

    <style>
        .user-details-grid {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 20px;
        }
        
        .detail-item {
            display: flex;
            flex-direction: column;
            gap: 5px;
        }
        
        .detail-item label {
            font-weight: 600;
            color: #7f8c8d;
            font-size: 0.9rem;
        }
        
        .detail-item value {
            color: #2c3e50;
            font-weight: 500;
        }
        
        .detail-item small {
            color: #95a5a6;
            font-size: 0.8rem;
            margin-top: 2px;
        }
        
        .payment-info-card {
            background: #f8f9fa;
            padding: 20px;
            border-radius: 8px;
            border-left: 4px solid #3498db;
        }
        
        .payment-method-display {
            display: flex;
            align-items: center;
            gap: 15px;
            margin-bottom: 15px;
        }
        
        .payment-icon {
            font-size: 2rem;
        }
        
        .payment-details h4 {
            margin: 0 0 5px 0;
            color: #2c3e50;
        }
        
        .payment-details p {
            margin: 0;
            color: #7f8c8d;
            font-size: 0.9rem;
        }
        
        .bank-details {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 15px;
            padding-top: 15px;
            border-top: 1px solid #e1e8ed;
        }
        
        .primary-branch {
            margin-bottom: 25px;
        }
        
        .primary-branch h4,
        .branch-assignments h4 {
            margin: 0 0 15px 0;
            color: #2c3e50;
            font-size: 1.1rem;
        }
        
        .branch-item {
            display: flex;
            align-items: center;
            gap: 12px;
            padding: 12px;
            background: #f8f9fa;
            border-radius: 6px;
            margin-bottom: 10px;
        }
        
        .branch-item.primary {
            background: linear-gradient(135deg, #e8f5e8, #f0f8f0);
            border-left: 4px solid #27ae60;
        }
        
        .branch-item.inactive {
            opacity: 0.6;
        }
        
        .branch-icon {
            font-size: 1.2rem;
        }
        
        .branch-info {
            flex: 1;
        }
        
        .branch-info strong {
            display: block;
            color: #2c3e50;
        }
        
        .branch-info small {
            color: #7f8c8d;
            font-size: 0.85rem;
        }
        
        .assignment-meta {
            font-size: 0.8rem;
            color: #95a5a6;
            margin-top: 3px;
        }
        
        .branch-badge {
            background: #27ae60;
            color: white;
            padding: 3px 8px;
            border-radius: 12px;
            font-size: 0.7rem;
            font-weight: 500;
        }
        
        .activity-timeline {
            max-height: 400px;
            overflow-y: auto;
        }
        
        .activity-item {
            display: flex;
            gap: 15px;
            padding: 15px 0;
            border-bottom: 1px solid #f1f1f1;
        }
        
        .activity-item:last-child {
            border-bottom: none;
        }
        
        .activity-icon {
            font-size: 1.2rem;
            width: 30px;
            text-align: center;
            margin-top: 2px;
        }
        
        .activity-content {
            flex: 1;
        }
        
        .activity-description {
            font-weight: 500;
            color: #2c3e50;
            margin-bottom: 5px;
        }
        
        .activity-meta {
            font-size: 0.85rem;
            color: #7f8c8d;
            margin-bottom: 5px;
        }
        
        .activity-changes {
            font-size: 0.8rem;
            color: #95a5a6;
        }
        
        .no-data {
            text-align: center;
            color: #95a5a6;
            font-style: italic;
            padding: 30px;
        }
        
        .role-badge {
            padding: 4px 12px;
            border-radius: 20px;
            font-size: 0.8rem;
            font-weight: 500;
            text-transform: uppercase;
            letter-spacing: 0.5px;
            display: inline-block;
            margin-bottom: 5px;
        }
        
        .role-owner {
            background: #f39c12;
            color: white;
        }
        
        .role-admin {
            background: #e74c3c;
            color: white;
        }
        
        .role-hr {
            background: #9b59b6;
            color: white;
        }
        
        .role-employee {
            background: #3498db;
            color: white;
        }
        
        @media (max-width: 768px) {
            .user-details-grid,
            .bank-details {
                grid-template-columns: 1fr;
            }
            
            .payment-method-display {
                flex-direction: column;
                text-align: center;
            }
            
            .branch-item {
                flex-direction: column;
                align-items: flex-start;
                gap: 8px;
            }
        }
    </style>
</body>
</html>