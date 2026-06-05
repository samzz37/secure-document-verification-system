<?php
session_start();
require_once 'db_connect.php';

$conn = db();

// Admin Access Check
if (!isset($_SESSION['user_id']) || $_SESSION['role'] != 'admin') {
    header("Location: login.php");
    exit();
}

$admin_name = $_SESSION['username'] ?? 'Admin';
$msg = '';
$msg_type = '';

// Handle Add / Edit / Delete
if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    $action = $_POST['action'] ?? '';
    $user_id = isset($_POST['user_id']) ? (int)$_POST['user_id'] : 0;
    $username = trim($_POST['username'] ?? '');
    $role = $_POST['role'] ?? '';
    $password = $_POST['password'] ?? '';
    $email = trim($_POST['email'] ?? '');
    $name = trim($_POST['name'] ?? '');
    
    if ($action == 'add') {
        // Validate required fields
        if (empty($username) || empty($password) || empty($role)) {
            $msg = "Username, password and role are required";
            $msg_type = "error";
        } else {
            // Check if username exists
            $check_stmt = $conn->prepare("SELECT id FROM users WHERE username = ?");
            $check_stmt->bind_param("s", $username);
            $check_stmt->execute();
            $check_result = $check_stmt->get_result();
            
            if ($check_result->num_rows > 0) {
                $msg = "Username already exists";
                $msg_type = "error";
            } else {
                $stmt = $conn->prepare("INSERT INTO users (name, email, username, password, role, created_at) VALUES (?, ?, ?, ?, ?, NOW())");
                $stmt->bind_param("sssss", $name, $email, $username, $password, $role);
                
                if ($stmt->execute()) {
                    $msg = "User added successfully!";
                    $msg_type = "success";
                } else {
                    $msg = "Failed to add user: " . $conn->error;
                    $msg_type = "error";
                }
                $stmt->close();
            }
            $check_stmt->close();
        }
        
    } elseif ($action == 'edit' && $user_id > 0) {
        // Don't allow editing own account from this page to prevent lockout
        if ($user_id == $_SESSION['user_id']) {
            $msg = "Cannot edit your own account here. Use Profile page.";
            $msg_type = "error";
        } else {
            if (!empty($password)) {
                // Update with password
                $stmt = $conn->prepare("UPDATE users SET name = ?, email = ?, username = ?, role = ?, password = ? WHERE id = ?");
                $stmt->bind_param("sssssi", $name, $email, $username, $role, $password, $user_id);
            } else {
                // Update without password
                $stmt = $conn->prepare("UPDATE users SET name = ?, email = ?, username = ?, role = ? WHERE id = ?");
                $stmt->bind_param("ssssi", $name, $email, $username, $role, $user_id);
            }
            
            if ($stmt->execute()) {
                $msg = "User updated successfully!";
                $msg_type = "success";
            } else {
                $msg = "Failed to update user: " . $conn->error;
                $msg_type = "error";
            }
            $stmt->close();
        }
        
    } elseif ($action == 'delete' && $user_id > 0) {
        // Don't allow deleting own account
        if ($user_id == $_SESSION['user_id']) {
            $msg = "Cannot delete your own account";
            $msg_type = "error";
        } else {
            $stmt = $conn->prepare("DELETE FROM users WHERE id = ?");
            $stmt->bind_param("i", $user_id);
            
            if ($stmt->execute()) {
                $msg = "User deleted successfully!";
                $msg_type = "success";
            } else {
                $msg = "Failed to delete user: " . $conn->error;
                $msg_type = "error";
            }
            $stmt->close();
        }
    }
    
    // Redirect to avoid form resubmission
    if (!empty($msg)) {
        header("Location: users.php?msg=" . urlencode($msg) . "&type=" . $msg_type);
        exit();
    } else {
        header("Location: users.php");
        exit();
    }
}

// Handle message from redirect
if (isset($_GET['msg'])) {
    $msg = urldecode($_GET['msg']);
    $msg_type = $_GET['type'] ?? 'info';
}

// Fetch Users with document counts
$result = $conn->query("
    SELECT u.*, 
           COUNT(d.id) as document_count,
           SUM(CASE WHEN d.status = 'Pending' THEN 1 ELSE 0 END) as pending_count
    FROM users u
    LEFT JOIN documents d ON u.id = d.staff_id
    GROUP BY u.id
    ORDER BY u.role, u.created_at DESC
");

// Get summary statistics
$stats_sql = "SELECT 
    COUNT(*) as total_users,
    SUM(CASE WHEN role = 'admin' THEN 1 ELSE 0 END) as admin_count,
    SUM(CASE WHEN role = 'manager' THEN 1 ELSE 0 END) as manager_count,
    SUM(CASE WHEN role = 'staff' THEN 1 ELSE 0 END) as staff_count
    FROM users";
$stats_result = $conn->query($stats_sql);
$stats = $stats_result->fetch_assoc();

// Get current user for edit modal
$edit_user = null;
if (isset($_GET['edit'])) {
    $edit_id = (int)$_GET['edit'];
    $edit_stmt = $conn->prepare("SELECT * FROM users WHERE id = ?");
    $edit_stmt->bind_param("i", $edit_id);
    $edit_stmt->execute();
    $edit_result = $edit_stmt->get_result();
    $edit_user = $edit_result->fetch_assoc();
    $edit_stmt->close();
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>User Management - Admin Panel</title>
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
            background: linear-gradient(180deg, #8e44ad 0%, #6c3483 100%);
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
            color: #8e44ad;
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
            background: linear-gradient(135deg, #8e44ad, #6c3483);
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            color: white;
            font-weight: bold;
            font-size: 18px;
        }
        
        /* Alert Message */
        .alert {
            padding: 15px 20px;
            border-radius: 8px;
            margin-bottom: 25px;
            display: flex;
            align-items: center;
            gap: 12px;
            animation: slideIn 0.3s ease-out;
        }
        
        @keyframes slideIn {
            from {
                opacity: 0;
                transform: translateY(-10px);
            }
            to {
                opacity: 1;
                transform: translateY(0);
            }
        }
        
        .alert.success {
            background: #d4edda;
            color: #155724;
            border-left: 4px solid #28a745;
        }
        
        .alert.error {
            background: #f8d7da;
            color: #721c24;
            border-left: 4px solid #dc3545;
        }
        
        .alert.info {
            background: #d1ecf1;
            color: #0c5460;
            border-left: 4px solid #17a2b8;
        }
        
        .alert-icon {
            font-size: 20px;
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
        
        .stat-card.total::before { background: #8e44ad; }
        .stat-card.admin::before { background: #8e44ad; }
        .stat-card.manager::before { background: #e67e22; }
        .stat-card.staff::before { background: #3498db; }
        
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
        
        /* Action Bar */
        .action-bar {
            background: white;
            padding: 20px;
            border-radius: 12px;
            margin-bottom: 25px;
            display: flex;
            justify-content: space-between;
            align-items: center;
            flex-wrap: wrap;
            gap: 15px;
            box-shadow: 0 2px 5px rgba(0,0,0,0.05);
        }
        
        .add-btn {
            background: linear-gradient(135deg, #8e44ad, #6c3483);
            color: white;
            border: none;
            padding: 12px 25px;
            border-radius: 8px;
            font-size: 15px;
            font-weight: 600;
            cursor: pointer;
            display: flex;
            align-items: center;
            gap: 8px;
            transition: all 0.3s;
        }
        
        .add-btn:hover {
            transform: translateY(-2px);
            box-shadow: 0 5px 15px rgba(142, 68, 173, 0.3);
        }
        
        .search-box {
            display: flex;
            align-items: center;
            gap: 10px;
            background: #f8f9fa;
            padding: 5px 15px;
            border-radius: 25px;
            border: 1px solid #e0e0e0;
        }
        
        .search-box input {
            border: none;
            background: none;
            padding: 10px 5px;
            width: 250px;
            outline: none;
            font-size: 14px;
        }
        
        .search-box span {
            color: #999;
        }
        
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
        
        /* Role Badges */
        .role-badge {
            padding: 6px 12px;
            border-radius: 25px;
            font-size: 12px;
            font-weight: 600;
            display: inline-block;
            text-align: center;
        }
        
        .role-admin {
            background: #8e44ad;
            color: white;
        }
        
        .role-manager {
            background: #e67e22;
            color: white;
        }
        
        .role-staff {
            background: #3498db;
            color: white;
        }
        
        /* Status Indicators */
        .status-indicator {
            display: inline-block;
            width: 10px;
            height: 10px;
            border-radius: 50%;
            margin-right: 5px;
        }
        
        .status-active {
            background: #28a745;
            box-shadow: 0 0 5px #28a745;
        }
        
        .status-inactive {
            background: #dc3545;
        }
        
        /* Action Buttons */
        .action-buttons {
            display: flex;
            gap: 5px;
            flex-wrap: wrap;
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
            text-decoration: none;
            display: inline-flex;
            align-items: center;
            gap: 4px;
        }
        
        .action-btn.edit {
            background: #f39c12;
        }
        
        .action-btn.edit:hover {
            background: #e67e22;
        }
        
        .action-btn.delete {
            background: #e74c3c;
        }
        
        .action-btn.delete:hover {
            background: #c0392b;
        }
        
        .action-btn.view {
            background: #3498db;
        }
        
        .action-btn.view:hover {
            background: #2980b9;
        }
        
        .action-btn:disabled {
            opacity: 0.5;
            cursor: not-allowed;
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
            color: #e74c3c;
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
        
        .warning-btn.delete {
            background: #e74c3c;
            color: white;
        }
        
        .warning-btn.delete:hover {
            background: #c0392b;
            transform: translateY(-2px);
            box-shadow: 0 5px 15px rgba(231, 76, 60, 0.3);
        }
        
        .warning-btn.primary {
            background: #8e44ad;
            color: white;
        }
        
        .warning-btn.primary:hover {
            background: #6c3483;
        }
        
        /* Modal */
        .modal {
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
        
        .modal.show {
            display: flex;
            animation: fadeIn 0.3s;
        }
        
        .modal-content {
            background: white;
            border-radius: 15px;
            width: 90%;
            max-width: 500px;
            max-height: 90vh;
            overflow-y: auto;
            box-shadow: 0 20px 60px rgba(0,0,0,0.3);
            animation: slideUp 0.3s;
        }
        
        .modal-header {
            background: linear-gradient(135deg, #8e44ad, #6c3483);
            color: white;
            padding: 20px 25px;
            border-radius: 15px 15px 0 0;
            display: flex;
            justify-content: space-between;
            align-items: center;
        }
        
        .modal-header h3 {
            font-size: 18px;
            display: flex;
            align-items: center;
            gap: 8px;
        }
        
        .close-btn {
            background: none;
            border: none;
            color: white;
            font-size: 24px;
            cursor: pointer;
            opacity: 0.8;
            transition: opacity 0.3s;
        }
        
        .close-btn:hover {
            opacity: 1;
        }
        
        .modal-body {
            padding: 25px;
        }
        
        .form-group {
            margin-bottom: 20px;
        }
        
        .form-label {
            display: block;
            margin-bottom: 8px;
            color: #333;
            font-weight: 600;
            font-size: 14px;
        }
        
        .form-control {
            width: 100%;
            padding: 12px 15px;
            border: 2px solid #e0e0e0;
            border-radius: 8px;
            font-size: 14px;
            transition: all 0.3s;
        }
        
        .form-control:focus {
            outline: none;
            border-color: #8e44ad;
            box-shadow: 0 0 0 3px rgba(142, 68, 173, 0.1);
        }
        
        select.form-control {
            appearance: none;
            background-image: url("data:image/svg+xml;charset=UTF-8,%3csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 24 24' fill='none' stroke='currentColor' stroke-width='2' stroke-linecap='round' stroke-linejoin='round'%3e%3cpolyline points='6 9 12 15 18 9'%3e%3c/polyline%3e%3c/svg%3e");
            background-repeat: no-repeat;
            background-position: right 15px center;
            background-size: 15px;
        }
        
        .password-hint {
            font-size: 12px;
            color: #999;
            margin-top: 5px;
        }
        
        .modal-footer {
            padding: 20px 25px;
            border-top: 1px solid #eee;
            display: flex;
            justify-content: flex-end;
            gap: 10px;
        }
        
        .btn {
            padding: 10px 20px;
            border: none;
            border-radius: 6px;
            font-size: 14px;
            font-weight: 600;
            cursor: pointer;
            transition: all 0.3s;
        }
        
        .btn-primary {
            background: linear-gradient(135deg, #8e44ad, #6c3483);
            color: white;
        }
        
        .btn-primary:hover {
            transform: translateY(-2px);
            box-shadow: 0 5px 15px rgba(142, 68, 173, 0.3);
        }
        
        .btn-secondary {
            background: #95a5a6;
            color: white;
        }
        
        .btn-secondary:hover {
            background: #7f8c8d;
        }
        
        .btn-danger {
            background: #e74c3c;
            color: white;
        }
        
        .btn-danger:hover {
            background: #c0392b;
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
            
            .action-bar {
                flex-direction: column;
                align-items: stretch;
            }
            
            .search-box input {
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
            <div class="warning-title" id="warningTitle">Critical Warning!</div>
            <div class="warning-message" id="warningMessage">This action cannot be undone.</div>
            <div class="warning-bullets" id="warningBullets">
                <ul id="bulletList"></ul>
            </div>
            <div class="warning-buttons">
                <button class="warning-btn cancel" id="cancelBtn">Cancel</button>
                <button class="warning-btn delete" id="confirmBtn">Confirm Delete</button>
            </div>
        </div>
    </div>

    <!-- Sidebar -->
    <div class="sidebar">
        <div class="sidebar-header">
            <h3>Admin Panel</h3>
            <p><?php echo htmlspecialchars($admin_name); ?></p>
        </div>
        
        <div class="sidebar-menu">
            <div class="menu-header"> MAIN</div>
            <a href="admin_dashboard.php"> Dashboard</a>
            <a href="users.php" class="active"> Users</a>
            
            <div class="menu-header"> DOCUMENTS</div>
            <a href="admin_dashboard.php?status=All"> All Documents</a>
            <a href="admin_dashboard.php?status=Pending"> Pending</a>
            <a href="admin_dashboard.php?status=Admin_Approved"> Approved</a>
            <a href="admin_dashboard.php?status=Admin_Rejected"> Rejected</a>
            
            <div class="menu-header"> SETTINGS</div>
            <a href="admin_profile.php"> Profile</a>
            <a href="logout.php"> Logout</a>
        </div>
    </div>
    
    <!-- Main Content -->
    <div class="main-content">
        <!-- Header -->
        <div class="header">
            <h2>User Management</h2>
            <div class="user-info">
                <span>Welcome, <?php echo htmlspecialchars($admin_name); ?></span>
                <div class="user-avatar">
                    <?php echo strtoupper(substr($admin_name, 0, 1)); ?>
                </div>
            </div>
        </div>
        
        <!-- Alert Message -->
        <?php if (!empty($msg)): ?>
            <div class="alert <?php echo $msg_type; ?>">
                <span class="alert-icon">
                    <?php 
                    if ($msg_type == 'success') echo '✅';
                    elseif ($msg_type == 'error') echo '❌';
                    else echo 'ℹ️';
                    ?>
                </span>
                <?php echo htmlspecialchars($msg); ?>
            </div>
        <?php endif; ?>
        
        <!-- Stats Cards -->
        <div class="stats-container">
            <div class="stat-card total">
                <div class="stat-icon">👥</div>
                <div class="stat-value"><?php echo (int)($stats['total_users'] ?? 0); ?></div>
                <div class="stat-label">Total Users</div>
            </div>
            <div class="stat-card admin">
                <div class="stat-icon">👑</div>
                <div class="stat-value"><?php echo (int)($stats['admin_count'] ?? 0); ?></div>
                <div class="stat-label">Admins</div>
            </div>
            <div class="stat-card manager">
                <div class="stat-icon">👔</div>
                <div class="stat-value"><?php echo (int)($stats['manager_count'] ?? 0); ?></div>
                <div class="stat-label">Managers</div>
            </div>
            <div class="stat-card staff">
                <div class="stat-icon">👤</div>
                <div class="stat-value"><?php echo (int)($stats['staff_count'] ?? 0); ?></div>
                <div class="stat-label">Staff</div>
            </div>
        </div>
        
        <!-- Action Bar -->
        <div class="action-bar">
            <button class="add-btn" onclick="openAddModal()">
                <span>➕</span>
                Add New User
            </button>
            
            <div class="search-box">
                <span>🔍</span>
                <input type="text" id="searchInput" placeholder="Search users..." onkeyup="searchTable()">
            </div>
        </div>
        
        <!-- Users Table -->
        <div class="table-container">
            <table id="usersTable">
                <thead>
                    <tr>
                        <th>ID</th>
                        <th>Name</th>
                        <th>Username</th>
                        <th>Email</th>
                        <th>Role</th>
                        <th>Documents</th>
                        <th>Pending</th>
                        <th>Joined</th>
                        <th>Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if ($result && $result->num_rows > 0): ?>
                        <?php while ($row = $result->fetch_assoc()): ?>
                            <tr>
                                <td>#<?php echo (int)$row['id']; ?></td>
                                <td>
                                    <div style="display: flex; align-items: center; gap: 8px;">
                                        <div style="width: 32px; height: 32px; background: <?php 
                                            if ($row['role'] == 'admin') echo '#8e44ad';
                                            elseif ($row['role'] == 'manager') echo '#e67e22';
                                            else echo '#3498db';
                                        ?>; border-radius: 50%; display: flex; align-items: center; justify-content: center; color: white; font-weight: bold;">
                                            <?php echo strtoupper(substr($row['name'] ?? $row['username'], 0, 1)); ?>
                                        </div>
                                        <?php echo htmlspecialchars($row['name'] ?? '-'); ?>
                                    </div>
                                </td>
                                <td><?php echo htmlspecialchars($row['username']); ?></td>
                                <td><?php echo htmlspecialchars($row['email'] ?? '-'); ?></td>
                                <td>
                                    <span class="role-badge role-<?php echo $row['role']; ?>">
                                        <?php echo ucfirst($row['role']); ?>
                                    </span>
                                </td>
                                <td>
                                    <span style="font-weight: 600; color: #8e44ad;">
                                        <?php echo (int)($row['document_count'] ?? 0); ?>
                                    </span>
                                </td>
                                <td>
                                    <?php if (($row['pending_count'] ?? 0) > 0): ?>
                                        <span style="background: #fff3cd; color: #856404; padding: 4px 8px; border-radius: 4px; font-size: 11px;">
                                            <?php echo (int)$row['pending_count']; ?> pending
                                        </span>
                                    <?php else: ?>
                                        <span style="color: #999;">-</span>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <span style="font-size: 12px; color: #666;">
                                        <?php echo date('d M Y', strtotime($row['created_at'])); ?>
                                    </span>
                                </td>
                                <td>
                                    <div class="action-buttons">
                                        <?php if ($row['id'] != $_SESSION['user_id']): ?>
                                            <button class="action-btn edit" onclick="openEditModal(<?php echo $row['id']; ?>)">
                                                ✏️ Edit
                                            </button>
                                            <button class="action-btn delete" onclick="confirmUserDelete(<?php echo $row['id']; ?>, '<?php echo htmlspecialchars($row['username']); ?>')">
                                                🗑️ Delete
                                            </button>
                                        <?php else: ?>
                                            <span style="color: #999; font-size: 12px;">(You)</span>
                                        <?php endif; ?>
                                    </div>
                                </td>
                            </tr>
                        <?php endwhile; ?>
                    <?php else: ?>
                        <tr>
                            <td colspan="9" class="empty-state">
                                <div>👥 No users found</div>
                                <p style="margin-top: 10px;">Click "Add New User" to create one</p>
                            </td>
                        </tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
    
    <!-- Add User Modal -->
    <div class="modal" id="addModal">
        <div class="modal-content">
            <div class="modal-header">
                <h3>➕ Add New User</h3>
                <button class="close-btn" onclick="closeAddModal()">&times;</button>
            </div>
            <form method="POST" id="addUserForm">
                <div class="modal-body">
                    <input type="hidden" name="action" value="add">
                    
                    <div class="form-group">
                        <label class="form-label">Full Name</label>
                        <input type="text" name="name" class="form-control" placeholder="Enter full name" id="addName">
                    </div>
                    
                    <div class="form-group">
                        <label class="form-label">Email</label>
                        <input type="email" name="email" class="form-control" placeholder="Enter email address" id="addEmail">
                    </div>
                    
                    <div class="form-group">
                        <label class="form-label">Username <span style="color: #dc3545;">*</span></label>
                        <input type="text" name="username" class="form-control" placeholder="Enter username" required id="addUsername">
                    </div>
                    
                    <div class="form-group">
                        <label class="form-label">Password <span style="color: #dc3545;">*</span></label>
                        <input type="password" name="password" class="form-control" placeholder="Enter password" required id="addPassword">
                        <div class="password-hint">Minimum 6 characters recommended</div>
                    </div>
                    
                    <div class="form-group">
                        <label class="form-label">Role <span style="color: #dc3545;">*</span></label>
                        <select name="role" class="form-control" required id="addRole">
                            <option value="">Select Role</option>
                            <option value="admin">Administrator</option>
                            <option value="manager">Manager</option>
                            <option value="staff">Staff</option>
                        </select>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" onclick="closeAddModal()">Cancel</button>
                    <button type="submit" class="btn btn-primary" onclick="return validateAddForm()">Add User</button>
                </div>
            </form>
        </div>
    </div>
    
    <!-- Edit User Modal -->
    <div class="modal" id="editModal">
        <div class="modal-content">
            <div class="modal-header">
                <h3>✏️ Edit User</h3>
                <button class="close-btn" onclick="closeEditModal()">&times;</button>
            </div>
            <form method="POST" id="editUserForm">
                <div class="modal-body">
                    <input type="hidden" name="action" value="edit">
                    <input type="hidden" name="user_id" id="edit_user_id">
                    
                    <div class="form-group">
                        <label class="form-label">Full Name</label>
                        <input type="text" name="name" id="edit_name" class="form-control" placeholder="Enter full name">
                    </div>
                    
                    <div class="form-group">
                        <label class="form-label">Email</label>
                        <input type="email" name="email" id="edit_email" class="form-control" placeholder="Enter email address">
                    </div>
                    
                    <div class="form-group">
                        <label class="form-label">Username <span style="color: #dc3545;">*</span></label>
                        <input type="text" name="username" id="edit_username" class="form-control" required>
                    </div>
                    
                    <div class="form-group">
                        <label class="form-label">New Password (leave blank to keep current)</label>
                        <input type="password" name="password" class="form-control" id="editPassword" placeholder="Enter new password">
                        <div class="password-hint">Only fill if you want to change password</div>
                    </div>
                    
                    <div class="form-group">
                        <label class="form-label">Role <span style="color: #dc3545;">*</span></label>
                        <select name="role" id="edit_role" class="form-control" required>
                            <option value="admin">Administrator</option>
                            <option value="manager">Manager</option>
                            <option value="staff">Staff</option>
                        </select>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" onclick="closeEditModal()">Cancel</button>
                    <button type="submit" class="btn btn-primary" onclick="return validateEditForm()">Save Changes</button>
                </div>
            </form>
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
            confirmBtn.className = `warning-btn ${options.confirmClass || 'delete'}`;
            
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
        
        // Confirm user delete with warning
        function confirmUserDelete(userId, username) {
            showWarning({
                icon: '🚫',
                title: 'DELETE USER: ' + username,
                message: 'You are about to permanently delete this user account.',
                bullets: [
                    'This action is PERMANENT and CANNOT be undone',
                    'All documents uploaded by this user will be DELETED',
                    'Any pending approvals will be CANCELLED',
                    'The user will lose access immediately',
                    'This action will be logged for audit'
                ],
                confirmClass: 'delete',
                confirmText: 'Yes, Permanently Delete',
                callback: function() {
                    // Create and submit delete form
                    const form = document.createElement('form');
                    form.method = 'POST';
                    form.style.display = 'none';
                    
                    const userInput = document.createElement('input');
                    userInput.name = 'user_id';
                    userInput.value = userId;
                    
                    const actionInput = document.createElement('input');
                    actionInput.name = 'action';
                    actionInput.value = 'delete';
                    
                    form.appendChild(userInput);
                    form.appendChild(actionInput);
                    document.body.appendChild(form);
                    form.submit();
                }
            });
        }
        
        // Validate add user form
        function validateAddForm() {
            const username = document.getElementById('addUsername').value;
            const password = document.getElementById('addPassword').value;
            const role = document.getElementById('addRole').value;
            
            if (!username || !password || !role) {
                alert('Please fill in all required fields (Username, Password, Role)');
                return false;
            }
            
            if (password.length < 6) {
                return confirm('Password is less than 6 characters. This is not recommended. Do you want to continue anyway?');
            }
            
            return true;
        }
        
        // Validate edit user form - SIMPLIFIED VERSION
        function validateEditForm() {
            const newPassword = document.getElementById('editPassword').value;
            
            if (newPassword && newPassword.length < 6) {
                alert('Password must be at least 6 characters');
                return false;
            }
            
            // Simple confirmation dialog
            return confirm('Are you sure you want to update this user?');
        }
        
        // Search functionality
        function searchTable() {
            const input = document.getElementById('searchInput');
            const filter = input.value.toLowerCase();
            const table = document.getElementById('usersTable');
            const rows = table.getElementsByTagName('tr');
            
            for (let i = 1; i < rows.length; i++) {
                const row = rows[i];
                if (!row) continue;
                
                const name = row.cells[1]?.textContent.toLowerCase() || '';
                const username = row.cells[2]?.textContent.toLowerCase() || '';
                const email = row.cells[3]?.textContent.toLowerCase() || '';
                
                if (name.includes(filter) || username.includes(filter) || email.includes(filter)) {
                    row.style.display = '';
                } else {
                    row.style.display = 'none';
                }
            }
        }
        
        // Add Modal functions
        function openAddModal() {
            document.getElementById('addModal').classList.add('show');
        }
        
        function closeAddModal() {
            document.getElementById('addModal').classList.remove('show');
        }
        
        // Edit Modal functions
        function openEditModal(userId) {
            // Fetch user data via AJAX
            fetch(`get_user.php?id=${userId}`)
                .then(response => response.json())
                .then(data => {
                    if (data.success) {
                        document.getElementById('edit_user_id').value = data.user.id;
                        document.getElementById('edit_name').value = data.user.name || '';
                        document.getElementById('edit_email').value = data.user.email || '';
                        document.getElementById('edit_username').value = data.user.username;
                        document.getElementById('edit_role').value = data.user.role;
                        
                        document.getElementById('editModal').classList.add('show');
                    } else {
                        alert('Failed to load user data: ' + (data.error || 'Unknown error'));
                    }
                })
                .catch(error => {
                    console.error('Error:', error);
                    alert('Error loading user data. Please try again.');
                });
        }
        
        function closeEditModal() {
            document.getElementById('editModal').classList.remove('show');
        }
        
        // Close modals when clicking outside
        window.onclick = function(event) {
            if (event.target.classList.contains('modal')) {
                event.target.classList.remove('show');
            }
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
        
        // Keyboard shortcuts
        document.addEventListener('keydown', function(e) {
            if (e.key === 'Escape') {
                closeAddModal();
                closeEditModal();
                warningModal.classList.remove('show');
            }
        });
    </script>
</body>
</html>
<?php
$result->close();
$stats_result->close();
?>