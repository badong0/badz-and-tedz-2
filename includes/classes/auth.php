<?php
/**
 * File: /badz-tedz-payroll/includes/classes/Auth.php
 * Authentication and Session Management Class
 * Badz/Tedz Payroll System - Phase 1
 */

require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/ValidationHelper.php';

class Auth {
    private $db;
    private $sessionTimeout = 600; // 10 minutes in seconds
    private $maxLoginAttempts = 5;
    private $lockoutDuration = 900; // 15 minutes in seconds
    
    public function __construct() {
        $this->db = Database::getInstance();
        $this->startSecureSession();
        $this->cleanupExpiredSessions();
    }
    
    /**
     * Start secure PHP session
     */
    private function startSecureSession() {
        if (session_status() === PHP_SESSION_NONE) {
            // Configure secure session settings
            ini_set('session.cookie_httponly', 1);
            ini_set('session.cookie_secure', isset($_SERVER['HTTPS']) ? 1 : 0);
            ini_set('session.use_strict_mode', 1);
            ini_set('session.cookie_samesite', 'Strict');
            
            session_start();
            
            // Regenerate session ID periodically for security
            if (!isset($_SESSION['last_regeneration'])) {
                $_SESSION['last_regeneration'] = time();
            } elseif (time() - $_SESSION['last_regeneration'] > 300) { // 5 minutes
                session_regenerate_id(true);
                $_SESSION['last_regeneration'] = time();
            }
        }
    }
    
    /**
     * Authenticate user login
     */
    public function login($username, $password) {
        try {
            // Clean inputs
            $username = trim($username);
            
            // Validate inputs
            if (empty($username) || empty($password)) {
                return [
                    'success' => false,
                    'message' => 'Username and password are required'
                ];
            }
            
            // Check if user exists and get user data
            $sql = "SELECT u.*, r.role_name, r.description as role_description 
                    FROM users u 
                    JOIN roles r ON u.role_id = r.role_id 
                    WHERE u.username = :username AND u.is_active = TRUE";
            
            $user = $this->db->fetchOne($sql, ['username' => $username]);
            
            if (!$user) {
                // Log failed attempt
                $this->logFailedLogin($username, 'user_not_found');
                return [
                    'success' => false,
                    'message' => 'Invalid username. User not found or account is disabled.'
                ];
            }
            
            // Check if account is locked
            if ($this->isAccountLocked($user['user_id'])) {
                $lockTimeRemaining = $this->getLockTimeRemaining($user['user_id']);
                return [
                    'success' => false,
                    'message' => "Account is locked due to multiple failed login attempts. Please try again in {$lockTimeRemaining} minutes."
                ];
            }
            
            // Verify password
            if (!password_verify($password, $user['password_hash'])) {
                // Increment failed login attempts
                $this->incrementFailedLoginAttempts($user['user_id']);
                
                // Log failed attempt
                $this->logFailedLogin($username, 'invalid_password', $user['user_id']);
                
                $remainingAttempts = $this->getRemainingLoginAttempts($user['user_id']);
                
                if ($remainingAttempts <= 0) {
                    return [
                        'success' => false,
                        'message' => 'Invalid password. Account has been locked due to multiple failed attempts.'
                    ];
                }
                
                return [
                    'success' => false,
                    'message' => "Invalid password. You have {$remainingAttempts} attempts remaining before account lockout."
                ];
            }
            
            // Successful login - reset failed attempts
            $this->resetFailedLoginAttempts($user['user_id']);
            
            // Create user session
            $this->createUserSession($user);
            
            // Update last login time
            $this->updateLastLogin($user['user_id']);
            
            // Log successful login
            $this->db->logSystemEvent(
                $user['user_id'], 
                'login', 
                'users', 
                $user['user_id'], 
                [], 
                ['role' => $user['role_name']], 
                'User logged in successfully'
            );
            
            return [
                'success' => true,
                'message' => 'Login successful',
                'user' => [
                    'user_id' => $user['user_id'],
                    'username' => $user['username'],
                    'full_name' => $user['full_name'],
                    'role' => $user['role_name'],
                    'role_description' => $user['role_description'],
                    'payment_method' => $user['payment_method'],
                    'employee_id' => $user['employee_id']
                ],
                'redirect_url' => $this->getDashboardUrl($user['role_name'])
            ];
            
        } catch (Exception $e) {
            error_log("Login error: " . $e->getMessage());
            return [
                'success' => false,
                'message' => 'Login failed due to system error. Please try again.'
            ];
        }
    }
    
    /**
     * Create user session in database and PHP session
     */
    private function createUserSession($user) {
        try {
            // Generate unique session ID
            $sessionId = session_id();
            $expiresAt = date('Y-m-d H:i:s', time() + $this->sessionTimeout);
            
            // Store session in database
            $sql = "INSERT INTO user_sessions (session_id, user_id, ip_address, user_agent, expires_at) 
                    VALUES (:session_id, :user_id, :ip_address, :user_agent, :expires_at)
                    ON CONFLICT (session_id) DO UPDATE SET
                        last_activity = CURRENT_TIMESTAMP,
                        expires_at = :expires_at,
                        is_active = TRUE";
            
            $this->db->execute($sql, [
                'session_id' => $sessionId,
                'user_id' => $user['user_id'],
                'ip_address' => $_SERVER['REMOTE_ADDR'] ?? null,
                'user_agent' => $_SERVER['HTTP_USER_AGENT'] ?? null,
                'expires_at' => $expiresAt
            ]);
            
            // Set PHP session variables
            $_SESSION['user_id'] = $user['user_id'];
            $_SESSION['username'] = $user['username'];
            $_SESSION['full_name'] = $user['full_name'];
            $_SESSION['role_id'] = $user['role_id'];
            $_SESSION['role_name'] = $user['role_name'];
            $_SESSION['payment_method'] = $user['payment_method'];
            $_SESSION['employee_id'] = $user['employee_id'];
            $_SESSION['login_time'] = time();
            $_SESSION['last_activity'] = time();
            $_SESSION['session_token'] = bin2hex(random_bytes(32));
            
        } catch (Exception $e) {
            error_log("Session creation error: " . $e->getMessage());
            throw new Exception("Failed to create user session");
        }
    }
    
    /**
     * Check if user is logged in and session is valid
     */
    public function isLoggedIn() {
        if (!isset($_SESSION['user_id']) || !isset($_SESSION['session_token'])) {
            return false;
        }
        
        // Check session timeout
        if (isset($_SESSION['last_activity']) && (time() - $_SESSION['last_activity']) > $this->sessionTimeout) {
            $this->logout('session_timeout');
            return false;
        }
        
        // Verify session exists in database
        $sql = "SELECT user_id, expires_at FROM user_sessions 
                WHERE session_id = :session_id AND user_id = :user_id AND is_active = TRUE";
        
        $session = $this->db->fetchOne($sql, [
            'session_id' => session_id(),
            'user_id' => $_SESSION['user_id']
        ]);
        
        if (!$session) {
            $this->logout('invalid_session');
            return false;
        }
        
        // Check if session expired
        if (strtotime($session['expires_at']) < time()) {
            $this->logout('session_expired');
            return false;
        }
        
        // Update last activity
        $this->updateSessionActivity();
        
        return true;
    }
    
    /**
     * Update session activity timestamp
     */
    private function updateSessionActivity() {
        try {
            $_SESSION['last_activity'] = time();
            
            $sql = "UPDATE user_sessions 
                    SET last_activity = CURRENT_TIMESTAMP, 
                        expires_at = :expires_at 
                    WHERE session_id = :session_id AND user_id = :user_id";
            
            $this->db->execute($sql, [
                'expires_at' => date('Y-m-d H:i:s', time() + $this->sessionTimeout),
                'session_id' => session_id(),
                'user_id' => $_SESSION['user_id']
            ]);
            
        } catch (Exception $e) {
            error_log("Session activity update error: " . $e->getMessage());
        }
    }
    
    /**
     * Logout user
     */
    public function logout($reason = 'user_logout') {
        $userId = $_SESSION['user_id'] ?? null;
        
        // Deactivate session in database
        if ($userId) {
            try {
                $sql = "UPDATE user_sessions 
                        SET is_active = FALSE 
                        WHERE session_id = :session_id AND user_id = :user_id";
                
                $this->db->execute($sql, [
                    'session_id' => session_id(),
                    'user_id' => $userId
                ]);
                
                // Log logout
                $this->db->logSystemEvent(
                    $userId, 
                    'logout', 
                    'users', 
                    $userId, 
                    [], 
                    ['reason' => $reason], 
                    "User logged out: {$reason}"
                );
                
            } catch (Exception $e) {
                error_log("Logout error: " . $e->getMessage());
            }
        }
        
        // Clear PHP session
        session_unset();
        session_destroy();
        
        // Start new session for messages
        $this->startSecureSession();
        
        return true;
    }
    
    /**
     * Check if user has specific role
     */
    public function hasRole($roleName) {
        return isset($_SESSION['role_name']) && $_SESSION['role_name'] === $roleName;
    }
    
    /**
     * Check if user has any of the specified roles
     */
    public function hasAnyRole($roles) {
        if (!is_array($roles)) {
            $roles = [$roles];
        }
        
        return isset($_SESSION['role_name']) && in_array($_SESSION['role_name'], $roles);
    }
    
    /**
     * Get current user information
     */
    public function getCurrentUser() {
        if (!$this->isLoggedIn()) {
            return null;
        }
        
        return [
            'user_id' => $_SESSION['user_id'],
            'username' => $_SESSION['username'],
            'full_name' => $_SESSION['full_name'],
            'role_id' => $_SESSION['role_id'],
            'role_name' => $_SESSION['role_name'],
            'payment_method' => $_SESSION['payment_method'],
            'employee_id' => $_SESSION['employee_id'],
            'login_time' => $_SESSION['login_time'],
            'session_token' => $_SESSION['session_token']
        ];
    }
    
    /**
     * Get base URL for the application - Fixed for subdirectory setup
     */
    private function getBaseUrl() {
        $protocol = isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on' ? 'https' : 'http';
        $host = $_SERVER['HTTP_HOST'];
        
        // For your specific setup, use hardcoded path
        return $protocol . '://' . $host . '/badz-and-tedz-2';
    }
    
    /**
     * Require login (redirect if not logged in)
     */
    public function requireLogin($redirectUrl = null) {
        if (!$this->isLoggedIn()) {
            $_SESSION['redirect_after_login'] = $_SERVER['REQUEST_URI'];
            $baseUrl = $this->getBaseUrl();
            $loginUrl = $redirectUrl ?: $baseUrl . '/login.php';
            header("Location: {$loginUrl}");
            exit;
        }
    }
    
    /**
     * Require specific role
     */
    public function requireRole($roleName, $redirectUrl = null) {
        $this->requireLogin();
        
        if (!$this->hasRole($roleName)) {
            $_SESSION['error_message'] = "Access denied. Required role: {$roleName}";
            $baseUrl = $this->getBaseUrl();
            $dashboardUrl = $redirectUrl ?: $baseUrl . '/dashboard/';
            header("Location: {$dashboardUrl}");
            exit;
        }
    }
    
    /**
     * Require any of specified roles
     */
    public function requireAnyRole($roles, $redirectUrl = null) {
        $this->requireLogin();
        
        if (!$this->hasAnyRole($roles)) {
            $rolesList = is_array($roles) ? implode(', ', $roles) : $roles;
            $_SESSION['error_message'] = "Access denied. Required roles: {$rolesList}";
            $baseUrl = $this->getBaseUrl();
            $dashboardUrl = $redirectUrl ?: $baseUrl . '/dashboard/';
            header("Location: {$dashboardUrl}");
            exit;
        }
    }
    
    /**
     * Get dashboard URL based on user role - Fixed paths
     */
    private function getDashboardUrl($role) {
        $baseUrl = $this->getBaseUrl();
        $dashboardUrls = [
            'owner' => $baseUrl . '/dashboard/owner/index.php',
            'admin' => $baseUrl . '/dashboard/admin/index.php',
            'hr' => $baseUrl . '/dashboard/hr/index.php',
            'employee' => $baseUrl . '/dashboard/employee/index.php'
        ];
        
        return $dashboardUrls[$role] ?? $baseUrl . '/dashboard/admin/index.php';
    }
    
    /**
     * Check if account is locked
     */
    private function isAccountLocked($userId) {
        $sql = "SELECT failed_login_attempts, locked_until 
                FROM users 
                WHERE user_id = :user_id";
        
        $user = $this->db->fetchOne($sql, ['user_id' => $userId]);
        
        if (!$user) {
            return false;
        }
        
        // Check if locked and lock period hasn't expired
        if ($user['locked_until'] && strtotime($user['locked_until']) > time()) {
            return true;
        }
        
        // Check if max attempts exceeded
        return $user['failed_login_attempts'] >= $this->maxLoginAttempts;
    }
    
    /**
     * Get remaining lock time in minutes
     */
    private function getLockTimeRemaining($userId) {
        $sql = "SELECT locked_until FROM users WHERE user_id = :user_id";
        $user = $this->db->fetchOne($sql, ['user_id' => $userId]);
        
        if ($user && $user['locked_until']) {
            $remaining = strtotime($user['locked_until']) - time();
            return max(0, ceil($remaining / 60));
        }
        
        return 0;
    }
    
    /**
     * Increment failed login attempts
     */
    private function incrementFailedLoginAttempts($userId) {
        $sql = "UPDATE users 
                SET failed_login_attempts = failed_login_attempts + 1,
                    locked_until = CASE 
                        WHEN failed_login_attempts + 1 >= :max_attempts 
                        THEN CURRENT_TIMESTAMP + INTERVAL '{$this->lockoutDuration} seconds'
                        ELSE locked_until 
                    END
                WHERE user_id = :user_id";
        
        $this->db->execute($sql, [
            'max_attempts' => $this->maxLoginAttempts,
            'user_id' => $userId
        ]);
    }
    
    /**
     * Reset failed login attempts
     */
    private function resetFailedLoginAttempts($userId) {
        $sql = "UPDATE users 
                SET failed_login_attempts = 0, locked_until = NULL 
                WHERE user_id = :user_id";
        
        $this->db->execute($sql, ['user_id' => $userId]);
    }
    
    /**
     * Get remaining login attempts
     */
    private function getRemainingLoginAttempts($userId) {
        $sql = "SELECT failed_login_attempts FROM users WHERE user_id = :user_id";
        $user = $this->db->fetchOne($sql, ['user_id' => $userId]);
        
        return max(0, $this->maxLoginAttempts - ($user['failed_login_attempts'] ?? 0));
    }
    
    /**
     * Update last login time
     */
    private function updateLastLogin($userId) {
        $sql = "UPDATE users SET last_login = CURRENT_TIMESTAMP WHERE user_id = :user_id";
        $this->db->execute($sql, ['user_id' => $userId]);
    }
    
    /**
     * Log failed login attempt
     */
    private function logFailedLogin($username, $reason, $userId = null) {
        $this->db->logSystemEvent(
            $userId, 
            'login_failed', 
            'users', 
            $userId, 
            [], 
            ['username' => $username, 'reason' => $reason], 
            "Failed login attempt: {$reason}"
        );
    }
    
    /**
     * Clean up expired sessions
     */
    private function cleanupExpiredSessions() {
        try {
            // Only run cleanup occasionally to avoid performance impact
            if (rand(1, 100) <= 5) { // 5% chance
                $this->db->cleanupExpiredSessions();
            }
        } catch (Exception $e) {
            error_log("Session cleanup error: " . $e->getMessage());
        }
    }
    
    /**
     * Change user password
     */
    public function changePassword($userId, $currentPassword, $newPassword) {
        try {
            // Validate new password
            if (strlen($newPassword) < 6) {
                return [
                    'success' => false,
                    'message' => 'New password must be at least 6 characters long'
                ];
            }
            
            // Get current user data
            $sql = "SELECT password_hash FROM users WHERE user_id = :user_id AND is_active = TRUE";
            $user = $this->db->fetchOne($sql, ['user_id' => $userId]);
            
            if (!$user) {
                return [
                    'success' => false,
                    'message' => 'User not found or account is disabled'
                ];
            }
            
            // Verify current password
            if (!password_verify($currentPassword, $user['password_hash'])) {
                return [
                    'success' => false,
                    'message' => 'Current password is incorrect'
                ];
            }
            
            // Hash new password
            $newPasswordHash = password_hash($newPassword, PASSWORD_DEFAULT);
            
            // Update password
            $sql = "UPDATE users 
                    SET password_hash = :password_hash, 
                        password_changed_at = CURRENT_TIMESTAMP,
                        failed_login_attempts = 0,
                        locked_until = NULL
                    WHERE user_id = :user_id";
            
            $this->db->execute($sql, [
                'password_hash' => $newPasswordHash,
                'user_id' => $userId
            ]);
            
            // Log password change
            $this->db->logSystemEvent(
                $userId, 
                'password_changed', 
                'users', 
                $userId, 
                [], 
                ['changed_by' => $userId], 
                'User changed their password'
            );
            
            return [
                'success' => true,
                'message' => 'Password changed successfully'
            ];
            
        } catch (Exception $e) {
            error_log("Password change error: " . $e->getMessage());
            return [
                'success' => false,
                'message' => 'Password change failed due to system error'
            ];
        }
    }
    
    /**
     * Generate CSRF token
     */
    public function generateCSRFToken() {
        if (!isset($_SESSION['csrf_token'])) {
            $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
        }
        return $_SESSION['csrf_token'];
    }
    
    /**
     * Verify CSRF token
     */
    public function verifyCSRFToken($token) {
        return isset($_SESSION['csrf_token']) && hash_equals($_SESSION['csrf_token'], $token);
    }
    
    /**
     * Get session timeout in minutes
     */
    public function getSessionTimeoutMinutes() {
        return $this->sessionTimeout / 60;
    }
    
    /**
     * Get time until session expires (in minutes)
     */
    public function getTimeUntilExpiry() {
        if (!isset($_SESSION['last_activity'])) {
            return 0;
        }
        
        $timeElapsed = time() - $_SESSION['last_activity'];
        $timeRemaining = $this->sessionTimeout - $timeElapsed;
        
        return max(0, ceil($timeRemaining / 60));
    }
}