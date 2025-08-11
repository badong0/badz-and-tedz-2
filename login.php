<?php
/**
 * File: /badz-tedz-payroll/login.php
 * User Login Page
 * Badz/Tedz Payroll System - Phase 1
 */

require_once 'config/database.php';
require_once 'includes/classes/Auth.php';

// Initialize authentication
$auth = new Auth();

// Get the base URL for this application
function getBaseUrl() {
    $protocol = isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on' ? 'https' : 'http';
    $host = $_SERVER['HTTP_HOST'];
    $script = $_SERVER['SCRIPT_NAME'];
    $baseUrl = $protocol . '://' . $host . dirname($script);
    return rtrim($baseUrl, '/');
}

// Check if already logged in
if ($auth->isLoggedIn()) {
    $user = $auth->getCurrentUser();
    $baseUrl = getBaseUrl();
    $dashboardUrl = $baseUrl . '/dashboard/' . $user['role_name'] . '/';
    header("Location: {$dashboardUrl}");
    exit;
}

// Initialize variables
$error_message = '';
$success_message = '';
$username = '';

// Handle form submission
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // Verify CSRF token
    if (!isset($_POST['csrf_token']) || !$auth->verifyCSRFToken($_POST['csrf_token'])) {
        $error_message = 'Security token validation failed. Please try again.';
    } else {
        $username = trim($_POST['username'] ?? '');
        $password = $_POST['password'] ?? '';
        
        // Attempt login
        $loginResult = $auth->login($username, $password);
        
        if ($loginResult['success']) {
            // Check for redirect URL
            $redirectUrl = $_SESSION['redirect_after_login'] ?? $loginResult['redirect_url'];
            unset($_SESSION['redirect_after_login']);
            
            header("Location: {$redirectUrl}");
            exit;
        } else {
            $error_message = $loginResult['message'];
        }
    }
}

// Handle session messages
if (isset($_SESSION['error_message'])) {
    $error_message = $_SESSION['error_message'];
    unset($_SESSION['error_message']);
}

if (isset($_SESSION['success_message'])) {
    $success_message = $_SESSION['success_message'];
    unset($_SESSION['success_message']);
}

// Generate CSRF token
$csrf_token = $auth->generateCSRFToken();
$baseUrl = getBaseUrl();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Login - Badz/Tedz Payroll System</title>
    <link rel="stylesheet" href="<?php echo $baseUrl; ?>/assets/css/login.css">
    <meta http-equiv="X-Content-Type-Options" content="nosniff">
    <meta http-equiv="X-Frame-Options" content="DENY">
    <meta http-equiv="X-XSS-Protection" content="1; mode=block">
</head>
<body>
    <div class="login-container">
        <div class="login-card">
            <div class="login-header">
                <h1>Badz/Tedz Payroll System</h1>
                <p>Please sign in to your account</p>
            </div>
            
            <?php if ($error_message): ?>
                <div class="alert alert-error">
                    <strong>Error:</strong> <?php echo htmlspecialchars($error_message); ?>
                </div>
            <?php endif; ?>
            
            <?php if ($success_message): ?>
                <div class="alert alert-success">
                    <strong>Success:</strong> <?php echo htmlspecialchars($success_message); ?>
                </div>
            <?php endif; ?>
            
            <form method="POST" action="<?php echo $baseUrl; ?>/login.php" class="login-form" id="loginForm">
                <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($csrf_token); ?>">
                
                <div class="form-group">
                    <label for="username">Username</label>
                    <input 
                        type="text" 
                        id="username" 
                        name="username" 
                        value="<?php echo htmlspecialchars($username); ?>"
                        required 
                        autofocus
                        autocomplete="username"
                        placeholder="Enter your username"
                        maxlength="50"
                    >
                </div>
                
                <div class="form-group">
                    <label for="password">Password</label>
                    <input 
                        type="password" 
                        id="password" 
                        name="password" 
                        required
                        autocomplete="current-password"
                        placeholder="Enter your password"
                        minlength="6"
                    >
                    <button type="button" class="password-toggle" onclick="togglePassword()">
                        <span id="passwordToggleText">Show</span>
                    </button>
                </div>
                
                <div class="form-group">
                    <button type="submit" class="btn btn-primary btn-full">
                        <span class="btn-text">Sign In</span>
                        <span class="btn-loading" style="display: none;">Signing in...</span>
                    </button>
                </div>
            </form>
            
            <div class="login-footer">
                <div class="system-info">
                    <p><strong>User Roles:</strong></p>
                    <ul>
                        <li><strong>Owner:</strong> Full system access and cash distribution management</li>
                        <li><strong>Admin:</strong> Payroll processing and user management</li>
                        <li><strong>HR:</strong> Employee payroll data upload and tracking</li>
                        <li><strong>Employee:</strong> Payslip access and digital signing</li>
                    </ul>
                </div>
                
                <div class="payment-methods">
                    <p><strong>Payment Methods:</strong></p>
                    <ul>
                        <li><strong>Electronic:</strong> Digital signing → RCBC bank transfer (Thursday deadline)</li>
                        <li><strong>Manual:</strong> Physical signing → Cash distribution at owner's house (Friday)</li>
                    </ul>
                </div>
                
                <div class="support-info">
                    <p>For technical support or account issues, contact the system administrator.</p>
                    <p><small>Version 1.0 - Phase 1 Payroll System</small></p>
                </div>
            </div>
        </div>
    </div>

    <script>
        // Password visibility toggle
        function togglePassword() {
            const passwordField = document.getElementById('password');
            const toggleText = document.getElementById('passwordToggleText');
            
            if (passwordField.type === 'password') {
                passwordField.type = 'text';
                toggleText.textContent = 'Hide';
            } else {
                passwordField.type = 'password';
                toggleText.textContent = 'Show';
            }
        }
        
        // Form submission handling
        document.getElementById('loginForm').addEventListener('submit', function(e) {
            const submitBtn = this.querySelector('button[type="submit"]');
            const btnText = submitBtn.querySelector('.btn-text');
            const btnLoading = submitBtn.querySelector('.btn-loading');
            
            // Show loading state
            btnText.style.display = 'none';
            btnLoading.style.display = 'inline';
            submitBtn.disabled = true;
            
            // Re-enable after 5 seconds in case of network issues
            setTimeout(function() {
                btnText.style.display = 'inline';
                btnLoading.style.display = 'none';
                submitBtn.disabled = false;
            }, 5000);
        });
        
        // Auto-focus on username field if empty
        window.addEventListener('load', function() {
            const usernameField = document.getElementById('username');
            if (!usernameField.value) {
                usernameField.focus();
            }
        });
        
        // Clear form on browser back button
        window.addEventListener('pageshow', function(event) {
            if (event.persisted) {
                document.getElementById('loginForm').reset();
            }
        });
        
        // Security: Clear password field on visibility change (tab switching)
        document.addEventListener('visibilitychange', function() {
            if (document.hidden) {
                // Optional: Clear sensitive data when tab is hidden
                // Uncomment if needed for high security environments
                // document.getElementById('password').value = '';
            }
        });
    </script>
</body>
</html>