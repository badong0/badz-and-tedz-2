<?php
/**
 * File: /badz-tedz-payroll/dashboard/admin/branches/index.php
 * Branch Management Main Page
 * Badz/Tedz Payroll System - Phase 2B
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

// Handle branch actions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!isset($_POST['csrf_token']) || !$auth->verifyCSRFToken($_POST['csrf_token'])) {
        $_SESSION['error_message'] = 'Security token validation failed.';
    } else {
        $action = $_POST['action'] ?? '';
        
        switch ($action) {
            case 'toggle_status':
                $branchId = (int)($_POST['branch_id'] ?? 0);
                $newStatus = $_POST['new_status'] === 'true';
                
                if ($branchId > 0) {
                    try {
                        $oldBranch = $db->fetchOne("SELECT is_active, branch_name FROM branches WHERE branch_id = :branch_id", ['branch_id' => $branchId]);
                        
                        $sql = "UPDATE branches SET is_active = :status WHERE branch_id = :branch_id";
                        $db->execute($sql, ['status' => $newStatus, 'branch_id' => $branchId]);
                        
                        // Log the action
                        $db->logSystemEvent(
                            $currentUser['user_id'],
                            'branch_status_changed',
                            'branches',
                            $branchId,
                            ['is_active' => $oldBranch['is_active']],
                            ['is_active' => $newStatus],
                            "Branch {$oldBranch['branch_name']} " . ($newStatus ? 'activated' : 'deactivated')
                        );
                        
                        $_SESSION['success_message'] = 'Branch status updated successfully.';
                    } catch (Exception $e) {
                        $_SESSION['error_message'] = 'Failed to update branch status: ' . $e->getMessage();
                    }
                } else {
                    $_SESSION['error_message'] = 'Invalid branch ID.';
                }
                break;
        }
        
        header("Location: " . $_SERVER['REQUEST_URI']);
        exit;
    }
}

try {
    // Get branches with user assignment counts
    $branches = $db->fetchAll("
        SELECT 
            b.*,
            COUNT(DISTINCT uba.user_id) as total_assigned_users,
            COUNT(DISTINCT CASE WHEN u.is_active = TRUE THEN uba.user_id END) as active_assigned_users,
            creator.full_name as created_by_name
        FROM branches b
        LEFT JOIN user_branch_assignments uba ON b.branch_id = uba.branch_id AND uba.is_active = TRUE
        LEFT JOIN users u ON uba.user_id = u.user_id
        LEFT JOIN users creator ON b.created_by_user_id = creator.user_id
        GROUP BY b.branch_id, creator.full_name
        ORDER BY b.is_house_branch DESC, b.branch_name ASC
    ");
    
    // Get branch statistics
    $branchStats = [
        'total_branches' => count($branches),
        'active_branches' => count(array_filter($branches, fn($b) => $b['is_active'])),
        'house_branch' => count(array_filter($branches, fn($b) => $b['is_house_branch'])),
        'store_branches' => count(array_filter($branches, fn($b) => !$b['is_house_branch']))
    ];
    
    // Get recent branch activity
    $recentActivity = $db->fetchAll("
        SELECT 
            sl.action_type,
            sl.description,
            sl.timestamp,
            u.full_name,
            b.branch_name
        FROM system_logs sl
        LEFT JOIN users u ON sl.user_id = u.user_id
        LEFT JOIN branches b ON sl.record_id = b.branch_id AND sl.table_name = 'branches'
        WHERE sl.table_name = 'branches' OR sl.action_type LIKE '%branch%'
        ORDER BY sl.timestamp DESC
        LIMIT 10
    ");

} catch (Exception $e) {
    $error_message = "Error loading branch data: " . $e->getMessage();
    error_log($error_message);
    $branches = [];
    $branchStats = ['total_branches' => 0, 'active_branches' => 0, 'house_branch' => 0, 'store_branches' => 0];
    $recentActivity = [];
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
    <title>Branch Management - Admin Dashboard</title>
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
                <li class="nav-item">
                    <a href="<?php echo $baseUrl; ?>/dashboard/admin/users/index.php" class="nav-link">
                        <span class="nav-icon">👥</span>
                        User Management
                    </a>
                </li>
                <li class="nav-item active">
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
                    <h1>Branch Management</h1>
                    <p>Manage store locations and employee assignments</p>
                </div>
                <div class="header-right">
                    <a href="<?php echo $baseUrl; ?>/dashboard/admin/branches/create.php" class="btn btn-primary">
                        ➕ Add New Branch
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

            <!-- Branch Management Content -->
            <div class="dashboard-content">
                <!-- Branch Statistics -->
                <div class="stats-grid">
                    <div class="stat-card">
                        <div class="stat-icon">🏢</div>
                        <div class="stat-info">
                            <h3><?php echo $branchStats['total_branches']; ?></h3>
                            <p>Total Branches</p>
                        </div>
                        <div class="stat-trend positive">
                            <span><?php echo $branchStats['active_branches']; ?> Active</span>
                        </div>
                    </div>
                    
                    <div class="stat-card">
                        <div class="stat-icon">🏠</div>
                        <div class="stat-info">
                            <h3><?php echo $branchStats['house_branch']; ?></h3>
                            <p>Owner House</p>
                        </div>
                        <div class="stat-trend">
                            <span>Main Hub</span>
                        </div>
                    </div>
                    
                    <div class="stat-card">
                        <div class="stat-icon">🏪</div>
                        <div class="stat-info">
                            <h3><?php echo $branchStats['store_branches']; ?></h3>
                            <p>Store Locations</p>
                        </div>
                        <div class="stat-trend">
                            <span>Business Locations</span>
                        </div>
                    </div>
                    
                    <div class="stat-card">
                        <div class="stat-icon">👥</div>
                        <div class="stat-info">
                            <h3><?php echo array_sum(array_column($branches, 'total_assigned_users')); ?></h3>
                            <p>Total Assignments</p>
                        </div>
                        <div class="stat-trend positive">
                            <span>Across All Branches</span>
                        </div>
                    </div>
                </div>

                <!-- Branches Grid -->
                <div class="dashboard-grid">
                    <!-- Branches List -->
                    <div class="dashboard-widget full-width">
                        <div class="widget-header">
                            <h3>All Branches</h3>
                            <div class="widget-actions">
                                <a href="<?php echo $baseUrl; ?>/dashboard/admin/branches/assignments.php" class="btn btn-outline">
                                    🔗 Manage Assignments
                                </a>
                            </div>
                        </div>
                        <div class="widget-content">
                            <?php if (!empty($branches)): ?>
                                <div class="branches-grid">
                                    <?php foreach ($branches as $branch): ?>
                                        <div class="branch-card <?php echo !$branch['is_active'] ? 'inactive' : ''; ?>">
                                            <div class="branch-header">
                                                <div class="branch-icon">
                                                    <?php echo $branch['is_house_branch'] ? '🏠' : '🏢'; ?>
                                                </div>
                                                <div class="branch-title">
                                                    <h4><?php echo htmlspecialchars($branch['branch_name']); ?></h4>
                                                    <?php if ($branch['branch_code']): ?>
                                                        <span class="branch-code"><?php echo htmlspecialchars($branch['branch_code']); ?></span>
                                                    <?php endif; ?>
                                                </div>
                                                <div class="branch-status">
                                                    <span class="status-badge <?php echo $branch['is_active'] ? 'status-active' : 'status-inactive'; ?>">
                                                        <?php echo $branch['is_active'] ? 'Active' : 'Inactive'; ?>
                                                    </span>
                                                    <?php if ($branch['is_house_branch']): ?>
                                                        <span class="branch-badge">Main Hub</span>
                                                    <?php endif; ?>
                                                </div>
                                            </div>
                                            
                                            <div class="branch-info">
                                                <?php if ($branch['location']): ?>
                                                    <div class="info-item">
                                                        <span class="info-icon">📍</span>
                                                        <span><?php echo htmlspecialchars($branch['location']); ?></span>
                                                    </div>
                                                <?php endif; ?>
                                                
                                                <div class="info-item">
                                                    <span class="info-icon">👥</span>
                                                    <span>
                                                        <?php echo $branch['active_assigned_users']; ?>/<?php echo $branch['total_assigned_users']; ?> 
                                                        assigned users
                                                    </span>
                                                </div>
                                                
                                                <div class="info-item">
                                                    <span class="info-icon">📅</span>
                                                    <span>Created: <?php echo date('M j, Y', strtotime($branch['created_at'])); ?></span>
                                                    <?php if ($branch['created_by_name']): ?>
                                                        <small>by <?php echo htmlspecialchars($branch['created_by_name']); ?></small>
                                                    <?php endif; ?>
                                                </div>
                                            </div>
                                            
                                            <div class="branch-actions">
                                                <a href="<?php echo $baseUrl; ?>/dashboard/admin/branches/view.php?id=<?php echo $branch['branch_id']; ?>" 
                                                   class="btn-small btn-outline" title="View Details">👁️</a>
                                                
                                                <a href="<?php echo $baseUrl; ?>/dashboard/admin/branches/edit.php?id=<?php echo $branch['branch_id']; ?>" 
                                                   class="btn-small btn-primary" title="Edit Branch">✏️</a>
                                                
                                                <?php if (!$branch['is_house_branch']): ?>
                                                    <button type="button" class="btn-small btn-secondary" 
                                                            onclick="toggleBranchStatus(<?php echo $branch['branch_id']; ?>, <?php echo $branch['is_active'] ? 'false' : 'true'; ?>)"
                                                            title="<?php echo $branch['is_active'] ? 'Deactivate' : 'Activate'; ?> Branch">
                                                        <?php echo $branch['is_active'] ? '🔒' : '🔓'; ?>
                                                    </button>
                                                <?php endif; ?>
                                                
                                                <a href="<?php echo $baseUrl; ?>/dashboard/admin/branches/assignments.php?branch=<?php echo $branch['branch_id']; ?>" 
                                                   class="btn-small btn-success" title="Manage Assignments">🔗</a>
                                            </div>
                                        </div>
                                    <?php endforeach; ?>
                                </div>
                            <?php else: ?>
                                <div class="empty-state">
                                    <div class="empty-icon">🏢</div>
                                    <h3>No Branches Found</h3>
                                    <p>Get started by adding your first branch location.</p>
                                    <a href="<?php echo $baseUrl; ?>/dashboard/admin/branches/create.php" class="btn btn-primary">Add First Branch</a>
                                </div>
                            <?php endif; ?>
                        </div>
                    </div>

                    <!-- Recent Branch Activity -->
                    <div class="dashboard-widget full-width">
                        <div class="widget-header">
                            <h3>Recent Branch Activity</h3>
                            <span class="widget-info">Latest branch-related actions</span>
                        </div>
                        <div class="widget-content">
                            <?php if (!empty($recentActivity)): ?>
                                <div class="activity-list">
                                    <?php foreach ($recentActivity as $activity): ?>
                                        <div class="activity-item">
                                            <div class="activity-icon">
                                                <?php 
                                                $iconMap = [
                                                    'branch_created' => '➕',
                                                    'branch_updated' => '✏️',
                                                    'branch_status_changed' => '🔄',
                                                    'branch_assignment' => '🔗',
                                                    'user_created' => '👤'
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
                                                    <?php if ($activity['branch_name']): ?>
                                                        <span class="activity-branch"><?php echo htmlspecialchars($activity['branch_name']); ?></span> •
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
                                <p class="no-data">No recent branch activity.</p>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>

                <!-- Quick Actions -->
                <div class="quick-actions">
                    <h3>Quick Actions</h3>
                    <div class="action-grid">
                        <a href="<?php echo $baseUrl; ?>/dashboard/admin/branches/create.php" class="action-card">
                            <div class="action-icon">➕</div>
                            <div class="action-info">
                                <h4>Add New Branch</h4>
                                <p>Create a new store location or branch</p>
                            </div>
                        </a>
                        
                        <a href="<?php echo $baseUrl; ?>/dashboard/admin/branches/assignments.php" class="action-card">
                            <div class="action-icon">🔗</div>
                            <div class="action-info">
                                <h4>Manage Assignments</h4>
                                <p>Assign employees to multiple branches</p>
                            </div>
                        </a>
                        
                        <a href="<?php echo $baseUrl; ?>/dashboard/admin/users/index.php" class="action-card">
                            <div class="action-icon">👥</div>
                            <div class="action-info">
                                <h4>Manage Users</h4>
                                <p>View and edit user branch assignments</p>
                            </div>
                        </a>
                        
                        <a href="<?php echo $baseUrl; ?>/dashboard/admin/reports/branches.php" class="action-card">
                            <div class="action-icon">📊</div>
                            <div class="action-info">
                                <h4>Branch Reports</h4>
                                <p>View branch activity and statistics</p>
                            </div>
                        </a>
                    </div>
                </div>
            </div>
        </main>
    </div>

    <!-- Hidden forms for actions -->
    <form id="statusForm" method="POST" style="display: none;">
        <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($csrf_token); ?>">
        <input type="hidden" name="action" value="toggle_status">
        <input type="hidden" name="branch_id" id="statusBranchId">
        <input type="hidden" name="new_status" id="statusNewStatus">
    </form>

    <script>
        // Toggle branch status
        function toggleBranchStatus(branchId, newStatus) {
            const action = newStatus === 'true' ? 'activate' : 'deactivate';
            
            if (confirm(`Are you sure you want to ${action} this branch?`)) {
                document.getElementById('statusBranchId').value = branchId;
                document.getElementById('statusNewStatus').value = newStatus;
                document.getElementById('statusForm').submit();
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
            setInterval(updateRelativeTime, 60000);
        });
    </script>

    <style>
        .branches-grid {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(350px, 1fr));
            gap: 25px;
        }
        
        .branch-card {
            background: white;
            border-radius: 12px;
            padding: 25px;
            border: 2px solid #e1e8ed;
            transition: all 0.3s ease;
        }
        
        .branch-card:hover {
            border-color: #3498db;
            box-shadow: 0 4px 15px rgba(52, 152, 219, 0.1);
        }
        
        .branch-card.inactive {
            opacity: 0.7;
            border-color: #bdc3c7;
        }
        
        .branch-header {
            display: flex;
            align-items: flex-start;
            gap: 15px;
            margin-bottom: 20px;
        }
        
        .branch-icon {
            font-size: 2.5rem;
            width: 60px;
            text-align: center;
        }
        
        .branch-title {
            flex: 1;
        }
        
        .branch-title h4 {
            margin: 0 0 5px 0;
            color: #2c3e50;
            font-size: 1.3rem;
            font-weight: 600;
        }
        
        .branch-code {
            background: #ecf0f1;
            color: #7f8c8d;
            padding: 3px 8px;
            border-radius: 4px;
            font-size: 0.8rem;
            font-weight: 500;
        }
        
        .branch-status {
            display: flex;
            flex-direction: column;
            align-items: flex-end;
            gap: 5px;
        }
        
        .branch-badge {
            background: #f39c12;
            color: white;
            padding: 3px 8px;
            border-radius: 12px;
            font-size: 0.7rem;
            font-weight: 500;
        }
        
        .branch-info {
            margin-bottom: 20px;
        }
        
        .info-item {
            display: flex;
            align-items: center;
            gap: 10px;
            margin-bottom: 10px;
            color: #7f8c8d;
            font-size: 0.9rem;
        }
        
        .info-icon {
            width: 20px;
            text-align: center;
        }
        
        .info-item small {
            color: #95a5a6;
            font-size: 0.8rem;
            margin-left: 5px;
        }
        
        .branch-actions {
            display: flex;
            gap: 8px;
            justify-content: flex-end;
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
        
        .btn-small.btn-success {
            background: #27ae60;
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
        
        .no-data {
            text-align: center;
            color: #95a5a6;
            font-style: italic;
            padding: 30px;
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
        
        @media (max-width: 768px) {
            .branches-grid {
                grid-template-columns: 1fr;
                gap: 15px;
            }
            
            .branch-card {
                padding: 20px;
            }
            
            .branch-header {
                flex-direction: column;
                align-items: center;
                text-align: center;
                gap: 10px;
            }
            
            .branch-status {
                align-items: center;
            }
            
            .branch-actions {
                justify-content: center;
            }
        }
    </style>
</body>
</html>