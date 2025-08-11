<?php
/**
 * File: /badz-tedz-payroll/includes/classes/ValidationHelper.php
 * Database Validation Helper Class
 * Handles business rule validation that couldn't be done in PostgreSQL CHECK constraints
 * Badz/Tedz Payroll System - Phase 1
 * 
 * SAVE THIS FILE AS: C:\xampp\htdocs\badz-and-tedz-2\includes\classes\ValidationHelper.php
 */

require_once __DIR__ . '/../../config/database.php';

class ValidationHelper {
    private $db;
    
    public function __construct() {
        $this->db = Database::getInstance();
    }
    
    /**
     * Validate that electronic payment employees have bank account numbers
     */
    public function validateElectronicEmployeeBankAccount($userId, $paymentMethod, $bankAccountNumber, $roleId) {
        try {
            // Get the employee role ID
            $employeeRole = $this->db->fetchOne("SELECT role_id FROM roles WHERE role_name = 'employee'");
            
            if (!$employeeRole) {
                return ['valid' => false, 'message' => 'Employee role not found in system'];
            }
            
            // If this is an employee with electronic payment, bank account is required
            if ($roleId == $employeeRole['role_id'] && $paymentMethod === 'electronic') {
                if (empty($bankAccountNumber)) {
                    return [
                        'valid' => false, 
                        'message' => 'Bank account number is required for employees with electronic payment method'
                    ];
                }
            }
            
            return ['valid' => true, 'message' => 'Bank account validation passed'];
            
        } catch (Exception $e) {
            error_log("Bank account validation error: " . $e->getMessage());
            return ['valid' => false, 'message' => 'Validation error occurred'];
        }
    }
    
    /**
     * Validate signature upload permissions
     */
    public function validateSignatureUploadPermissions($signerUserId, $uploaderUserId) {
        try {
            // Employee can upload their own signature
            if ($signerUserId == $uploaderUserId) {
                return ['valid' => true, 'message' => 'Self-upload validation passed'];
            }
            
            // Check if uploader is admin
            $uploaderRole = $this->db->fetchOne(
                "SELECT r.role_name FROM users u JOIN roles r ON u.role_id = r.role_id WHERE u.user_id = :user_id",
                ['user_id' => $uploaderUserId]
            );
            
            if (!$uploaderRole) {
                return ['valid' => false, 'message' => 'Uploader user not found'];
            }
            
            // Admin can upload for manual payment employees
            if ($uploaderRole['role_name'] === 'admin') {
                // Check if signer is a manual payment employee
                $signerInfo = $this->db->fetchOne(
                    "SELECT payment_method FROM users WHERE user_id = :user_id",
                    ['user_id' => $signerUserId]
                );
                
                if (!$signerInfo) {
                    return ['valid' => false, 'message' => 'Signer user not found'];
                }
                
                if ($signerInfo['payment_method'] === 'manual') {
                    return ['valid' => true, 'message' => 'Admin upload for manual employee validation passed'];
                }
                
                return ['valid' => false, 'message' => 'Admin can only upload signatures for manual payment employees'];
            }
            
            return ['valid' => false, 'message' => 'Insufficient permissions to upload signature for this user'];
            
        } catch (Exception $e) {
            error_log("Signature upload permission validation error: " . $e->getMessage());
            return ['valid' => false, 'message' => 'Permission validation error occurred'];
        }
    }
    
    /**
     * Validate that RCBC export only includes electronic payment employees
     */
    public function validateRCBCExportEmployee($employeeId) {
        try {
            $employee = $this->db->fetchOne(
                "SELECT payment_method FROM users WHERE user_id = :user_id AND is_active = TRUE",
                ['user_id' => $employeeId]
            );
            
            if (!$employee) {
                return ['valid' => false, 'message' => 'Employee not found or inactive'];
            }
            
            if ($employee['payment_method'] !== 'electronic') {
                return ['valid' => false, 'message' => 'Only electronic payment employees can be included in RCBC exports'];
            }
            
            return ['valid' => true, 'message' => 'RCBC export employee validation passed'];
            
        } catch (Exception $e) {
            error_log("RCBC export employee validation error: " . $e->getMessage());
            return ['valid' => false, 'message' => 'RCBC export validation error occurred'];
        }
    }
    
    /**
     * Validate that manual payment records only include manual payment employees
     */
    public function validateManualPaymentEmployee($employeeId) {
        try {
            $employee = $this->db->fetchOne(
                "SELECT payment_method FROM users WHERE user_id = :user_id AND is_active = TRUE",
                ['user_id' => $employeeId]
            );
            
            if (!$employee) {
                return ['valid' => false, 'message' => 'Employee not found or inactive'];
            }
            
            if ($employee['payment_method'] !== 'manual') {
                return ['valid' => false, 'message' => 'Only manual payment employees can have manual payment records'];
            }
            
            return ['valid' => true, 'message' => 'Manual payment employee validation passed'];
            
        } catch (Exception $e) {
            error_log("Manual payment employee validation error: " . $e->getMessage());
            return ['valid' => false, 'message' => 'Manual payment validation error occurred'];
        }
    }
    
    /**
     * Validate user creation data
     */
    public function validateUserCreation($userData) {
        $errors = [];
        
        // Required fields
        $requiredFields = ['username', 'password', 'full_name', 'role_id'];
        foreach ($requiredFields as $field) {
            if (empty($userData[$field])) {
                $errors[] = "Field '{$field}' is required";
            }
        }
        
        // Username validation
        if (!empty($userData['username'])) {
            if (strlen($userData['username']) < 3) {
                $errors[] = 'Username must be at least 3 characters long';
            }
            
            if (!preg_match('/^[a-zA-Z0-9_]+$/', $userData['username'])) {
                $errors[] = 'Username can only contain letters, numbers, and underscores';
            }
            
            // Check if username already exists
            $existingUser = $this->db->fetchOne(
                "SELECT user_id FROM users WHERE username = :username",
                ['username' => $userData['username']]
            );
            
            if ($existingUser) {
                $errors[] = 'Username already exists';
            }
        }
        
        // Password validation
        if (!empty($userData['password']) && strlen($userData['password']) < 6) {
            $errors[] = 'Password must be at least 6 characters long';
        }
        
        // Employee ID validation (if provided)
        if (!empty($userData['employee_id'])) {
            $existingEmployeeId = $this->db->fetchOne(
                "SELECT user_id FROM users WHERE employee_id = :employee_id",
                ['employee_id' => $userData['employee_id']]
            );
            
            if ($existingEmployeeId) {
                $errors[] = 'Employee ID already exists';
            }
        }
        
        // Bank account validation for electronic employees
        if (!empty($userData['role_id']) && !empty($userData['payment_method'])) {
            $validation = $this->validateElectronicEmployeeBankAccount(
                null, // new user, no ID yet
                $userData['payment_method'],
                $userData['bank_account_number'] ?? '',
                $userData['role_id']
            );
            
            if (!$validation['valid']) {
                $errors[] = $validation['message'];
            }
        }
        
        // Email validation (if provided)
        if (!empty($userData['email']) && !filter_var($userData['email'], FILTER_VALIDATE_EMAIL)) {
            $errors[] = 'Invalid email address format';
        }
        
        return [
            'valid' => empty($errors),
            'errors' => $errors,
            'message' => empty($errors) ? 'User validation passed' : implode(', ', $errors)
        ];
    }
    
    /**
     * Validate payslip data integrity
     */
    public function validatePayslipData($payslipData) {
        $errors = [];
        
        // Required fields
        $requiredFields = ['employee_id', 'basic_salary', 'gross_pay', 'total_deductions', 'net_pay'];
        foreach ($requiredFields as $field) {
            if (!isset($payslipData[$field]) || $payslipData[$field] === '') {
                $errors[] = "Field '{$field}' is required";
            }
        }
        
        // Numeric validations
        $numericFields = ['basic_salary', 'gross_pay', 'total_deductions', 'net_pay'];
        foreach ($numericFields as $field) {
            if (isset($payslipData[$field]) && !is_numeric($payslipData[$field])) {
                $errors[] = "Field '{$field}' must be a valid number";
            }
        }
        
        // Business logic validation
        if (isset($payslipData['gross_pay']) && isset($payslipData['total_deductions']) && isset($payslipData['net_pay'])) {
            $expectedNetPay = $payslipData['gross_pay'] - $payslipData['total_deductions'];
            $actualNetPay = $payslipData['net_pay'];
            
            // Allow small floating point differences
            if (abs($expectedNetPay - $actualNetPay) > 0.01) {
                $errors[] = "Net pay calculation error: Expected {$expectedNetPay}, got {$actualNetPay}";
            }
        }
        
        // Check if employee exists
        if (!empty($payslipData['employee_id'])) {
            $employee = $this->db->fetchOne(
                "SELECT user_id FROM users WHERE user_id = :user_id AND is_active = TRUE",
                ['user_id' => $payslipData['employee_id']]
            );
            
            if (!$employee) {
                $errors[] = 'Employee not found or inactive';
            }
        }
        
        return [
            'valid' => empty($errors),
            'errors' => $errors,
            'message' => empty($errors) ? 'Payslip validation passed' : implode(', ', $errors)
        ];
    }
    
    /**
     * Get role ID by role name
     */
    public function getRoleId($roleName) {
        try {
            $role = $this->db->fetchOne(
                "SELECT role_id FROM roles WHERE role_name = :role_name",
                ['role_name' => $roleName]
            );
            
            return $role ? $role['role_id'] : null;
            
        } catch (Exception $e) {
            error_log("Get role ID error: " . $e->getMessage());
            return null;
        }
    }
    
    /**
     * Check if user has specific role
     */
    public function userHasRole($userId, $roleName) {
        try {
            $userRole = $this->db->fetchOne(
                "SELECT r.role_name FROM users u JOIN roles r ON u.role_id = r.role_id WHERE u.user_id = :user_id",
                ['user_id' => $userId]
            );
            
            return $userRole && $userRole['role_name'] === $roleName;
            
        } catch (Exception $e) {
            error_log("User role check error: " . $e->getMessage());
            return false;
        }
    }
    
    /**
     * Validate file upload
     */
    public function validateFileUpload($file, $allowedTypes = [], $maxSize = 5242880) { // 5MB default
        $errors = [];
        
        // Check if file was uploaded
        if (!isset($file['tmp_name']) || empty($file['tmp_name'])) {
            $errors[] = 'No file was uploaded';
            return ['valid' => false, 'errors' => $errors, 'message' => 'No file uploaded'];
        }
        
        // Check for upload errors
        if ($file['error'] !== UPLOAD_ERR_OK) {
            $uploadErrors = [
                UPLOAD_ERR_INI_SIZE => 'File is too large (exceeds PHP ini limit)',
                UPLOAD_ERR_FORM_SIZE => 'File is too large (exceeds form limit)',
                UPLOAD_ERR_PARTIAL => 'File was only partially uploaded',
                UPLOAD_ERR_NO_FILE => 'No file was uploaded',
                UPLOAD_ERR_NO_TMP_DIR => 'Missing temporary folder',
                UPLOAD_ERR_CANT_WRITE => 'Failed to write file to disk',
                UPLOAD_ERR_EXTENSION => 'File upload stopped by extension'
            ];
            
            $errors[] = $uploadErrors[$file['error']] ?? 'Unknown upload error';
        }
        
        // Check file size
        if ($file['size'] > $maxSize) {
            $errors[] = 'File is too large (maximum ' . ($maxSize / 1024 / 1024) . 'MB allowed)';
        }
        
        // Check file type
        if (!empty($allowedTypes)) {
            $fileExtension = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
            if (!in_array($fileExtension, $allowedTypes)) {
                $errors[] = 'Invalid file type. Allowed types: ' . implode(', ', $allowedTypes);
            }
        }
        
        // Check if file is actually uploaded
        if (!is_uploaded_file($file['tmp_name'])) {
            $errors[] = 'Security error: File was not uploaded via HTTP POST';
        }
        
        return [
            'valid' => empty($errors),
            'errors' => $errors,
            'message' => empty($errors) ? 'File validation passed' : implode(', ', $errors)
        ];
    }
}

// Global helper functions
function validateUser($userData) {
    $validator = new ValidationHelper();
    return $validator->validateUserCreation($userData);
}

function validatePayslip($payslipData) {
    $validator = new ValidationHelper();
    return $validator->validatePayslipData($payslipData);
}

function validateFileUpload($file, $allowedTypes = [], $maxSize = 5242880) {
    $validator = new ValidationHelper();
    return $validator->validateFileUpload($file, $allowedTypes, $maxSize);
}

function getRoleId($roleName) {
    $validator = new ValidationHelper();
    return $validator->getRoleId($roleName);
}
?>