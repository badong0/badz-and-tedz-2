<?php
/**
 * File: /badz-tedz-payroll/dashboard/hr/index.php
 * HR Dashboard Main Page
 * Badz/Tedz Payroll System - Phase 2C
 */

require_once '../../config/database.php';
require_once '../../includes/classes/Auth.php';

// Initialize authentication
$auth = new Auth();
$auth->requireRole('hr');

// Get current user and database
$currentUser = $auth->getCurrentUser();
$db = Database::getInstance();

// Get base URL
$protocol = isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on' ? 'https' : 'http';
$host = $_SERVER['HTTP_HOST'];
$baseUrl = $protocol . '://' . $host . '/badz-and-tedz-2';

try {
    // Get payroll upload statistics
    $uploadStats = $db->fetchOne("
        SELECT 
            COUNT(*) as total_uploads,
            COUNT(CASE WHEN processing_status = 'completed' THEN 1 END) as completed_uploads,
            COUNT(CASE WHEN processing_status = 'pending' THEN 1 END) as pending_uploads,
            COUNT(CASE WHEN processing_status = 'failed' THEN 1 END) as failed_uploads,
            COUNT(CASE WHEN upload_date >= CURRENT_DATE - INTERVAL '30 days' THEN 1 END) as recent_uploads
        FROM hr_payroll_uploads 
        WHERE uploaded_by_user_id = :user_id
    ", ['user_id' => $currentUser['user_id']]);

    // Get recent uploads
    $recentUploads = $db->fetchAll("
        SELECT 
            upload_id,
            original_filename,
            pay_period_start,
            pay_period_end,
            upload_date,
            processing_status,
            total_employees_in_file,
            successfully_processed,
            error_message
        FROM hr_payroll_uploads 
        WHERE uploaded_by_user_id = :user_id
        ORDER BY upload_date DESC 
        LIMIT 10
    ", ['user_id' => $currentUser['user_id']]);

    // Get employee statistics
    $employeeStats = $db->fetchAll("
        SELECT 
            r.role_name,
            u.payment_method,
            COUNT(*) as count
        FROM users u 
        JOIN roles r ON u.role_id = r.role_id 
        WHERE u.is_active = TRUE 
        GROUP BY r.role_name, u.payment_method
        ORDER BY r.role_id
    ");

    // Get current week date range for upload suggestion
    $currentWeek = [
        'start' => date('Y-m-d', strtotime('monday this week')),
        'end' => date('Y-m-d', strtotime('sunday this week'))
    ];

    // Check if current week upload exists
    $currentWeekUpload = $db->fetchOne("
        SELECT upload_id, processing_status 
        FROM hr_payroll_uploads 
        WHERE uploaded_by_user_id = :user_id 
        AND pay_period_start = :start_date 
        AND pay_period_end = :end_date
    ", [
        'user_id' => $currentUser['user_id'],
        'start_date' => $currentWeek['start'],
        'end_date' => $currentWeek['end']
    ]);

    // Get active employees for current payroll
    $activeEmployees = $db->fetchAll("
        SELECT 
            u.user_id,
            u.full_name,
            u.employee_id,
            u.payment_method,
            r.role_name,
            CASE 
                WHEN EXISTS (
                    SELECT 1 FROM payslip_details pd 
                    JOIN hr_payroll_uploads hpu ON pd.upload_id = hpu.upload_id
                    WHERE pd.employee_id = u.user_id 
                    AND hpu.pay_period_start = :start_date
                ) THEN 'included'
                ELSE 'not_included'
            END as payroll_status
        FROM users u
        JOIN roles r ON u.role_id = r.role_id
        WHERE u.is_active = TRUE AND r.role_name = 'employee'
        ORDER BY u.full_name
    ", [
        'start_date' => $currentWeek['start']
    ]);

} catch (Exception $e) {
    $error_message = "Error loading dashboard data: " . $e->getMessage();
    error_log($error_message);
    $uploadStats = ['total_uploads' => 0, 'completed_uploads' => 0, 'pending_uploads' => 0, 'failed_uploads' => 0, 'recent_uploads' => 0];
    $recentUploads = [];
    $employeeStats = [];
    $activeEmployees = [];
    $currentWeekUpload = null;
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
    <title>HR Dashboard - Badz/Tedz Payroll System</title>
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
                <h2>HR Panel</h2>
                <p>Badz/Tedz Payroll</p>
            </div>
            
            <div class="user-info">
                <div class="user-avatar">
                    <?php echo strtoupper(substr($currentUser['full_name'], 0, 2)); ?>
                </div>
                <div class="user-details">
                    <span class="user-name"><?php echo htmlspecialchars($currentUser['full_name']); ?></span>
                    <span class="user-role">HR Manager</span>
                </div>
            </div>
            
            <ul class="nav-menu">
                <li class="nav-item active">
                    <a href="<?php echo $baseUrl; ?>/dashboard/hr/index.php" class="nav-link">
                        <span class="nav-icon">📊</span>
                        Dashboard
                    </a>
                </li>
                <li class="nav-item">
                    <a href="<?php echo $baseUrl; ?>/dashboard/hr/upload.php" class="nav-link">
                        <span class="nav-icon">📤</span>
                        Upload Payroll
                    </a>
                </li>
                <li class="nav-item">
                    <a href="<?php echo $baseUrl; ?>/dashboard/hr/employees.php" class="nav-link">
                        <span class="nav-icon">👥</span>
                        Employee List
                    </a>
                </li>
                <li class="nav-item">
                    <a href="<?php echo $baseUrl; ?>/dashboard/hr/history.php" class="nav-link">
                        <span class="nav-icon">📋</span>
                        Upload History
                    </a>
                </li>
                <li class="nav-item">
                    <a href="<?php echo $baseUrl; ?>/dashboard/hr/reports.php" class="nav-link">
                        <span class="nav-icon">📈</span>
                        Reports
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
                    <h1>HR Dashboard</h1>
                    <p>Manage payroll uploads and employee data</p>
                </div>
                <div class="header-right">
                    <div class="week-info">
                        <span class="week-label">Current Week:</span>
                        <span class="week-dates">
                            <?php echo date('M j', strtotime($currentWeek['start'])); ?> - 
                            <?php echo date('M j, Y', strtotime($currentWeek['end'])); ?>
                        </span>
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
                <!-- Current Week Status -->
                <div class="current-week-card">
                    <?php if ($currentWeekUpload): ?>
                        <div class="week-status uploaded">
                            <div class="status-icon">✅</div>
                            <div class="status-info">
                                <h3>Current Week Payroll</h3>
                                <p>
                                    Status: <span class="status-badge status-<?php echo $currentWeekUpload['processing_status']; ?>">
                                        <?php echo ucfirst($currentWeekUpload['processing_status']); ?>
                                    </span>
                                </p>
                                <p>Week: <?php echo date('M j', strtotime($currentWeek['start'])); ?> - <?php echo date('M j, Y', strtotime($currentWeek['end'])); ?></p>
                            </div>
                            <div class="status-actions">
                                <a href="<?php echo $baseUrl; ?>/dashboard/hr/history.php#upload-<?php echo $currentWeekUpload['upload_id']; ?>" class="btn btn-outline">
                                    👁️ View Details
                                </a>
                            </div>
                        </div>
                    <?php else: ?>
                        <div class="week-status pending">
                            <div class="status-icon">⏳</div>
                            <div class="status-info">
                                <h3>Current Week Payroll</h3>
                                <p class="status-pending">No payroll uploaded yet</p>
                                <p>Week: <?php echo date('M j', strtotime($currentWeek['start'])); ?> - <?php echo date('M j, Y', strtotime($currentWeek['end'])); ?></p>
                            </div>
                            <div class="status-actions">
                                <a href="<?php echo $baseUrl; ?>/dashboard/hr/upload.php" class="btn btn-primary">
                                    📤 Upload Payroll
                                </a>
                            </div>
                        </div>
                    <?php endif; ?>
                </div>

                <!-- Statistics Cards -->
                <div class="stats-grid">
                    <div class="stat-card">
                        <div class="stat-icon">📤</div>
                        <div class="stat-info">
                            <h3><?php echo $uploadStats['total_uploads']; ?></h3>
                            <p>Total Uploads</p>
                        </div>
                        <div class="stat-trend positive">
                            <span><?php echo $uploadStats['recent_uploads']; ?> this month</span>
                        </div>
                    </div>
                    
                    <div class="stat-card">
                        <div class="stat-icon">✅</div>
                        <div class="stat-info">
                            <h3><?php echo $uploadStats['completed_uploads']; ?></h3>
                            <p>Completed</p>
                        </div>
                        <div class="stat-trend positive">
                            <span><?php echo $uploadStats['total_uploads'] > 0 ? round(($uploadStats['completed_uploads'] / $uploadStats['total_uploads']) * 100) : 0; ?>% success rate</span>
                        </div>
                    </div>
                    
                    <div class="stat-card">
                        <div class="stat-icon">⏳</div>
                        <div class="stat-info">
                            <h3><?php echo $uploadStats['pending_uploads']; ?></h3>
                            <p>Pending</p>
                        </div>
                        <div class="stat-trend">
                            <span>Awaiting processing</span>
                        </div>
                    </div>
                    
                    <div class="stat-card">
                        <div class="stat-icon">❌</div>
                        <div class="stat-info">
                            <h3><?php echo $uploadStats['failed_uploads']; ?></h3>
                            <p>Failed</p>
                        </div>
                        <div class="stat-trend <?php echo $uploadStats['failed_uploads'] == 0 ? 'positive' : ''; ?>">
                            <span><?php echo $uploadStats['failed_uploads'] == 0 ? 'No issues' : 'Need attention'; ?></span>
                        </div>
                    </div>
                </div>

                <!-- Dashboard Grid -->
                <div class="dashboard-grid">
                    <!-- Employee Overview -->
                    <div class="dashboard-widget">
                        <div class="widget-header">
                            <h3>Employee Overview</h3>
                            <a href="<?php echo $baseUrl; ?>/dashboard/hr/employees.php" class="widget-action">View All</a>
                        </div>
                        <div class="widget-content">
                            <?php if (!empty($employeeStats)): ?>
                                <div class="employee-stats">
                                    <?php 
                                    $totalEmployees = 0;
                                    $electronicEmployees = 0;
                                    $manualEmployees = 0;
                                    
                                    foreach ($employeeStats as $stat) {
                                        if ($stat['role_name'] === 'employee') {
                                            $totalEmployees += $stat['count'];
                                            if ($stat['payment_method'] === 'electronic') {
                                                $electronicEmployees = $stat['count'];
                                            } else {
                                                $manualEmployees = $stat['count'];
                                            }
                                        }
                                    }
                                    ?>
                                    
                                    <div class="employee-stat-item">
                                        <div class="stat-label">Total Active Employees</div>
                                        <div class="stat-value"><?php echo $totalEmployees; ?></div>
                                    </div>
                                    
                                    <div class="payment-breakdown">
                                        <div class="payment-item">
                                            <div class="payment-icon">💳</div>
                                            <div class="payment-info">
                                                <h4>Electronic Payment</h4>
                                                <p><?php echo $electronicEmployees; ?> employees</p>
                                                <small>Thursday RCBC Export</small>
                                            </div>
                                        </div>
                                        
                                        <div class="payment-item">
                                            <div class="payment-icon">💵</div>
                                            <div class="payment-info">
                                                <h4>Manual Payment</h4>
                                                <p><?php echo $manualEmployees; ?> employees</p>
                                                <small>Friday Cash Distribution</small>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            <?php else: ?>
                                <p class="no-data">No employee data available.</p>
                            <?php endif; ?>
                        </div>
                    </div>

                    <!-- Current Payroll Status -->
                    <div class="dashboard-widget">
                        <div class="widget-header">
                            <h3>Current Payroll Status</h3>
                            <span class="widget-info">Week: <?php echo date('M j', strtotime($currentWeek['start'])); ?> - <?php echo date('M j', strtotime($currentWeek['end'])); ?></span>
                        </div>
                        <div class="widget-content">
                            <?php if (!empty($activeEmployees)): ?>
                                <div class="payroll-status-list">
                                    <?php 
                                    $includedCount = count(array_filter($activeEmployees, fn($emp) => $emp['payroll_status'] === 'included'));
                                    $totalCount = count($activeEmployees);
                                    ?>
                                    
                                    <div class="payroll-summary">
                                        <div class="summary-stat">
                                            <span class="summary-number"><?php echo $includedCount; ?></span>
                                            <span class="summary-label">Included</span>
                                        </div>
                                        <div class="summary-divider">/</div>
                                        <div class="summary-stat">
                                            <span class="summary-number"><?php echo $totalCount; ?></span>
                                            <span class="summary-label">Total</span>
                                        </div>
                                    </div>
                                    
                                    <?php if ($includedCount < $totalCount): ?>
                                        <div class="missing-employees">
                                            <h4>Not Yet Included:</h4>
                                            <?php foreach ($activeEmployees as $employee): ?>
                                                <?php if ($employee['payroll_status'] === 'not_included'): ?>
                                                    <div class="employee-item missing">
                                                        <span class="employee-icon">👤</span>
                                                        <span class="employee-name"><?php echo htmlspecialchars($employee['full_name']); ?></span>
                                                        <span class="employee-payment">
                                                            <?php echo $employee['payment_method'] === 'electronic' ? '💳' : '💵'; ?>
                                                        </span>
                                                    </div>
                                                <?php endif; ?>
                                            <?php endforeach; ?>
                                        </div>
                                    <?php else: ?>
                                        <div class="all-included">
                                            <div class="success-icon">✅</div>
                                            <p>All employees included in current payroll</p>
                                        </div>
                                    <?php endif; ?>
                                </div>
                            <?php else: ?>
                                <p class="no-data">No active employees found.</p>
                            <?php endif; ?>
                        </div>
                    </div>

                    <!-- Recent Uploads -->
                    <div class="dashboard-widget full-width">
                        <div class="widget-header">
                            <h3>Recent Uploads</h3>
                            <a href="<?php echo $baseUrl; ?>/dashboard/hr/history.php" class="widget-action">View All History</a>
                        </div>
                        <div class="widget-content">
                            <?php if (!empty($recentUploads)): ?>
                                <div class="uploads-list">
                                    <?php foreach (array_slice($recentUploads, 0, 5) as $upload): ?>
                                        <div class="upload-item">
                                            <div class="upload-icon">
                                                <?php 
                                                $statusIcons = [
                                                    'completed' => '✅',
                                                    'pending' => '⏳',
                                                    'processing' => '🔄',
                                                    'failed' => '❌'
                                                ];
                                                echo $statusIcons[$upload['processing_status']] ?? '📄';
                                                ?>
                                            </div>
                                            <div class="upload-info">
                                                <div class="upload-filename"><?php echo htmlspecialchars($upload['original_filename']); ?></div>
                                                <div class="upload-period">
                                                    Period: <?php echo date('M j', strtotime($upload['pay_period_start'])); ?> - 
                                                    <?php echo date('M j, Y', strtotime($upload['pay_period_end'])); ?>
                                                </div>
                                                <div class="upload-meta">
                                                    Uploaded: <?php echo date('M j, Y g:i A', strtotime($upload['upload_date'])); ?>
                                                    <?php if ($upload['total_employees_in_file']): ?>
                                                        • <?php echo $upload['total_employees_in_file']; ?> employees
                                                    <?php endif; ?>
                                                </div>
                                                <?php if ($upload['error_message']): ?>
                                                    <div class="upload-error">
                                                        <small>Error: <?php echo htmlspecialchars($upload['error_message']); ?></small>
                                                    </div>
                                                <?php endif; ?>
                                            </div>
                                            <div class="upload-status">
                                                <span class="status-badge status-<?php echo $upload['processing_status']; ?>">
                                                    <?php echo ucfirst($upload['processing_status']); ?>
                                                </span>
                                                <?php if ($upload['processing_status'] === 'completed' && $upload['successfully_processed']): ?>
                                                    <small><?php echo $upload['successfully_processed']; ?> processed</small>
                                                <?php endif; ?>
                                            </div>
                                        </div>
                                    <?php endforeach; ?>
                                </div>
                            <?php else: ?>
                                <div class="no-uploads">
                                    <div class="no-uploads-icon">📤</div>
                                    <h4>No Uploads Yet</h4>
                                    <p>Get started by uploading your first payroll file.</p>
                                    <a href="<?php echo $baseUrl; ?>/dashboard/hr/upload.php" class="btn btn-primary">Upload Payroll</a>
                                </div>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>

                <!-- Quick Actions -->
                <div class="quick-actions">
                    <h3>Quick Actions</h3>
                    <div class="action-grid">
                        <a href="<?php echo $baseUrl; ?>/dashboard/hr/upload.php" class="action-card">
                            <div class="action-icon">📤</div>
                            <div class="action-info">
                                <h4>Upload Payroll</h4>
                                <p>Upload weekly Excel payroll file</p>
                            </div>
                        </a>
                        
                        <a href="<?php echo $baseUrl; ?>/dashboard/hr/employees.php" class="action-card">
                            <div class="action-icon">👥</div>
                            <div class="action-info">
                                <h4>Employee List</h4>
                                <p>View and export active employees</p>
                            </div>
                        </a>
                        
                        <a href="<?php echo $baseUrl; ?>/dashboard/hr/history.php" class="action-card">
                            <div class="action-icon">📋</div>
                            <div class="action-info">
                                <h4>Upload History</h4>
                                <p>Review past payroll uploads</p>
                            </div>
                        </a>
                        
                        <a href="<?php echo $baseUrl; ?>/dashboard/hr/reports.php" class="action-card">
                            <div class="action-icon">📊</div>
                            <div class="action-info">
                                <h4>Reports</h4>
                                <p>Generate payroll reports</p>
                            </div>
                        </a>
                    </div>
                </div>
            </div>
        </main>
    </div>

    <style>
        .current-week-card {
            background: white;
            border-radius: 12px;
            padding: 30px;
            margin-bottom: 30px;
            box-shadow: 0 2px 10px rgba(0, 0, 0, 0.05);
        }
        
        .week-status {
            display: flex;
            align-items: center;
            gap: 20px;
        }
        
        .week-status.uploaded {
            border-left: 4px solid #27ae60;
        }
        
        .week-status.pending {
            border-left: 4px solid #f39c12;
        }
        
        .status-icon {
            font-size: 3rem;
            width: 80px;
            text-align: center;
        }
        
        .status-info {
            flex: 1;
        }
        
        .status-info h3 {
            margin: 0 0 10px 0;
            color: #2c3e50;
            font-size: 1.4rem;
        }
        
        .status-info p {
            margin: 5px 0;
            color: #7f8c8d;
        }
        
        .status-pending {
            color: #f39c12;
            font-weight: 600;
        }
        
        .week-info {
            text-align: right;
        }
        
        .week-label {
            color: #7f8c8d;
            font-size: 0.9rem;
        }
        
        .week-dates {
            color: #2c3e50;
            font-weight: 600;
            font-size: 1rem;
        }
        
        .employee-stats {
            display: flex;
            flex-direction: column;
            gap: 20px;
        }
        
        .employee-stat-item {
            text-align: center;
            padding: 15px;
            background: #f8f9fa;
            border-radius: 8px;
        }
        
        .employee-stat-item .stat-label {
            color: #7f8c8d;
            font-size: 0.9rem;
            margin-bottom: 5px;
        }
        
        .employee-stat-item .stat-value {
            color: #2c3e50;
            font-size: 2rem;
            font-weight: 600;
        }
        
        .payment-breakdown {
            display: flex;
            flex-direction: column;
            gap: 15px;
        }
        
        .payment-item {
            display: flex;
            align-items: center;
            gap: 12px;
            padding: 12px;
            background: #f8f9fa;
            border-radius: 6px;
        }
        
        .payment-icon {
            font-size: 1.5rem;
        }
        
        .payment-info h4 {
            margin: 0 0 3px 0;
            color: #2c3e50;
            font-size: 1rem;
        }
        
        .payment-info p {
            margin: 0 0 3px 0;
            color: #7f8c8d;
            font-size: 0.9rem;
        }
        
        .payment-info small {
            color: #95a5a6;
            font-size: 0.8rem;
        }
        
        .payroll-summary {
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 15px;
            margin-bottom: 20px;
            padding: 20px;
            background: #f8f9fa;
            border-radius: 8px;
        }
        
        .summary-stat {
            text-align: center;
        }
        
        .summary-number {
            display: block;
            font-size: 2rem;
            font-weight: 600;
            color: #2c3e50;
        }
        
        .summary-label {
            color: #7f8c8d;
            font-size: 0.9rem;
        }
        
        .summary-divider {
            font-size: 1.5rem;
            color: #bdc3c7;
        }
        
        .missing-employees h4 {
            margin: 0 0 15px 0;
            color: #e67e22;
            font-size: 1rem;
        }
        
        .employee-item {
            display: flex;
            align-items: center;
            gap: 10px;
            padding: 8px 12px;
            margin-bottom: 8px;
            background: #fff3cd;
            border-radius: 6px;
            border-left: 3px solid #f39c12;
        }
        
        .employee-icon {
            font-size: 1rem;
        }
        
        .employee-name {
            flex: 1;
            color: #2c3e50;
            font-weight: 500;
        }
        
        .all-included {
            text-align: center;
            padding: 30px;
        }
        
        .success-icon {
            font-size: 3rem;
            margin-bottom: 15px;
        }
        
        .uploads-list {
            display: flex;
            flex-direction: column;
            gap: 15px;
        }
        
        .upload-item {
            display: flex;
            align-items: flex-start;
            gap: 15px;
            padding: 15px;
            background: #f8f9fa;
            border-radius: 8px;
            border-left: 4px solid #3498db;
        }
        
        .upload-icon {
            font-size: 1.5rem;
            width: 30px;
            text-align: center;
            margin-top: 2px;
        }
        
        .upload-info {
            flex: 1;
        }
        
        .upload-filename {
            font-weight: 600;
            color: #2c3e50;
            margin-bottom: 5px;
        }
        
        .upload-period {
            color: #7f8c8d;
            font-size: 0.9rem;
            margin-bottom: 5px;
        }
        
        .upload-meta {
            color: #95a5a6;
            font-size: 0.85rem;
        }
        
        .upload-error {
            margin-top: 5px;
            color: #e74c3c;
        }
        
        .upload-status {
            text-align: right;
        }
        
        .upload-status small {
            display: block;
            color: #7f8c8d;
            font-size: 0.8rem;
            margin-top: 3px;
        }
        
        .no-uploads {
            text-align: center;
            padding: 40px;
        }
        
        .no-uploads-icon {
            font-size: 4rem;
            margin-bottom: 20px;
            opacity: 0.3;
        }
        
        .no-uploads h4 {
            color: #2c3e50;
            margin-bottom: 10px;
        }
        
        .no-uploads p {
            color: #7f8c8d;
            margin-bottom: 20px;
        }
        
        .status-badge {
            padding: 4px 12px;
            border-radius: 20px;
            font-size: 0.8rem;
            font-weight: 500;
            text-transform: uppercase;
            letter-spacing: 0.5px;
        }
        
        .status-completed {
            background: #d4edda;
            color: #155724;
        }
        
        .status-pending {
            background: #fff3cd;
            color: #856404;
        }
        
        .status-processing {
            background: #cce5ff;
            color: #004085;
        }
        
        .status-failed {
            background: #f8d7da;
            color: #721c24;
        }
        
        .no-data {
            text-align: center;
            color: #95a5a6;
            font-style: italic;
            padding: 30px;
        }
        
        @media (max-width: 768px) {
            .week-status {
                flex-direction: column;
                text-align: center;
                gap: 15px;
            }
            
            .status-actions {
                width: 100%;
            }
            
            .payroll-summary {
                flex-direction: column;
                gap: 10px;
            }
            
            .summary-divider {
                transform: rotate(90deg);
            }
            
            .upload-item {
                flex-direction: column;
                gap: 10px;
            }
            
            .upload-status {
                text-align: left;
            }
        }
    </style>
</body>
</html><?php
/**
 * File: /badz-tedz-payroll/dashboard/hr/index.php
 * HR Dashboard Main Page
 * Badz/Tedz Payroll System - Phase 2C
 */

require_once '../../config/database.php';
require_once '../../includes/classes/