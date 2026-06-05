<?php
session_start();
require_once 'db_connect.php';

$conn = db();

// Access Control - Only staff can access
if (!isset($_SESSION['user_id']) || $_SESSION['role'] != 'staff') {
    header("Location: login.php");
    exit();
}

$staff_id = (int)$_SESSION['user_id'];
$staff_name = $_SESSION['username'] ?? 'Staff';

// Get dashboard statistics
$stats_sql = "SELECT 
    COUNT(*) as total,
    SUM(CASE WHEN status = 'Pending' THEN 1 ELSE 0 END) as pending,
    SUM(CASE WHEN status = 'Admin_Approved' THEN 1 ELSE 0 END) as approved,
    SUM(CASE WHEN status = 'Admin_Rejected' OR status = 'Mgr_Rejected' THEN 1 ELSE 0 END) as rejected
    FROM documents WHERE staff_id = ?";

$stats_stmt = $conn->prepare($stats_sql);
$stats_stmt->bind_param("i", $staff_id);
$stats_stmt->execute();
$stats_result = $stats_stmt->get_result();
$stats = $stats_result->fetch_assoc();

// Get recent documents (last 5)
$recent_sql = "SELECT * FROM documents WHERE staff_id = ? ORDER BY created_at DESC LIMIT 5";
$recent_stmt = $conn->prepare($recent_sql);
$recent_stmt->bind_param("i", $staff_id);
$recent_stmt->execute();
$recent_result = $recent_stmt->get_result();

$pending_count = (int)($stats['pending'] ?? 0);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Staff Dashboard</title>
    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }
        
        body {
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
            background: #f0f2f5;
            display: flex;
            min-height: 100vh;
        }
        
        /* Sidebar Styles */
        .sidebar {
            width: 260px;
            background: linear-gradient(180deg, #1a237e 0%, #283593 100%);
            color: white;
            height: 100vh;
            position: fixed;
            left: 0;
            top: 0;
            overflow-y: auto;
            box-shadow: 2px 0 10px rgba(0,0,0,0.1);
        }
        
        .sidebar-header {
            padding: 25px 20px;
            text-align: center;
            border-bottom: 1px solid rgba(255,255,255,0.1);
        }
        
        .sidebar-header h3 {
            font-size: 22px;
            font-weight: 600;
            letter-spacing: 1px;
        }
        
        .sidebar-header p {
            font-size: 14px;
            opacity: 0.8;
            margin-top: 5px;
        }
        
        .sidebar-menu {
            padding: 20px 0;
        }
        
        .sidebar-menu a {
            display: block;
            padding: 12px 25px;
            color: rgba(255,255,255,0.9);
            text-decoration: none;
            transition: all 0.3s;
            font-size: 15px;
            border-left: 4px solid transparent;
            position: relative;
        }
        
        .sidebar-menu a:hover {
            background: rgba(255,255,255,0.1);
            border-left-color: #ffd700;
            padding-left: 30px;
        }
        
        .sidebar-menu a.active {
            background: rgba(255,255,255,0.15);
            border-left-color: #ffd700;
            font-weight: 500;
        }
        
        .sidebar-menu .menu-header {
            padding: 15px 25px 5px;
            font-size: 12px;
            text-transform: uppercase;
            letter-spacing: 1px;
            opacity: 0.6;
        }
        
        .notification-badge {
            background: #ff4444;
            color: white;
            border-radius: 50%;
            padding: 2px 6px;
            font-size: 11px;
            position: absolute;
            right: 20px;
            top: 12px;
        }
        
        /* Main Content */
        .main-content {
            flex: 1;
            margin-left: 260px;
            padding: 30px;
            background: #f0f2f5;
            min-height: 100vh;
        }
        
        /* Header */
        .header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 30px;
            background: white;
            padding: 20px 30px;
            border-radius: 12px;
            box-shadow: 0 2px 5px rgba(0,0,0,0.05);
        }
        
        .header h2 {
            color: #1a237e;
            font-size: 24px;
            font-weight: 600;
        }
        
        .user-info {
            display: flex;
            align-items: center;
            gap: 15px;
        }
        
        .user-info span {
            color: #555;
            font-weight: 500;
        }
        
        .user-avatar {
            width: 45px;
            height: 45px;
            background: linear-gradient(135deg, #1a237e, #283593);
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            color: white;
            font-weight: bold;
            font-size: 18px;
        }
        
        /* Welcome Banner */
        .welcome-banner {
            background: linear-gradient(135deg, #1a237e 0%, #283593 100%);
            color: white;
            padding: 40px;
            border-radius: 15px;
            margin-bottom: 30px;
            box-shadow: 0 10px 30px rgba(26, 35, 126, 0.3);
        }
        
        .welcome-banner h1 {
            font-size: 32px;
            margin-bottom: 10px;
        }
        
        .welcome-banner p {
            opacity: 0.9;
            font-size: 16px;
        }
        
        /* Stats Cards */
        .stats-container {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 25px;
            margin-bottom: 30px;
        }
        
        .stat-card {
            background: white;
            padding: 25px;
            border-radius: 12px;
            box-shadow: 0 2px 10px rgba(0,0,0,0.05);
            transition: transform 0.3s;
            position: relative;
            overflow: hidden;
        }
        
        .stat-card:hover {
            transform: translateY(-5px);
            box-shadow: 0 10px 30px rgba(0,0,0,0.1);
        }
        
        .stat-card::before {
            content: '';
            position: absolute;
            top: 0;
            left: 0;
            width: 100%;
            height: 4px;
        }
        
        .stat-card.total::before { background: #1a237e; }
        .stat-card.pending::before { background: #f39c12; }
        .stat-card.approved::before { background: #27ae60; }
        .stat-card.rejected::before { background: #c0392b; }
        
        .stat-icon {
            font-size: 40px;
            margin-bottom: 15px;
            opacity: 0.2;
            position: absolute;
            right: 20px;
            top: 20px;
        }
        
        .stat-value {
            font-size: 42px;
            font-weight: bold;
            color: #333;
            margin-bottom: 5px;
        }
        
        .stat-label {
            color: #666;
            font-size: 14px;
            text-transform: uppercase;
            letter-spacing: 1px;
        }
        
        /* Quick Actions */
        .quick-actions {
            background: white;
            padding: 25px;
            border-radius: 12px;
            margin-bottom: 30px;
            box-shadow: 0 2px 10px rgba(0,0,0,0.05);
        }
        
        .quick-actions h3 {
            color: #333;
            margin-bottom: 20px;
            font-size: 18px;
            border-bottom: 2px solid #f0f0f0;
            padding-bottom: 10px;
        }
        
        .action-buttons {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 15px;
        }
        
        .action-btn-quick {
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 10px;
            padding: 15px;
            background: #f8f9fa;
            border-radius: 8px;
            text-decoration: none;
            color: #333;
            font-weight: 500;
            transition: all 0.3s;
            border: 1px solid #e0e0e0;
        }
        
        .action-btn-quick:hover {
            background: #1a237e;
            color: white;
            border-color: #1a237e;
        }
        
        .action-btn-quick:hover .btn-icon {
            color: white;
        }
        
        .btn-icon {
            font-size: 20px;
            color: #1a237e;
        }
        
        /* Recent Documents */
        .recent-section {
            background: white;
            padding: 25px;
            border-radius: 12px;
            box-shadow: 0 2px 10px rgba(0,0,0,0.05);
        }
        
        .section-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 20px;
            border-bottom: 2px solid #f0f0f0;
            padding-bottom: 10px;
        }
        
        .section-header h3 {
            color: #333;
            font-size: 18px;
        }
        
        .view-all {
            color: #1a237e;
            text-decoration: none;
            font-size: 14px;
            font-weight: 500;
        }
        
        .view-all:hover {
            text-decoration: underline;
        }
        
        /* Table Styles */
        .table-container {
            overflow-x: auto;
        }
        
        table {
            width: 100%;
            border-collapse: collapse;
        }
        
        th {
            background: #f8f9fa;
            padding: 12px 10px;
            text-align: left;
            color: #333;
            font-weight: 600;
            font-size: 13px;
            text-transform: uppercase;
            letter-spacing: 0.5px;
        }
        
        td {
            padding: 12px 10px;
            border-bottom: 1px solid #eee;
            color: #555;
            font-size: 14px;
        }
        
        tr:hover {
            background: #f8f9fa;
        }
        
        /* Status Badges */
        .status-badge {
            padding: 4px 8px;
            border-radius: 4px;
            font-size: 12px;
            font-weight: 600;
            display: inline-block;
        }
        
        .status-pending {
            background: #fff3cd;
            color: #856404;
        }
        
        .status-approved {
            background: #d4edda;
            color: #155724;
        }
        
        .status-rejected {
            background: #f8d7da;
            color: #721c24;
        }
        
        /* File Link */
        .file-link {
            color: #1a237e;
            text-decoration: none;
            display: flex;
            align-items: center;
            gap: 5px;
        }
        
        .file-link:hover {
            text-decoration: underline;
        }
        
        /* Warning Modal */
        .warning-modal {
            display: none;
            position: fixed;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            background: rgba(0,0,0,0.5);
            z-index: 1000;
            align-items: center;
            justify-content: center;
        }
        
        .warning-modal.show {
            display: flex;
            animation: fadeIn 0.3s;
        }
        
        @keyframes fadeIn {
            from { opacity: 0; }
            to { opacity: 1; }
        }
        
        .warning-content {
            background: white;
            border-radius: 15px;
            width: 90%;
            max-width: 450px;
            padding: 30px;
            text-align: center;
            box-shadow: 0 20px 60px rgba(0,0,0,0.3);
            animation: slideUp 0.3s;
        }
        
        @keyframes slideUp {
            from {
                opacity: 0;
                transform: translateY(50px);
            }
            to {
                opacity: 1;
                transform: translateY(0);
            }
        }
        
        .warning-icon {
            font-size: 60px;
            margin-bottom: 20px;
            animation: pulse 2s infinite;
        }
        
        @keyframes pulse {
            0% { transform: scale(1); }
            50% { transform: scale(1.1); }
            100% { transform: scale(1); }
        }
        
        .warning-title {
            font-size: 24px;
            font-weight: 600;
            color: #1a237e;
            margin-bottom: 15px;
        }
        
        .warning-message {
            color: #666;
            margin-bottom: 20px;
            line-height: 1.6;
        }
        
        .warning-bullets {
            text-align: left;
            background: #e8eaf6;
            padding: 15px 20px;
            border-radius: 8px;
            margin-bottom: 25px;
        }
        
        .warning-bullets ul {
            list-style: none;
        }
        
        .warning-bullets li {
            padding: 8px 0;
            color: #1a237e;
            display: flex;
            align-items: center;
            gap: 10px;
            border-bottom: 1px solid #c5cae9;
        }
        
        .warning-bullets li:last-child {
            border-bottom: none;
        }
        
        .warning-bullets li::before {
            content: "⚠️";
            font-size: 14px;
        }
        
        .warning-buttons {
            display: flex;
            gap: 15px;
        }
        
        .warning-btn {
            flex: 1;
            padding: 12px;
            border: none;
            border-radius: 6px;
            font-size: 15px;
            font-weight: 600;
            cursor: pointer;
            transition: all 0.3s;
        }
        
        .warning-btn.cancel {
            background: #95a5a6;
            color: white;
        }
        
        .warning-btn.cancel:hover {
            background: #7f8c8d;
        }
        
        .warning-btn.primary {
            background: #1a237e;
            color: white;
        }
        
        .warning-btn.primary:hover {
            background: #283593;
            transform: translateY(-2px);
            box-shadow: 0 5px 15px rgba(26, 35, 126, 0.3);
        }
        
        /* Toast Notification */
        .toast-warning {
            position: fixed;
            top: 20px;
            right: 20px;
            background: white;
            border-left: 4px solid #ffc107;
            padding: 15px 20px;
            border-radius: 8px;
            box-shadow: 0 5px 20px rgba(0,0,0,0.15);
            z-index: 9999;
            animation: slideInRight 0.3s;
            max-width: 350px;
        }
        
        @keyframes slideInRight {
            from {
                transform: translateX(100%);
                opacity: 0;
            }
            to {
                transform: translateX(0);
                opacity: 1;
            }
        }
        
        /* Responsive */
        @media (max-width: 768px) {
            .sidebar {
                display: none;
            }
            
            .main-content {
                margin-left: 0;
            }
            
            .stats-container {
                grid-template-columns: 1fr;
            }
        }
    </style>
</head>
<body>
    <!-- Warning Modal -->
    <div class="warning-modal" id="warningModal">
        <div class="warning-content">
            <div class="warning-icon" id="warningIcon">⚠️</div>
            <div class="warning-title" id="warningTitle">Staff Alert!</div>
            <div class="warning-message" id="warningMessage">Please review before proceeding.</div>
            <div class="warning-bullets" id="warningBullets">
                <ul id="bulletList"></ul>
            </div>
            <div class="warning-buttons">
                <button class="warning-btn cancel" id="cancelBtn">Cancel</button>
                <button class="warning-btn primary" id="confirmBtn">Confirm</button>
            </div>
        </div>
    </div>

    <!-- Sidebar -->
    <div class="sidebar">
        <div class="sidebar-header">
            <h3>Staff Panel</h3>
            <p><?php echo htmlspecialchars($staff_name); ?></p>
        </div>
        
        <div class="sidebar-menu">
            <div class="menu-header">📊 MAIN</div>
            <a href="staff_dashboard.php" class="active">🏠 Dashboard</a>
            <a href="upload_document.php">📤 Upload Document</a>
            
            <div class="menu-header">📁 DOCUMENTS</div>
            <a href="my_document.php?status=all">
                📋 All Documents
                <?php if ($pending_count > 0): ?>
                    <span class="notification-badge"><?php echo $pending_count; ?></span>
                <?php endif; ?>
            </a>
            <a href="my_document.php?status=Pending">⏳ Pending</a>
            <a href="my_document.php?status=Admin_Approved">✅ Approved</a>
            <a href="my_document.php?status=Admin_Rejected">❌ Admin Rejected</a>
            <a href="my_document.php?status=Mgr_Rejected">❌ Manager Rejected</a>
            
            <div class="menu-header">⚙️ SETTINGS</div>
            <a href="logout.php">🚪 Logout</a>
        </div>
    </div>
    
    <!-- Main Content -->
    <div class="main-content">
        <!-- Header -->
        <div class="header">
            <h2>Staff Dashboard</h2>
            <div class="user-info">
                <span>Welcome, <?php echo htmlspecialchars($staff_name); ?></span>
                <div class="user-avatar">
                    <?php echo strtoupper(substr($staff_name, 0, 1)); ?>
                </div>
            </div>
        </div>
        
        <!-- Welcome Banner -->
        <div class="welcome-banner">
            <h1>Welcome back, <?php echo htmlspecialchars($staff_name); ?>! 👋</h1>
            <p>Upload documents, track approvals, and manage your files.</p>
        </div>
        
        <!-- Stats Cards -->
        <div class="stats-container">
            <div class="stat-card total">
                <div class="stat-icon">📊</div>
                <div class="stat-value"><?php echo (int)($stats['total'] ?? 0); ?></div>
                <div class="stat-label">Total Documents</div>
            </div>
            <div class="stat-card pending">
                <div class="stat-icon">⏳</div>
                <div class="stat-value"><?php echo (int)($stats['pending'] ?? 0); ?></div>
                <div class="stat-label">Pending Review</div>
            </div>
            <div class="stat-card approved">
                <div class="stat-icon">✅</div>
                <div class="stat-value"><?php echo (int)($stats['approved'] ?? 0); ?></div>
                <div class="stat-label">Approved</div>
            </div>
            <div class="stat-card rejected">
                <div class="stat-icon">❌</div>
                <div class="stat-value"><?php echo (int)($stats['rejected'] ?? 0); ?></div>
                <div class="stat-label">Rejected</div>
            </div>
        </div>
        
        <!-- Quick Actions -->
        <div class="quick-actions">
            <h3>Quick Actions</h3>
            <div class="action-buttons">
                <a href="upload_document.php" class="action-btn-quick" onclick="return confirmUploadNav()">
                    <span class="btn-icon">📤</span>
                    Upload New Document
                </a>
                <a href="my_document.php?status=Pending" class="action-btn-quick">
                    <span class="btn-icon">⏳</span>
                    View Pending
                </a>
                <a href="my_document.php?status=all" class="action-btn-quick">
                    <span class="btn-icon">📋</span>
                    All Documents
                </a>
            </div>
        </div>
        
        <!-- Recent Documents -->
        <div class="recent-section">
            <div class="section-header">
                <h3>Recent Documents</h3>
                <a href="my_document.php?status=all" class="view-all">View All →</a>
            </div>
            
            <div class="table-container">
                <table>
                    <thead>
                        <tr>
                            <th>ID</th>
                            <th>Category</th>
                            <th>File</th>
                            <th>Status</th>
                            <th>Alert</th>
                            <th>Uploaded</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if ($recent_result && $recent_result->num_rows > 0): ?>
                            <?php while ($row = $recent_result->fetch_assoc()): ?>
                                <tr>
                                    <td>#<?php echo (int)$row['id']; ?></td>
                                    <td>
                                        <span style="background: #e8eaf6; padding: 4px 8px; border-radius: 4px;">
                                            <?php echo htmlspecialchars($row['category'] ?? 'General'); ?>
                                        </span>
                                    </td>
                                    <td>
                                        <a href="#" onclick="confirmView('<?php echo htmlspecialchars($row['file_path']); ?>'); return false;" class="file-link">
                                            📄 <?php echo htmlspecialchars(substr($row['file_name'], 0, 20)) . '...'; ?>
                                        </a>
                                    </td>
                                    <td>
                                        <span class="status-badge status-<?php 
                                            echo strpos($row['status'], 'Approved') !== false ? 'approved' : 
                                                (strpos($row['status'], 'Rejected') !== false ? 'rejected' : 'pending'); 
                                        ?>">
                                            <?php 
                                            $status = $row['status'];
                                            if ($status == 'Admin_Approved') echo 'Approved';
                                            elseif ($status == 'Admin_Rejected') echo 'Admin Rejected';
                                            elseif ($status == 'Mgr_Rejected') echo 'Manager Rejected';
                                            else echo $status;
                                            ?>
                                        </span>
                                    </td>
                                    <td>
                                        <?php if (!empty($row['alert_message'])): ?>
                                            <span style="color: <?php echo stripos($row['alert_message'], 'Danger') !== false ? '#c0392b' : '#27ae60'; ?>;">
                                                <?php echo substr($row['alert_message'], 0, 15); ?>
                                            </span>
                                        <?php else: ?>
                                            <span style="color: #27ae60;">Safe</span>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <span style="font-size: 12px; color: #666;">
                                            <?php echo date('d M Y', strtotime($row['created_at'])); ?>
                                        </span>
                                    </td>
                                </tr>
                            <?php endwhile; ?>
                        <?php else: ?>
                            <tr>
                                <td colspan="6" style="text-align: center; padding: 30px; color: #999;">
                                    No documents uploaded yet
                                </td>
                            </tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
    
    <script>
        // Warning modal functionality
        const warningModal = document.getElementById('warningModal');
        const warningIcon = document.getElementById('warningIcon');
        const warningTitle = document.getElementById('warningTitle');
        const warningMessage = document.getElementById('warningMessage');
        const warningBullets = document.getElementById('warningBullets');
        const bulletList = document.getElementById('bulletList');
        const cancelBtn = document.getElementById('cancelBtn');
        const confirmBtn = document.getElementById('confirmBtn');
        
        let currentCallback = null;
        
        function showWarning(options) {
            // Set content
            warningIcon.textContent = options.icon || '⚠️';
            warningTitle.textContent = options.title || 'Warning!';
            warningMessage.textContent = options.message || 'Are you sure?';
            
            // Set bullets
            if (options.bullets && options.bullets.length > 0) {
                bulletList.innerHTML = '';
                options.bullets.forEach(bullet => {
                    const li = document.createElement('li');
                    li.textContent = bullet;
                    bulletList.appendChild(li);
                });
                warningBullets.style.display = 'block';
            } else {
                warningBullets.style.display = 'none';
            }
            
            // Set button
            confirmBtn.textContent = options.confirmText || 'Confirm';
            confirmBtn.className = `warning-btn ${options.confirmClass || 'primary'}`;
            
            // Set callback
            currentCallback = options.callback;
            
            // Show modal
            warningModal.classList.add('show');
        }
        
        // Cancel button
        cancelBtn.addEventListener('click', function() {
            warningModal.classList.remove('show');
        });
        
        // Confirm button
        confirmBtn.addEventListener('click', function() {
            if (currentCallback) {
                currentCallback();
            }
            warningModal.classList.remove('show');
        });
        
        // Close on outside click
        window.addEventListener('click', function(event) {
            if (event.target === warningModal) {
                warningModal.classList.remove('show');
            }
        });
        
        // Confirm view document
        function confirmView(filePath) {
            showWarning({
                icon: '👁️',
                title: 'View Document',
                message: 'You are about to view a document.',
                bullets: [
                    'Document content may be confidential',
                    'Your access will be logged',
                    'Do not share sensitive information',
                    'Ensure you are in a private location'
                ],
                confirmClass: 'primary',
                confirmText: 'View Document',
                callback: function() {
                    window.open(filePath, '_blank');
                }
            });
        }
        
        // Confirm upload navigation
        function confirmUploadNav() {
            showWarning({
                icon: '📤',
                title: 'Upload Document',
                message: 'You are about to upload a new document.',
                bullets: [
                    'Maximum file size: 5MB',
                    'Allowed formats: PDF, DOC, DOCX, JPG, PNG',
                    'Files will be scanned for threats',
                    'Do not upload sensitive personal data'
                ],
                confirmClass: 'primary',
                confirmText: 'Continue to Upload',
                callback: function() {
                    window.location.href = 'upload_document.php';
                }
            });
            return false;
        }
        
        // Toast notification
        function showToast(message, icon = '⚠️') {
            const toast = document.createElement('div');
            toast.className = 'toast-warning';
            toast.innerHTML = `
                <div class="toast-icon">${icon}</div>
                <div class="toast-title">Alert</div>
                <div class="toast-message">${message}</div>
            `;
            document.body.appendChild(toast);
            
            setTimeout(() => {
                toast.style.animation = 'slideOutRight 0.3s';
                setTimeout(() => {
                    toast.remove();
                }, 300);
            }, 3000);
        }
        
        // Auto-hide alerts after 5 seconds
        setTimeout(function() {
            const alerts = document.querySelectorAll('.alert');
            alerts.forEach(alert => {
                if (alert) {
                    alert.style.transition = 'opacity 0.5s';
                    alert.style.opacity = '0';
                    setTimeout(() => {
                        alert.style.display = 'none';
                    }, 500);
                }
            });
        }, 5000);
        
        // Keyboard shortcut for Escape
        document.addEventListener('keydown', function(e) {
            if (e.key === 'Escape') {
                warningModal.classList.remove('show');
            }
        });
        
        // Warning for session timeout (simulated)
        let sessionTimeout;
        function resetSessionTimer() {
            clearTimeout(sessionTimeout);
            sessionTimeout = setTimeout(() => {
                showWarning({
                    icon: '⏰',
                    title: 'Session Expiring',
                    message: 'Your session will expire in 5 minutes due to inactivity.',
                    bullets: [
                        'Click anywhere to stay logged in',
                        'Unsaved changes may be lost',
                        'You will be redirected to login page'
                    ],
                    confirmClass: 'primary',
                    confirmText: 'Stay Logged In',
                    callback: function() {
                        resetSessionTimer();
                    }
                });
            }, 25 * 60 * 1000); // 25 minutes
        }
        
        // Reset timer on user activity
        document.addEventListener('mousemove', resetSessionTimer);
        document.addEventListener('keypress', resetSessionTimer);
        resetSessionTimer();
    </script>
</body>
</html>
<?php
$stats_stmt->close();
$recent_stmt->close();
?>