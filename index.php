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

// Get the base URL for this application - Fixed for subdirectory
$protocol = isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on' ? 'https' : 'http';
$host = $_SERVER['HTTP_HOST'];
$baseUrl = $protocol . '://' . $host . '/badz-and-tedz-2';

// Check if user is logged in
if ($auth->isLoggedIn()) {
    // Redirect to appropriate dashboard based on user role
    $user = $auth->getCurrentUser();
    $dashboardUrl = $baseUrl . '/dashboard/' . $user['role_name'] . '/index.php';
    header("Location: {$dashboardUrl}");
    exit;
} else {
    // Redirect to login page
    header("Location: {$baseUrl}/login.php");
    exit;
}
?>