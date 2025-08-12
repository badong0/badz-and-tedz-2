<?php
/**
 * File: /badz-tedz-payroll/dashboard/employee/index.php
 * Employee Dashboard - Payslip Access and Digital Signing
 * Badz/Tedz Payroll System - Phase 2D
 */

require_once '../../../config/database.php';
require_once '../../../includes/classes/Auth.php';
require_once '../../../includes/classes/ValidationHelper.php';

// Initialize authentication
$auth = new Auth();

// Require employee role
$auth->requireRole('admin');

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
                                        
                                        <div class="payslip-info">
                                            <div class="pay-period">
                                                <?php echo date('M j', strtotime($payslip['pay_period_start'])); ?> - 
                                                <?php echo date('M j, Y', strtotime($payslip['pay_period_end'])); ?>
                                            </div>
                                            
                                            <div class="pay-amount">
                                                <span class="amount-label">Net Pay:</span>
                                                <span class="amount-value">₱<?php echo number_format($payslip['net_pay'], 2); ?></span>
                                            </div>
                                            
                                            <div class="pay-breakdown">
                                                <small>
                                                    Gross: ₱<?php echo number_format($payslip['gross_pay'], 2); ?> | 
                                                    Deductions: ₱<?php echo number_format($payslip['total_deductions'], 2); ?>
                                                </small>
                                            </div>
                                        </div>
                                        
                                        <div class="payslip-meta">
                                            <div class="due-date">
                                                <small>Due: <?php echo date('M j, Y (l)', strtotime($payslip['due_date'])); ?></small>
                                            </div>
                                            
                                            <?php if ($payslip['is_signed']): ?>
                                                <div class="signed-date">
                                                    <small>Signed: <?php echo date('M j, g:i A', strtotime($payslip['signed_at'])); ?></small>
                                                </div>
                                            <?php endif; ?>
                                        </div>
                                        
                                        <div class="payslip-actions">
                                            <?php if (!$payslip['is_signed']): ?>
                                                <?php if ($paymentMethod === 'electronic'): ?>
                                                    <button type="button" class="btn btn-primary btn-sign" 
                                                            onclick="openSignatureModal(<?php echo $payslip['payslip_id']; ?>, '<?php echo htmlspecialchars($payslip['payslip_number']); ?>')">
                                                        ✍️ Sign Digitally
                                                    </button>
                                                <?php else: ?>
                                                    <div class="manual-payment-info">
                                                        <small>📝 Physical signature required</small><br>
                                                        <small>💵 Cash pickup on Friday</small>
                                                    </div>
                                                <?php endif; ?>
                                            <?php else: ?>
                                                <button type="button" class="btn btn-success" onclick="downloadPayslip(<?php echo $payslip['payslip_id']; ?>)">
                                                    📥 Download PDF
                                                </button>
                                                <?php if ($paymentMethod === 'electronic' && $payslip['exported_to_rcbc']): ?>
                                                    <div class="payment-status">
                                                        <small>💳 Exported to RCBC</small>
                                                    </div>
                                                <?php endif; ?>
                                            <?php endif; ?>
                                        </div>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                        <?php else: ?>
                            <div class="empty-state">
                                <div class="empty-icon">📄</div>
                                <h3>No Payslips Yet</h3>
                                <p>Your payslips will appear here once HR uploads the weekly payroll data.</p>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </main>
    </div>

    <!-- Digital Signature Modal -->
    <div class="modal" id="signatureModal" style="display: none;">
        <div class="modal-content">
            <div class="modal-header">
                <h3>Digital Signature</h3>
                <button type="button" class="modal-close" onclick="closeSignatureModal()">✕</button>
            </div>
            
            <div class="modal-body">
                <div class="signature-info">
                    <p>Please sign your payslip: <strong id="modalPayslipNumber"></strong></p>
                    <p class="signature-instructions">Use your mouse or touchpad to draw your signature in the box below.</p>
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
                
                <div class="signature-preview" id="signaturePreview" style="display: none;">
                    <h4>Signature Preview:</h4>
                    <img id="signatureImage" alt="Signature Preview">
                </div>
            </div>
            
            <div class="modal-footer">
                <form method="POST" id="signatureForm">
                    <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($csrf_token); ?>">
                    <input type="hidden" name="action" value="sign_payslip">
                    <input type="hidden" name="payslip_id" id="modalPayslipId">
                    <input type="hidden" name="signature_data" id="signatureData">
                    <input type="hidden" name="signature_coordinates" id="signatureCoordinates">
                    
                    <button type="button" class="btn btn-secondary" onclick="closeSignatureModal()">
                        Cancel
                    </button>
                    <button type="submit" class="btn btn-primary" id="submitSignature" disabled>
                        ✅ Confirm Signature
                    </button>
                </form>
            </div>
        </div>
    </div>

    <!-- Modal Backdrop -->
    <div class="modal-backdrop" id="modalBackdrop" style="display: none;" onclick="closeSignatureModal()"></div>

    <script>
        // Digital signature functionality
        let canvas, ctx;
        let isDrawing = false;
        let signatureStrokes = [];
        let currentStroke = [];
        
        document.addEventListener('DOMContentLoaded', function() {
            canvas = document.getElementById('signatureCanvas');
            ctx = canvas.getContext('2d');
            setupCanvas();
        });
        
        function setupCanvas() {
            // Setup canvas for signature
            ctx.strokeStyle = '#2c3e50';
            ctx.lineWidth = 2;
            ctx.lineCap = 'round';
            ctx.lineJoin = 'round';
            
            // Mouse events
            canvas.addEventListener('mousedown', startDrawing);
            canvas.addEventListener('mousemove', draw);
            canvas.addEventListener('mouseup', stopDrawing);
            canvas.addEventListener('mouseout', stopDrawing);
            
            // Touch events for mobile
            canvas.addEventListener('touchstart', handleTouch);
            canvas.addEventListener('touchmove', handleTouch);
            canvas.addEventListener('touchend', stopDrawing);
            
            // Prevent scrolling when touching the canvas
            canvas.addEventListener('touchstart', function(e) {
                e.preventDefault();
            });
            canvas.addEventListener('touchend', function(e) {
                e.preventDefault();
            });
            canvas.addEventListener('touchmove', function(e) {
                e.preventDefault();
            });
        }
        
        function startDrawing(e) {
            isDrawing = true;
            currentStroke = [];
            const rect = canvas.getBoundingClientRect();
            const x = e.clientX - rect.left;
            const y = e.clientY - rect.top;
            
            ctx.beginPath();
            ctx.moveTo(x, y);
            currentStroke.push({x: x, y: y, type: 'start'});
        }
        
        function draw(e) {
            if (!isDrawing) return;
            
            const rect = canvas.getBoundingClientRect();
            const x = e.clientX - rect.left;
            const y = e.clientY - rect.top;
            
            ctx.lineTo(x, y);
            ctx.stroke();
            currentStroke.push({x: x, y: y, type: 'draw'});
        }
        
        function stopDrawing() {
            if (isDrawing) {
                isDrawing = false;
                signatureStrokes.push([...currentStroke]);
                updateSignatureData();
            }
        }
        
        function handleTouch(e) {
            const touch = e.touches[0];
            const mouseEvent = new MouseEvent(e.type === 'touchstart' ? 'mousedown' : 
                                            e.type === 'touchmove' ? 'mousemove' : 'mouseup', {
                clientX: touch.clientX,
                clientY: touch.clientY
            });
            canvas.dispatchEvent(mouseEvent);
        }
        
        function clearSignature() {
            ctx.clearRect(0, 0, canvas.width, canvas.height);
            signatureStrokes = [];
            updateSignatureData();
        }
        
        function undoSignature() {
            if (signatureStrokes.length > 0) {
                signatureStrokes.pop();
                redrawSignature();
                updateSignatureData();
            }
        }
        
        function redrawSignature() {
            ctx.clearRect(0, 0, canvas.width, canvas.height);
            
            signatureStrokes.forEach(stroke => {
                if (stroke.length > 0) {
                    ctx.beginPath();
                    ctx.moveTo(stroke[0].x, stroke[0].y);
                    
                    stroke.forEach(point => {
                        if (point.type === 'draw') {
                            ctx.lineTo(point.x, point.y);
                        }
                    });
                    ctx.stroke();
                }
            });
        }
        
        function updateSignatureData() {
            const isEmpty = signatureStrokes.length === 0;
            const submitBtn = document.getElementById('submitSignature');
            
            if (isEmpty) {
                submitBtn.disabled = true;
                document.getElementById('signatureData').value = '';
                document.getElementById('signatureCoordinates').value = '';
                document.getElementById('signaturePreview').style.display = 'none';
            } else {
                submitBtn.disabled = false;
                
                // Convert canvas to base64 image
                const imageData = canvas.toDataURL('image/png');
                document.getElementById('signatureData').value = imageData;
                
                // Store coordinates for verification
                document.getElementById('signatureCoordinates').value = JSON.stringify(signatureStrokes);
                
                // Show preview
                const previewImg = document.getElementById('signatureImage');
                previewImg.src = imageData;
                document.getElementById('signaturePreview').style.display = 'block';
            }
        }
        
        function openSignatureModal(payslipId, payslipNumber) {
            document.getElementById('modalPayslipId').value = payslipId;
            document.getElementById('modalPayslipNumber').textContent = payslipNumber;
            document.getElementById('signatureModal').style.display = 'block';
            document.getElementById('modalBackdrop').style.display = 'block';
            document.body.style.overflow = 'hidden';
            
            // Clear previous signature
            clearSignature();
        }
        
        function closeSignatureModal() {
            document.getElementById('signatureModal').style.display = 'none';
            document.getElementById('modalBackdrop').style.display = 'none';
            document.body.style.overflow = 'auto';
            clearSignature();
        }
        
        function downloadPayslip(payslipId) {
            // This would generate and download the PDF payslip
            // For now, we'll show an alert
            alert('PDF download functionality will be implemented with TCPDF or DomPDF library.');
            
            // In production, this would be:
            // window.open(baseUrl + '/includes/generate_payslip_pdf.php?payslip_id=' + payslipId, '_blank');
        }
        
        // Form submission handling
        document.getElementById('signatureForm').addEventListener('submit', function(e) {
            const submitBtn = document.getElementById('submitSignature');
            submitBtn.disabled = true;
            submitBtn.innerHTML = '<span class="spinner"></span> Submitting...';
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
        
        // Keyboard shortcuts
        document.addEventListener('keydown', function(e) {
            if (e.key === 'Escape') {
                closeSignatureModal();
            }
        });
    </script>

    <style>
        /* Employee dashboard specific styles */
        .user-id {
            font-size: 0.8rem;
            color: rgba(255, 255, 255, 0.7);
            display: block;
            margin-top: 2px;
        }
        
        .payment-info {
            padding: 20px 25px;
            border-top: 1px solid rgba(255, 255, 255, 0.1);
            margin-top: 20px;
        }
        
        .payment-info h4 {
            color: white;
            font-size: 0.9rem;
            margin-bottom: 15px;
            text-transform: uppercase;
            letter-spacing: 0.5px;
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
            color: rgba(255, 255, 255, 0.8);
        }
        
        .payment-deadline {
            color: #e74c3c;
            font-size: 0.85rem;
        }
        
        .deadline-info {
            text-align: right;
        }
        
        .deadline-label {
            color: #7f8c8d;
            font-size: 0.9rem;
            display: block;
        }
        
        .deadline-date {
            color: #e74c3c;
            font-weight: 600;
            font-size: 1.1rem;
        }
        
        .payslips-grid {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(350px, 1fr));
            gap: 20px;
        }
        
        .payslip-card {
            background: white;
            border-radius: 12px;
            padding: 20px;
            box-shadow: 0 2px 10px rgba(0, 0, 0, 0.05);
            border-left: 4px solid #3498db;
            transition: all 0.2s ease;
        }
        
        .payslip-card:hover {
            transform: translateY(-2px);
            box-shadow: 0 4px 20px rgba(0, 0, 0, 0.1);
        }
        
        .payslip-card.signed {
            border-left-color: #27ae60;
        }
        
        .payslip-card.unsigned {
            border-left-color: #f39c12;
        }
        
        .payslip-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 15px;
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
        
        .payslip-info {
            margin-bottom: 15px;
        }
        
        .pay-period {
            color: #7f8c8d;
            font-size: 0.9rem;
            margin-bottom: 10px;
        }
        
        .pay-amount {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 5px;
        }
        
        .amount-label {
            color: #2c3e50;
            font-weight: 500;
        }
        
        .amount-value {
            color: #27ae60;
            font-weight: 600;
            font-size: 1.2rem;
        }
        
        .pay-breakdown {
            color: #95a5a6;
            font-size: 0.85rem;
        }
        
        .payslip-meta {
            margin-bottom: 15px;
            padding-top: 10px;
            border-top: 1px solid #ecf0f1;
        }
        
        .due-date, .signed-date {
            color: #7f8c8d;
        }
        
        .payslip-actions {
            display: flex;
            flex-direction: column;
            gap: 10px;
        }
        
        .btn-sign {
            background: linear-gradient(135deg, #3498db, #2980b9);
        }
        
        .manual-payment-info {
            text-align: center;
            color: #f39c12;
            font-weight: 500;
        }
        
        .payment-status {
            text-align: center;
            color: #27ae60;
            font-weight: 500;
        }
        
        /* Modal styles */
        .modal {
            position: fixed;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            z-index: 1000;
            display: flex;
            align-items: center;
            justify-content: center;
        }
        
        .modal-backdrop {
            position: fixed;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            background: rgba(0, 0, 0, 0.5);
            z-index: 999;
        }
        
        .modal-content {
            background: white;
            border-radius: 12px;
            width: 90%;
            max-width: 700px;
            max-height: 90%;
            overflow-y: auto;
            box-shadow: 0 10px 30px rgba(0, 0, 0, 0.3);
        }
        
        .modal-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            padding: 20px 25px;
            border-bottom: 1px solid #ecf0f1;
        }
        
        .modal-header h3 {
            color: #2c3e50;
            margin: 0;
        }
        
        .modal-close {
            background: none;
            border: none;
            font-size: 1.5rem;
            cursor: pointer;
            color: #95a5a6;
            padding: 5px;
        }
        
        .modal-close:hover {
            color: #e74c3c;
        }
        
        .modal-body {
            padding: 25px;
        }
        
        .signature-info {
            margin-bottom: 20px;
        }
        
        .signature-instructions {
            color: #7f8c8d;
            font-size: 0.9rem;
        }
        
        .signature-container {
            border: 2px solid #bdc3c7;
            border-radius: 8px;
            padding: 20px;
            background: #f8f9fa;
            margin-bottom: 20px;
        }
        
        #signatureCanvas {
            border: 1px solid #d5dbdb;
            border-radius: 4px;
            background: white;
            cursor: crosshair;
            display: block;
            margin: 0 auto 15px;
            width: 100%;
            max-width: 600px;
            height: 200px;
        }
        
        .signature-controls {
            text-align: center;
        }
        
        .signature-preview {
            text-align: center;
            margin-top: 20px;
        }
        
        .signature-preview img {
            border: 1px solid #d5dbdb;
            border-radius: 4px;
            max-width: 300px;
            height: auto;
        }
        
        .modal-footer {
            padding: 20px 25px;
            border-top: 1px solid #ecf0f1;
            display: flex;
            justify-content: flex-end;
            gap: 10px;
        }
        
        .spinner {
            width: 16px;
            height: 16px;
            border: 2px solid rgba(255, 255, 255, 0.3);
            border-top-color: white;
            border-radius: 50%;
            animation: spin 1s linear infinite;
            display: inline-block;
            margin-right: 8px;
        }
        
        @keyframes spin {
            to {
                transform: rotate(360deg);
            }
        }
        
        @media (max-width: 768px) {
            .payslips-grid {
                grid-template-columns: 1fr;
                gap: 15px;
            }
            
            .modal-content {
                width: 95%;
                margin: 20px;
            }
            
            #signatureCanvas {
                height: 150px;
            }
            
            .deadline-info {
                text-align: left;
                margin-top: 10px;
            }
        }
    </style>
</body>
</html>
?>