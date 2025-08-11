#!/bin/bash
# File: /badz-tedz-payroll/create_structure.sh
# Directory Structure Creation Script
# Badz/Tedz Payroll System - Phase 1

echo "Creating Badz/Tedz Payroll System directory structure..."

# Create main project directory
mkdir -p badz-tedz-payroll
cd badz-tedz-payroll

# Configuration files
mkdir -p config

# Includes directory with subdirectories
mkdir -p includes/classes
mkdir -p includes/functions
mkdir -p includes/templates

# Authentication pages
mkdir -p auth

# Role-based dashboards
mkdir -p dashboard/owner
mkdir -p dashboard/admin
mkdir -p dashboard/hr
mkdir -p dashboard/employee
mkdir -p dashboard/shared

# Static assets
mkdir -p assets/css
mkdir -p assets/js
mkdir -p assets/images
mkdir -p assets/fonts

# Secure file storage (outside web root)
mkdir -p uploads/payroll_uploads
mkdir -p uploads/payslips/generated
mkdir -p uploads/payslips/signed
mkdir -p uploads/signatures/digital
mkdir -p uploads/signatures/photos
mkdir -p uploads/rcbc_exports
mkdir -p uploads/system_backups

# System logs
mkdir -p logs

# Documentation
mkdir -p docs

echo "Directory structure created successfully!"

# Set proper permissions
echo "Setting directory permissions..."

# Web accessible directories
chmod 755 config
chmod 755 includes
chmod 755 includes/classes
chmod 755 includes/functions
chmod 755 includes/templates
chmod 755 auth
chmod 755 dashboard
chmod 755 dashboard/owner
chmod 755 dashboard/admin
chmod 755 dashboard/hr
chmod 755 dashboard/employee
chmod 755 dashboard/shared
chmod 755 assets
chmod 755 assets/css
chmod 755 assets/js
chmod 755 assets/images
chmod 755 assets/fonts
chmod 755 docs

# Secure directories (non-web accessible)
chmod 750 uploads
chmod 750 uploads/payroll_uploads
chmod 750 uploads/payslips
chmod 750 uploads/payslips/generated
chmod 750 uploads/payslips/signed
chmod 750 uploads/signatures
chmod 750 uploads/signatures/digital
chmod 750 uploads/signatures/photos
chmod 750 uploads/rcbc_exports
chmod 750 uploads/system_backups
chmod 750 logs

echo "Permissions set successfully!"

# Create .htaccess files for security
echo "Creating security files..."

# Protect uploads directory
cat > uploads/.htaccess << 'EOL'
# Deny all web access to uploads directory
Order Deny,Allow
Deny from all

# Only allow access from PHP scripts
<Files ~ "\.php$">
    Order Allow,Deny
    Allow from all
</Files>
EOL

# Protect logs directory
cat > logs/.htaccess << 'EOL'
# Deny all access to logs
Order Deny,Allow
Deny from all
EOL

# Protect config directory
cat > config/.htaccess << 'EOL'
# Deny direct access to config files
<Files "*.php">
    Order Deny,Allow
    Deny from all
</Files>
EOL

# Create index.php files to prevent directory browsing
echo "<?php header('HTTP/1.0 403 Forbidden'); exit; ?>" > uploads/index.php
echo "<?php header('HTTP/1.0 403 Forbidden'); exit; ?>" > logs/index.php
echo "<?php header('HTTP/1.0 403 Forbidden'); exit; ?>" > config/index.php
echo "<?php header('HTTP/1.0 403 Forbidden'); exit; ?>" > includes/index.php

# Create placeholder files to maintain directory structure
echo "Creating placeholder files..."

touch uploads/payroll_uploads/.gitkeep
touch uploads/payslips/generated/.gitkeep
touch uploads/payslips/signed/.gitkeep
touch uploads/signatures/digital/.gitkeep
touch uploads/signatures/photos/.gitkeep
touch uploads/rcbc_exports/.gitkeep
touch uploads/system_backups/.gitkeep
touch logs/.gitkeep
touch assets/images/.gitkeep
touch assets/fonts/.gitkeep

# Create basic log files
touch logs/system.log
touch logs/error.log
touch logs/access.log

echo "Security files created successfully!"

# Display directory structure
echo ""
echo "=== DIRECTORY STRUCTURE CREATED ==="
tree badz-tedz-payroll/ 2>/dev/null || find badz-tedz-payroll/ -type d | sed 's|[^/]*/|  |g'

echo ""
echo "=== NEXT STEPS ==="
echo "1. Copy the provided PHP files to their respective directories:"
echo "   - database.php → config/"
echo "   - Auth.php → includes/classes/"
echo "   - login.php → root directory"
echo "   - logout.php → root directory"
echo "   - index.php → root directory"
echo "   - setup.php → root directory"
echo "   - login.css → assets/css/"
echo "   - database_schema.sql → docs/"
echo ""
echo "2. Update database credentials in config/database.php"
echo "3. Run setup.php to initialize the database"
echo "4. Test the authentication system"
echo ""
echo "=== FILE PERMISSIONS SUMMARY ==="
echo "Web directories: 755 (readable/executable by web server)"
echo "Secure directories: 750 (restricted access)"
echo "Upload directories: Protected by .htaccess"
echo "Config files: Protected from direct access"
echo ""
echo "Setup complete! Your Badz/Tedz Payroll System structure is ready."