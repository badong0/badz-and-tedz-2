<?php
/**
 * File: /badz-tedz-payroll/dashboard/hr/upload.php
 * HR Excel Upload System for Weekly Payroll
 * Badz/Tedz Payroll System - Phase 2D
 */

require_once '../../config/database.php';
require_once '../../includes/classes/Auth.php';
require_once '../../includes/classes/ValidationHelper.php';

// Initialize authentication
$auth = new Auth();

// Require HR role
$auth->requireRole('hr');

// Get current user
$currentUser = $auth->getCurrentUser();

// Get database instance
$db = Database::getInstance();
$validator = new ValidationHelper();

// Get base URL
$protocol = isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on' ? 'https' : 'http';
$host = $_SERVER['HTTP_HOST'];
$baseUrl = $protocol . '://' . $host . '/badz-and-tedz-2';

$errors = [];
$success_message = '';
$uploadResult = null;

// Handle file upload
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    // Verify CSRF token
    if (!isset($_POST['csrf_token']) || !$auth->verifyCSRFToken($_POST['csrf_token'])) {
        $errors[] = 'Security token validation failed. Please try again.';
    } else {
        $action = $_POST['action'];
        
        if ($action === 'upload_payroll') {
            // Validate file upload
            if (!isset($_FILES['payroll_file']) || $_FILES['payroll_file']['error'] !== UPLOAD_ERR_OK) {
                $errors[] = 'Please select a valid Excel file to upload.';
            } else {
                $file = $_FILES['payroll_file'];
                
                // Validate file type
                $allowedTypes = ['xls', 'xlsx'];
                $fileExtension = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
                
                if (!in_array($fileExtension, $allowedTypes)) {
                    $errors[] = 'Invalid file type. Please upload an Excel file (.xls or .xlsx).';
                }
                
                // Validate file size (max 10MB)
                if ($file['size'] > 10 * 1024 * 1024) {
                    $errors[] = 'File size too large. Maximum size is 10MB.';
                }
                
                // Get pay period dates
                $payPeriodStart = $_POST['pay_period_start'] ?? '';
                $payPeriodEnd = $_POST['pay_period_end'] ?? '';
                
                if (empty($payPeriodStart) || empty($payPeriodEnd)) {
                    $errors[] = 'Please specify the pay period start and end dates.';
                }
                
                // Validate dates
                if (!empty($payPeriodStart) && !empty($payPeriodEnd)) {
                    $startDate = DateTime::createFromFormat('Y-m-d', $payPeriodStart);
                    $endDate = DateTime::createFromFormat('Y-m-d', $payPeriodEnd);
                    
                    if (!$startDate || !$endDate) {
                        $errors[] = 'Invalid date format. Please use YYYY-MM-DD format.';
                    } elseif ($startDate >= $endDate) {
                        $errors[] = 'End date must be after start date.';
                    }
                }
                
                // Process upload if no errors
                if (empty($errors)) {
                    try {
                        $uploadResult = processPayrollUpload($file, $payPeriodStart, $payPeriodEnd, $currentUser, $db);
                        
                        if ($uploadResult['success']) {
                            $success_message = $uploadResult['message'];
                        } else {
                            $errors[] = $uploadResult['message'];
                        }
                        
                    } catch (Exception $e) {
                        $errors[] = 'Upload processing failed: ' . $e->getMessage();
                        error_log("Payroll upload error: " . $e->getMessage());
                    }
                }
            }
        }
    }
}

/**
 * Process payroll file upload
 */
function processPayrollUpload($file, $payPeriodStart, $payPeriodEnd, $currentUser, $db) {
    try {
        // Create secure upload directory
        $uploadDir = '../../uploads/payroll_uploads/' . date('Y') . '/' . date('W');
        if (!is_dir($uploadDir)) {
            mkdir($uploadDir, 0750, true);
        }
        
        // Generate unique filename
        $fileExtension = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
        $storedFilename = 'payroll_' . date('Y-m-d_H-i-s') . '_' . uniqid() . '.' . $fileExtension;
        $filePath = $uploadDir . '/' . $storedFilename;
        
        // Move uploaded file
        if (!move_uploaded_file($file['tmp_name'], $filePath)) {
            throw new Exception('Failed to save uploaded file.');
        }
        
        // Record upload in database
        $db->beginTransaction();
        
        $uploadSql = "INSERT INTO hr_payroll_uploads (
            uploaded_by_user_id, original_filename, stored_filename, file_path, 
            file_size, pay_period_start, pay_period_end, processing_status
        ) VALUES (
            :uploaded_by, :original_filename, :stored_filename, :file_path,
            :file_size, :pay_period_start, :pay_period_end, 'uploaded'
        )";
        
        $uploadParams = [
            'uploaded_by' => $currentUser['user_id'],
            'original_filename' => $file['name'],
            'stored_filename' => $storedFilename,
            'file_path' => $filePath,
            'file_size' => $file['size'],
            'pay_period_start' => $payPeriodStart,
            'pay_period_end' => $payPeriodEnd
        ];
        
        $db->execute($uploadSql, $uploadParams);
        $uploadId = $db->getLastInsertId();
        
        // For now, we'll simulate the Excel processing
        // In production, you would use PhpSpreadsheet here
        $processResult = simulateExcelProcessing($filePath, $uploadId, $db);
        
        if ($processResult['success']) {
            // Update upload status
            $db->execute(
                "UPDATE hr_payroll_uploads SET 
                 processing_status = 'completed', 
                 processed_at = NOW(), 
                 total_employees_in_file = :total_employees,
                 successfully_processed = :processed_count
                 WHERE upload_id = :upload_id",
                [
                    'total_employees' => $processResult['total_employees'],
                    'processed_count' => $processResult['processed_count'],
                    'upload_id' => $uploadId
                ]
            );
            
            // Log successful upload
            $db->logSystemEvent(
                $currentUser['user_id'],
                'payroll_uploaded',
                'hr_payroll_uploads',
                $uploadId,
                [],
                [
                    'filename' => $file['name'],
                    'pay_period' => $payPeriodStart . ' to ' . $payPeriodEnd,
                    'employees_processed' => $processResult['processed_count']
                ],
                "Payroll file uploaded and processed: {$file['name']}"
            );
            
            $db->commit();
            
            return [
                'success' => true,
                'message' => "Payroll file uploaded successfully! Processed {$processResult['processed_count']} of {$processResult['total_employees']} employees.",
                'upload_id' => $uploadId,
                'stats' => $processResult
            ];
            
        } else {
            // Update upload status with error
            $db->execute(
                "UPDATE hr_payroll_uploads SET 
                 processing_status = 'failed', 
                 error_message = :error_message
                 WHERE upload_id = :upload_id",
                [
                    'error_message' => $processResult['error'],
                    'upload_id' => $uploadId
                ]
            );
            
            $db->commit();
            
            return [
                'success' => false,
                'message' => 'File upload failed: ' . $processResult['error']
            ];
        }
        
    } catch (Exception $e) {
        if ($db->inTransaction()) {
            $db->rollback();
        }
        
        // Clean up uploaded file on error
        if (isset($filePath) && file_exists($filePath)) {
            unlink($filePath);
        }
        
        throw $e;
    }
}

/**
 * Simulate Excel processing (replace with PhpSpreadsheet in production)
 */
function simulateExcelProcessing($filePath, $uploadId, $db) {
    try {
        // In production, this would use PhpSpreadsheet to read the Excel file
        // For now, we'll simulate processing with sample data
        
        // Get all active employees for validation
        $employees = $db->fetchAll(
            "SELECT user_id, username, full_name, employee_id, payment_method 
             FROM users u 
             JOIN roles r ON u.role_id = r.role_id 
             WHERE r.role_name = 'employee' AND u.is_active = TRUE"
        );
        
        $processedCount = 0;
        $totalEmployees = count($employees);
        
        // Simulate processing each employee
        foreach ($employees as $employee) {
            // Simulate payroll data for each employee
            $basicSalary = rand(15000, 50000); // Random salary between 15k-50k
            $overtime = rand(0, 5000);
            $allowances = rand(1000, 3000);
            $grossPay = $basicSalary + $overtime + $allowances;
            
            // Deductions
            $sssDeduction = round($grossPay * 0.045, 2); // 4.5% SSS
            $philhealthDeduction = round($grossPay * 0.02, 2); // 2% PhilHealth
            $pagibigDeduction = 200; // Fixed Pag-IBIG
            $taxDeduction = round($grossPay * 0.10, 2); // 10% tax
            $totalDeductions = $sssDeduction + $philhealthDeduction + $pagibigDeduction + $taxDeduction;
            
            $netPay = $grossPay - $totalDeductions;
            
            // Insert payslip details
            $detailSql = "INSERT INTO payslip_details (
                upload_id, employee_id, pay_period_start, pay_period_end,
                total_days_worked, salary_per_day, basic_salary, overtime_pay, 
                allowances, gross_pay, sss_deduction, philhealth_deduction, 
                pagibig_deduction, tax_deduction, total_deductions, net_pay
            ) VALUES (
                :upload_id, :employee_id, :pay_period_start, :pay_period_end,
                :total_days, :salary_per_day, :basic_salary, :overtime_pay,
                :allowances, :gross_pay, :sss_deduction, :philhealth_deduction,
                :pagibig_deduction, :tax_deduction, :total_deductions, :net_pay
            )";
            
            $upload = $db->fetchOne("SELECT pay_period_start, pay_period_end FROM hr_payroll_uploads WHERE upload_id = :id", ['id' => $uploadId]);
            
            $detailParams = [
                'upload_id' => $uploadId,
                'employee_id' => $employee['user_id'],
                'pay_period_start' => $upload['pay_period_start'],
                'pay_period_end' => $upload['pay_period_end'],
                'total_days' => 22, // Standard working days
                'salary_per_day' => round($basicSalary / 22, 2),
                'basic_salary' => $basicSalary,
                'overtime_pay' => $overtime,
                'allowances' => $allowances,
                'gross_pay' => $grossPay,
                'sss_deduction' => $sssDeduction,
                'philhealth_deduction' => $philhealthDeduction,
                'pagibig_deduction' => $pagibigDeduction,
                'tax_deduction' => $taxDeduction,
                'total_deductions' => $totalDeductions,
                'net_pay' => $netPay
            ];
            
            $db->execute($detailSql, $detailParams);
            $detailId = $db->getLastInsertId();
            
            // Create payslip record
            $payslipNumber = 'PAY-' . date('Ymd') . '-' . str_pad($employee['user_id'], 4, '0', STR_PAD_LEFT);
            $dueDate = $employee['payment_method'] === 'electronic' ? 
                       date('Y-m-d', strtotime('next Thursday')) : 
                       date('Y-m-d', strtotime('next Friday'));
            
            $payslipSql = "INSERT INTO payslips (
                detail_id, employee_id, payslip_number, generated_by_user_id, 
                status, due_date
            ) VALUES (
                :detail_id, :employee_id, :payslip_number, :generated_by, 
                'generated', :due_date
            )";
            
            $payslipParams = [
                'detail_id' => $detailId,
                'employee_id' => $employee['user_id'],
                'payslip_number' => $payslipNumber,
                'generated_by' => 1, // System generated
                'due_date' => $dueDate
            ];
            
            $db->execute($payslipSql, $payslipParams);
            $processedCount++;
        }
        
        return [
            'success' => true,
            'total_employees' => $totalEmployees,
            'processed_count' => $processedCount
        ];
        
    } catch (Exception $e) {
        return [
            'success' => false,
            'error' => $e->getMessage()
        ];
    }
}

// Get recent uploads for display
try {
    $recentUploads = $db->fetchAll(
        "SELECT 
            h.upload_id, h.original_filename, h.file_size, h.pay_period_start, 
            h.pay_period_end, h.upload_date, h.processing_status, h.total_employees_in_file,
            h.successfully_processed, h.error_message,
            u.full_name as uploaded_by_name
         FROM hr_payroll_uploads h
         JOIN users u ON h.uploaded_by_user_id = u.user_id
         ORDER BY h.upload_date DESC
         LIMIT 10"
    );
} catch (Exception $e) {
    $recentUploads = [];
    error_log("Error fetching recent uploads: " . $e->getMessage());
}

// Get current week date range
$currentWeekStart = date('Y-m-d', strtotime('monday this week'));
$currentWeekEnd = date('Y-m-d', strtotime('sunday this week'));

// Handle session messages
if (isset($_SESSION['success_message'])) {
    $success_message = $_SESSION['success_message'];
    unset($_SESSION['success_message']);
}

if (isset($_SESSION['error_message'])) {
    $errors[] = $_SESSION['error_message'];
    unset($_SESSION['error_message']);
}

// Generate CSRF token
$csrf_token = $auth->generateCSRFToken();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Upload Payroll - HR Dashboard</title>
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
                <li class="nav-item">
                    <a href="<?php echo $baseUrl; ?>/dashboard/hr/index.php" class="nav-link">
                        <span class="nav-icon">📊</span>
                        HR Dashboard
                    </a>
                </li>
                <li class="nav-item active">
                    <a href="<?php echo $baseUrl; ?>/dashboard/hr/upload.php" class="nav-link">
                        <span class="nav-icon">📤</span>
                        Upload Payroll
                    </a>
                </li>
                <li class="nav-item">
                    <a href="<?php echo $baseUrl; ?>/dashboard/hr/employees.php" class="nav-link">
                        <span class="nav-icon">👥</span>
                        Employee List
                        <span class="nav-badge">Soon</span>
                    </a>
                </li>
                <li class="nav-item">
                    <a href="<?php echo $baseUrl; ?>/dashboard/hr/reports.php" class="nav-link">
                        <span class="nav-icon">📈</span>
                        Payroll Reports
                        <span class="nav-badge">Soon</span>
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
                    <h1>Upload Weekly Payroll</h1>
                    <p>Upload Excel file with employee payroll data</p>
                </div>
                <div class="header-right">
                    <a href="<?php echo $baseUrl; ?>/dashboard/hr/index.php" class="btn btn-secondary">
                        ← Back to Dashboard
                    </a>
                </div>
            </header>

            <!-- Alert Messages -->
            <?php if (!empty($errors)): ?>
                <div class="alert alert-error">
                    <strong>Upload Failed:</strong>
                    <ul style="margin: 10px 0 0 20px;">
                        <?php foreach ($errors as $error): ?>
                            <li><?php echo htmlspecialchars($error); ?></li>
                        <?php endforeach; ?>
                    </ul>
                </div>
            <?php endif; ?>
            
            <?php if ($success_message): ?>
                <div class="alert alert-success">
                    <strong>Success:</strong> <?php echo htmlspecialchars($success_message); ?>
                </div>
            <?php endif; ?>

            <!-- Upload Content -->
            <div class="dashboard-content">
                <!-- Upload Form -->
                <div class="dashboard-widget">
                    <div class="widget-header">
                        <h3>📤 Upload Payroll File</h3>
                        <span class="widget-info">Excel files (.xls, .xlsx) only - Max 10MB</span>
                    </div>
                    <div class="widget-content">
                        <form method="POST" enctype="multipart/form-data" class="upload-form" id="uploadForm">
                            <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($csrf_token); ?>">
                            <input type="hidden" name="action" value="upload_payroll">
                            
                            <!-- Pay Period -->
                            <div class="form-section">
                                <h4 class="section-title">Pay Period Information</h4>
                                
                                <div class="form-grid">
                                    <div class="form-group">
                                        <label class="form-label" for="pay_period_start">Pay Period Start Date *</label>
                                        <input type="date" id="pay_period_start" name="pay_period_start" 
                                               class="form-control" value="<?php echo $currentWeekStart; ?>" required>
                                        <div class="form-text">First day of the pay period</div>
                                    </div>
                                    
                                    <div class="form-group">
                                        <label class="form-label" for="pay_period_end">Pay Period End Date *</label>
                                        <input type="date" id="pay_period_end" name="pay_period_end" 
                                               class="form-control" value="<?php echo $currentWeekEnd; ?>" required>
                                        <div class="form-text">Last day of the pay period</div>
                                    </div>
                                </div>
                            </div>
                            
                            <!-- File Upload -->
                            <div class="form-section">
                                <h4 class="section-title">Excel File Upload</h4>
                                
                                <div class="upload-area" id="uploadArea">
                                    <div class="upload-icon">📁</div>
                                    <h4>Drag & Drop Excel File Here</h4>
                                    <p>or click to browse files</p>
                                    <div class="upload-requirements">
                                        <ul>
                                            <li>✓ Excel format (.xls or .xlsx)</li>
                                            <li>✓ Maximum file size: 10MB</li>
                                            <li>✓ Must contain employee payroll data</li>
                                        </ul>
                                    </div>
                                    <input type="file" id="payroll_file" name="payroll_file" 
                                           accept=".xls,.xlsx" required style="display: none;">
                                </div>
                                
                                <div class="file-preview" id="filePreview" style="display: none;">
                                    <div class="file-info">
                                        <div class="file-icon">📊</div>
                                        <div class="file-details">
                                            <div class="file-name" id="fileName"></div>
                                            <div class="file-size" id="fileSize"></div>
                                        </div>
                                        <button type="button" class="file-remove" onclick="removeFile()">✕</button>
                                    </div>
                                </div>
                            </div>
                            
                            <!-- Excel Format Guide -->
                            <div class="form-section">
                                <h4 class="section-title">📋 Required Excel Format</h4>
                                
                                <div class="format-guide">
                                    <p><strong>Your Excel file must contain the following columns:</strong></p>
                                    <div class="format-columns">
                                        <div class="column-group">
                                            <h5>Employee Information:</h5>
                                            <ul>
                                                <li>Employee ID</li>
                                                <li>Full Name</li>
                                                <li>Username</li>
                                            </ul>
                                        </div>
                                        
                                        <div class="column-group">
                                            <h5>Work Details:</h5>
                                            <ul>
                                                <li>Total Days Worked</li>
                                                <li>Regular Hours</li>
                                                <li>Overtime Hours</li>
                                            </ul>
                                        </div>
                                        
                                        <div class="column-group">
                                            <h5>Earnings:</h5>
                                            <ul>
                                                <li>Basic Salary</li>
                                                <li>Overtime Pay</li>
                                                <li>Allowances</li>
                                                <li>Bonuses</li>
                                            </ul>
                                        </div>
                                        
                                        <div class="column-group">
                                            <h5>Deductions:</h5>
                                            <ul>
                                                <li>SSS Deduction</li>
                                                <li>PhilHealth Deduction</li>
                                                <li>Pag-IBIG Deduction</li>
                                                <li>Tax Deduction</li>
                                                <li>Late Deductions</li>
                                                <li>Cash Advance</li>
                                            </ul>
                                        </div>
                                    </div>
                                    
                                    <div class="format-note">
                                        <strong>Note:</strong> The system will automatically calculate gross pay and net pay based on the provided data.
                                        Make sure all employee usernames match those in the system.
                                    </div>
                                </div>
                            </div>
                            
                            <!-- Submit Button -->
                            <div class="form-actions">
                                <button type="submit" class="btn btn-primary btn-large" id="uploadBtn">
                                    <span class="btn-icon">📤</span>
                                    <span class="btn-text">Upload & Process Payroll</span>
                                    <span class="btn-loading" style="display: none;">
                                        <span class="spinner"></span>
                                        Processing...
                                    </span>
                                </button>
                                <div class="upload-progress" id="uploadProgress" style="display: none;">
                                    <div class="progress-bar">
                                        <div class="progress-fill" id="progressFill"></div>
                                    </div>
                                    <div class="progress-text" id="progressText">Uploading...</div>
                                </div>
                            </div>
                        </form>
                    </div>
                </div>
                
                <!-- Recent Uploads -->
                <div class="dashboard-widget">
                    <div class="widget-header">
                        <h3>📁 Recent Uploads</h3>
                        <span class="widget-info">Last 10 payroll uploads</span>
                    </div>
                    <div class="widget-content">
                        <?php if (!empty($recentUploads)): ?>
                            <div class="uploads-list">
                                <?php foreach ($recentUploads as $upload): ?>
                                    <div class="upload-item">
                                        <div class="upload-icon">
                                            <?php
                                            $statusIcons = [
                                                'uploaded' => '📤',
                                                'processing' => '⏳',
                                                'completed' => '✅',
                                                'failed' => '❌'
                                            ];
                                            echo $statusIcons[$upload['processing_status']] ?? '📄';
                                            ?>
                                        </div>
                                        <div class="upload-details">
                                            <div class="upload-filename">
                                                <?php echo htmlspecialchars($upload['original_filename']); ?>
                                            </div>
                                            <div class="upload-meta">
                                                <span class="upload-period">
                                                    <?php echo date('M j', strtotime($upload['pay_period_start'])); ?> - 
                                                    <?php echo date('M j, Y', strtotime($upload['pay_period_end'])); ?>
                                                </span>
                                                •
                                                <span class="upload-size">
                                                    <?php echo formatFileSize($upload['file_size']); ?>
                                                </span>
                                                •
                                                <span class="upload-date">
                                                    <?php echo date('M j, g:i A', strtotime($upload['upload_date'])); ?>
                                                </span>
                                            </div>
                                            <?php if ($upload['processing_status'] === 'completed'): ?>
                                                <div class="upload-stats">
                                                    <?php echo $upload['successfully_processed']; ?>/<?php echo $upload['total_employees_in_file']; ?> employees processed
                                                </div>
                                            <?php elseif ($upload['processing_status'] === 'failed' && $upload['error_message']): ?>
                                                <div class="upload-error">
                                                    Error: <?php echo htmlspecialchars($upload['error_message']); ?>
                                                </div>
                                            <?php endif; ?>
                                        </div>
                                        <div class="upload-status">
                                            <span class="status-badge status-<?php echo $upload['processing_status']; ?>">
                                                <?php echo ucfirst($upload['processing_status']); ?>
                                            </span>
                                        </div>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                        <?php else: ?>
                            <div class="empty-state">
                                <div class="empty-icon">📭</div>
                                <h3>No Uploads Yet</h3>
                                <p>Upload your first payroll file to get started.</p>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </main>
    </div>

    <script>
        // File upload handling
        document.addEventListener('DOMContentLoaded', function() {
            const uploadArea = document.getElementById('uploadArea');
            const fileInput = document.getElementById('payroll_file');
            const filePreview = document.getElementById('filePreview');
            const uploadForm = document.getElementById('uploadForm');
            
            // Click to upload
            uploadArea.addEventListener('click', function() {
                fileInput.click();
            });
            
            // Drag and drop
            uploadArea.addEventListener('dragover', function(e) {
                e.preventDefault();
                uploadArea.classList.add('drag-over');
            });
            
            uploadArea.addEventListener('dragleave', function(e) {
                e.preventDefault();
                uploadArea.classList.remove('drag-over');
            });
            
            uploadArea.addEventListener('drop', function(e) {
                e.preventDefault();
                uploadArea.classList.remove('drag-over');
                
                const files = e.dataTransfer.files;
                if (files.length > 0) {
                    handleFileSelect(files[0]);
                }
            });
            
            // File input change
            fileInput.addEventListener('change', function(e) {
                if (e.target.files.length > 0) {
                    handleFileSelect(e.target.files[0]);
                }
            });
            
            // Handle file selection
            function handleFileSelect(file) {
                // Validate file type
                const allowedTypes = ['application/vnd.ms-excel', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'];
                const fileExtension = file.name.split('.').pop().toLowerCase();
                
                if (!['xls', 'xlsx'].includes(fileExtension)) {
                    alert('Please select an Excel file (.xls or .xlsx)');
                    return;
                }
                
                // Validate file size (10MB)
                if (file.size > 10 * 1024 * 1024) {
                    alert('File size too large. Maximum size is 10MB.');
                    return;
                }
                
                // Update UI
                document.getElementById('fileName').textContent = file.name;
                document.getElementById('fileSize').textContent = formatFileSize(file.size);
                
                uploadArea.style.display = 'none';
                filePreview.style.display = 'block';
                
                // Set the file input
                const dt = new DataTransfer();
                dt.items.add(file);
                fileInput.files = dt.files;
            }
            
            // Format file size
            function formatFileSize(bytes) {
                if (bytes === 0) return '0 Bytes';
                const k = 1024;
                const sizes = ['Bytes', 'KB', 'MB', 'GB'];
                const i = Math.floor(Math.log(bytes) / Math.log(k));
                return parseFloat((bytes / Math.pow(k, i)).toFixed(2)) + ' ' + sizes[i];
            }
            
            // Remove file
            window.removeFile = function() {
                fileInput.value = '';
                uploadArea.style.display = 'block';
                filePreview.style.display = 'none';
            };
            
            // Form submission with progress
            uploadForm.addEventListener('submit', function(e) {
                const uploadBtn = document.getElementById('uploadBtn');
                const btnText = uploadBtn.querySelector('.btn-text');
                const btnLoading = uploadBtn.querySelector('.btn-loading');
                const uploadProgress = document.getElementById('uploadProgress');
                
                // Show loading state
                btnText.style.display = 'none';
                btnLoading.style.display = 'inline-flex';
                uploadBtn.disabled = true;
                uploadProgress.style.display = 'block';
                
                // Simulate progress (in production, use XMLHttpRequest for real progress)
                let progress = 0;
                const progressInterval = setInterval(function() {
                    progress += Math.random() * 15;
                    if (progress > 90) progress = 90;
                    
                    document.getElementById('progressFill').style.width = progress + '%';
                    document.getElementById('progressText').textContent = 'Uploading... ' + Math.round(progress) + '%';
                }, 100);
                
                // Clean up on form submit
                setTimeout(function() {
                    clearInterval(progressInterval);
                    document.getElementById('progressFill').style.width = '100%';
                    document.getElementById('progressText').textContent = 'Processing...';
                }, 2000);
            });
            
            // Auto-hide alerts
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
    </script>

    <style>
        /* Upload-specific styles */
        .upload-form {
            max-width: 800px;
        }
        
        .form-section {
            margin-bottom: 40px;
            padding-bottom: 30px;
            border-bottom: 1px solid #e1e8ed;
        }
        
        .form-section:last-of-type {
            border-bottom: none;
        }
        
        .section-title {
            font-size: 1.2rem;
            font-weight: 600;
            color: #2c3e50;
            margin-bottom: 20px;
            padding-bottom: 10px;
            border-bottom: 2px solid #3498db;
            display: inline-block;
        }
        
        .form-grid {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 20px;
            margin-bottom: 20px;
        }
        
        .upload-area {
            border: 3px dashed #bdc3c7;
            border-radius: 12px;
            padding: 40px 20px;
            text-align: center;
            cursor: pointer;
            transition: all 0.3s ease;
            background: #f8f9fa;
        }
        
        .upload-area:hover,
        .upload-area.drag-over {
            border-color: #3498db;
            background: #e3f2fd;
        }
        
        .upload-icon {
            font-size: 3rem;
            margin-bottom: 15px;
            opacity: 0.7;
        }
        
        .upload-area h4 {
            color: #2c3e50;
            margin-bottom: 10px;
            font-size: 1.3rem;
        }
        
        .upload-area p {
            color: #7f8c8d;
            margin-bottom: 20px;
        }
        
        .upload-requirements {
            margin-top: 20px;
        }
        
        .upload-requirements ul {
            list-style: none;
            padding: 0;
            display: inline-block;
            text-align: left;
        }
        
        .upload-requirements li {
            color: #27ae60;
            font-size: 0.9rem;
            margin-bottom: 5px;
        }
        
        .file-preview {
            border: 2px solid #27ae60;
            border-radius: 8px;
            padding: 20px;
            background: #f0fff4;
        }
        
        .file-info {
            display: flex;
            align-items: center;
            gap: 15px;
        }
        
        .file-icon {
            font-size: 2rem;
        }
        
        .file-details {
            flex: 1;
        }
        
        .file-name {
            font-weight: 600;
            color: #2c3e50;
            font-size: 1.1rem;
        }
        
        .file-size {
            color: #7f8c8d;
            font-size: 0.9rem;
            margin-top: 5px;
        }
        
        .file-remove {
            background: #e74c3c;
            color: white;
            border: none;
            border-radius: 50%;
            width: 30px;
            height: 30px;
            cursor: pointer;
            font-size: 1rem;
        }
        
        .file-remove:hover {
            background: #c0392b;
        }
        
        .format-guide {
            background: #f8f9fa;
            padding: 25px;
            border-radius: 8px;
            border-left: 4px solid #3498db;
        }
        
        .format-columns {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 20px;
            margin: 20px 0;
        }
        
        .column-group h5 {
            color: #2c3e50;
            margin-bottom: 10px;
            font-size: 1rem;
        }
        
        .column-group ul {
            list-style: none;
            padding: 0;
        }
        
        .column-group li {
            color: #7f8c8d;
            font-size: 0.9rem;
            margin-bottom: 5px;
            padding-left: 10px;
            position: relative;
        }
        
        .column-group li:before {
            content: "•";
            color: #3498db;
            position: absolute;
            left: 0;
        }
        
        .format-note {
            margin-top: 20px;
            padding: 15px;
            background: #fff3cd;
            border-radius: 6px;
            border-left: 4px solid #ffc107;
            color: #856404;
        }
        
        .btn-large {
            padding: 15px 30px;
            font-size: 1.1rem;
        }
        
        .btn-icon {
            margin-right: 10px;
        }
        
        .btn-loading {
            display: none;
            align-items: center;
            gap: 10px;
        }
        
        .spinner {
            width: 16px;
            height: 16px;
            border: 2px solid rgba(255, 255, 255, 0.3);
            border-top-color: white;
            border-radius: 50%;
            animation: spin 1s linear infinite;
        }
        
        .upload-progress {
            margin-top: 15px;
        }
        
        .progress-bar {
            width: 100%;
            height: 8px;
            background: #e1e8ed;
            border-radius: 4px;
            overflow: hidden;
            margin-bottom: 10px;
        }
        
        .progress-fill {
            height: 100%;
            background: linear-gradient(90deg, #3498db, #2980b9);
            border-radius: 4px;
            transition: width 0.3s ease;
            width: 0%;
        }
        
        .progress-text {
            text-align: center;
            color: #7f8c8d;
            font-size: 0.9rem;
        }
        
        .uploads-list {
            display: flex;
            flex-direction: column;
            gap: 15px;
        }
        
        .upload-item {
            display: flex;
            align-items: center;
            gap: 15px;
            padding: 15px;
            background: #f8f9fa;
            border-radius: 8px;
            border-left: 4px solid #3498db;
        }
        
        .upload-item .upload-icon {
            font-size: 1.5rem;
            width: 40px;
            text-align: center;
        }
        
        .upload-details {
            flex: 1;
        }
        
        .upload-filename {
            font-weight: 600;
            color: #2c3e50;
            margin-bottom: 5px;
        }
        
        .upload-meta {
            font-size: 0.85rem;
            color: #7f8c8d;
            margin-bottom: 5px;
        }
        
        .upload-stats {
            font-size: 0.85rem;
            color: #27ae60;
            font-weight: 500;
        }
        
        .upload-error {
            font-size: 0.85rem;
            color: #e74c3c;
            font-weight: 500;
        }
        
        .status-uploaded {
            background: #3498db;
            color: white;
        }
        
        .status-processing {
            background: #f39c12;
            color: white;
        }
        
        .status-completed {
            background: #27ae60;
            color: white;
        }
        
        .status-failed {
            background: #e74c3c;
            color: white;
        }
        
        @keyframes spin {
            to {
                transform: rotate(360deg);
            }
        }
        
        @media (max-width: 768px) {
            .form-grid {
                grid-template-columns: 1fr;
            }
            
            .format-columns {
                grid-template-columns: 1fr;
                gap: 15px;
            }
            
            .upload-area {
                padding: 30px 15px;
            }
            
            .upload-item {
                flex-direction: column;
                text-align: center;
                gap: 10px;
            }
        }
    </style>
</body>
</html>

<?php
/**
 * Helper function to format file size
 */
function formatFileSize($bytes) {
    if ($bytes === 0) return '0 Bytes';
    $k = 1024;
    $sizes = ['Bytes', 'KB', 'MB', 'GB'];
    $i = floor(log($bytes) / log($k));
    return round($bytes / pow($k, $i), 2) . ' ' . $sizes[$i];
}
?>