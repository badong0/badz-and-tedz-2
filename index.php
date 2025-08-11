<?php
/**
 * File: /badz-tedz-payroll/index.php
 * Main Entry Point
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
    // Redirect to appropriate dashboard based on user role
    $user = $auth->getCurrentUser();
    $baseUrl = getBaseUrl();
    $dashboardUrl = $baseUrl . '/dashboard/' . $user['role_name'] . '/';
    header("Location: {$dashboardUrl}");
    exit;
} else {
    // Redirect to login page
    $baseUrl = getBaseUrl();
    header("Location: {$baseUrl}/login.php");
    exit;
}
?>