<?php
/**
 * File: /badz-tedz-payroll/dashboard/admin/users/index.php
 * User Management Main Page
 * Badz/Tedz Payroll System - Phase 1
 */

require_once '../../../config/database.php';
require_once '../../../includes/classes/Auth.php';
require_once '../../../includes/classes/ValidationHelper.php';

// Initialize authentication
$auth = new Auth();

// Require admin role
$auth->requireRole('admin');

// Get current user
$currentUser = $auth->getCurrentUser();

// Get database instance
$db = Database::getInstance();

// Get base URL - Fixed for subdirectory setup  
$protocol = isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on' ? 'https' : 'http';
$host = $_SERVER['HTTP_HOST'];
$baseUrl = $protocol . '://' . $host . '/badz-and-tedz-2';

// Handle user actions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // Verify CSRF token
    if (!isset($_POST['csrf_token']) || !$auth->verifyCSRFToken($_POST['csrf_token'])) {
        $_SESSION['error_message'] = 'Security token validation failed.';
    } else {
        $action = $_POST['action'] ?? '';
        
        switch ($action) {
            case 'toggle_status':
                $userId = (int)($_POST['user_id'] ?? 0);
                $newStatus = $_POST['new_status'] === 'true';
                
                if ($userId > 0 && $userId !== $currentUser['user_id']) {
                    try {
                        $oldUser = $db->fetchOne("SELECT is_active, username FROM users WHERE user_id = :user_id", ['user_id' => $userId]);
                        
                        $sql = "UPDATE users SET is_active = :status WHERE user_id = :user_id";
                        $db->execute($sql, ['status' => $newStatus, 'user_id' => $userId]);
                        
                        // Log the action
                        $db->logSystemEvent(
                            $currentUser['user_id'],
                            'user_status_changed',
                            'users',
                            $userId,
                            ['is_active' => $oldUser['is_active']],
                            ['is_active' => $newStatus],
                            "User {$oldUser['username']} " . ($newStatus ? 'activated' : 'deactivated')
                        );
                        
                        $_SESSION['success_message'] = 'User status updated successfully.';
                    } catch (Exception $e) {
                        $_SESSION['error_message'] = 'Failed to update user status: ' . $e->getMessage();
                    }
                } else {
                    $_SESSION['error_message'] = 'Invalid user ID or cannot modify your own account.';
                }
                break;
                
            case 'reset_password':
                $userId = (int)($_POST['user_id'] ?? 0);
                $newPassword = $_POST['new_password'] ?? '';
                
                if ($userId > 0 && strlen($newPassword) >= 6) {
                    try {
                        $user = $db->fetchOne("SELECT username FROM users WHERE user_id = :user_id", ['user_id' => $userId]);
                        
                        if ($user) {
                            $passwordHash = password_hash($newPassword, PASSWORD_DEFAULT);
                            
                            $sql = "UPDATE users SET 
                                    password_hash = :password_hash, 
                                    password_changed_at = NOW(),
                                    failed_login_attempts = 0,
                                    locked_until = NULL
                                    WHERE user_id = :user_id";
                            
                            $db->execute($sql, [
                                'password_hash' => $passwordHash,
                                'user_id' => $userId
                            ]);
                            
                            // Log the action
                            $db->logSystemEvent(
                                $currentUser['user_id'],
                                'password_reset',
                                'users',
                                $userId,
                                [],
                                ['reset_by' => $currentUser['user_id']],
                                "Password reset for user {$user['username']}"
                            );
                            
                            $_SESSION['success_message'] = 'Password reset successfully.';
                        } else {
                            $_SESSION['error_message'] = 'User not found.';
                        }
                    } catch (Exception $e) {
                        $_SESSION['error_message'] = 'Failed to reset password: ' . $e->getMessage();
                    }
                } else {
                    $_SESSION['error_message'] = 'Invalid user ID or password must be at least 6 characters.';
                }
                break;
        }
        
        // Redirect to prevent form resubmission
        header("Location: " . $_SERVER['REQUEST_URI']);
        exit;
    }
}

// Get filter parameters
$roleFilter = $_GET['role'] ?? '';
$statusFilter = $_GET['status'] ?? '';
$paymentFilter = $_GET['payment'] ?? '';
$searchQuery = $_GET['search'] ?? '';

// Build the user query
$whereConditions = ["1=1"];
$queryParams = [];

if (!empty($roleFilter)) {
    $whereConditions[] = "r.role_name = :role";
    $queryParams['role'] = $roleFilter;
}

if (!empty($statusFilter)) {
    $whereConditions[] = "u.is_active = :status";
    $queryParams['status'] = $statusFilter === 'active';
}

if (!empty($paymentFilter)) {
    $whereConditions[] = "u.payment_method = :payment";
    $queryParams['payment'] = $paymentFilter;
}

if (!empty($searchQuery)) {
    $whereConditions[] = "(u.full_name ILIKE :search OR u.username ILIKE :search OR u.employee_id ILIKE :search OR u.email ILIKE :search)";
    $queryParams['search'] = '%' . $searchQuery . '%';
}

$whereClause = implode(' AND ', $whereConditions);

// Get users with pagination
$page = max(1, (int)($_GET['page'] ?? 1));
$perPage = 15;
$offset = ($page - 1) * $perPage;

try {
    // Get total count
    $countSql = "SELECT COUNT(*) as total 
                 FROM users u 
                 JOIN roles r ON u.role_id = r.role_id 
                 WHERE $whereClause";
    $totalCount = $db->fetchOne($countSql, $queryParams)['total'];
    $totalPages = ceil($totalCount / $perPage);
    
    // Get users
    $usersSql = "SELECT 
                    u.user_id,
                    u.username,
                    u.full_name,
                    u.employee_id,
                    u.email,
                    u.phone,
                    u.payment_method,
                    u.bank_account_number,
                    u.is_active,
                    u.created_at,
                    u.last_login,
                    r.role_name,
                    b.branch_name as primary_branch,
                    (SELECT COUNT(*) FROM user_branch_assignments uba WHERE uba.user_id = u.user_id AND uba.is_active = TRUE) as branch_count
                 FROM users u 
                 JOIN roles r ON u.role_id = r.role_id
                 LEFT JOIN branches b ON u.primary_branch_id = b.branch_id
                 WHERE $whereClause
                 ORDER BY u.created_at DESC, u.full_name ASC
                 LIMIT $perPage OFFSET $offset";
    
    $users = $db->fetchAll($usersSql, $queryParams);
    
    // Get summary statistics
    $statsSql = "SELECT 
                    r.role_name,
                    COUNT(*) as total,
                    SUM(CASE WHEN u.is_active THEN 1 ELSE 0 END) as active
                 FROM users u 
                 JOIN roles r ON u.role_id = r.role_id 
                 GROUP BY r.role_name, r.role_id
                 ORDER BY r.role_id";
    $userStats = $db->fetchAll($statsSql);
    
} catch (Exception $e) {
    $error_message = "Error loading users: " . $e->getMessage();
    error_log($error_message);
    $users = [];
    $userStats = [];
    $totalCount = 0;
    $totalPages = 0;
}

// Handle session messages
$success_message = $_SESSION['success_message'] ?? '';
$error_message = $_SESSION['error_message'] ?? '';
unset($_SESSION['success_message'], $_SESSION['error_message']);

// Generate CSRF token
$csrf_token = $auth->generateCSRFToken();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>User Management - Admin Dashboard</title>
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
                    <a href="<?php echo $baseUrl; ?>/dashboard/admin/" class="nav-link">
                        <span class="nav-icon">📊</span>
                        Dashboard
                    </a>
                </li>
                <li class="nav-item active">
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
                    <h1>User Management</h1>
                    <p>Manage system users and their permissions</p>
                </div>
                <div class="header-right">
                    <a href="<?php echo $baseUrl; ?>/dashboard/admin/users/create.php" class="btn btn-primary">
                        ➕ Add New User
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

            <!-- User Management Content -->
            <div class="dashboard-content">
                <!-- User Statistics -->
                <div class="stats-grid">
                    <?php foreach ($userStats as $stat): ?>
                        <div class="stat-card">
                            <div class="stat-icon">
                                <?php 
                                $icons = [
                                    'owner' => '👑',
                                    'admin' => '⚙️',
                                    'hr' => '📋',
                                    'employee' => '👤'
                                ];
                                echo $icons[$stat['role_name']] ?? '👥';
                                ?>
                            </div>
                            <div class="stat-info">
                                <h3><?php echo $stat['active']; ?>/<?php echo $stat['total']; ?></h3>
                                <p><?php echo ucfirst($stat['role_name']); ?>s</p>
                            </div>
                            <div class="stat-trend <?php echo $stat['active'] == $stat['total'] ? 'positive' : ''; ?>">
                                <span><?php echo round(($stat['active'] / max($stat['total'], 1)) * 100); ?>% Active</span>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>

                <!-- Filters and Search -->
                <div class="dashboard-widget">
                    <div class="widget-header">
                        <h3>Search & Filter Users</h3>
                        <span class="widget-info"><?php echo $totalCount; ?> total users</span>
                    </div>
                    <div class="widget-content">
                        <form method="GET" class="filters-form">
                            <div class="filter-grid">
                                <div class="form-group">
                                    <label class="form-label">Search</label>
                                    <input type="text" name="search" class="form-control" 
                                           placeholder="Name, username, email, or employee ID..." 
                                           value="<?php echo htmlspecialchars($searchQuery); ?>">
                                </div>
                                
                                <div class="form-group">
                                    <label class="form-label">Role</label>
                                    <select name="role" class="form-control form-select">
                                        <option value="">All Roles</option>
                                        <option value="owner" <?php echo $roleFilter === 'owner' ? 'selected' : ''; ?>>Owner</option>
                                        <option value="admin" <?php echo $roleFilter === 'admin' ? 'selected' : ''; ?>>Admin</option>
                                        <option value="hr" <?php echo $roleFilter === 'hr' ? 'selected' : ''; ?>>HR</option>
                                        <option value="employee" <?php echo $roleFilter === 'employee' ? 'selected' : ''; ?>>Employee</option>
                                    </select>
                                </div>
                                
                                <div class="form-group">
                                    <label class="form-label">Status</label>
                                    <select name="status" class="form-control form-select">
                                        <option value="">All Status</option>
                                        <option value="active" <?php echo $statusFilter === 'active' ? 'selected' : ''; ?>>Active</option>
                                        <option value="inactive" <?php echo $statusFilter === 'inactive' ? 'selected' : ''; ?>>Inactive</option>
                                    </select>
                                </div>
                                
                                <div class="form-group">
                                    <label class="form-label">Payment Method</label>
                                    <select name="payment" class="form-control form-select">
                                        <option value="">All Methods</option>
                                        <option value="electronic" <?php echo $paymentFilter === 'electronic' ? 'selected' : ''; ?>>Electronic</option>
                                        <option value="manual" <?php echo $paymentFilter === 'manual' ? 'selected' : ''; ?>>Manual</option>
                                    </select>
                                </div>
                            </div>
                            
                            <div class="filter-actions">
                                <button type="submit" class="btn btn-primary">🔍 Search</button>
                                <a href="<?php echo $baseUrl; ?>/dashboard/admin/users/" class="btn btn-secondary">Clear Filters</a>
                            </div>
                        </form>
                    </div>
                </div>

                <!-- Users Table -->
                <div class="table-container">
                    <div class="widget-header">
                        <h3>Users List</h3>
                        <div class="table-actions">
                            <a href="<?php echo $baseUrl; ?>/dashboard/admin/users/export.php" class="btn btn-outline">📥 Export</a>
                        </div>
                    </div>
                    
                    <?php if (!empty($users)): ?>
                        <table class="table">
                            <thead>
                                <tr>
                                    <th>User</th>
                                    <th>Role</th>
                                    <th>Payment Method</th>
                                    <th>Branches</th>
                                    <th>Status</th>
                                    <th>Last Login</th>
                                    <th>Actions</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($users as $user): ?>
                                    <tr>
                                        <td>
                                            <div class="user-cell">
                                                <div class="user-avatar-small">
                                                    <?php echo strtoupper(substr($user['full_name'], 0, 2)); ?>
                                                </div>
                                                <div class="user-info-cell">
                                                    <div class="user-name-cell"><?php echo htmlspecialchars($user['full_name']); ?></div>
                                                    <div class="user-meta-cell">
                                                        @<?php echo htmlspecialchars($user['username']); ?>
                                                        <?php if ($user['employee_id']): ?>
                                                            • ID: <?php echo htmlspecialchars($user['employee_id']); ?>
                                                        <?php endif; ?>
                                                    </div>
                                                    <?php if ($user['email']): ?>
                                                        <div class="user-email-cell"><?php echo htmlspecialchars($user['email']); ?></div>
                                                    <?php endif; ?>
                                                </div>
                                            </div>
                                        </td>
                                        <td>
                                            <span class="role-badge role-<?php echo $user['role_name']; ?>">
                                                <?php echo ucfirst($user['role_name']); ?>
                                            </span>
                                        </td>
                                        <td>
                                            <?php if ($user['role_name'] === 'employee'): ?>
                                                <div class="payment-cell">
                                                    <span class="payment-method <?php echo $user['payment_method']; ?>">
                                                        <?php echo $user['payment_method'] === 'electronic' ? '💳' : '💵'; ?>
                                                        <?php echo ucfirst($user['payment_method']); ?>
                                                    </span>
                                                    <?php if ($user['payment_method'] === 'electronic' && $user['bank_account_number']): ?>
                                                        <div class="bank-info">RCBC: <?php echo htmlspecialchars(substr($user['bank_account_number'], -4)); ?></div>
                                                    <?php endif; ?>
                                                </div>
                                            <?php else: ?>
                                                <span class="text-muted">N/A</span>
                                            <?php endif; ?>
                                        </td>
                                        <td>
                                            <div class="branch-cell">
                                                <?php if ($user['primary_branch']): ?>
                                                    <div class="primary-branch"><?php echo htmlspecialchars($user['primary_branch']); ?></div>
                                                <?php endif; ?>
                                                <?php if ($user['branch_count'] > 1): ?>
                                                    <div class="branch-count">+<?php echo $user['branch_count'] - 1; ?> more</div>
                                                <?php elseif ($user['branch_count'] == 0): ?>
                                                    <span class="text-muted">Not assigned</span>
                                                <?php endif; ?>
                                            </div>
                                        </td>
                                        <td>
                                            <span class="status-badge <?php echo $user['is_active'] ? 'status-active' : 'status-inactive'; ?>">
                                                <?php echo $user['is_active'] ? 'Active' : 'Inactive'; ?>
                                            </span>
                                        </td>
                                        <td>
                                            <?php if ($user['last_login']): ?>
                                                <span class="last-login" data-timestamp="<?php echo $user['last_login']; ?>">
                                                    <?php echo date('M j, g:i A', strtotime($user['last_login'])); ?>
                                                </span>
                                            <?php else: ?>
                                                <span class="text-muted">Never</span>
                                            <?php endif; ?>
                                        </td>
                                        <td>
                                            <div class="action-buttons">
                                                <a href="<?php echo $baseUrl; ?>/dashboard/admin/users/edit.php?id=<?php echo $user['user_id']; ?>" 
                                                   class="btn-small btn-primary" title="Edit User">✏️</a>
                                                
                                                <?php if ($user['user_id'] != $currentUser['user_id']): ?>
                                                    <button type="button" class="btn-small btn-secondary" 
                                                            onclick="toggleUserStatus(<?php echo $user['user_id']; ?>, <?php echo $user['is_active'] ? 'false' : 'true'; ?>)"
                                                            title="<?php echo $user['is_active'] ? 'Deactivate' : 'Activate'; ?> User">
                                                        <?php echo $user['is_active'] ? '🔒' : '🔓'; ?>
                                                    </button>
                                                    
                                                    <button type="button" class="btn-small btn-danger" 
                                                            onclick="showPasswordReset(<?php echo $user['user_id']; ?>, '<?php echo htmlspecialchars($user['full_name']); ?>')"
                                                            title="Reset Password">🔑</button>
                                                <?php endif; ?>
                                                
                                                <a href="<?php echo $baseUrl; ?>/dashboard/admin/users/view.php?id=<?php echo $user['user_id']; ?>" 
                                                   class="btn-small btn-outline" title="View Details">👁️</a>
                                            </div>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                        
                        <!-- Pagination -->
                        <?php if ($totalPages > 1): ?>
                            <div class="pagination-container">
                                <div class="pagination-info">
                                    Showing <?php echo $offset + 1; ?>-<?php echo min($offset + $perPage, $totalCount); ?> of <?php echo $totalCount; ?> users
                                </div>
                                <div class="pagination">
                                    <?php if ($page > 1): ?>
                                        <a href="?<?php echo http_build_query(array_merge($_GET, ['page' => $page - 1])); ?>" class="pagination-btn">← Previous</a>
                                    <?php endif; ?>
                                    
                                    <?php for ($i = max(1, $page - 2); $i <= min($totalPages, $page + 2); $i++): ?>
                                        <a href="?<?php echo http_build_query(array_merge($_GET, ['page' => $i])); ?>" 
                                           class="pagination-btn <?php echo $i === $page ? 'active' : ''; ?>"><?php echo $i; ?></a>
                                    <?php endfor; ?>
                                    
                                    <?php if ($page < $totalPages): ?>
                                        <a href="?<?php echo http_build_query(array_merge($_GET, ['page' => $page + 1])); ?>" class="pagination-btn">Next →</a>
                                    <?php endif; ?>
                                </div>
                            </div>
                        <?php endif; ?>
                        
                    <?php else: ?>
                        <div class="empty-state">
                            <div class="empty-icon">👥</div>
                            <h3>No Users Found</h3>
                            <p>No users match your current filters. Try adjusting your search criteria or add a new user.</p>
                            <a href="<?php echo $baseUrl; ?>/dashboard/admin/users/create.php" class="btn btn-primary">Add First User</a>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </main>
    </div>

    <!-- Hidden forms for actions -->
    <form id="statusForm" method="POST" style="display: none;">
        <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($csrf_token); ?>">
        <input type="hidden" name="action" value="toggle_status">
        <input type="hidden" name="user_id" id="statusUserId">
        <input type="hidden" name="new_status" id="statusNewStatus">
    </form>

    <form id="passwordForm" method="POST" style="display: none;">
        <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($csrf_token); ?>">
        <input type="hidden" name="action" value="reset_password">
        <input type="hidden" name="user_id" id="passwordUserId">
        <input type="hidden" name="new_password" id="passwordNewPassword">
    </form>

    <script>
        // Toggle user status
        function toggleUserStatus(userId, newStatus) {
            const action = newStatus === 'true' ? 'activate' : 'deactivate';
            
            if (confirm(`Are you sure you want to ${action} this user?`)) {
                document.getElementById('statusUserId').value = userId;
                document.getElementById('statusNewStatus').value = newStatus;
                document.getElementById('statusForm').submit();
            }
        }
        
        // Show password reset dialog
        function showPasswordReset(userId, userName) {
            const newPassword = prompt(`Enter new password for ${userName}:\n(Minimum 6 characters)`);
            
            if (newPassword && newPassword.length >= 6) {
                if (confirm(`Reset password for ${userName}?`)) {
                    document.getElementById('passwordUserId').value = userId;
                    document.getElementById('passwordNewPassword').value = newPassword;
                    document.getElementById('passwordForm').submit();
                }
            } else if (newPassword !== null) {
                alert('Password must be at least 6 characters long.');
            }
        }
        
        // Auto-hide alerts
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
        
        // Update relative timestamps
        document.addEventListener('DOMContentLoaded', function() {
            const timeElements = document.querySelectorAll('.last-login[data-timestamp]');
            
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
                    } else if (diffDays < 7) {
                        relativeTime = diffDays + ' day' + (diffDays !== 1 ? 's' : '') + ' ago';
                    } else {
                        // Show actual date for older entries
                        relativeTime = date.toLocaleDateString();
                    }
                    
                    element.textContent = relativeTime;
                });
            }
            
            updateRelativeTime();
            setInterval(updateRelativeTime, 60000);
        });
    </script>

    <style>
        /* Additional styles for user management */
        .filter-grid {
            display: grid;
            grid-template-columns: 2fr 1fr 1fr 1fr;
            gap: 20px;
            margin-bottom: 20px;
        }
        
        .filter-actions {
            display: flex;
            gap: 10px;
        }
        
        .user-cell {
            display: flex;
            align-items: center;
            gap: 12px;
        }
        
        .user-avatar-small {
            width: 40px;
            height: 40px;
            background: linear-gradient(135deg, #3498db, #2980b9);
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            font-weight: 600;
            color: white;
            font-size: 0.85rem;
            flex-shrink: 0;
        }
        
        .user-name-cell {
            font-weight: 600;
            color: #2c3e50;
        }
        
        .user-meta-cell {
            font-size: 0.85rem;
            color: #7f8c8d;
            margin-top: 2px;
        }
        
        .user-email-cell {
            font-size: 0.8rem;
            color: #95a5a6;
            margin-top: 2px;
        }
        
        .role-badge {
            padding: 4px 12px;
            border-radius: 20px;
            font-size: 0.8rem;
            font-weight: 500;
            text-transform: uppercase;
            letter-spacing: 0.5px;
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
        
        .payment-method {
            display: flex;
            align-items: center;
            gap: 5px;
            font-size: 0.9rem;
            font-weight: 500;
        }
        
        .payment-method.electronic {
            color: #27ae60;
        }
        
        .payment-method.manual {
            color: #f39c12;
        }
        
        .bank-info {
            font-size: 0.8rem;
            color: #7f8c8d;
            margin-top: 2px;
        }
        
        .branch-cell {
            font-size: 0.9rem;
        }
        
        .primary-branch {
            font-weight: 500;
            color: #2c3e50;
        }
        
        .branch-count {
            font-size: 0.8rem;
            color: #7f8c8d;
            margin-top: 2px;
        }
        
        .action-buttons {
            display: flex;
            gap: 5px;
        }
        
        .btn-small {
            padding: 6px 8px;
            font-size: 0.8rem;
            border-radius: 4px;
            border: none;
            cursor: pointer;
            text-decoration: none;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            min-width: 30px;
            transition: all 0.2s ease;
        }
        
        .btn-small.btn-primary {
            background: #3498db;
            color: white;
        }
        
        .btn-small.btn-secondary {
            background: #95a5a6;
            color: white;
        }
        
        .btn-small.btn-danger {
            background: #e74c3c;
            color: white;
        }
        
        .btn-small.btn-outline {
            background: transparent;
            border: 1px solid #bdc3c7;
            color: #7f8c8d;
        }
        
        .btn-small:hover {
            transform: translateY(-1px);
            opacity: 0.9;
        }
        
        .pagination-container {
            display: flex;
            justify-content: space-between;
            align-items: center;
            padding: 20px 30px;
            border-top: 1px solid #e1e8ed;
        }
        
        .pagination {
            display: flex;
            gap: 5px;
        }
        
        .pagination-btn {
            padding: 8px 12px;
            border: 1px solid #e1e8ed;
            border-radius: 4px;
            text-decoration: none;
            color: #7f8c8d;
            transition: all 0.2s ease;
        }
        
        .pagination-btn:hover,
        .pagination-btn.active {
            background: #3498db;
            color: white;
            border-color: #3498db;
            text-decoration: none;
        }
        
        .empty-state {
            padding: 60px 30px;
            text-align: center;
        }
        
        .empty-icon {
            font-size: 4rem;
            margin-bottom: 20px;
            opacity: 0.3;
        }
        
        .empty-state h3 {
            color: #2c3e50;
            margin-bottom: 10px;
        }
        
        .empty-state p {
            color: #7f8c8d;
            margin-bottom: 25px;
        }
        
        .text-muted {
            color: #95a5a6;
            font-style: italic;
        }
        
        @media (max-width: 768px) {
            .filter-grid {
                grid-template-columns: 1fr;
                gap: 15px;
            }
            
            .table-container {
                overflow-x: auto;
            }
            
            .pagination-container {
                flex-direction: column;
                gap: 15px;
            }
            
            .user-cell {
                flex-direction: column;
                align-items: flex-start;
                gap: 8px;
            }
            
            .action-buttons {
                flex-direction: column;
            }
        }
    </style>
</body>
</html>

--before debugging