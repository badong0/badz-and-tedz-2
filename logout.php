<?php
/**
 * File: /badz-tedz-payroll/logout.php
 * User Logout Handler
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

// Check if user is logged in
if ($auth->isLoggedIn()) {
    // Get current user for logging
    $currentUser = $auth->getCurrentUser();
    
    // Logout user
    $auth->logout('user_logout');
    
    // Set success message
    $_SESSION['success_message'] = 'You have been successfully logged out.';
} else {
    // User wasn't logged in
    $_SESSION['error_message'] = 'You were not logged in.';
}

// Redirect to login page
$baseUrl = getBaseUrl();
header("Location: {$baseUrl}/login.php");
exit;
?>