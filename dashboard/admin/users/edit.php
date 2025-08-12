<?php
/**
 * File: /badz-tedz-payroll/dashboard/admin/users/edit.php
 * Edit User Page
 * Badz/Tedz Payroll System - Phase 2A
 */

require_once '../../../config/database.php';
require_once '../../../includes/classes/Auth.php';
require_once '../../../includes/classes/ValidationHelper.php';

// Initialize authentication
$auth = new Auth();
$auth->requireRole('admin');

// Get current user and database
$currentUser = $auth->getCurrentUser();
$db = Database::getInstance();
$validator = new ValidationHelper();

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

// Initialize variables
$formData = [];
$errors = [];
$success_message = '';

// Handle form submission
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!isset($_POST['csrf_token']) || !$auth->verifyCSRFToken($_POST['csrf_token'])) {
        $errors[] = 'Security token validation failed. Please try again.';
    } else {
        // Get form data
        $formData = [
            'full_name' => trim($_POST['full_name'] ?? ''),
            'employee_id' => trim($_POST['employee_id'] ?? ''),
            'role_id' => (int)($_POST['role_id'] ?? 0),
            'primary_branch_id' => (int)($_POST['primary_branch_id'] ?? 0) ?: null,
            'payment_method' => $_POST['payment_method'] ?? 'electronic',
            'bank_account_number' => trim($_POST['bank_account_number'] ?? ''),
            'bank_name' => trim($_POST['bank_name'] ?? '') ?: 'RCBC',
            'email' => trim($_POST['email'] ?? ''),
            'phone' => trim($_POST['phone'] ?? ''),
            'is_active' => isset($_POST['is_active']) ? 1 : 0,
            'branch_assignments' => $_POST['branch_assignments'] ?? []
        ];

        // Validate required fields
        if (empty($formData['full_name'])) {
            $errors[] = 'Full name is required';
        }
        if (!$formData['role_id']) {
            $errors[] = 'Role is required';
        }

        // Validate electronic employee bank account
        if ($formData['role_id'] == 4 && $formData['payment_method'] === 'electronic') {
            if (empty($formData['bank_account_number'])) {
                $errors[] = 'Bank account number is required for electronic payment employees';
            }
        }

        // Check for duplicate employee ID
        if (!empty($formData['employee_id'])) {
            $existing = $db->fetchOne(
                "SELECT user_id FROM users WHERE employee_id = :employee_id AND user_id != :current_user_id",
                ['employee_id' => $formData['employee_id'], 'current_user_id' => $userId]
            );
            if ($existing) {
                $errors[] = 'Employee ID already exists';
            }
        }

        if (empty($errors)) {
            try {
                $db->beginTransaction();

                // Get old data for logging
                $oldData = $db->fetchOne("SELECT * FROM users WHERE user_id = :user_id", ['user_id' => $userId]);

                // Update user
                $updateSql = "UPDATE users SET 
                    full_name = :full_name,
                    employee_id = :employee_id,
                    role_id = :role_id,
                    primary_branch_id = :primary_branch_id,
                    payment_method = :payment_method,
                    bank_account_number = :bank_account_number,
                    bank_name = :bank_name,
                    email = :email,
                    phone = :phone,
                    is_active = :is_active
                    WHERE user_id = :user_id";

                $updateParams = [
                    'full_name' => $formData['full_name'],
                    'employee_id' => $formData['employee_id'] ?: null,
                    'role_id' => $formData['role_id'],
                    'primary_branch_id' => $formData['primary_branch_id'],
                    'payment_method' => $formData['payment_method'],
                    'bank_account_number' => $formData['bank_account_number'] ?: null,
                    'bank_name' => $formData['bank_name'],
                    'email' => $formData['email'] ?: null,
                    'phone' => $formData['phone'] ?: null,
                    'is_active' => $formData['is_active'],
                    'user_id' => $userId
                ];

                $db->execute($updateSql, $updateParams);

                // Update branch assignments
                $db->execute("DELETE FROM user_branch_assignments WHERE user_id = :user_id", ['user_id' => $userId]);
                if (!empty($formData['branch_assignments'])) {
                    foreach ($formData['branch_assignments'] as $branchId) {
                        $branchId = (int)$branchId;
                        if ($branchId > 0) {
                            $db->execute(
                                "INSERT INTO user_branch_assignments (user_id, branch_id, assigned_by_user_id) VALUES (:user_id, :branch_id, :assigned_by)",
                                ['user_id' => $userId, 'branch_id' => $branchId, 'assigned_by' => $currentUser['user_id']]
                            );
                        }
                    }
                }

                // Log the update
                $db->logSystemEvent(
                    $currentUser['user_id'],
                    'user_updated',
                    'users',
                    $userId,
                    ['username' => $oldData['username']],
                    ['full_name' => $formData['full_name'], 'role_id' => $formData['role_id']],
                    "User updated: {$oldData['username']}"
                );

                $db->commit();
                $_SESSION['success_message'] = "User '{$formData['full_name']}' updated successfully!";
                header("Location: {$baseUrl}/dashboard/admin/users/index.php");
                exit;

            } catch (Exception $e) {
                if ($db->inTransaction()) {
                    $db->rollback();
                }
                $errors[] = "Failed to update user: " . $e->getMessage();
            }
        }
    }
}

// Load user data
try {
    $user = $db->fetchOne("
        SELECT u.*, r.role_name, b.branch_name 
        FROM users u 
        JOIN roles r ON u.role_id = r.role_id 
        LEFT JOIN branches b ON u.primary_branch_id = b.branch_id 
        WHERE u.user_id = :user_id
    ", ['user_id' => $userId]);

    if (!$user) {
        $_SESSION['error_message'] = 'User not found.';
        header("Location: {$baseUrl}/dashboard/admin/users/index.php");
        exit;
    }

    // Don't allow editing yourself
    if ($user['user_id'] == $currentUser['user_id']) {
        $_SESSION['error_message'] = 'You cannot edit your own account from this page.';
        header("Location: {$baseUrl}/dashboard/admin/users/index.php");
        exit;
    }

    // Load current branch assignments
    $currentBranches = $db->fetchAll(
        "SELECT branch_id FROM user_branch_assignments WHERE user_id = :user_id AND is_active = TRUE",
        ['user_id' => $userId]
    );
    $currentBranchIds = array_column($currentBranches, 'branch_id');

    // If no form data submitted, populate with current data
    if (empty($formData)) {
        $formData = [
            'full_name' => $user['full_name'],
            'employee_id' => $user['employee_id'],
            'role_id' => $user['role_id'],
            'primary_branch_id' => $user['primary_branch_id'],
            'payment_method' => $user['payment_method'],
            'bank_account_number' => $user['bank_account_number'],
            'bank_name' => $user['bank_name'],
            'email' => $user['email'],
            'phone' => $user['phone'],
            'is_active' => $user['is_active'],
            'branch_assignments' => $currentBranchIds
        ];
    }

} catch (Exception $e) {
    $_SESSION['error_message'] = 'Error loading user data: ' . $e->getMessage();
    header("Location: {$baseUrl}/dashboard/admin/users/index.php");
    exit;
}

// Load roles and branches
$roles = $db->fetchAll("SELECT role_id, role_name, description FROM roles ORDER BY role_id");
$branches = $db->fetchAll("SELECT branch_id, branch_name, location, is_house_branch FROM branches WHERE is_active = TRUE ORDER BY is_house_branch DESC, branch_name");

// Generate CSRF token
$csrf_token = $auth->generateCSRFToken();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Edit User: <?php echo htmlspecialchars($user['full_name']); ?> - Admin Dashboard</title>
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
                    <h1>Edit User: <?php echo htmlspecialchars($user['full_name']); ?></h1>
                    <p>Update user information and permissions</p>
                </div>
                <div class="header-right">
                    <a href="<?php echo $baseUrl; ?>/dashboard/admin/users/view.php?id=<?php echo $userId; ?>" class="btn btn-outline">
                        👁️ View Details
                    </a>
                    <a href="<?php echo $baseUrl; ?>/dashboard/admin/users/index.php" class="btn btn-secondary">
                        ← Back to Users
                    </a>
                </div>
            </header>

            <!-- Alert Messages -->
            <?php if (!empty($errors)): ?>
                <div class="alert alert-error">
                    <strong>Please fix the following errors:</strong>
                    <ul style="margin: 10px 0 0 20px;">
                        <?php foreach ($errors as $error): ?>
                            <li><?php echo htmlspecialchars($error); ?></li>
                        <?php endforeach; ?>
                    </ul>
                </div>
            <?php endif; ?>

            <!-- Edit User Form -->
            <div class="dashboard-content">
                <div class="dashboard-widget">
                    <div class="widget-header">
                        <h3>User Information</h3>
                        <span class="widget-info">Username: <?php echo htmlspecialchars($user['username']); ?> | Created: <?php echo date('M j, Y', strtotime($user['created_at'])); ?></span>
                    </div>
                    <div class="widget-content">
                        <form method="POST" class="user-form" id="editUserForm">
                            <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($csrf_token); ?>">
                            
                            <!-- Account Status -->
                            <div class="form-section">
                                <h4 class="section-title">Account Status</h4>
                                <div class="form-group">
                                    <label class="checkbox-option">
                                        <input type="checkbox" name="is_active" value="1" <?php echo $formData['is_active'] ? 'checked' : ''; ?>>
                                        <span class="checkbox-text">
                                            <strong>Account Active</strong>
                                            <small>Uncheck to disable user access</small>
                                        </span>
                                    </label>
                                </div>
                            </div>

                            <!-- Basic Information -->
                            <div class="form-section">
                                <h4 class="section-title">Basic Information</h4>
                                
                                <div class="form-grid">
                                    <div class="form-group">
                                        <label class="form-label" for="full_name">Full Name *</label>
                                        <input type="text" id="full_name" name="full_name" class="form-control" 
                                               value="<?php echo htmlspecialchars($formData['full_name']); ?>" 
                                               required maxlength="100">
                                    </div>
                                    
                                    <div class="form-group">
                                        <label class="form-label" for="employee_id">Employee ID</label>
                                        <input type="text" id="employee_id" name="employee_id" class="form-control" 
                                               value="<?php echo htmlspecialchars($formData['employee_id']); ?>" 
                                               maxlength="20">
                                    </div>
                                </div>
                                
                                <div class="form-group">
                                    <label class="form-label" for="role_id">Role *</label>
                                    <select id="role_id" name="role_id" class="form-control form-select" required onchange="updatePaymentOptions()">
                                        <?php foreach ($roles as $role): ?>
                                            <option value="<?php echo $role['role_id']; ?>" 
                                                    <?php echo $formData['role_id'] == $role['role_id'] ? 'selected' : ''; ?>>
                                                <?php echo ucfirst($role['role_name']); ?> - <?php echo htmlspecialchars($role['description']); ?>
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                            </div>
                            
                            <!-- Contact Information -->
                            <div class="form-section">
                                <h4 class="section-title">Contact Information</h4>
                                
                                <div class="form-grid">
                                    <div class="form-group">
                                        <label class="form-label" for="email">Email Address</label>
                                        <input type="email" id="email" name="email" class="form-control" 
                                               value="<?php echo htmlspecialchars($formData['email']); ?>" 
                                               maxlength="100">
                                    </div>
                                    
                                    <div class="form-group">
                                        <label class="form-label" for="phone">Phone Number</label>
                                        <input type="tel" id="phone" name="phone" class="form-control" 
                                               value="<?php echo htmlspecialchars($formData['phone']); ?>" 
                                               maxlength="20">
                                    </div>
                                </div>
                            </div>
                            
                            <!-- Payment Information -->
                            <div class="form-section" id="paymentSection">
                                <h4 class="section-title">Payment Information</h4>
                                
                                <div class="form-group">
                                    <label class="form-label">Payment Method *</label>
                                    <div class="radio-group">
                                        <label class="radio-option">
                                            <input type="radio" name="payment_method" value="electronic" 
                                                   <?php echo $formData['payment_method'] === 'electronic' ? 'checked' : ''; ?>
                                                   onchange="updateBankFields()">
                                            <span class="radio-text">
                                                <strong>💳 Electronic Payment</strong>
                                                <small>Digital signing → RCBC bank transfer (Thursday deadline)</small>
                                            </span>
                                        </label>
                                        
                                        <label class="radio-option">
                                            <input type="radio" name="payment_method" value="manual" 
                                                   <?php echo $formData['payment_method'] === 'manual' ? 'checked' : ''; ?>
                                                   onchange="updateBankFields()">
                                            <span class="radio-text">
                                                <strong>💵 Manual Payment</strong>
                                                <small>Physical signing → Cash distribution at owner's house (Friday)</small>
                                            </span>
                                        </label>
                                    </div>
                                </div>
                                
                                <div id="bankFields" class="form-grid">
                                    <div class="form-group">
                                        <label class="form-label" for="bank_account_number">Bank Account Number</label>
                                        <input type="text" id="bank_account_number" name="bank_account_number" class="form-control" 
                                               value="<?php echo htmlspecialchars($formData['bank_account_number']); ?>" 
                                               maxlength="50">
                                    </div>
                                    
                                    <div class="form-group">
                                        <label class="form-label" for="bank_name">Bank Name</label>
                                        <input type="text" id="bank_name" name="bank_name" class="form-control" 
                                               value="<?php echo htmlspecialchars($formData['bank_name']); ?>" 
                                               maxlength="50">
                                    </div>
                                </div>
                            </div>
                            
                            <!-- Branch Assignment -->
                            <div class="form-section">
                                <h4 class="section-title">Branch Assignment</h4>
                                
                                <div class="form-group">
                                    <label class="form-label" for="primary_branch_id">Primary Branch</label>
                                    <select id="primary_branch_id" name="primary_branch_id" class="form-control form-select">
                                        <option value="">Select Primary Branch</option>
                                        <?php foreach ($branches as $branch): ?>
                                            <option value="<?php echo $branch['branch_id']; ?>" 
                                                    <?php echo $formData['primary_branch_id'] == $branch['branch_id'] ? 'selected' : ''; ?>>
                                                <?php echo $branch['is_house_branch'] ? '🏠' : '🏢'; ?>
                                                <?php echo htmlspecialchars($branch['branch_name']); ?>
                                                <?php if ($branch['location']): ?>
                                                    - <?php echo htmlspecialchars($branch['location']); ?>
                                                <?php endif; ?>
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                                
                                <div class="form-group">
                                    <label class="form-label">Additional Branch Access</label>
                                    <div class="checkbox-group">
                                        <?php foreach ($branches as $branch): ?>
                                            <label class="checkbox-option">
                                                <input type="checkbox" name="branch_assignments[]" value="<?php echo $branch['branch_id']; ?>"
                                                       <?php echo in_array($branch['branch_id'], $formData['branch_assignments']) ? 'checked' : ''; ?>>
                                                <span class="checkbox-text">
                                                    <?php echo $branch['is_house_branch'] ? '🏠' : '🏢'; ?>
                                                    <?php echo htmlspecialchars($branch['branch_name']); ?>
                                                    <?php if ($branch['location']): ?>
                                                        <small> - <?php echo htmlspecialchars($branch['location']); ?></small>
                                                    <?php endif; ?>
                                                </span>
                                            </label>
                                        <?php endforeach; ?>
                                    </div>
                                </div>
                            </div>
                            
                            <!-- Form Actions -->
                            <div class="form-actions">
                                <button type="submit" class="btn btn-primary">
                                    💾 Update User
                                </button>
                                <a href="<?php echo $baseUrl; ?>/dashboard/admin/users/index.php" class="btn btn-secondary">
                                    Cancel
                                </a>
                                <a href="<?php echo $baseUrl; ?>/dashboard/admin/users/view.php?id=<?php echo $userId; ?>" class="btn btn-outline">
                                    👁️ View Details
                                </a>
                            </div>
                        </form>
                    </div>
                </div>
            </div>
        </main>
    </div>

    <script>
        // Update payment options based on role
        function updatePaymentOptions() {
            const roleSelect = document.getElementById('role_id');
            const paymentSection = document.getElementById('paymentSection');
            const selectedRole = roleSelect.options[roleSelect.selectedIndex].text.toLowerCase();
            
            if (selectedRole.includes('employee')) {
                paymentSection.style.display = 'block';
                updateBankFields();
            } else {
                paymentSection.style.display = 'none';
            }
        }
        
        // Update bank fields based on payment method
        function updateBankFields() {
            const electronicRadio = document.querySelector('input[name="payment_method"][value="electronic"]');
            const bankFields = document.getElementById('bankFields');
            const bankAccountField = document.getElementById('bank_account_number');
            
            if (electronicRadio && electronicRadio.checked) {
                bankFields.style.display = 'grid';
                bankAccountField.required = true;
            } else {
                bankFields.style.display = 'none';
                bankAccountField.required = false;
            }
        }
        
        // Initialize form
        document.addEventListener('DOMContentLoaded', function() {
            updatePaymentOptions();
            updateBankFields();
        });
    </script>

    <style>
        .form-section {
            margin-bottom: 40px;
            padding-bottom: 30px;
            border-bottom: 1px solid #e1e8ed;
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
        
        .radio-group,
        .checkbox-group {
            display: flex;
            flex-direction: column;
            gap: 15px;
        }
        
        .radio-option,
        .checkbox-option {
            display: flex;
            align-items: flex-start;
            gap: 12px;
            padding: 15px;
            border: 2px solid #e1e8ed;
            border-radius: 8px;
            cursor: pointer;
            transition: all 0.2s ease;
        }
        
        .radio-option:hover,
        .checkbox-option:hover {
            border-color: #3498db;
            background-color: #f8f9fa;
        }
        
        .radio-text,
        .checkbox-text {
            flex: 1;
        }
        
        .radio-text strong,
        .checkbox-text strong {
            display: block;
            margin-bottom: 5px;
        }
        
        .radio-text small,
        .checkbox-text small {
            color: #7f8c8d;
            font-size: 0.85rem;
        }
        
        .form-actions {
            display: flex;
            gap: 15px;
            margin-top: 40px;
            padding-top: 30px;
            border-top: 1px solid #e1e8ed;
        }
    </style>
</body>
</html>