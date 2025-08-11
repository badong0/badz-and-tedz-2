<?php
/**
 * File: /badz-tedz-payroll/setup.php
 * Initial Database Setup and Admin User Creation Script
 * Badz/Tedz Payroll System - Phase 1
 * 
 * IMPORTANT: Delete this file after initial setup for security!
 */

// Check if running from command line or localhost only
$allowedHosts = ['localhost', '127.0.0.1', '::1'];
if (!in_array($_SERVER['SERVER_NAME'] ?? '', $allowedHosts) && php_sapi_name() !== 'cli') {
    die('Setup script can only be run from localhost or command line.');
}

require_once 'config/database.php';

?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Database Setup - Badz/Tedz Payroll System</title>
    <style>
        body {
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
            max-width: 800px;
            margin: 0 auto;
            padding: 20px;
            background-color: #f5f5f5;
        }
        .container {
            background: white;
            padding: 30px;
            border-radius: 8px;
            box-shadow: 0 2px 10px rgba(0,0,0,0.1);
        }
        .alert {
            padding: 15px;
            margin: 20px 0;
            border-radius: 4px;
            border-left: 4px solid;
        }
        .alert-success {
            background-color: #d4edda;
            border-left-color: #28a745;
            color: #155724;
        }
        .alert-error {
            background-color: #f8d7da;
            border-left-color: #dc3545;
            color: #721c24;
        }
        .alert-warning {
            background-color: #fff3cd;
            border-left-color: #ffc107;
            color: #856404;
        }
        .btn {
            background: #007bff;
            color: white;
            padding: 10px 20px;
            border: none;
            border-radius: 4px;
            cursor: pointer;
            text-decoration: none;
            display: inline-block;
            margin: 5px;
        }
        .btn:hover {
            background: #0056b3;
        }
        .btn-danger {
            background: #dc3545;
        }
        .btn-danger:hover {
            background: #c82333;
        }
        .code {
            background: #f8f9fa;
            padding: 15px;
            border-radius: 4px;
            font-family: monospace;
            white-space: pre-wrap;
            border-left: 4px solid #007bff;
        }
        .step {
            margin: 30px 0;
            padding: 20px;
            border: 1px solid #dee2e6;
            border-radius: 4px;
        }
        .step h3 {
            margin-top: 0;
            color: #495057;
        }
        .user-info {
            background: #e9ecef;
            padding: 15px;
            border-radius: 4px;
            margin: 10px 0;
        }
    </style>
</head>
<body>
    <div class="container">
        <h1>Badz/Tedz Payroll System - Database Setup</h1>
        <p>This setup script will initialize your database and create the initial admin user.</p>
        
        <div class="alert alert-warning">
            <strong>Security Warning:</strong> Make sure to delete this setup.php file after completing the setup process!
        </div>

        <?php
        $setupComplete = false;
        $messages = [];
        
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            if (isset($_POST['action'])) {
                
                switch ($_POST['action']) {
                    case 'test_connection':
                        try {
                            $db = Database::getInstance();
                            $result = $db->testConnection();
                            
                            if ($result['success']) {
                                $messages[] = [
                                    'type' => 'success',
                                    'message' => 'Database connection successful! Server time: ' . $result['server_time']
                                ];
                            } else {
                                $messages[] = [
                                    'type' => 'error',
                                    'message' => 'Database connection failed: ' . $result['message']
                                ];
                            }
                        } catch (Exception $e) {
                            $messages[] = [
                                'type' => 'error',
                                'message' => 'Database connection error: ' . $e->getMessage()
                            ];
                        }
                        break;
                        
                    case 'initialize_database':
                        try {
                            $db = Database::getInstance();
                            $result = $db->initializeDatabase();
                            
                            if ($result['success']) {
                                $messages[] = [
                                    'type' => 'success',
                                    'message' => 'Database schema initialized successfully!'
                                ];
                            } else {
                                $messages[] = [
                                    'type' => 'error',
                                    'message' => 'Database initialization failed: ' . $result['message']
                                ];
                            }
                        } catch (Exception $e) {
                            $messages[] = [
                                'type' => 'error',
                                'message' => 'Database initialization error: ' . $e->getMessage()
                            ];
                        }
                        break;
                        
                    case 'create_admin':
                        try {
                            $db = Database::getInstance();
                            
                            // Validate inputs
                            $adminUsername = trim($_POST['admin_username'] ?? '');
                            $adminPassword = $_POST['admin_password'] ?? '';
                            $adminFullName = trim($_POST['admin_full_name'] ?? '');
                            $adminEmail = trim($_POST['admin_email'] ?? '');
                            
                            if (empty($adminUsername) || empty($adminPassword) || empty($adminFullName)) {
                                throw new Exception('Username, password, and full name are required');
                            }
                            
                            if (strlen($adminPassword) < 6) {
                                throw new Exception('Password must be at least 6 characters long');
                            }
                            
                            // Check if admin user already exists
                            $existingUser = $db->fetchOne(
                                "SELECT user_id FROM users WHERE username = :username OR role_id = (SELECT role_id FROM roles WHERE role_name = 'admin')",
                                ['username' => $adminUsername]
                            );
                            
                            if ($existingUser) {
                                throw new Exception('Admin user already exists or username is taken');
                            }
                            
                            // Get admin role ID
                            $adminRole = $db->fetchOne("SELECT role_id FROM roles WHERE role_name = 'admin'");
                            if (!$adminRole) {
                                throw new Exception('Admin role not found. Please initialize database first.');
                            }
                            
                            // Get house branch ID
                            $houseBranch = $db->fetchOne("SELECT branch_id FROM branches WHERE is_house_branch = TRUE");
                            if (!$houseBranch) {
                                throw new Exception('House branch not found. Please initialize database first.');
                            }
                            
                            // Hash password
                            $passwordHash = password_hash($adminPassword, PASSWORD_DEFAULT);
                            
                            // Create admin user
                            $sql = "INSERT INTO users (username, password_hash, full_name, employee_id, role_id, primary_branch_id, payment_method, email, is_active, created_at) 
                                    VALUES (:username, :password_hash, :full_name, :employee_id, :role_id, :primary_branch_id, :payment_method, :email, TRUE, CURRENT_TIMESTAMP)";
                            
                            $params = [
                                'username' => $adminUsername,
                                'password_hash' => $passwordHash,
                                'full_name' => $adminFullName,
                                'employee_id' => 'ADMIN001',
                                'role_id' => $adminRole['role_id'],
                                'primary_branch_id' => $houseBranch['branch_id'],
                                'payment_method' => 'manual',
                                'email' => $adminEmail ?: null
                            ];
                            
                            $stmt = $db->execute($sql, $params);
                            $adminUserId = $db->getLastInsertId('users_user_id_seq');
                            
                            // Assign admin to house branch
                            $db->execute(
                                "INSERT INTO user_branch_assignments (user_id, branch_id, assigned_by_user_id) VALUES (:user_id, :branch_id, :assigned_by)",
                                [
                                    'user_id' => $adminUserId,
                                    'branch_id' => $houseBranch['branch_id'],
                                    'assigned_by' => $adminUserId
                                ]
                            );
                            
                            // Log the creation
                            $db->logSystemEvent(
                                $adminUserId,
                                'user_created',
                                'users',
                                $adminUserId,
                                [],
                                ['username' => $adminUsername, 'role' => 'admin'],
                                'Admin user created during initial setup'
                            );
                            
                            $messages[] = [
                                'type' => 'success',
                                'message' => 'Admin user created successfully!'
                            ];
                            
                            $setupComplete = true;
                            
                        } catch (Exception $e) {
                            $messages[] = [
                                'type' => 'error',
                                'message' => 'Admin user creation failed: ' . $e->getMessage()
                            ];
                        }
                        break;
                        
                    case 'create_sample_users':
                        try {
                            $db = Database::getInstance();
                            
                            // Create sample users based on the documentation
                            $sampleUsers = [
                                [
                                    'username' => 'owner',
                                    'password' => 'owner123',
                                    'full_name' => 'System Owner',
                                    'role_name' => 'owner',
                                    'employee_id' => 'OWNER001',
                                    'payment_method' => 'manual',
                                    'email' => 'owner@badzteedzpayroll.com'
                                ],
                                [
                                    'username' => 'hr_user',
                                    'password' => 'hr123456',
                                    'full_name' => 'HR Manager',
                                    'role_name' => 'hr',
                                    'employee_id' => 'HR001',
                                    'payment_method' => 'electronic',
                                    'email' => 'hr@badzteedzpayroll.com'
                                ],
                                [
                                    'username' => 'emp001',
                                    'password' => 'emp123456',
                                    'full_name' => 'John Doe',
                                    'role_name' => 'employee',
                                    'employee_id' => 'EMP001',
                                    'payment_method' => 'electronic',
                                    'email' => 'john.doe@badzteedzpayroll.com'
                                ],
                                [
                                    'username' => 'emp002',
                                    'password' => 'emp123456',
                                    'full_name' => 'Jane Smith',
                                    'role_name' => 'employee',
                                    'employee_id' => 'EMP002',
                                    'payment_method' => 'manual',
                                    'email' => 'jane.smith@badzteedzpayroll.com'
                                ]
                            ];
                            
                            $houseBranch = $db->fetchOne("SELECT branch_id FROM branches WHERE is_house_branch = TRUE");
                            $createdCount = 0;
                            
                            foreach ($sampleUsers as $userData) {
                                // Check if user already exists
                                $existingUser = $db->fetchOne(
                                    "SELECT user_id FROM users WHERE username = :username",
                                    ['username' => $userData['username']]
                                );
                                
                                if (!$existingUser) {
                                    // Get role ID
                                    $role = $db->fetchOne("SELECT role_id FROM roles WHERE role_name = :role_name", ['role_name' => $userData['role_name']]);
                                    
                                    if ($role) {
                                        $passwordHash = password_hash($userData['password'], PASSWORD_DEFAULT);
                                        
                                        $sql = "INSERT INTO users (username, password_hash, full_name, employee_id, role_id, primary_branch_id, payment_method, email, is_active) 
                                                VALUES (:username, :password_hash, :full_name, :employee_id, :role_id, :primary_branch_id, :payment_method, :email, TRUE)";
                                        
                                        $params = [
                                            'username' => $userData['username'],
                                            'password_hash' => $passwordHash,
                                            'full_name' => $userData['full_name'],
                                            'employee_id' => $userData['employee_id'],
                                            'role_id' => $role['role_id'],
                                            'primary_branch_id' => $houseBranch['branch_id'],
                                            'payment_method' => $userData['payment_method'],
                                            'email' => $userData['email']
                                        ];
                                        
                                        $db->execute($sql, $params);
                                        $createdCount++;
                                    }
                                }
                            }
                            
                            $messages[] = [
                                'type' => 'success',
                                'message' => "Created {$createdCount} sample users successfully!"
                            ];
                            
                        } catch (Exception $e) {
                            $messages[] = [
                                'type' => 'error',
                                'message' => 'Sample users creation failed: ' . $e->getMessage()
                            ];
                        }
                        break;
                }
            }
        }
        
        // Display messages
        foreach ($messages as $message) {
            echo "<div class='alert alert-{$message['type']}'>{$message['message']}</div>";
        }
        ?>

        <!-- Step 1: Test Database Connection -->
        <div class="step">
            <h3>Step 1: Test Database Connection</h3>
            <p>First, let's verify that the database connection is working properly.</p>
            
            <div class="code">Database Configuration:
Host: localhost
Port: 5432
Database: badz_tedz_payroll
Username: postgres

Make sure PostgreSQL is running and the database exists.</div>

            <form method="POST" style="margin-top: 15px;">
                <input type="hidden" name="action" value="test_connection">
                <button type="submit" class="btn">Test Database Connection</button>
            </form>
        </div>

        <!-- Step 2: Initialize Database Schema -->
        <div class="step">
            <h3>Step 2: Initialize Database Schema</h3>
            <p>This will create all the necessary tables, indexes, and initial data for the payroll system.</p>
            
            <form method="POST" style="margin-top: 15px;">
                <input type="hidden" name="action" value="initialize_database">
                <button type="submit" class="btn">Initialize Database Schema</button>
            </form>
        </div>

        <!-- Step 3: Create Admin User -->
        <div class="step">
            <h3>Step 3: Create Admin User</h3>
            <p>Create the initial administrator account. This user will have access to manage all system functions.</p>
            
            <form method="POST" style="margin-top: 15px;">
                <input type="hidden" name="action" value="create_admin">
                
                <div style="margin-bottom: 15px;">
                    <label for="admin_username">Admin Username:</label><br>
                    <input type="text" id="admin_username" name="admin_username" value="admin" required style="padding: 8px; width: 200px; margin-top: 5px;">
                </div>
                
                <div style="margin-bottom: 15px;">
                    <label for="admin_password">Admin Password:</label><br>
                    <input type="password" id="admin_password" name="admin_password" value="admin123" required minlength="6" style="padding: 8px; width: 200px; margin-top: 5px;">
                    <small style="display: block; color: #666; margin-top: 5px;">Minimum 6 characters</small>
                </div>
                
                <div style="margin-bottom: 15px;">
                    <label for="admin_full_name">Full Name:</label><br>
                    <input type="text" id="admin_full_name" name="admin_full_name" value="System Administrator" required style="padding: 8px; width: 300px; margin-top: 5px;">
                </div>
                
                <div style="margin-bottom: 15px;">
                    <label for="admin_email">Email (Optional):</label><br>
                    <input type="email" id="admin_email" name="admin_email" value="admin@badzteedzpayroll.com" style="padding: 8px; width: 300px; margin-top: 5px;">
                </div>
                
                <button type="submit" class="btn">Create Admin User</button>
            </form>
        </div>

        <!-- Step 4: Create Sample Users (Optional) -->
        <div class="step">
            <h3>Step 4: Create Sample Users (Optional)</h3>
            <p>Create sample users for testing the system. This includes owner, HR, and employee accounts.</p>
            
            <div class="user-info">
                <strong>Sample users that will be created:</strong><br>
                • <strong>owner</strong> (password: owner123) - System Owner<br>
                • <strong>hr_user</strong> (password: hr123456) - HR Manager<br>
                • <strong>emp001</strong> (password: emp123456) - John Doe (Electronic Payment)<br>
                • <strong>emp002</strong> (password: emp123456) - Jane Smith (Manual Payment)<br>
            </div>
            
            <form method="POST" style="margin-top: 15px;">
                <input type="hidden" name="action" value="create_sample_users">
                <button type="submit" class="btn">Create Sample Users</button>
            </form>
        </div>

        <?php if ($setupComplete): ?>
        <div class="alert alert-success">
            <h4>Setup Complete!</h4>
            <p>Your Badz/Tedz Payroll System has been successfully set up. You can now:</p>
            <ul>
                <li>Login with your admin credentials</li>
                <li>Create additional users</li>
                <li>Configure system settings</li>
                <li>Start processing payroll</li>
            </ul>
            
            <div style="margin-top: 20px;">
                <a href="/login.php" class="btn">Go to Login Page</a>
                <a href="/dashboard/admin/" class="btn">Go to Admin Dashboard</a>
            </div>
        </div>
        
        <div class="alert alert-warning">
            <strong>Important Security Steps:</strong><br>
            1. Delete this setup.php file immediately for security<br>
            2. Change the default admin password after first login<br>
            3. Update database credentials in config/database.php<br>
            4. Configure SSL/HTTPS for production use
        </div>
        <?php endif; ?>

        <div style="margin-top: 40px; padding-top: 20px; border-top: 1px solid #dee2e6;">
            <h4>Next Steps After Setup:</h4>
            <ol>
                <li><strong>Delete this setup.php file</strong> for security</li>
                <li>Configure your web server (Apache) with proper permissions</li>
                <li>Set up the uploads directory with proper permissions:
                    <div class="code">chmod 755 /badz-tedz-payroll/uploads/
chmod 755 /badz-tedz-payroll/uploads/*/</div>
                </li>
                <li>Configure backup procedures for your database</li>
                <li>Test the complete payroll workflow</li>
                <li>Train users on the system</li>
            </ol>
        </div>
    </div>
</body>
</html>