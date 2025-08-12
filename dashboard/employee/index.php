<?php
/**
 * File: /badz-tedz-payroll/dashboard/employee/index.php
 * Employee Dashboard - Payslip Access and Digital Signing
 * Badz/Tedz Payroll System - Phase 2D
 */

require_once '../../config/database.php';
require_once '../../includes/classes/Auth.php';
require_once '../../includes/classes/ValidationHelper.php';

// Initialize authentication
$auth = new Auth();

// Require employee role
$auth->requireRole('employee');

// Get current user
$currentUser = $auth->getCurrentUser();

// Get database instance
$db = Database::getInstance();

// Get base URL
$protocol = isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on' ? 'https' : 'http';
$host = $_SERVER['HTTP_HOST'];
$baseUrl = $protocol . '://' . $host . '/badz-and-tedz-2';

$errors = [];
$success_message = '';

// Handle digital signature submission
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    // Verify CSRF token
    if (!isset($_POST['csrf_token']) || !$auth->verifyCSRFToken($_POST['csrf_token'])) {
        $errors[] = 'Security token validation failed. Please try again.';
    } else {
        $action = $_POST['action'];
        
        if ($action === 'sign_payslip') {
            $payslipId = (int)($_POST['payslip_id'] ?? 0);
            $signatureData = $_POST['signature_data'] ?? '';
            $signatureCoordinates = $_POST['signature_coordinates'] ?? '';
            
            if ($payslipId <= 0) {
                $errors[] = 'Invalid payslip ID.';
            } elseif (empty($signatureData)) {
                $errors[] = 'Please provide your digital signature.';
            } else {
                try {
                    // Verify payslip belongs to current user
                    $payslip = $db->fetchOne(
                        "SELECT p.*, pd.net_pay, u.payment_method 
                         FROM payslips p 
                         JOIN payslip_details pd ON p.detail_id = pd.detail_id 
                         JOIN users u ON p.employee_id = u.user_id
                         WHERE p.payslip_id = :payslip_id AND p.employee_id = :employee_id",
                        [
                            'payslip_id' => $payslipId,
                            'employee_id' => $currentUser['user_id']
                        ]
                    );
                    
                    if (!$payslip) {
                        $errors[] = 'Payslip not found or access denied.';
                    } elseif ($payslip['is_signed']) {
                        $errors[] = 'This payslip has already been signed.';
                    } else {
                        $db->beginTransaction();
                        
                        // Save digital signature
                        $signatureSql = "INSERT INTO digital_signatures (
                            payslip_id, signer_user_id, uploaded_by_user_id, signature_type,
                            signature_data, signature_format, signature_coordinates,
                            signed_ip_address, user_agent, browser_fingerprint
                        ) VALUES (
                            :payslip_id, :signer_user_id, :uploaded_by_user_id, 'digital_draw',
                            :signature_data, 'image/png', :signature_coordinates,
                            :ip_address, :user_agent, :browser_fingerprint
                        )";
                        
                        $signatureParams = [
                            'payslip_id' => $payslipId,
                            'signer_user_id' => $currentUser['user_id'],
                            'uploaded_by_user_id' => $currentUser['user_id'],
                            'signature_data' => $signatureData,
                            'signature_coordinates' => $signatureCoordinates,
                            'ip_address' => $_SERVER['REMOTE_ADDR'] ?? null,
                            'user_agent' => $_SERVER['HTTP_USER_AGENT'] ?? null,
                            'browser_fingerprint' => md5($_SERVER['HTTP_USER_AGENT'] . $_SERVER['REMOTE_ADDR'])
                        ];
                        
                        $db->execute($signatureSql, $signatureParams);
                        
                        // Update payslip status
                        $updateSql = "UPDATE payslips SET 
                                     is_signed = TRUE, 
                                     signed_at = NOW(), 
                                     signature_ip_address = :ip_address,
                                     status = 'signed'
                                     WHERE payslip_id = :payslip_id";
                        
                        $db->execute($updateSql, [
                            'ip_address' => $_SERVER['REMOTE_ADDR'] ?? null,
                            'payslip_id' => $payslipId
                        ]);
                        
                        // Log the signing
                        $db->logSystemEvent(
                            $currentUser['user_id'],
                            'payslip_signed',
                            'payslips',
                            $payslipId,
                            ['is_signed' => false],
                            ['is_signed' => true, 'method' => 'digital_signature'],
                            "Employee signed payslip digitally: {$payslip['payslip_number']}"
                        );
                        
                        $db->commit();
                        
                        $success_message = 'Payslip signed successfully! You can now download your signed payslip.';
                        
                        // For electronic employees, check deadline
                        if ($payslip['payment_method'] === 'electronic') {
                            $deadline = date('l', strtotime($payslip['due_date']));
                            if ($deadline === 'Thursday') {
                                $success_message .= ' Your payment will be processed for RCBC transfer within 2 hours.';
                            }
                        }
                    }
                    
                } catch (Exception $e) {
                    if ($db->inTransaction()) {
                        $db->rollback();
                    }
                    $errors[] = 'Failed to sign payslip: ' . $e->getMessage();
                    error_log("Digital signature error: " . $e->getMessage());
                }
            }
        }
    }
}

// Get employee's payslips
try {
    $payslipsSql = "SELECT 
                       p.payslip_id, p.payslip_number, p.is_signed, p.signed_at, 
                       p.status, p.due_date, p.generated_at, p.exported_to_rcbc,
                       pd.pay_period_start, pd.pay_period_end, pd.basic_salary, 
                       pd.gross_pay, pd.total_deductions, pd.net_pay,
                       ds.signature_id, ds.signature_type,
                       u.payment_method
                    FROM payslips p
                    JOIN payslip_details pd ON p.detail_id = pd.detail_id
                    JOIN users u ON p.employee_id = u.user_id
                    LEFT JOIN digital_signatures ds ON p.payslip_id = ds.payslip_id
                    WHERE p.employee_id = :employee_id
                    ORDER BY p.generated_at DESC";
    
    $payslips = $db->fetchAll($payslipsSql, ['employee_id' => $currentUser['user_id']]);
    
    // Get user's payment method info
    $userInfo = $db->fetchOne(
        "SELECT payment_method, bank_account_number, bank_name 
         FROM users WHERE user_id = :user_id",
        ['user_id' => $currentUser['user_id']]
    );
    
} catch (Exception $e) {
    $payslips = [];
    $userInfo = null;
    error_log("Error fetching payslips: " . $e->getMessage());
}

// Calculate statistics
$totalPayslips = count($payslips);
$signedPayslips = count(array_filter($payslips, function($p) { return $p['is_signed']; }));
$pendingPayslips = $totalPayslips - $signedPayslips;

// Get current week deadline
$paymentMethod = $userInfo['payment_method'] ?? 'electronic';
$deadline = $paymentMethod === 'electronic' ? 'Thursday' : 'Friday';
$nextDeadline = date('Y-m-d', strtotime("next $deadline"));

// Handle session messages
if (isset($_SESSION['success_message'])) {
    $success_message = $_SESSION['success_message'];
    unset($_SESSION['success_message']);
}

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
    <title>Employee Dashboard - Badz/Tedz Payroll</title>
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
                <h2>Employee Portal</h2>
                <p>Badz/Tedz Payroll</p>
            </div>
            
            <div class="user-info">
                <div class="user-avatar">
                    <?php echo strtoupper(substr($currentUser['full_name'], 0, 2)); ?>
                </div>
                <div class="user-details">
                    <span class="user-name"><?php echo htmlspecialchars($currentUser['full_name']); ?></span>
                    <span class="user-role">Employee</span>
                    <span class="user-id">ID: <?php echo htmlspecialchars($currentUser['employee_id']); ?></span>
                </div>
            </div>
            
            <ul class="nav-menu">
                <li class="nav-item active">
                    <a href="<?php echo $baseUrl; ?>/dashboard/employee/index.php" class="nav-link">
                        <span class="nav-icon">📄</span>
                        My Payslips
                    </a>
                </li>
                <li class="nav-item">
                    <a href="<?php echo $baseUrl; ?>/dashboard/employee/profile.php" class="nav-link">
                        <span class="nav-icon">👤</span>
                        My Profile
                        <span class="nav-badge">Soon</span>
                    </a>
                </li>
                <li class="nav-item">
                    <a href="<?php echo $baseUrl; ?>/dashboard/employee/history.php" class="nav-link">
                        <span class="nav-icon">📈</span>
                        Payment History
                        <span class="nav-badge">Soon</span>
                    </a>
                </li>
            </ul>
            
            <div class="payment-info">
                <h4>Payment Method</h4>
                <div class="payment-method-display">
                    <?php if ($paymentMethod === 'electronic'): ?>
                        <div class="payment-type electronic">
                            💳 Electronic Payment
                        </div>
                        <div class="payment-details">
                            <small>Bank: <?php echo htmlspecialchars($userInfo['bank_name'] ?? 'RCBC'); ?></small><br>
                            <small>Account: ****<?php echo substr($userInfo['bank_account_number'] ?? '', -4); ?></small>
                        </div>
                        <div class="payment-deadline">
                            <strong>Sign by Thursday for same-day transfer</strong>
                        </div>
                    <?php else: ?>
                        <div class="payment-type manual">
                            💵 Manual Payment
                        </div>
                        <div class="payment-details">
                            <small>Cash distribution at owner's house</small>
                        </div>
                        <div class="payment-deadline">
                            <strong>Pickup on Friday</strong>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
            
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
                    <h1>My Payslips</h1>
                    <p>View and sign your payslips</p>
                </div>
                <div class="header-right">
                    <div class="deadline-info">
                        <span class="deadline-label">Next Deadline:</span>
                        <span class="deadline-date"><?php echo date('M j (l)', strtotime($nextDeadline)); ?></span>
                    </div>
                </div>
            </header>

            <!-- Alert Messages -->
            <?php if (!empty($errors)): ?>
                <div class="alert alert-error">
                    <strong>Error:</strong>
                    <ul style="margin: 10px 0 0 20px;">
                        <?php foreach ($errors as $error): ?>
                            <li><?php echo htmlspecialchars($error); ?></li>
                        <?php endforeach; ?>
                    </ul>
                </div>
            <?php endif; ?>
            
            <?php if ($success_message): ?>
                <div class="alert alert-success">
                    <strong>Success:</strong> <?php echo htmlspecialchars($success_message); ?>
                </div>
            <?php endif; ?>

            <!-- Dashboard Content -->
            <div class="dashboard-content">
                <!-- Statistics -->
                <div class="stats-grid">
                    <div class="stat-card">
                        <div class="stat-icon">📄</div>
                        <div class="stat-info">
                            <h3><?php echo $totalPayslips; ?></h3>
                            <p>Total Payslips</p>
                        </div>
                    </div>
                    
                    <div class="stat-card">
                        <div class="stat-icon">✅</div>
                        <div class="stat-info">
                            <h3><?php echo $signedPayslips; ?></h3>
                            <p>Signed</p>
                        </div>
                    </div>
                    
                    <div class="stat-card">
                        <div class="stat-icon">⏳</div>
                        <div class="stat-info">
                            <h3><?php echo $pendingPayslips; ?></h3>
                            <p>Pending Signature</p>
                        </div>
                    </div>
                    
                    <div class="stat-card">
                        <div class="stat-icon"><?php echo $paymentMethod === 'electronic' ? '💳' : '💵'; ?></div>
                        <div class="stat-info">
                            <h3><?php echo ucfirst($paymentMethod); ?></h3>
                            <p>Payment Method</p>
                        </div>
                    </div>
                </div>

                <!-- Payslips List -->
                <div class="dashboard-widget">
                    <div class="widget-header">
                        <h3>📄 Your Payslips</h3>
                        <span class="widget-info">Click on a payslip to view details or sign</span>
                    </div>
                    <div class="widget-content">
                        <?php if (!empty($payslips)): ?>
                            <div class="payslips-grid">
                                <?php foreach ($payslips as $payslip): ?>
                                    <div class="payslip-card <?php echo $payslip['is_signed'] ? 'signed' : 'unsigned'; ?>">
                                        <div class="payslip-header">
                                            <div class="payslip-number">
                                                <?php echo htmlspecialchars($payslip['payslip_number']); ?>
                                            </div>
                                            <div class="payslip-status">
                                                <?php if ($payslip['is_signed']): ?>
                                                    <span class="status-badge status-signed">✅ Signed</span>
                                                <?php else: ?>
                                                    <span class="status-badge status-pending">⏳ Pending</span>
                                                <?php endif; ?>
                                            </div>
                                        </div>
                                        
                                        <div class="payslip-details">
                                            <div class="pay-period">
                                                <strong>Pay Period:</strong><br>
                                                <?php echo date('M j', strtotime($payslip['pay_period_start'])); ?> - 
                                                <?php echo date('M j, Y', strtotime($payslip['pay_period_end'])); ?>
                                            </div>
                                            
                                            <div class="pay-amount">
                                                <div class="gross-pay">
                                                    Gross: ₱<?php echo number_format($payslip['gross_pay'], 2); ?>
                                                </div>
                                                <div class="deductions">
                                                    Deductions: ₱<?php echo number_format($payslip['total_deductions'], 2); ?>
                                                </div>
                                                <div class="net-pay">
                                                    <strong>Net Pay: ₱<?php echo number_format($payslip['net_pay'], 2); ?></strong>
                                                </div>
                                            </div>
                                            
                                            <?php if (!$payslip['is_signed']): ?>
                                                <div class="due-date">
                                                    <strong>Due:</strong> <?php echo date('M j, Y (l)', strtotime($payslip['due_date'])); ?>
                                                    <?php if (strtotime($payslip['due_date']) < strtotime('+1 day')): ?>
                                                        <span class="urgent">⚠️ Due Soon!</span>
                                                    <?php endif; ?>
                                                </div>
                                            <?php else: ?>
                                                <div class="signed-date">
                                                    <strong>Signed:</strong> <?php echo date('M j, Y g:i A', strtotime($payslip['signed_at'])); ?>
                                                </div>
                                            <?php endif; ?>
                                        </div>
                                        
                                        <div class="payslip-actions">
                                            <?php if (!$payslip['is_signed']): ?>
                                                <?php if ($paymentMethod === 'electronic'): ?>
                                                    <button type="button" class="btn btn-primary" 
                                                            onclick="openSignatureModal(<?php echo $payslip['payslip_id']; ?>, '<?php echo htmlspecialchars($payslip['payslip_number']); ?>')">
                                                        ✍️ Sign Digitally
                                                    </button>
                                                <?php else: ?>
                                                    <div class="manual-payment-info">
                                                        <small>Physical signing required at pickup</small>
                                                    </div>
                                                <?php endif; ?>
                                            <?php else: ?>
                                                <button type="button" class="btn btn-success" 
                                                        onclick="downloadPayslip(<?php echo $payslip['payslip_id']; ?>)">
                                                    📥 Download PDF
                                                </button>
                                                <?php if ($paymentMethod === 'electronic' && $payslip['exported_to_rcbc']): ?>
                                                    <div class="payment-status">
                                                        <small>💳 Exported to RCBC</small>
                                                    </div>
                                                <?php endif; ?>
                                            <?php endif; ?>
                                            
                                            <button type="button" class="btn btn-outline" 
                                                    onclick="viewPayslipDetails(<?php echo $payslip['payslip_id']; ?>)">
                                                👁️ View Details
                                            </button>
                                        </div>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                        <?php else: ?>
                            <div class="empty-state">
                                <div class="empty-icon">📄</div>
                                <h3>No Payslips Yet</h3>
                                <p>Your payslips will appear here once HR uploads the payroll data.</p>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </main>
    </div>

    <!-- Digital Signature Modal -->
    <div id="signatureModal" class="modal" style="display: none;">
        <div class="modal-content">
            <div class="modal-header">
                <h3>Digital Signature</h3>
                <span class="modal-close" onclick="closeSignatureModal()">&times;</span>
            </div>
            <div class="modal-body">
                <div class="signature-info">
                    <p>Please sign your payslip: <strong id="modalPayslipNumber"></strong></p>
                    <p><small>Use your mouse, touchpad, or finger to draw your signature below</small></p>
                </div>
                
                <div class="signature-container">
                    <canvas id="signatureCanvas" width="600" height="200"></canvas>
                    <div class="signature-controls">
                        <button type="button" class="btn btn-secondary" onclick="clearSignature()">
                            🗑️ Clear
                        </button>
                        <button type="button" class="btn btn-outline" onclick="undoSignature()">
                            ↶ Undo
                        </button>
                    </div>
                </div>
                
                <div class="signature-tips">
                    <h5>Signature Tips:</h5>
                    <ul>
                        <li>Sign naturally as you would on paper</li>
                        <li>Make sure your signature is legible</li>
                        <li>Your signature will be legally binding</li>
                        <li>You can clear and redo if needed</li>
                    </ul>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" onclick="closeSignatureModal()">
                    Cancel
                </button>
                <button type="button" class="btn btn-primary" onclick="submitSignature()" id="submitSignatureBtn">
                    ✅ Submit Signature
                </button>
            </div>
        </div>
    </div>

    <!-- Hidden form for signature submission -->
    <form id="signatureForm" method="POST" style="display: none;">
        <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($csrf_token); ?>">
        <input type="hidden" name="action" value="sign_payslip">
        <input type="hidden" name="payslip_id" id="signaturePayslipId">
        <input type="hidden" name="signature_data" id="signatureData">
        <input type="hidden" name="signature_coordinates" id="signatureCoordinates">
    </form>

    <script>
        // Digital signature functionality
        let canvas, ctx;
        let isDrawing = false;
        let signatureData = [];
        let currentStroke = [];
        
        document.addEventListener('DOMContentLoaded', function() {
            // Initialize canvas
            canvas = document.getElementById('signatureCanvas');
            ctx = canvas.getContext('2d');
            
            // Set canvas style
            ctx.strokeStyle = '#2c3e50';
            ctx.lineWidth = 2;
            ctx.lineCap = 'round';
            ctx.lineJoin = 'round';
            
            // Clear canvas with white background
            clearSignature();
            
            // Mouse events
            canvas.addEventListener('mousedown', startDrawing);
            canvas.addEventListener('mousemove', draw);
            canvas.addEventListener('mouseup', stopDrawing);
            canvas.addEventListener('mouseout', stopDrawing);
            
            // Touch events for mobile
            canvas.addEventListener('touchstart', handleTouch);
            canvas.addEventListener('touchmove', handleTouch);
            canvas.addEventListener('touchend', stopDrawing);
            
            function handleTouch(e) {
                e.preventDefault();
                const touch = e.touches[0];
                const rect = canvas.getBoundingClientRect();
                const x = touch.clientX - rect.left;
                const y = touch.clientY - rect.top;
                
                if (e.type === 'touchstart') {
                    startDrawing({offsetX: x, offsetY: y});
                } else if (e.type === 'touchmove') {
                    draw({offsetX: x, offsetY: y});
                }
            }
        });
        
        function startDrawing(e) {
            isDrawing = true;
            currentStroke = [];
            currentStroke.push({x: e.offsetX, y: e.offsetY, type: 'start'});
            ctx.beginPath();
            ctx.moveTo(e.offsetX, e.offsetY);
        }
        
        function draw(e) {
            if (!isDrawing) return;
            
            currentStroke.push({x: e.offsetX, y: e.offsetY, type: 'draw'});
            ctx.lineTo(e.offsetX, e.offsetY);
            ctx.stroke();
        }
        
        function stopDrawing() {
            if (isDrawing) {
                isDrawing = false;
                signatureData.push([...currentStroke]);
                currentStroke = [];
            }
        }
        
        function clearSignature() {
            ctx.fillStyle = '#ffffff';
            ctx.fillRect(0, 0, canvas.width, canvas.height);
            signatureData = [];
            
            // Add border
            ctx.strokeStyle = '#e1e8ed';
            ctx.lineWidth = 1;
            ctx.strokeRect(0, 0, canvas.width, canvas.height);
            
            // Reset drawing style
            ctx.strokeStyle = '#2c3e50';
            ctx.lineWidth = 2;
        }
        
        function undoSignature() {
            if (signatureData.length > 0) {
                signatureData.pop();
                redrawSignature();
            }
        }
        
        function redrawSignature() {
            clearSignature();
            
            signatureData.forEach(stroke => {
                if (stroke.length > 0) {
                    ctx.beginPath();
                    ctx.moveTo(stroke[0].x, stroke[0].y);
                    
                    for (let i = 1; i < stroke.length; i++) {
                        ctx.lineTo(stroke[i].x, stroke[i].y);
                    }
                    ctx.stroke();
                }
            });
        }
        
        function openSignatureModal(payslipId, payslipNumber) {
            document.getElementById('modalPayslipNumber').textContent = payslipNumber;
            document.getElementById('signaturePayslipId').value = payslipId;
            document.getElementById('signatureModal').style.display = 'block';
            clearSignature();
        }
        
        function closeSignatureModal() {
            document.getElementById('signatureModal').style.display = 'none';
        }
        
        function submitSignature() {
            if (signatureData.length === 0) {
                alert('Please provide your signature before submitting.');
                return;
            }
            
            // Convert canvas to data URL
            const signatureDataUrl = canvas.toDataURL('image/png');
            document.getElementById('signatureData').value = signatureDataUrl;
            document.getElementById('signatureCoordinates').value = JSON.stringify(signatureData);
            
            // Show loading state
            const submitBtn = document.getElementById('submitSignatureBtn');
            submitBtn.disabled = true;
            submitBtn.textContent = 'Submitting...';
            
            // Submit form
            document.getElementById('signatureForm').submit();
        }
        
        function downloadPayslip(payslipId) {
            // TODO: Implement PDF download
            alert('PDF download will be implemented with PDF generation system.');
        }
        
        function viewPayslipDetails(payslipId) {
            // TODO: Implement payslip details view
            alert('Detailed payslip view will be implemented.');
        }
        
        // Close modal when clicking outside
        window.addEventListener('click', function(e) {
            const modal = document.getElementById('signatureModal');
            if (e.target === modal) {
                closeSignatureModal();
            }
        });
        
        // Auto-hide alerts
        document.addEventListener('DOMContentLoaded', function() {
            const alerts = document.querySelectorAll('.alert');
            alerts.forEach(alert => {
                setTimeout(() => {
                    alert.style.opacity = '0';
                    setTimeout(() => {
                        if (alert.parentNode) {
                            alert.parentNode.removeChild(alert);
                        }
                    }, 300);
                }, 5000);
            });
        });
    </script>

    <style>
        /* Employee dashboard specific styles */
        .user-id {
            font-size: 0.8rem;
            color: #95a5a6;
            margin-top: 2px;
        }
        
        .payment-info {
            padding: 20px 25px;
            border-top: 1px solid rgba(255, 255, 255, 0.1);
            margin-top: 20px;
        }
        
        .payment-info h4 {
            color: white;
            margin-bottom: 15px;
            font-size: 1rem;
        }
        
        .payment-method-display {
            background: rgba(255, 255, 255, 0.1);
            padding: 15px;
            border-radius: 8px;
        }
        
        .payment-type {
            font-weight: 600;
            margin-bottom: 8px;
        }
        
        .payment-type.electronic {
            color: #3498db;
        }
        
        .payment-type.manual {
            color: #f39c12;
        }
        
        .payment-details {
            margin-bottom: 10px;
        }
        
        .payment-deadline {
            font-size: 0.85rem;
            color: #ecf0f1;
        }
        
        .deadline-info {
            text-align: right;
        }
        
        .deadline-label {
            font-size: 0.9rem;
            color: #7f8c8d;
        }
        
        .deadline-date {
            font-weight: 600;
            color: #2c3e50;
            margin-left: 10px;
        }
        
        .payslips-grid {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(350px, 1fr));
            gap: 20px;
        }
        
        .payslip-card {
            background: white;
            border-radius: 12px;
            border: 2px solid #e1e8ed;
            padding: 20px;
            transition: all 0.3s ease;
        }
        
        .payslip-card:hover {
            transform: translateY(-2px);
            box-shadow: 0 4px 20px rgba(0, 0, 0, 0.1);
        }
        
        .payslip-card.signed {
            border-color: #27ae60;
            background: linear-gradient(135deg, #ffffff 0%, #f8fff9 100%);
        }
        
        .payslip-card.unsigned {
            border-color: #f39c12;
            background: linear-gradient(135deg, #ffffff 0%, #fffef8 100%);
        }
        
        .payslip-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 15px;
            padding-bottom: 10px;
            border-bottom: 1px solid #e1e8ed;
        }
        
        .payslip-number {
            font-weight: 600;
            color: #2c3e50;
            font-size: 1.1rem;
        }
        
        .status-signed {
            background: #27ae60;
            color: white;
        }
        
        .status-pending {
            background: #f39c12;
            color: white;
        }
        
        .payslip-details {
            margin-bottom: 20px;
        }
        
        .pay-period {
            margin-bottom: 15px;
            color: #7f8c8d;
        }
        
        .pay-amount {
            background: #f8f9fa;
            padding: 15px;
            border-radius: 8px;
            margin-bottom: 15px;
        }
        
        .gross-pay, .deductions {
            color: #7f8c8d;
            font-size: 0.9rem;
            margin-bottom: 5px;
        }
        
        .net-pay {
            color: #27ae60;
            font-size: 1.1rem;
            margin-top: 8px;
            padding-top: 8px;
            border-top: 1px solid #e1e8ed;
        }
        
        .due-date, .signed-date {
            font-size: 0.9rem;
            color: #7f8c8d;
        }
        
        .urgent {
            color: #e74c3c;
            font-weight: 600;
            margin-left: 10px;
        }
        
        .payslip-actions {
            display: flex;
            gap: 10px;
            flex-wrap: wrap;
        }
        
        .manual-payment-info {
            text-align: center;
            color: #7f8c8d;
            font-style: italic;
            padding: 10px;
            background: #f8f9fa;
            border-radius: 6px;
            flex: 1;
        }
        
        .payment-status {
            text-align: center;
            color: #27ae60;
            font-weight: 500;
            margin-top: 5px;
        }
        
        /* Modal styles */
        .modal {
            position: fixed;
            z-index: 10000;
            left: 0;
            top: 0;
            width: 100%;
            height: 100%;
            background-color: rgba(0, 0, 0, 0.5);
            display: flex;
            align-items: center;
            justify-content: center;
        }
        
        .modal-content {
            background: white;
            border-radius: 12px;
            width: 90%;
            max-width: 700px;
            max-height: 90vh;
            overflow-y: auto;
            box-shadow: 0 10px 30px rgba(0, 0, 0, 0.3);
        }
        
        .modal-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            padding: 20px 30px;
            border-bottom: 1px solid #e1e8ed;
        }
        
        .modal-header h3 {
            margin: 0;
            color: #2c3e50;
        }
        
        .modal-close {
            font-size: 2rem;
            cursor: pointer;
            color: #7f8c8d;
            line-height: 1;
        }
        
        .modal-close:hover {
            color: #e74c3c;
        }
        
        .modal-body {
            padding: 30px;
        }
        
        .modal-footer {
            padding: 20px 30px;
            border-top: 1px solid #e1e8ed;
            display: flex;
            justify-content: flex-end;
            gap: 15px;
        }
        
        .signature-info {
            text-align: center;
            margin-bottom: 20px;
        }
        
        .signature-container {
            border: 2px solid #3498db;
            border-radius: 8px;
            padding: 20px;
            text-align: center;
            margin-bottom: 20px;
        }
        
        #signatureCanvas {
            border: 1px solid #e1e8ed;
            border-radius: 4px;
            cursor: crosshair;
            display: block;
            margin: 0 auto 15px;
            max-width: 100%;
            height: auto;
        }
        
        .signature-controls {
            display: flex;
            justify-content: center;
            gap: 10px;
        }
        
        .signature-tips {
            background: #f8f9fa;
            padding: 20px;
            border-radius: 8px;
            border-left: 4px solid #3498db;
        }
        
        .signature-tips h5 {
            margin-bottom: 10px;
            color: #2c3e50;
        }
        
        .signature-tips ul {
            margin: 0;
            padding-left: 20px;
        }
        
        .signature-tips li {
            color: #7f8c8d;
            margin-bottom: 5px;
        }
        
        @media (max-width: 768px) {
            .payslips-grid {
                grid-template-columns: 1fr;
                gap: 15px;
            }
            
            .payslip-actions {
                flex-direction: column;
            }
            
            .modal-content {
                width: 95%;
                margin: 20px;
            }
            
            .modal-body {
                padding: 20px;
            }
            
            #signatureCanvas {
                width: 100%;
                height: 150px;
            }
            
            .signature-controls {
                flex-direction: column;
                align-items: center;
            }
        }
    </style>
</body>
</html>