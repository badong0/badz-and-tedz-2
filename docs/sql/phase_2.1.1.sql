-- File: /badz-tedz-payroll/docs/database_schema.sql
-- Complete Database Schema for Badz/Tedz Payroll System - Phase 1
-- Execute this script to create the complete database structure
-- CLEAN VERSION: No subquery CHECK constraints

-- Drop existing tables if they exist (for fresh installation)
DROP TABLE IF EXISTS system_logs CASCADE;
DROP TABLE IF EXISTS user_sessions CASCADE;
DROP TABLE IF EXISTS manual_payment_records CASCADE;
DROP TABLE IF EXISTS rcbc_export_details CASCADE;
DROP TABLE IF EXISTS rcbc_export_batches CASCADE;
DROP TABLE IF EXISTS digital_signatures CASCADE;
DROP TABLE IF EXISTS payslips CASCADE;
DROP TABLE IF EXISTS payslip_details CASCADE;
DROP TABLE IF EXISTS hr_payroll_uploads CASCADE;
DROP TABLE IF EXISTS user_branch_assignments CASCADE;
DROP TABLE IF EXISTS users CASCADE;
DROP TABLE IF EXISTS branches CASCADE;
DROP TABLE IF EXISTS roles CASCADE;

-- 1. ROLES TABLE
CREATE TABLE roles (
    role_id SERIAL PRIMARY KEY,
    role_name VARCHAR(50) UNIQUE NOT NULL,
    description TEXT,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

-- Insert initial roles
INSERT INTO roles (role_name, description) VALUES 
('owner', 'System owner with full access'),
('admin', 'Administrator managing payroll and users'),
('hr', 'HR personnel managing employee payroll data'),
('employee', 'Regular employee accessing payslips');

-- 2. BRANCHES TABLE
CREATE TABLE branches (
    branch_id SERIAL PRIMARY KEY,
    branch_name VARCHAR(100) UNIQUE NOT NULL,
    branch_code VARCHAR(10) UNIQUE,
    location VARCHAR(255),
    is_house_branch BOOLEAN DEFAULT FALSE,
    is_active BOOLEAN DEFAULT TRUE,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    created_by_user_id INT
);

-- Insert initial branches
INSERT INTO branches (branch_name, branch_code, location, is_house_branch) VALUES 
('Owner House', 'HOUSE', 'Main Distribution Center', TRUE),
('Cityland Branch', 'CITY', 'Cityland Location', FALSE),
('Crossing Branch', 'CROSS', 'Crossing Location', FALSE);

-- 3. USERS TABLE
CREATE TABLE users (
    user_id SERIAL PRIMARY KEY,
    username VARCHAR(50) UNIQUE NOT NULL,
    password_hash VARCHAR(255) NOT NULL,
    full_name VARCHAR(100) NOT NULL,
    employee_id VARCHAR(20) UNIQUE,
    role_id INT NOT NULL REFERENCES roles(role_id),
    primary_branch_id INT REFERENCES branches(branch_id),
    -- Payment method configuration
    payment_method VARCHAR(20) DEFAULT 'electronic',
    bank_account_number VARCHAR(50),
    bank_name VARCHAR(50) DEFAULT 'RCBC',
    -- Contact info
    email VARCHAR(100),
    phone VARCHAR(20),
    is_active BOOLEAN DEFAULT TRUE,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    created_by_user_id INT REFERENCES users(user_id),
    last_login TIMESTAMP,
    -- Password security
    password_changed_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    failed_login_attempts INT DEFAULT 0,
    locked_until TIMESTAMP,
    -- Simple business rules (no subqueries)
    CONSTRAINT chk_payment_method CHECK (payment_method IN ('electronic', 'manual'))
);

-- 4. USER_BRANCH_ASSIGNMENTS TABLE
CREATE TABLE user_branch_assignments (
    assignment_id SERIAL PRIMARY KEY,
    user_id INT NOT NULL REFERENCES users(user_id),
    branch_id INT NOT NULL REFERENCES branches(branch_id),
    assigned_date DATE NOT NULL DEFAULT CURRENT_DATE,
    is_active BOOLEAN DEFAULT TRUE,
    assigned_by_user_id INT REFERENCES users(user_id),
    UNIQUE(user_id, branch_id)
);

-- 5. HR_PAYROLL_UPLOADS TABLE
CREATE TABLE hr_payroll_uploads (
    upload_id SERIAL PRIMARY KEY,
    uploaded_by_user_id INT NOT NULL REFERENCES users(user_id),
    original_filename VARCHAR(255) NOT NULL,
    stored_filename VARCHAR(255) NOT NULL,
    file_path VARCHAR(500) NOT NULL,
    file_size BIGINT,
    pay_period_start DATE NOT NULL,
    pay_period_end DATE NOT NULL,
    upload_date TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    processing_status VARCHAR(50) DEFAULT 'pending',
    processed_by_user_id INT REFERENCES users(user_id),
    processed_at TIMESTAMP,
    error_message TEXT,
    total_employees_in_file INT,
    successfully_processed INT,
    CONSTRAINT chk_processing_status CHECK (processing_status IN ('pending', 'processing', 'completed', 'failed'))
);

-- 6. PAYSLIP_DETAILS TABLE
CREATE TABLE payslip_details (
    detail_id SERIAL PRIMARY KEY,
    upload_id INT NOT NULL REFERENCES hr_payroll_uploads(upload_id),
    employee_id INT NOT NULL REFERENCES users(user_id),
    pay_period_start DATE NOT NULL,
    pay_period_end DATE NOT NULL,
    -- Payroll breakdown fields
    total_days_worked DECIMAL(5, 2),
    salary_per_day DECIMAL(10, 2),
    regular_hours DECIMAL(8, 2),
    overtime_hours DECIMAL(8, 2),
    -- Earnings
    basic_salary DECIMAL(10, 2) NOT NULL,
    overtime_pay DECIMAL(10, 2) DEFAULT 0.00,
    allowances DECIMAL(10, 2) DEFAULT 0.00,
    bonuses DECIMAL(10, 2) DEFAULT 0.00,
    benefits DECIMAL(10, 2) DEFAULT 0.00,
    gross_pay DECIMAL(10, 2) NOT NULL,
    -- Deductions
    sss_deduction DECIMAL(10, 2) DEFAULT 0.00,
    philhealth_deduction DECIMAL(10, 2) DEFAULT 0.00,
    pagibig_deduction DECIMAL(10, 2) DEFAULT 0.00,
    tax_deduction DECIMAL(10, 2) DEFAULT 0.00,
    late_deductions DECIMAL(10, 2) DEFAULT 0.00,
    absences_deduction DECIMAL(10, 2) DEFAULT 0.00,
    cash_advance DECIMAL(10, 2) DEFAULT 0.00,
    other_deductions DECIMAL(10, 2) DEFAULT 0.00,
    total_deductions DECIMAL(10, 2) NOT NULL,
    -- Final amount
    net_pay DECIMAL(10, 2) NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
    -- Note: Net pay calculation validation handled in application layer
);

-- 7. PAYSLIPS TABLE
CREATE TABLE payslips (
    payslip_id SERIAL PRIMARY KEY,
    detail_id INT UNIQUE NOT NULL REFERENCES payslip_details(detail_id),
    employee_id INT NOT NULL REFERENCES users(user_id),
    payslip_number VARCHAR(50) UNIQUE NOT NULL,
    generated_by_user_id INT NOT NULL REFERENCES users(user_id),
    generated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    -- Signature tracking
    is_signed BOOLEAN DEFAULT FALSE,
    signed_at TIMESTAMP,
    signature_ip_address VARCHAR(45),
    -- File storage
    unsigned_pdf_path VARCHAR(500),
    signed_pdf_path VARCHAR(500),
    -- Status tracking
    status VARCHAR(50) DEFAULT 'generated',
    sent_to_employee_at TIMESTAMP,
    due_date DATE,
    -- Export tracking
    exported_to_rcbc BOOLEAN DEFAULT FALSE,
    exported_at TIMESTAMP,
    exported_by_user_id INT REFERENCES users(user_id),
    CONSTRAINT chk_payslip_status CHECK (status IN ('generated', 'sent_to_employee', 'signed', 'archived'))
);

-- 8. DIGITAL_SIGNATURES TABLE
CREATE TABLE digital_signatures (
    signature_id SERIAL PRIMARY KEY,
    payslip_id INT UNIQUE NOT NULL REFERENCES payslips(payslip_id),
    signer_user_id INT NOT NULL REFERENCES users(user_id),
    uploaded_by_user_id INT NOT NULL REFERENCES users(user_id),
    signature_type VARCHAR(20) NOT NULL,
    -- Digital signature data
    signature_data TEXT,
    signature_format VARCHAR(20) DEFAULT 'image/png',
    signature_coordinates TEXT,
    -- Photo upload data
    original_photo_filename VARCHAR(255),
    photo_file_path VARCHAR(500),
    photo_file_size BIGINT,
    -- Security & audit
    signed_ip_address VARCHAR(45),
    user_agent TEXT,
    signed_timestamp TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    uploaded_timestamp TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    browser_fingerprint VARCHAR(255),
    -- Verification
    is_verified BOOLEAN DEFAULT TRUE,
    verification_notes TEXT,
    verified_by_user_id INT REFERENCES users(user_id),
    -- Payment context
    payment_distributed BOOLEAN DEFAULT FALSE,
    payment_distributed_by INT REFERENCES users(user_id),
    payment_distributed_at TIMESTAMP,
    -- Simple constraints only
    CONSTRAINT chk_signature_type CHECK (signature_type IN ('digital_draw', 'photo_upload'))
    -- Note: Complex validation (signature data requirements, upload permissions) handled in application layer
);

-- 9. RCBC_EXPORT_BATCHES TABLE
CREATE TABLE rcbc_export_batches (
    batch_id SERIAL PRIMARY KEY,
    exported_by_user_id INT NOT NULL REFERENCES users(user_id),
    export_date TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    pay_period_start DATE NOT NULL,
    pay_period_end DATE NOT NULL,
    total_employees INT NOT NULL,
    total_amount DECIMAL(15, 2) NOT NULL,
    export_filename VARCHAR(255) NOT NULL,
    export_file_path VARCHAR(500) NOT NULL,
    status VARCHAR(50) DEFAULT 'exported',
    uploaded_to_rcbc_at TIMESTAMP,
    confirmation_notes TEXT,
    CONSTRAINT chk_export_status CHECK (status IN ('exported', 'uploaded_to_rcbc', 'confirmed'))
);

-- 10. RCBC_EXPORT_DETAILS TABLE
CREATE TABLE rcbc_export_details (
    export_detail_id SERIAL PRIMARY KEY,
    batch_id INT NOT NULL REFERENCES rcbc_export_batches(batch_id),
    payslip_id INT NOT NULL REFERENCES payslips(payslip_id),
    employee_id INT NOT NULL REFERENCES users(user_id),
    employee_name VARCHAR(100) NOT NULL,
    bank_account_number VARCHAR(50) NOT NULL,
    net_pay DECIMAL(10, 2) NOT NULL,
    sequence_number INT
    -- Note: Electronic payment validation handled in application layer
);

-- 11. MANUAL_PAYMENT_RECORDS TABLE
CREATE TABLE manual_payment_records (
    payment_id SERIAL PRIMARY KEY,
    payslip_id INT NOT NULL REFERENCES payslips(payslip_id),
    employee_id INT NOT NULL REFERENCES users(user_id),
    net_pay DECIMAL(10, 2) NOT NULL,
    payment_method VARCHAR(20) DEFAULT 'cash',
    payment_date DATE,
    paid_by_user_id INT REFERENCES users(user_id),
    payment_location VARCHAR(100) DEFAULT 'Owner House',
    payment_notes TEXT,
    receipt_number VARCHAR(50),
    is_paid BOOLEAN DEFAULT FALSE,
    -- Link to signed payslip photo
    signed_payslip_received BOOLEAN DEFAULT FALSE,
    signed_payslip_photo_path VARCHAR(500),
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT chk_manual_payment_method CHECK (payment_method IN ('cash', 'check'))
    -- Note: Manual employee validation handled in application layer
);

-- 12. SYSTEM_LOGS TABLE
CREATE TABLE system_logs (
    log_id SERIAL PRIMARY KEY,
    user_id INT REFERENCES users(user_id),
    action_type VARCHAR(50) NOT NULL,
    table_name VARCHAR(50),
    record_id INT,
    old_values JSONB,
    new_values JSONB,
    ip_address VARCHAR(45),
    user_agent TEXT,
    timestamp TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    session_id VARCHAR(100),
    description TEXT
);

-- 13. USER_SESSIONS TABLE
CREATE TABLE user_sessions (
    session_id VARCHAR(128) PRIMARY KEY,
    user_id INT NOT NULL REFERENCES users(user_id),
    ip_address VARCHAR(45),
    user_agent TEXT,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    last_activity TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    expires_at TIMESTAMP NOT NULL,
    is_active BOOLEAN DEFAULT TRUE
);

-- CREATE INDEXES FOR PERFORMANCE
CREATE INDEX idx_payslips_employee_period ON payslips(employee_id, generated_at);
CREATE INDEX idx_signatures_payslip_type ON digital_signatures(payslip_id, signature_type);
CREATE INDEX idx_users_payment_method ON users(payment_method, is_active);
CREATE INDEX idx_payroll_uploads_status ON hr_payroll_uploads(processing_status, pay_period_start);
CREATE INDEX idx_rcbc_exports_date ON rcbc_export_batches(export_date, status);
CREATE INDEX idx_system_logs_audit ON system_logs(user_id, action_type, timestamp);
CREATE INDEX idx_user_sessions_active ON user_sessions(user_id, is_active, expires_at);
CREATE INDEX idx_users_username ON users(username);
CREATE INDEX idx_users_employee_id ON users(employee_id);
CREATE INDEX idx_users_role_active ON users(role_id, is_active);
CREATE INDEX idx_payslip_details_employee ON payslip_details(employee_id, pay_period_start);
CREATE INDEX idx_digital_signatures_signer ON digital_signatures(signer_user_id, signature_type);
CREATE INDEX idx_manual_payments_employee ON manual_payment_records(employee_id, payment_date);

-- UPDATE FOREIGN KEY CONSTRAINTS AFTER TABLE CREATION
ALTER TABLE branches ADD CONSTRAINT fk_branches_created_by 
    FOREIGN KEY (created_by_user_id) REFERENCES users(user_id);

-- CREATE HELPFUL VIEWS FOR COMMON QUERIES
CREATE VIEW v_active_employees AS
SELECT 
    u.user_id,
    u.username,
    u.full_name,
    u.employee_id,
    u.payment_method,
    u.bank_account_number,
    u.email,
    r.role_name,
    b.branch_name as primary_branch
FROM users u
JOIN roles r ON u.role_id = r.role_id
LEFT JOIN branches b ON u.primary_branch_id = b.branch_id
WHERE u.is_active = TRUE
ORDER BY u.full_name;

CREATE VIEW v_electronic_employees AS
SELECT * FROM v_active_employees 
WHERE payment_method = 'electronic' AND role_name = 'employee';

CREATE VIEW v_manual_employees AS
SELECT * FROM v_active_employees 
WHERE payment_method = 'manual' AND role_name = 'employee';

CREATE VIEW v_current_payroll_status AS
SELECT 
    u.user_id,
    u.full_name,
    u.payment_method,
    p.payslip_id,
    p.status as payslip_status,
    p.is_signed,
    p.due_date,
    pd.net_pay,
    CASE 
        WHEN u.payment_method = 'electronic' AND p.exported_to_rcbc THEN 'Exported to RCBC'
        WHEN u.payment_method = 'manual' AND ds.payment_distributed THEN 'Cash Distributed'
        WHEN p.is_signed THEN 'Signed - Pending Payment'
        WHEN p.status = 'generated' THEN 'Waiting for Signature'
        ELSE 'Unknown Status'
    END as payment_status
FROM users u
LEFT JOIN payslips p ON u.user_id = p.employee_id 
LEFT JOIN payslip_details pd ON p.detail_id = pd.detail_id
LEFT JOIN digital_signatures ds ON p.payslip_id = ds.payslip_id
WHERE u.is_active = TRUE AND u.role_id = (SELECT role_id FROM roles WHERE role_name = 'employee')
ORDER BY u.full_name;

-- GRANT PERMISSIONS (adjust as needed for your setup)
-- Note: Replace 'payroll_user' with your actual database user
-- GRANT ALL PRIVILEGES ON ALL TABLES IN SCHEMA public TO payroll_user;
-- GRANT ALL PRIVILEGES ON ALL SEQUENCES IN SCHEMA public TO payroll_user;

-- INITIAL ADMIN USER CREATION will be handled by setup.php script

-- Add helpful comments
COMMENT ON TABLE users IS 'Core user accounts with role-based access and payment method configuration';
COMMENT ON TABLE digital_signatures IS 'Stores both digital drawings and uploaded photos of signed payslips';
COMMENT ON TABLE rcbc_export_batches IS 'Tracks electronic payment exports to RCBC bank system';
COMMENT ON TABLE manual_payment_records IS 'Tracks cash payments distributed at owner house';
COMMENT ON TABLE system_logs IS 'Comprehensive audit trail for all system actions';

-- Success message
DO $$
BEGIN
    RAISE NOTICE '========================================';
    RAISE NOTICE 'Badz/Tedz Payroll Database Schema Created Successfully!';
    RAISE NOTICE '========================================';
    RAISE NOTICE 'Next steps:';
    RAISE NOTICE '1. Run setup.php to create initial admin user';
    RAISE NOTICE '2. Configure web server permissions';
    RAISE NOTICE '3. Test authentication system';
    RAISE NOTICE '========================================';
END $$;