<?php
/**
 * Dashboard Template - Badz/Tedz Payroll System
 * Reusable template for all role-based dashboards
 */

// Prevent direct access
if (!defined('DASHBOARD_PAGE')) {
    die('Direct access not allowed');
}

require_once '../../config/database.php';
require_once '../../includes/classes/auth.php';

// Ensure user is logged in
requireLogin();

// Get current user
$current_user = getCurrentUser();
if (!$current_user) {
    header('Location: /login.php');
    exit;
}

// Role-specific data and permissions
$role = $current_user['role_name'];
$can_manage_users = hasPermission('manage_users');
$can_process_payroll = hasPermission('process_payroll');
$can_upload_payroll = hasPermission('upload_payroll');
$can_view_all_payslips = hasPermission('view_all_payslips');

?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo htmlspecialchars($page_title ?? 'Dashboard'); ?> - Badz/Tedz Payroll</title>
    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }
        
        body {
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
            background: #f5f6fa;
            color: #2c3e50;
        }
        
        /* Header */
        .header {
            background: linear-gradient(135deg, #2c3e50 0%, #3498db 100%);
            color: white;
            padding: 0 20px;
            box-shadow: 0 2px 10px rgba(0,0,0,0.1);
            position: sticky;
            top: 0;
            z-index: 1000;
        }
        
        .header-content {
            max-width: 1200px;
            margin: 0 auto;
            display: flex;
            justify-content: space-between;
            align-items: center;
            padding: 15px 0;
        }
        
        .logo {
            font-size: 24px;
            font-weight: 700;
        }
        
        .user-info {
            display: flex;
            align-items: center;
            gap: 15px;
        }
        
        .user-details {
            text-align: right;
        }
        
        .user-name {
            font-weight: 600;
            font-size: 14px;
        }
        
        .user-role {
            font-size: 12px;
            opacity: 0.8;
            text-transform: capitalize;
        }
        
        .logout-btn {
            background: rgba(255,255,255,0.2);
            border: 1px solid rgba(255,255,255,0.3);
            color: white;
            padding: 8px 15px;
            border-radius: 5px;
            text-decoration: none;
            font-size: 12px;
            transition: background-color 0.3s ease;
        }
        
        .logout-btn:hover {
            background: rgba(255,255,255,0.3);
        }
        
        /* Navigation */
        .nav {
            background: white;
            border-bottom: 1px solid #e1e8ed;
            padding: 0 20px;
        }
        
        .nav-content {
            max-width: 1200px;
            margin: 0 auto;
            display: flex;
            gap: 30px;
        }
        
        .nav-item {
            padding: 15px 0;
            color: #555;
            text-decoration: none;
            font-weight: 500;
            border-bottom: 3px solid transparent;
            transition: all 0.3s ease;
        }
        
        .nav-item:hover,
        .nav-item.active {
            color: #3498db;
            border-bottom-color: #3498db;
        }
        
        /* Main Content */
        .main-container {
            max-width: 1200px;
            margin: 0 auto;
            padding: 30px 20px;
        }
        
        .page-header {
            margin-bottom: 30px;
        }
        
        .page-title {
            font-size: 28px;
            font-weight: 700;
            color: #2c3e50;
            margin-bottom: 5px;
        }
        
        .page-subtitle {
            color: #7f8c8d;
            font-size: 14px;
        }
        
        /* Dashboard Cards */
        .dashboard-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(250px, 1fr));
            gap: 20px;
            margin-bottom: 30px;
        }
        
        .dashboard-card {
            background: white;
            border-radius: 8px;
            padding: 25px;
            box-shadow: 0 2px 10px rgba(0,0,0,0.08);
            transition: transform 0.2s ease, box-shadow 0.2s ease;
        }
        
        .dashboard-card:hover {
            transform: translateY(-2px);
            box-shadow: 0 4px 20px rgba(0,0,0,0.12);
        }
        
        .card-icon {
            width: 50px;
            height: 50px;
            border-radius: 10px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 24px;
            color: white;
            margin-bottom: 15px;
        }
        
        .card-title {
            font-size: 16px;
            font-weight: 600;
            margin-bottom: 5px;
            color: #2c3e50;
        }
        
        .card-value {
            font-size: 24px;
            font-weight: 700;
            color: #3498db;
            margin-bottom: 5px;
        }
        
        .card-description {
            font-size: 12px;
            color: #7f8c8d;
        }
        
        /* Quick Actions */
        .quick-actions {
            background: white;
            border-radius: 8px;
            padding: 25px;
            box-shadow: 0 2px 10px rgba(0,0,0,0.08);
            margin-bottom: 30px;
        }
        
        .quick-actions h3 {
            margin-bottom: 20px;
            color: #2c3e50;
        }
        
        .action-buttons {
            display: flex;
            flex-wrap: wrap;
            gap: 10px;
        }
        
        .action-btn {
            background: #3498db;
            color: white;
            padding: 12px 20px;
            border: none;
            border-radius: 5px;
            text-decoration: none;
            font-weight: 500;
            font-size: 14px;
            cursor: pointer;
            transition: background-color 0.3s ease;
            display: inline-block;
        }
        
        .action-btn:hover {
            background: #2980b9;
        }
        
        .action-btn.secondary {
            background: #95a5a6;
        }
        
        .action-btn.secondary:hover {
            background: #7f8c8d;
        }
        
        .action-btn.success {
            background: #27ae60;
        }
        
        .action-btn.success:hover {
            background: #229954;
        }
        
        .action-btn.warning {
            background: #f39c12;
        }
        
        .action-btn.warning:hover {
            background: #e67e22;
        }
        
        /* Status Indicators */
        .status-badge {
            padding: 4px 8px;
            border-radius: 12px;
            font-size: 11px;
            font-weight: 600;
            text-transform: uppercase;
        }
        
        .status-success {
            background: #d4edda;
            color: #155724;
        }
        
        .status-warning {
            background: #fff3cd;
            color: #856404;
        }
        
        .status-danger {
            background: #f8d7da;
            color: #721c24;
        }
        
        .status-info {
            background: #cce5ff;
            color: #004085;
        }
        
        /* Tables */
        .data-table {
            width: 100%;
            background: white;
            border-radius: 8px;
            overflow: hidden;
            box-shadow: 0 2px 10px rgba(0,0,0,0.08);
        }
        
        .data-table table {
            width: 100%;
            border-collapse: collapse;
        }
        
        .data-table th {
            background: #f8f9fa;
            padding: 15px;
            text-align: left;
            font-weight: 600;
            color: #2c3e50;
            border-bottom: 1px solid #e1e8ed;
        }
        
        .data-table td {
            padding: 15px;
            border-bottom: 1px solid #f1f3f4;
        }
        
        .data-table tbody tr:hover {
            background: #f8f9fa;
        }
        
        /* Alerts */
        .alert {
            padding: 15px 20px;
            border-radius: 5px;
            margin-bottom: 20px;
            border-left: 4px solid;
        }
        
        .alert-info {
            background: #e7f3ff;
            border-color: #3498db;
            color: #2980b9;
        }
        
        .alert-success {
            background: #d4edda;
            border-color: #27ae60;
            color: #155724;
        }
        
        .alert-warning {
            background: #fff3cd;
            border-color: #f39c12;
            color: #856404;
        }
        
        .alert-danger {
            background: #f8d7da;
            border-color: #e74c3c;
            color: #721c24;
        }
        
        /* Responsive Design */
        @media (max-width: 768px) {
            .header-content {
                flex-direction: column;
                gap: 15px;
                text-align: center;
            }
            
            .nav-content {
                flex-direction: column;
                gap: 0;
            }
            
            .nav-item {
                padding: 10px 0;
            }
            
            .dashboard-grid {
                grid-template-columns: 1fr;
            }
            
            .action-buttons {
                flex-direction: column;
            }
            
            .action-btn {
                text-align: center;
            }
        }
        
        /* Loading States */
        .loading {
            display: inline-block;
            width: 20px;
            height: 20px;
            border: 3px solid #f3f3f3;
            border-top: 3px solid #3498db;
            border-radius: 50%;
            animation: spin 1s linear infinite;
        }
        
        @keyframes spin {
            0% { transform: rotate(0deg); }
            100% { transform: rotate(360deg); }
        }
    </style>
    <?php if (isset($additional_css)): ?>
        <?php echo $additional_css; ?>
    <?php endif; ?>
</head>
<body>
    <!-- Header -->
    <div class="header">
        <div class="header-content">
            <div class="logo">
                Badz/Tedz Payroll
            </div>
            <div class="user-info">
                <div class="user-details">
                    <div class="user-name"><?php echo htmlspecialchars($current_user['full_name']); ?></div>
                    <div class="user-role"><?php echo htmlspecialchars($current_user['role_name']); ?> • <?php echo ucfirst($current_user['payment_method']); ?></div>
                </div>
                <a href="/logout.php" class="logout-btn">Logout</a>
            </div>
        </div>
    </div>
    
    <!-- Navigation -->
    <div class="nav">
        <div class="nav-content">
            <a href="/dashboard/<?php echo $role; ?>/" class="nav-item <?php echo ($current_page ?? '') === 'dashboard' ? 'active' : ''; ?>">
                Dashboard
            </a>
            
            <?php if ($role === 'owner'): ?>
                <a href="/dashboard/owner/payroll-overview.php" class="nav-item <?php echo ($current_page ?? '') === 'payroll-overview' ? 'active' : ''; ?>">
                    Payroll Overview
                </a>
                <a href="/dashboard/owner/manual-payments.php" class="nav-item <?php echo ($current_page ?? '') === 'manual-payments' ? 'active' : ''; ?>">
                    Manual Payments
                </a>
                <a href="/dashboard/owner/reports.php" class="nav-item <?php echo ($current_page ?? '') === 'reports' ? 'active' : ''; ?>">
                    Reports
                </a>
            <?php elseif ($role === 'admin'): ?>
                <a href="/dashboard/admin/process-payroll.php" class="nav-item <?php echo ($current_page ?? '') === 'process-payroll' ? 'active' : ''; ?>">
                    Process Payroll
                </a>
                <a href="/dashboard/admin/manage-users.php" class="nav-item <?php echo ($current_page ?? '') === 'manage-users' ? 'active' : ''; ?>">
                    Manage Users
                </a>
                <a href="/dashboard/admin/photo-uploads.php" class="nav-item <?php echo ($current_page ?? '') === 'photo-uploads' ? 'active' : ''; ?>">
                    Manual Signatures
                </a>
                <a href="/dashboard/admin/rcbc-export.php" class="nav-item <?php echo ($current_page ?? '') === 'rcbc-export' ? 'active' : ''; ?>">
                    RCBC Export
                </a>
            <?php elseif ($role === 'hr'): ?>
                <a href="/dashboard/hr/upload-payroll.php" class="nav-item <?php echo ($current_page ?? '') === 'upload-payroll' ? 'active' : ''; ?>">
                    Upload Payroll
                </a>
                <a href="/dashboard/hr/employees.php" class="nav-item <?php echo ($current_page ?? '') === 'employees' ? 'active' : ''; ?>">
                    Employees
                </a>
                <a href="/dashboard/hr/history.php" class="nav-item <?php echo ($current_page ?? '') === 'history' ? 'active' : ''; ?>">
                    Upload History
                </a>
            <?php elseif ($role === 'employee'): ?>
                <a href="/dashboard/employee/payslips.php" class="nav-item <?php echo ($current_page ?? '') === 'payslips' ? 'active' : ''; ?>">
                    My Payslips
                </a>
                <a href="/dashboard/employee/profile.php" class="nav-item <?php echo ($current_page ?? '') === 'profile' ? 'active' : ''; ?>">
                    My Profile
                </a>
            <?php endif; ?>
        </div>
    </div>
    
    <!-- Main Content -->
    <div class="main-container">
        <?php if (isset($page_content)): ?>
            <?php echo $page_content; ?>
        <?php else: ?>
            <!-- Default Dashboard Content -->
            <div class="page-header">
                <h1 class="page-title">Welcome, <?php echo htmlspecialchars($current_user['full_name']); ?></h1>
                <p class="page-subtitle">
                    <?php 
                    switch($role) {
                        case 'owner':
                            echo 'Monitor payroll operations and manage manual cash distributions';
                            break;
                        case 'admin':
                            echo 'Process payroll, manage users, and handle RCBC exports';
                            break;
                        case 'hr':
                            echo 'Upload weekly payroll data and manage employee information';
                            break;
                        case 'employee':
                            echo 'View and sign your payslips, download PDF copies';
                            break;
                    }
                    ?>
                </p>
            </div>
            
            <!-- Role-specific dashboard content will be inserted here -->
            <?php include 'dashboard-' . $role . '-content.php'; ?>
        <?php endif; ?>
    </div>
    
    <?php if (isset($additional_js)): ?>
        <?php echo $additional_js; ?>
    <?php endif; ?>
    
    <script>
        // Session timeout warning
        let sessionTimeout = 600; // 10 minutes
        let warningShown = false;
        
        setInterval(function() {
            sessionTimeout -= 30;
            
            if (sessionTimeout <= 120 && !warningShown) { // 2 minutes remaining
                warningShown = true;
                if (confirm('Your session will expire in 2 minutes. Click OK to extend your session.')) {
                    // Make a request to extend session
                    fetch('/api/extend-session.php', {
                        method: 'POST',
                        credentials: 'same-origin'
                    }).then(() => {
                        sessionTimeout = 600;
                        warningShown = false;
                    });
                }
            }
            
            if (sessionTimeout <= 0) {
                alert('Your session has expired. You will be redirected to the login page.');
                window.location.href = '/login.php';
            }
        }, 30000); // Check every 30 seconds
        
        // Reset timeout on user activity
        document.addEventListener('click', function() {
            if (sessionTimeout < 540) { // If less than 9 minutes, reset
                sessionTimeout = 600;
                warningShown = false;
            }
        });
    </script>
</body>
</html>