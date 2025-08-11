<?php
/**
 * File: /badz-tedz-payroll/dashboard/admin/users/create.php
 * Create New User Page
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
$validator = new ValidationHelper();

// Get base URL
function getBaseUrl() {
    $protocol = isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on' ? 'https' : 'http';
    $host = $_SERVER['HTTP_HOST'];
    // For create.php which is in /dashboard/admin/users/, we need to go up 3 levels
    $requestUri = $_SERVER['REQUEST_URI'];
    $scriptPath = dirname($_SERVER['SCRIPT_NAME']); // /badz-and-tedz-2/dashboard/admin/users
    
    // Remove the last 3 parts to get to root: /badz-and-tedz-2
    $pathParts = explode('/', trim($scriptPath, '/'));
    $rootPath = '/' . $pathParts[0]; // Should be /badz-and-tedz-2
    
    return $protocol . '://' . $host . $rootPath;
}

// Get base URL - simple approach for your specific setup
$protocol = isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on' ? 'https' : 'http';
$host = $_SERVER['HTTP_HOST'];
$baseUrl = $protocol . '://' . $host . '/badz-and-tedz-2';

// Initialize form variables
$formData = [
    'username' => '',
    'full_name' => '',
    'employee_id' => '',
    'role_id' => '',
    'primary_branch_id' => '',
    'payment_method' => 'electronic',
    'bank_account_number' => '',
    'bank_name' => 'RCBC',
    'email' => '',
    'phone' => ''
];

$errors = [];
$success_message = '';

// Handle form submission
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // Verify CSRF token
    if (!isset($_POST['csrf_token']) || !$auth->verifyCSRFToken($_POST['csrf_token'])) {
        $errors[] = 'Security token validation failed. Please try again.';
    } else {
        // Get form data
        $formData = [
            'username' => trim($_POST['username'] ?? ''),
            'password' => $_POST['password'] ?? '',
            'password_confirm' => $_POST['password_confirm'] ?? '',
            'full_name' => trim($_POST['full_name'] ?? ''),
            'employee_id' => trim($_POST['employee_id'] ?? ''),
            'role_id' => (int)($_POST['role_id'] ?? 0),
            'primary_branch_id' => (int)($_POST['primary_branch_id'] ?? 0) ?: null,
            'payment_method' => $_POST['payment_method'] ?? 'electronic',
            'bank_account_number' => trim($_POST['bank_account_number'] ?? ''),
            'bank_name' => trim($_POST['bank_name'] ?? '') ?: 'RCBC',
            'email' => trim($_POST['email'] ?? ''),
            'phone' => trim($_POST['phone'] ?? ''),
            'branch_assignments' => $_POST['branch_assignments'] ?? []
        ];
        
        // Validate form data
        $validation = $validator->validateUserCreation($formData);
        
        if (!$validation['valid']) {
            $errors = $validation['errors'];
        } else {
            // Additional validations
            if ($formData['password'] !== $formData['password_confirm']) {
                $errors[] = 'Passwords do not match';
            }
            
            if (empty($formData['employee_id'])) {
                // Generate employee ID based on role
                $rolePrefix = [
                    1 => 'OWNER',
                    2 => 'ADMIN', 
                    3 => 'HR',
                    4 => 'EMP'
                ];
                
                $prefix = $rolePrefix[$formData['role_id']] ?? 'USER';
                $count = $db->fetchOne("SELECT COUNT(*) as count FROM users WHERE role_id = :role_id", ['role_id' => $formData['role_id']])['count'];
                $formData['employee_id'] = $prefix . str_pad($count + 1, 3, '0', STR_PAD_LEFT);
            }
            
            // Create user if no errors
            if (empty($errors)) {
                try {
                    $db->beginTransaction();
                    
                    // Hash password
                    $passwordHash = password_hash($formData['password'], PASSWORD_DEFAULT);
                    
                    // Insert user
                    $userSql = "INSERT INTO users (
                        username, password_hash, full_name, employee_id, role_id, 
                        primary_branch_id, payment_method, bank_account_number, bank_name, 
                        email, phone, is_active, created_by_user_id
                    ) VALUES (
                        :username, :password_hash, :full_name, :employee_id, :role_id,
                        :primary_branch_id, :payment_method, :bank_account_number, :bank_name,
                        :email, :phone, TRUE, :created_by
                    )";
                    
                    $userParams = [
                        'username' => $formData['username'],
                        'password_hash' => $passwordHash,
                        'full_name' => $formData['full_name'],
                        'employee_id' => $formData['employee_id'],
                        'role_id' => $formData['role_id'],
                        'primary_branch_id' => $formData['primary_branch_id'],
                        'payment_method' => $formData['payment_method'],
                        'bank_account_number' => $formData['bank_account_number'] ?: null,
                        'bank_name' => $formData['bank_name'],
                        'email' => $formData['email'] ?: null,
                        'phone' => $formData['phone'] ?: null,
                        'created_by' => $currentUser['user_id']
                    ];
                    
                    $db->execute($userSql, $userParams);
                    $newUserId = $db->getLastInsertId();
                    
                    // Assign to branches
                    if (!empty($formData['branch_assignments'])) {
                        foreach ($formData['branch_assignments'] as $branchId) {
                            $branchId = (int)$branchId;
                            if ($branchId > 0) {
                                $branchSql = "INSERT INTO user_branch_assignments (user_id, branch_id, assigned_by_user_id) 
                                             VALUES (:user_id, :branch_id, :assigned_by)";
                                $db->execute($branchSql, [
                                    'user_id' => $newUserId,
                                    'branch_id' => $branchId,
                                    'assigned_by' => $currentUser['user_id']
                                ]);
                            }
                        }
                    }
                    
                    // Log user creation
                    $db->logSystemEvent(
                        $currentUser['user_id'],
                        'user_created',
                        'users',
                        $newUserId,
                        [],
                        [
                            'username' => $formData['username'],
                            'role_id' => $formData['role_id'],
                            'payment_method' => $formData['payment_method']
                        ],
                        "New user created: {$formData['username']} ({$formData['full_name']})"
                    );
                    
                    $db->commit();
                    
                    $_SESSION['success_message'] = "User '{$formData['full_name']}' created successfully!";
                    $redirectUrl = $baseUrl . "/dashboard/admin/users/index.php";
                    
                    header("Location: " . $redirectUrl);
                    exit;
                    
                } catch (Exception $e) {
                    if ($db->inTransaction()) {
                        $db->rollback();
                    }
                    $errors[] = "Failed to create user: " . $e->getMessage();
                    error_log("User creation error: " . $e->getMessage());
                }
            }
        }
    }
}

// Get roles for dropdown
try {
    $roles = $db->fetchAll("SELECT role_id, role_name, description FROM roles ORDER BY role_id");
} catch (Exception $e) {
    $roles = [];
    $errors[] = "Failed to load roles: " . $e->getMessage();
}

// Get branches for dropdown
try {
    $branches = $db->fetchAll("SELECT branch_id, branch_name, location, is_house_branch FROM branches WHERE is_active = TRUE ORDER BY is_house_branch DESC, branch_name");
} catch (Exception $e) {
    $branches = [];
    $errors[] = "Failed to load branches: " . $e->getMessage();
}

// Handle session messages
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
    <title>Create New User - Admin Dashboard</title>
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
                    <h1>Create New User</h1>
                    <p>Add a new user to the payroll system</p>
                </div>
                <div class="header-right">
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

            <!-- Create User Form -->
            <div class="dashboard-content">
                <div class="dashboard-widget">
                    <div class="widget-header">
                        <h3>User Information</h3>
                        <span class="widget-info">All fields marked with * are required</span>
                    </div>
                    <div class="widget-content">
                        <form method="POST" class="user-form" id="createUserForm">
                            <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($csrf_token); ?>">
                            
                            <!-- Basic Information -->
                            <div class="form-section">
                                <h4 class="section-title">Basic Information</h4>
                                
                                <div class="form-grid">
                                    <div class="form-group">
                                        <label class="form-label" for="username">Username *</label>
                                        <input type="text" id="username" name="username" class="form-control" 
                                               value="<?php echo htmlspecialchars($formData['username']); ?>" 
                                               required maxlength="50" pattern="[a-zA-Z0-9_]+" 
                                               placeholder="e.g., john_doe">
                                        <div class="form-text">Only letters, numbers, and underscores allowed</div>
                                    </div>
                                    
                                    <div class="form-group">
                                        <label class="form-label" for="full_name">Full Name *</label>
                                        <input type="text" id="full_name" name="full_name" class="form-control" 
                                               value="<?php echo htmlspecialchars($formData['full_name']); ?>" 
                                               required maxlength="100" placeholder="e.g., John Doe">
                                    </div>
                                </div>
                                
                                <div class="form-grid">
                                    <div class="form-group">
                                        <label class="form-label" for="employee_id">Employee ID</label>
                                        <input type="text" id="employee_id" name="employee_id" class="form-control" 
                                               value="<?php echo htmlspecialchars($formData['employee_id']); ?>" 
                                               maxlength="20" placeholder="Auto-generated if left empty">
                                        <div class="form-text">Leave empty to auto-generate based on role</div>
                                    </div>
                                    
                                    <div class="form-group">
                                        <label class="form-label" for="role_id">Role *</label>
                                        <select id="role_id" name="role_id" class="form-control form-select" required onchange="updatePaymentOptions()">
                                            <option value="">Select Role</option>
                                            <?php foreach ($roles as $role): ?>
                                                <option value="<?php echo $role['role_id']; ?>" 
                                                        <?php echo $formData['role_id'] == $role['role_id'] ? 'selected' : ''; ?>>
                                                    <?php echo ucfirst($role['role_name']); ?> - <?php echo htmlspecialchars($role['description']); ?>
                                                </option>
                                            <?php endforeach; ?>
                                        </select>
                                    </div>
                                </div>
                            </div>
                            
                            <!-- Authentication -->
                            <div class="form-section">
                                <h4 class="section-title">Authentication</h4>
                                
                                <div class="form-grid">
                                    <div class="form-group">
                                        <label class="form-label" for="password">Password *</label>
                                        <input type="password" id="password" name="password" class="form-control" 
                                               required minlength="6" placeholder="Minimum 6 characters">
                                        <div class="form-text">Password must be at least 6 characters long</div>
                                    </div>
                                    
                                    <div class="form-group">
                                        <label class="form-label" for="password_confirm">Confirm Password *</label>
                                        <input type="password" id="password_confirm" name="password_confirm" class="form-control" 
                                               required minlength="6" placeholder="Re-enter password">
                                        <div class="form-text" id="passwordMatch"></div>
                                    </div>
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
                                               maxlength="100" placeholder="e.g., john@company.com">
                                    </div>
                                    
                                    <div class="form-group">
                                        <label class="form-label" for="phone">Phone Number</label>
                                        <input type="tel" id="phone" name="phone" class="form-control" 
                                               value="<?php echo htmlspecialchars($formData['phone']); ?>" 
                                               maxlength="20" placeholder="e.g., +63 912 345 6789">
                                    </div>
                                </div>
                            </div>
                            
                            <!-- Payment Information (for employees) -->
                            <div class="form-section" id="paymentSection" style="display: none;">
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
                                
                                <div id="bankFields" class="form-grid" style="display: none;">
                                    <div class="form-group">
                                        <label class="form-label" for="bank_account_number">Bank Account Number *</label>
                                        <input type="text" id="bank_account_number" name="bank_account_number" class="form-control" 
                                               value="<?php echo htmlspecialchars($formData['bank_account_number']); ?>" 
                                               maxlength="50" placeholder="RCBC account number">
                                        <div class="form-text">Required for electronic payment employees</div>
                                    </div>
                                    
                                    <div class="form-group">
                                        <label class="form-label" for="bank_name">Bank Name</label>
                                        <input type="text" id="bank_name" name="bank_name" class="form-control" 
                                               value="<?php echo htmlspecialchars($formData['bank_name']); ?>" 
                                               maxlength="50" placeholder="Default: RCBC">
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
                                    <div class="form-text">Main branch where this user is primarily assigned</div>
                                </div>
                                
                                <div class="form-group">
                                    <label class="form-label">Additional Branch Access</label>
                                    <div class="checkbox-group">
                                        <?php foreach ($branches as $branch): ?>
                                            <label class="checkbox-option">
                                                <input type="checkbox" name="branch_assignments[]" value="<?php echo $branch['branch_id']; ?>">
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
                                    <div class="form-text">Select all branches this user can access (multi-branch employees)</div>
                                </div>
                            </div>
                            
                            <!-- Form Actions -->
                            <div class="form-actions">
                                <button type="submit" class="btn btn-primary">
                                    ➕ Create User
                                </button>
                                <a href="<?php echo $baseUrl; ?>/dashboard/admin/users/index.php" class="btn btn-secondary">
                                    Cancel
                                </a>
                                <button type="button" class="btn btn-outline" onclick="resetForm()">
                                    🔄 Reset Form
                                </button>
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
                // Set default payment method for non-employees
                document.querySelector('input[name="payment_method"][value="manual"]').checked = true;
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
                bankAccountField.value = '';
            }
        }
        
        // Password confirmation validation
        function checkPasswordMatch() {
            const password = document.getElementById('password').value;
            const confirmPassword = document.getElementById('password_confirm').value;
            const matchDiv = document.getElementById('passwordMatch');
            
            if (confirmPassword === '') {
                matchDiv.textContent = '';
                matchDiv.className = 'form-text';
            } else if (password === confirmPassword) {
                matchDiv.textContent = '✓ Passwords match';
                matchDiv.className = 'form-text text-success';
            } else {
                matchDiv.textContent = '✗ Passwords do not match';
                matchDiv.className = 'form-text text-error';
            }
        }
        
        // Reset form
        function resetForm() {
            if (confirm('Are you sure you want to reset the form? All entered data will be lost.')) {
                document.getElementById('createUserForm').reset();
                updatePaymentOptions();
                checkPasswordMatch();
            }
        }
        
        // Auto-sync primary branch with additional assignments
        function syncPrimaryBranch() {
            const primaryBranch = document.getElementById('primary_branch_id');
            const branchCheckboxes = document.querySelectorAll('input[name="branch_assignments[]"]');
            
            // When primary branch changes, auto-check it in additional assignments
            primaryBranch.addEventListener('change', function() {
                if (this.value) {
                    branchCheckboxes.forEach(checkbox => {
                        if (checkbox.value === this.value) {
                            checkbox.checked = true;
                        }
                    });
                }
            });
        }
        
        // Initialize form
        document.addEventListener('DOMContentLoaded', function() {
            updatePaymentOptions();
            updateBankFields();
            syncPrimaryBranch();
            
            // Add event listeners
            document.getElementById('password').addEventListener('input', checkPasswordMatch);
            document.getElementById('password_confirm').addEventListener('input', checkPasswordMatch);
            
            // Form validation on submit
            document.getElementById('createUserForm').addEventListener('submit', function(e) {
                const password = document.getElementById('password').value;
                const confirmPassword = document.getElementById('password_confirm').value;
                
                if (password !== confirmPassword) {
                    e.preventDefault();
                    alert('Passwords do not match. Please check and try again.');
                    return false;
                }
                
                // Check if electronic employee has bank account
                const roleSelect = document.getElementById('role_id');
                const selectedRole = roleSelect.options[roleSelect.selectedIndex].text.toLowerCase();
                const electronicRadio = document.querySelector('input[name="payment_method"][value="electronic"]');
                const bankAccount = document.getElementById('bank_account_number').value;
                
                if (selectedRole.includes('employee') && electronicRadio && electronicRadio.checked && !bankAccount.trim()) {
                    e.preventDefault();
                    alert('Bank account number is required for electronic payment employees.');
                    return false;
                }
            });
        });
    </script>

    <style>
        /* Additional styles for create user form */
        .user-form {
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
        
        .form-grid .form-group:only-child {
            grid-column: 1 / -1;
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
        
        .radio-option input[type="radio"]:checked + .radio-text,
        .checkbox-option input[type="checkbox"]:checked + .checkbox-text {
            color: #3498db;
            font-weight: 600;
        }
        
        .radio-option input[type="radio"]:checked,
        .checkbox-option input[type="checkbox"]:checked {
            accent-color: #3498db;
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
        
        .text-success {
            color: #27ae60 !important;
        }
        
        .text-error {
            color: #e74c3c !important;
        }
        
        @media (max-width: 768px) {
            .form-grid {
                grid-template-columns: 1fr;
                gap: 15px;
            }
            
            .form-actions {
                flex-direction: column;
            }
            
            .radio-group,
            .checkbox-group {
                gap: 10px;
            }
            
            .radio-option,
            .checkbox-option {
                padding: 12px;
            }
        }
    </style>
</body>
</html>