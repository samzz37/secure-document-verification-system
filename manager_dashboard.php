<?php
session_start();
require_once 'db_connect.php';

$conn = db();

// Access Control - Only manager can access
if (!isset($_SESSION['user_id']) || $_SESSION['role'] != 'manager') {
    header("Location: login.php");
    exit();
}

$manager_id = (int)$_SESSION['user_id'];
$manager_name = $_SESSION['username'] ?? 'Manager';

// Handle Approve/Reject actions - Updated to use manager_action.php
if (isset($_POST['action'], $_POST['doc_id'], $_POST['note'])) {
    // This is now handled by manager_action.php
    // But we keep this for backward compatibility
    $doc_id = filter_input(INPUT_POST, 'doc_id', FILTER_VALIDATE_INT);
    $note = trim($_POST['note']);
    $alert = trim($_POST['alert'] ?? '');
    $action = $_POST['action'];
    
    if ($doc_id && in_array($action, ['approve', 'reject'])) {
        // First get current alert if not provided
        if (empty($alert)) {
            $stmt = $conn->prepare("SELECT alert_message FROM documents WHERE id = ?");
            $stmt->bind_param("i", $doc_id);
            $stmt->execute();
            $result = $stmt->get_result();
            if ($row = $result->fetch_assoc()) {
                $alert = $row['alert_message'] ?? '';
            }
            $stmt->close();
        }
        
        $status = ($action === 'approve') ? 'Mgr_Approved' : 'Mgr_Rejected';
        
        $stmt = $conn->prepare("UPDATE documents SET status = ?, manager_note = ?, alert_message = ? WHERE id = ?");
        $stmt->bind_param("sssi", $status, $note, $alert, $doc_id);
        
        if ($stmt->execute()) {
            error_log("Manager {$manager_id} {$action}d document {$doc_id}");
        }
        $stmt->close();
    }
    
    header("Location: manager_dashboard.php");
    exit();
}

// Get filter from URL
$status_filter = $_GET['status'] ?? 'All';
$valid_statuses = ['All', 'Pending', 'Mgr_Approved', 'Mgr_Rejected', 'Admin_Approved', 'Admin_Rejected'];

if (!in_array($status_filter, $valid_statuses)) {
    $status_filter = 'All';
}

// Build query with filter
$sql = "SELECT * FROM documents";
$params = [];
$types = "";

if ($status_filter !== 'All') {
    $sql .= " WHERE status = ?";
    $params[] = $status_filter;
    $types .= "s";
}

$sql .= " ORDER BY created_at DESC";

// Get documents
$stmt = $conn->prepare($sql);
if (!empty($params)) {
    $stmt->bind_param($types, ...$params);
}
$stmt->execute();
$result = $stmt->get_result();

// Get summary statistics
$stats_sql = "SELECT 
    COUNT(*) as total,
    SUM(CASE WHEN status = 'Pending' THEN 1 ELSE 0 END) as pending,
    SUM(CASE WHEN status = 'Mgr_Approved' THEN 1 ELSE 0 END) as mgr_approved,
    SUM(CASE WHEN status = 'Mgr_Rejected' THEN 1 ELSE 0 END) as mgr_rejected,
    SUM(CASE WHEN status = 'Admin_Approved' THEN 1 ELSE 0 END) as admin_approved,
    SUM(CASE WHEN status = 'Admin_Rejected' THEN 1 ELSE 0 END) as admin_rejected
    FROM documents";

$stats_result = $conn->query($stats_sql);
$stats = $stats_result->fetch_assoc();

$total_pending = (int)($stats['pending'] ?? 0);
$total_approved = (int)($stats['mgr_approved'] ?? 0) + (int)($stats['admin_approved'] ?? 0);
$total_rejected = (int)($stats['mgr_rejected'] ?? 0) + (int)($stats['admin_rejected'] ?? 0);
$total_all = (int)($stats['total'] ?? 0);

$pending_count = $total_pending;
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Manager Dashboard</title>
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
            background: linear-gradient(180deg, #e67e22 0%, #d35400 100%);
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
            color: #e67e22;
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
            background: linear-gradient(135deg, #e67e22, #d35400);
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
            background: linear-gradient(135deg, #e67e22 0%, #f39c12 100%);
            color: white;
            padding: 40px;
            border-radius: 15px;
            margin-bottom: 30px;
            box-shadow: 0 10px 30px rgba(230, 126, 34, 0.3);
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
        
        .stat-card.total::before { background: #e67e22; }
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
        
        /* Filter Tabs */
        .filter-tabs {
            background: white;
            padding: 15px;
            border-radius: 12px;
            margin-bottom: 25px;
            display: flex;
            flex-wrap: wrap;
            gap: 10px;
            box-shadow: 0 2px 5px rgba(0,0,0,0.05);
        }
        
        .filter-tab {
            padding: 8px 20px;
            border-radius: 25px;
            text-decoration: none;
            color: #555;
            font-size: 14px;
            font-weight: 500;
            transition: all 0.3s;
        }
        
        .filter-tab:hover {
            background: #f0f2f5;
        }
        
        .filter-tab.active {
            background: #e67e22;
            color: white;
        }
        
        .filter-tab.pending.active { background: #f39c12; }
        .filter-tab.approved.active { background: #27ae60; }
        .filter-tab.rejected.active { background: #c0392b; }
        
        /* Table Container */
        .table-container {
            background: white;
            border-radius: 12px;
            padding: 20px;
            box-shadow: 0 2px 10px rgba(0,0,0,0.05);
            overflow-x: auto;
        }
        
        table {
            width: 100%;
            border-collapse: collapse;
        }
        
        th {
            background: #f8f9fa;
            padding: 15px 10px;
            text-align: left;
            color: #333;
            font-weight: 600;
            font-size: 14px;
            text-transform: uppercase;
            letter-spacing: 0.5px;
            border-bottom: 2px solid #dee2e6;
        }
        
        td {
            padding: 15px 10px;
            border-bottom: 1px solid #eee;
            color: #555;
            font-size: 14px;
            vertical-align: middle;
        }
        
        tr:hover {
            background: #f8f9fa;
        }
        
        /* Status Badges */
        .status-badge {
            padding: 6px 12px;
            border-radius: 25px;
            font-size: 12px;
            font-weight: 600;
            display: inline-block;
            text-align: center;
        }
        
        .status-pending {
            background: #fff3cd;
            color: #856404;
        }
        
        .status-mgr-approved, .status-admin-approved {
            background: #d4edda;
            color: #155724;
        }
        
        .status-mgr-rejected, .status-admin-rejected {
            background: #f8d7da;
            color: #721c24;
        }
        
        /* Alert Badges */
        .alert-safe {
            color: #27ae60;
            font-weight: 600;
        }
        
        .alert-danger {
            color: #c0392b;
            font-weight: 600;
        }
        
        /* File Link */
        .file-link {
            color: #e67e22;
            text-decoration: none;
            display: flex;
            align-items: center;
            gap: 5px;
        }
        
        .file-link:hover {
            text-decoration: underline;
        }
        
        .file-icon {
            font-size: 18px;
        }
        
        /* Action Form */
        .action-form {
            display: flex;
            gap: 5px;
            align-items: center;
            flex-wrap: wrap;
        }
        
        .action-input {
            padding: 6px 10px;
            border: 1px solid #ddd;
            border-radius: 4px;
            font-size: 12px;
            width: 120px;
        }
        
        .action-input:focus {
            outline: none;
            border-color: #e67e22;
        }
        
        .action-btn {
            padding: 6px 12px;
            border: none;
            border-radius: 4px;
            color: white;
            cursor: pointer;
            font-size: 12px;
            font-weight: 600;
            transition: all 0.3s;
        }
        
        .action-btn.approve {
            background: #27ae60;
        }
        
        .action-btn.approve:hover {
            background: #219a52;
        }
        
        .action-btn.reject {
            background: #c0392b;
        }
        
        .action-btn.reject:hover {
            background: #a93226;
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
            color: #e67e22;
            margin-bottom: 15px;
        }
        
        .warning-message {
            color: #666;
            margin-bottom: 20px;
            line-height: 1.6;
        }
        
        .warning-bullets {
            text-align: left;
            background: #fef5e7;
            padding: 15px 20px;
            border-radius: 8px;
            margin-bottom: 25px;
        }
        
        .warning-bullets ul {
            list-style: none;
        }
        
        .warning-bullets li {
            padding: 8px 0;
            color: #856404;
            display: flex;
            align-items: center;
            gap: 10px;
            border-bottom: 1px solid #ffe6b3;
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
        
        .warning-btn.approve {
            background: #27ae60;
            color: white;
        }
        
        .warning-btn.approve:hover {
            background: #219a52;
            transform: translateY(-2px);
            box-shadow: 0 5px 15px rgba(39, 174, 96, 0.3);
        }
        
        .warning-btn.reject {
            background: #c0392b;
            color: white;
        }
        
        .warning-btn.reject:hover {
            background: #a93226;
            transform: translateY(-2px);
            box-shadow: 0 5px 15px rgba(192, 57, 43, 0.3);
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
        
        .toast-warning .toast-icon {
            font-size: 24px;
            margin-right: 12px;
            float: left;
        }
        
        .toast-warning .toast-title {
            font-weight: 600;
            color: #e67e22;
            margin-bottom: 5px;
        }
        
        .toast-warning .toast-message {
            color: #666;
            font-size: 13px;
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
            background: #e67e22;
            color: white;
            border-color: #e67e22;
        }
        
        .action-btn-quick:hover .btn-icon {
            color: white;
        }
        
        .btn-icon {
            font-size: 20px;
            color: #e67e22;
        }
        
        /* Loading Overlay Styles */
        #loadingOverlay {
            position: fixed;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            background: rgba(0, 0, 0, 0.7);
            z-index: 9999;
            display: flex;
            align-items: center;
            justify-content: center;
            animation: fadeIn 0.3s;
        }
        
        .loading-content {
            background: white;
            padding: 30px 50px;
            border-radius: 15px;
            text-align: center;
            box-shadow: 0 20px 60px rgba(0,0,0,0.3);
            animation: slideUp 0.3s;
        }
        
        .loading-spinner {
            font-size: 60px;
            margin-bottom: 20px;
            animation: spin 1s infinite linear;
        }
        
        .loading-title {
            color: #e67e22;
            margin-bottom: 10px;
            font-size: 20px;
        }
        
        .loading-text {
            color: #666;
            margin-bottom: 20px;
        }
        
        .progress-container {
            width: 200px;
            height: 4px;
            background: #f0f0f0;
            border-radius: 2px;
            margin: 20px auto 0;
            overflow: hidden;
        }
        
        .progress-bar {
            width: 0%;
            height: 100%;
            background: linear-gradient(90deg, #e67e22, #d35400);
            border-radius: 2px;
            animation: progress 1.5s infinite;
        }
        
        @keyframes spin {
            0% { transform: rotate(0deg); }
            100% { transform: rotate(360deg); }
        }
        
        @keyframes progress {
            0% { width: 0%; }
            50% { width: 100%; }
            100% { width: 0%; }
        }
        
        /* Empty State */
        .empty-state {
            text-align: center;
            padding: 50px;
            color: #999;
        }
        
        .empty-state i {
            font-size: 48px;
            margin-bottom: 15px;
            opacity: 0.5;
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
            
            .action-form {
                flex-direction: column;
                align-items: stretch;
            }
            
            .action-input {
                width: 100%;
            }
        }
    </style>
</head>
<body>
    <!-- Warning Modal -->
    <div class="warning-modal" id="warningModal">
        <div class="warning-content">
            <div class="warning-icon" id="warningIcon">⚠️</div>
            <div class="warning-title" id="warningTitle">Manager Action Warning!</div>
            <div class="warning-message" id="warningMessage">Please review before proceeding.</div>
            <div class="warning-bullets" id="warningBullets">
                <ul id="bulletList"></ul>
            </div>
            <div class="warning-buttons">
                <button class="warning-btn cancel" id="cancelBtn">Cancel</button>
                <button class="warning-btn approve" id="confirmBtn">Confirm</button>
            </div>
        </div>
    </div>

    <!-- Sidebar -->
    <div class="sidebar">
        <div class="sidebar-header">
            <h3>Manager Panel</h3>
            <p><?php echo htmlspecialchars($manager_name); ?></p>
        </div>
        
        <div class="sidebar-menu">
            <div class="menu-header"> MAIN</div>
            <a href="manager_dashboard.php" class="active"> Dashboard</a>
            
            <div class="menu-header"> DOCUMENTS</div>
            <a href="manager_dashboard.php?status=All">
                 All Documents
                <?php if ($pending_count > 0): ?>
                    <span class="notification-badge"><?php echo $pending_count; ?></span>
                <?php endif; ?>
            </a>
            <a href="manager_dashboard.php?status=Pending"> Pending</a>
            <a href="manager_dashboard.php?status=Mgr_Approved"> Approved by Me</a>
            <a href="manager_dashboard.php?status=Mgr_Rejected"> Rejected by Me</a>
            <a href="manager_dashboard.php?status=Admin_Approved"> Admin Approved</a>
            <a href="manager_dashboard.php?status=Admin_Rejected"> Admin Rejected</a>
            
            <div class="menu-header"> SETTINGS</div>
            <a href="logout.php"> Logout</a>
        </div>
    </div>
    
    <!-- Main Content -->
    <div class="main-content">
        <!-- Header -->
        <div class="header">
            <h2>Manager Dashboard</h2>
            <div class="user-info">
                <span>Welcome, <?php echo htmlspecialchars($manager_name); ?></span>
                <div class="user-avatar">
                    <?php echo strtoupper(substr($manager_name, 0, 1)); ?>
                </div>
            </div>
        </div>
        
        <!-- Welcome Banner -->
        <div class="welcome-banner">
            <h1>Welcome back, Manager <?php echo htmlspecialchars($manager_name); ?>!! </h1>
            <p>Review pending documents, track approvals, and manage document workflows.</p>
        </div>
        
        <!-- Stats Cards -->
        <div class="stats-container">
            <div class="stat-card total">
                <div class="stat-icon">📊</div>
                <div class="stat-value"><?php echo $total_all; ?></div>
                <div class="stat-label">Total Documents</div>
            </div>
            <div class="stat-card pending">
                <div class="stat-icon">⏳</div>
                <div class="stat-value"><?php echo $total_pending; ?></div>
                <div class="stat-label">Pending Review</div>
            </div>
            <div class="stat-card approved">
                <div class="stat-icon">✅</div>
                <div class="stat-value"><?php echo $total_approved; ?></div>
                <div class="stat-label">Approved</div>
            </div>
            <div class="stat-card rejected">
                <div class="stat-icon">❌</div>
                <div class="stat-value"><?php echo $total_rejected; ?></div>
                <div class="stat-label">Rejected</div>
            </div>
        </div>
        
        <!-- Quick Actions -->
        <div class="quick-actions">
            <h3>Quick Actions</h3>
            <div class="action-buttons">
                <a href="manager_dashboard.php?status=Pending" class="action-btn-quick">
                    <span class="btn-icon">⏳</span>
                    Review Pending (<?php echo $total_pending; ?>)
                </a>
                <a href="manager_dashboard.php?status=All" class="action-btn-quick">
                    <span class="btn-icon">📋</span>
                    View All Documents
                </a>
                <a href="manager_dashboard.php?status=Mgr_Approved" class="action-btn-quick">
                    <span class="btn-icon">✅</span>
                    My Approvals
                </a>
            </div>
        </div>
        
        <!-- Filter Tabs -->
        <div class="filter-tabs">
            <a href="manager_dashboard.php?status=All" class="filter-tab <?php echo $status_filter == 'All' ? 'active' : ''; ?>">All</a>
            <a href="manager_dashboard.php?status=Pending" class="filter-tab pending <?php echo $status_filter == 'Pending' ? 'active' : ''; ?>">Pending</a>
            <a href="manager_dashboard.php?status=Mgr_Approved" class="filter-tab approved <?php echo $status_filter == 'Mgr_Approved' ? 'active' : ''; ?>">My Approved</a>
            <a href="manager_dashboard.php?status=Mgr_Rejected" class="filter-tab rejected <?php echo $status_filter == 'Mgr_Rejected' ? 'active' : ''; ?>">My Rejected</a>
            <a href="manager_dashboard.php?status=Admin_Approved" class="filter-tab approved <?php echo $status_filter == 'Admin_Approved' ? 'active' : ''; ?>">Admin Approved</a>
            <a href="manager_dashboard.php?status=Admin_Rejected" class="filter-tab rejected <?php echo $status_filter == 'Admin_Rejected' ? 'active' : ''; ?>">Admin Rejected</a>
        </div>
        
        <!-- Documents Table -->
        <div class="table-container">
            <table>
                <thead>
                    <tr>
                        <th>ID</th>
                        <th>Staff</th>
                        <th>Category</th>
                        <th>File</th>
                        <th>Status</th>
                        <th>Alert</th>
                        <th>Manager Note</th>
                        <th>Admin Note</th>
                        <th>Action</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if ($result && $result->num_rows > 0): ?>
                        <?php while ($row = $result->fetch_assoc()): ?>
                            <tr>
                                <td>#<?php echo (int)$row['id']; ?></td>
                                <td>
                                    <span style="background: #e3f2fd; padding: 4px 8px; border-radius: 4px;">
                                        <?php echo htmlspecialchars($row['staff_name'] ?? 'N/A'); ?>
                                    </span>
                                </td>
                                <td>
                                    <span style="background: #fff3e0; padding: 4px 8px; border-radius: 4px;">
                                        <?php echo htmlspecialchars($row['category'] ?? 'General'); ?>
                                    </span>
                                </td>
                                <td>
                                    <a href="#" onclick="confirmView('<?php echo htmlspecialchars($row['file_path']); ?>'); return false;" class="file-link">
                                        <span class="file-icon">📄</span>
                                        View Document
                                    </a>
                                </td>
                                <td>
                                    <span class="status-badge status-<?php 
                                        echo strtolower(str_replace('_', '-', $row['status'])); 
                                    ?>">
                                        <?php 
                                        $status = $row['status'];
                                        if ($status == 'Mgr_Approved') echo 'Manager Approved';
                                        elseif ($status == 'Mgr_Rejected') echo 'Manager Rejected';
                                        elseif ($status == 'Admin_Approved') echo 'Admin Approved';
                                        elseif ($status == 'Admin_Rejected') echo 'Admin Rejected';
                                        else echo $status;
                                        ?>
                                    </span>
                                </td>
                                <td>
                                    <?php if (!empty($row['alert_message'])): ?>
                                        <?php 
                                        $alert_msg = $row['alert_message'];
                                        $is_danger = stripos($alert_msg, 'Danger') !== false;
                                        $alertClass = $is_danger ? 'alert-danger' : 'alert-safe';
                                        ?>
                                        <span 
                                            class="<?php echo $alertClass; ?>"
                                            style="cursor: pointer;"
                                            onclick="showAlertInfo('<?php echo htmlspecialchars($row['file_name']); ?>', '<?php echo htmlspecialchars($alert_msg); ?>')">
                                            <?php 
                                            echo strlen($alert_msg) > 20 ? substr($alert_msg, 0, 20) . '...' : $alert_msg;
                                            ?>
                                        </span>
                                    <?php else: ?>
                                        <span class="alert-safe">-</span>
                                    <?php endif; ?>
                                </td>
                                <td><?php echo htmlspecialchars($row['manager_note'] ?? '-'); ?></td>
                                <td><?php echo htmlspecialchars($row['admin_note'] ?? '-'); ?></td>
                                <td>
                                    <?php if ($row['status'] == 'Pending'): ?>
                                        <!-- FIXED: Form now uses manager_action.php and properly passes alert message -->
                                        <form method="POST" action="manager_action.php" class="action-form">
                                            <input type="hidden" name="doc_id" value="<?php echo (int)$row['id']; ?>">
                                            <input type="text" name="note" class="action-input" placeholder="Note" required>
                                            <input type="hidden" name="alert" value="<?php echo htmlspecialchars($row['alert_message'] ?? ''); ?>">
                                            <input type="hidden" name="action" class="action-value">
                                            <button type="submit" class="action-btn approve" onclick="confirmAction(this.form, 'approve'); return false;">✓ Approve</button>
                                            <button type="submit" class="action-btn reject" onclick="confirmAction(this.form, 'reject'); return false;">✗ Reject</button>
                                        </form>
                                    <?php elseif ($row['status'] == 'Mgr_Approved'): ?>
                                        <span style="color: #27ae60; font-weight: 600;">✓ Approved by you</span>
                                    <?php elseif ($row['status'] == 'Mgr_Rejected'): ?>
                                        <span style="color: #c0392b; font-weight: 600;">✗ Rejected by you</span>
                                    <?php else: ?>
                                        <span style="color: #999;">-</span>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endwhile; ?>
                    <?php else: ?>
                        <tr>
                            <td colspan="9" class="empty-state">
                                <div>📂 No documents found</div>
                                <p style="margin-top: 10px; color: #999;">
                                    <?php if ($status_filter != 'All'): ?>
                                        No documents with status "<?php echo htmlspecialchars($status_filter); ?>"
                                    <?php else: ?>
                                        No documents have been uploaded yet
                                    <?php endif; ?>
                                </p>
                            </td>
                        </tr>
                    <?php endif; ?>
                </tbody>
            </table>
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
            confirmBtn.className = `warning-btn ${options.confirmClass || 'approve'}`;
            
            // Set callback
            currentCallback = options.callback;
            
            // Show modal
            warningModal.classList.add('show');
        }
        
        // Show alert information for documents
        function showAlertInfo(fileName, alertMessage) {
            const isDanger = alertMessage.toLowerCase().includes('danger');
            const icon = isDanger ? '⚠️' : '✅';
            const title = isDanger ? 'File Contains Threat' : 'File Status';
            
            showWarning({
                icon: icon,
                title: title,
                message: alertMessage,
                bullets: isDanger
                    ? [
                        'This file has been flagged as potentially dangerous',
                        'Please review before approving',
                        'Takes precedence over other decisions',
                        'Document should be rejected'
                      ]
                    : [
                        'This file has passed security checks',
                        'No threats detected',
                        'Safe to approve and forward to admin',
                        'You can proceed with document approval'
                      ],
                confirmClass: isDanger ? 'confirm' : 'approve',
                confirmText: 'OK'
            });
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
        
        // Create and show loading overlay
        function showLoadingOverlay() {
            // Remove existing overlay if any
            const existingOverlay = document.getElementById('loadingOverlay');
            if (existingOverlay) {
                existingOverlay.remove();
            }
            
            // Create overlay
            const overlay = document.createElement('div');
            overlay.id = 'loadingOverlay';
            
            // Create loading content
            const loadingContent = document.createElement('div');
            loadingContent.className = 'loading-content';
            
            // Add loading spinner and text
            loadingContent.innerHTML = `
                <div class="loading-spinner">⏳</div>
                <h3 class="loading-title">Processing Request...</h3>
                <p class="loading-text">Please wait while we process your request</p>
                <div class="progress-container">
                    <div class="progress-bar"></div>
                </div>
            `;
            
            overlay.appendChild(loadingContent);
            document.body.appendChild(overlay);
        }
        
        // Confirm action before submit with warning
        function confirmAction(form, action) {
            const note = form.note.value.trim();
            
            if (!note) {
                showWarning({
                    icon: '⚠️',
                    title: 'Missing Note!',
                    message: 'Please enter a manager note before proceeding.',
                    bullets: [
                        'Manager notes are required for all actions',
                        'This helps track decision reasons',
                        'Notes are visible to staff and admin'
                    ],
                    confirmClass: 'cancel',
                    confirmText: 'OK',
                    callback: function() {
                        // Just close modal
                    }
                });
                return false;
            }
            
            let options = {
                icon: action === 'approve' ? '✅' : '❌',
                title: action === 'approve' ? 'Approve Document?' : 'Reject Document?',
                message: action === 'approve' 
                    ? 'You are about to APPROVE this document as Manager.'
                    : 'You are about to REJECT this document as Manager.',
                bullets: action === 'approve' 
                    ? [
                        'This document will be marked as Manager Approved',
                        'It will be sent to Admin for final approval',
                        'Your decision will be recorded in the system',
                        'The staff member will be notified'
                      ]
                    : [
                        'This document will be marked as Manager Rejected',
                        'The staff member will be notified immediately',
                        'Rejected documents cannot be resubmitted automatically',
                        'Please provide clear rejection reason'
                      ],
                confirmClass: action === 'approve' ? 'approve' : 'confirm',
                confirmText: action === 'approve' ? 'Yes, Approve' : 'Yes, Reject',
                callback: function() {
                    // Prepare form data
                    const formData = new FormData(form);
                    formData.set('action', action);
                    
                    // Show loading overlay
                    showLoadingOverlay();
                    
                    // Submit via fetch to handle JSON response
                    fetch('manager_action.php', {
                        method: 'POST',
                        body: formData
                    })
                    .then(response => response.json())
                    .then(data => {
                        const overlay = document.getElementById('loadingOverlay');
                        if (overlay) overlay.remove();
                        
                        if (data.success) {
                            showWarning({
                                icon: '✅',
                                title: 'Success!',
                                message: data.message,
                                bullets: [
                                    'Document status has been updated',
                                    'Changes saved to database',
                                    'Staff will be notified'
                                ],
                                confirmClass: 'approve',
                                confirmText: 'OK',
                                callback: function() {
                                    if (data.redirect) {
                                        window.location.href = data.redirect;
                                    } else {
                                        location.reload();
                                    }
                                }
                            });
                        } else {
                            showWarning({
                                icon: '❌',
                                title: 'Error',
                                message: data.message || 'Failed to update document',
                                bullets: ['Please try again', 'Contact administrator if problem persists'],
                                confirmClass: 'confirm',
                                confirmText: 'OK'
                            });
                        }
                    })
                    .catch(error => {
                        const overlay = document.getElementById('loadingOverlay');
                        if (overlay) overlay.remove();
                        
                        showWarning({
                            icon: '❌',
                            title: 'Error',
                            message: 'Network error. Please try again.',
                            bullets: ['Check your connection', 'Try submitting again'],
                            confirmClass: 'confirm',
                            confirmText: 'OK'
                        });
                    });
                }
            };
            
            showWarning(options);
            return false; // Prevent default form submission
        }
        
        // Warning for viewing files
        function confirmView(filePath) {
            showWarning({
                icon: '👁️',
                title: 'View Document',
                message: 'You are about to view a document.',
                bullets: [
                    'Ensure you have proper authorization',
                    'Document content may be confidential',
                    'Your access will be logged for security',
                    'Do not share sensitive information'
                ],
                confirmClass: 'approve',
                confirmText: 'View Document',
                callback: function() {
                    window.open(filePath, '_blank');
                }
            });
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
        
        // Warning for leaving page with unsaved changes
        let formChanged = false;
        
        document.querySelectorAll('.action-input').forEach(input => {
            input.addEventListener('change', function() {
                formChanged = true;
            });
        });
        
        window.addEventListener('beforeunload', function(e) {
            if (formChanged) {
                const message = '⚠️ You have unsaved changes! Leaving now will lose your input.';
                e.returnValue = message;
                return message;
            }
        });
        
        // Keyboard shortcut for Escape
        document.addEventListener('keydown', function(e) {
            if (e.key === 'Escape') {
                warningModal.classList.remove('show');
            }
        });
    </script>
</body>
</html>
<?php
$stmt->close();
$stats_result->close();
?>