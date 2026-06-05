<?php
session_start();
require_once 'db_connect.php';

$conn = db();

// Access Control - Only admin can access
if (!isset($_SESSION['user_id']) || $_SESSION['role'] != 'admin') {
    header("Location: login.php");
    exit();
}

$admin_id = (int)$_SESSION['user_id'];
$admin_name = $_SESSION['username'] ?? 'Admin';
$msg = '';
$msg_type = '';

// Fetch current admin details
$stmt = $conn->prepare("SELECT id, username, email, created_at FROM users WHERE id = ? AND role = 'admin'");
$stmt->bind_param("i", $admin_id);
$stmt->execute();
$result = $stmt->get_result();
$admin = $result->fetch_assoc();
$stmt->close();

if (!$admin) {
    // Invalid admin - logout
    session_destroy();
    header("Location: login.php");
    exit();
}

// Handle profile update
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $email = trim($_POST['email'] ?? '');
    $current_password = $_POST['current_password'] ?? '';
    $new_password = $_POST['new_password'] ?? '';
    $confirm_password = $_POST['confirm_password'] ?? '';
    
    // Validate email
    if (empty($email)) {
        $msg = "Email is required";
        $msg_type = "error";
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $msg = "Invalid email format";
        $msg_type = "error";
    } else {
        // Check if password change requested
        if (!empty($new_password) || !empty($confirm_password) || !empty($current_password)) {
            // Validate password change
            if (empty($current_password)) {
                $msg = "Current password is required to change password";
                $msg_type = "error";
            } elseif (empty($new_password)) {
                $msg = "New password is required";
                $msg_type = "error";
            } elseif ($new_password !== $confirm_password) {
                $msg = "New passwords do not match";
                $msg_type = "error";
            } elseif (strlen($new_password) < 6) {
                $msg = "Password must be at least 6 characters";
                $msg_type = "error";
            } else {
                // Verify current password
                $check_stmt = $conn->prepare("SELECT password FROM users WHERE id = ?");
                $check_stmt->bind_param("i", $admin_id);
                $check_stmt->execute();
                $check_result = $check_stmt->get_result();
                $user_data = $check_result->fetch_assoc();
                $check_stmt->close();
                
                if ($current_password !== $user_data['password']) {
                    $msg = "Current password is incorrect";
                    $msg_type = "error";
                } else {
                    // Update both email and password
                    $update_stmt = $conn->prepare("UPDATE users SET email = ?, password = ? WHERE id = ?");
                    $update_stmt->bind_param("ssi", $email, $new_password, $admin_id);
                    
                    if ($update_stmt->execute()) {
                        $msg = "Profile updated successfully!";
                        $msg_type = "success";
                        // Refresh admin data
                        $admin['email'] = $email;
                    } else {
                        $msg = "Failed to update profile";
                        $msg_type = "error";
                    }
                    $update_stmt->close();
                }
            }
        } else {
            // Update only email
            $update_stmt = $conn->prepare("UPDATE users SET email = ? WHERE id = ?");
            $update_stmt->bind_param("si", $email, $admin_id);
            
            if ($update_stmt->execute()) {
                $msg = "Email updated successfully!";
                $msg_type = "success";
                $admin['email'] = $email;
            } else {
                $msg = "Failed to update email";
                $msg_type = "error";
            }
            $update_stmt->close();
        }
    }
}

// Get system statistics for admin
$stats_sql = "SELECT 
    (SELECT COUNT(*) FROM users) as total_users,
    (SELECT COUNT(*) FROM users WHERE role = 'admin') as admin_count,
    (SELECT COUNT(*) FROM users WHERE role = 'manager') as manager_count,
    (SELECT COUNT(*) FROM users WHERE role = 'staff') as staff_count,
    (SELECT COUNT(*) FROM documents) as total_docs,
    (SELECT COUNT(*) FROM documents WHERE status = 'Pending') as pending_docs,
    (SELECT COUNT(*) FROM documents WHERE status LIKE '%Approved%') as approved_docs,
    (SELECT COUNT(*) FROM documents WHERE status LIKE '%Rejected%') as rejected_docs
    FROM dual";

$stats_result = $conn->query($stats_sql);
$stats = $stats_result->fetch_assoc();

// Get recent activity (last 5 actions)
$recent_sql = "SELECT d.id, d.file_name, d.status, d.created_at, u.username as staff_name
               FROM documents d
               LEFT JOIN users u ON d.staff_id = u.id
               ORDER BY d.created_at DESC LIMIT 5";
$recent_result = $conn->query($recent_sql);

// Get member since date
$member_since = date('F Y', strtotime($admin['created_at'] ?? 'now'));
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Admin Profile</title>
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
        
        /* Sidebar Styles - Admin Purple Theme */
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
        
        .alert-icon {
            font-size: 20px;
        }
        
        /* Profile Container */
        .profile-container {
            max-width: 1200px;
            margin: 0 auto;
        }
        
        /* Profile Grid */
        .profile-grid {
            display: grid;
            grid-template-columns: 1fr 1.5fr;
            gap: 25px;
            margin-bottom: 30px;
        }
        
        /* Profile Card */
        .profile-card {
            background: white;
            border-radius: 15px;
            box-shadow: 0 2px 10px rgba(0,0,0,0.05);
            overflow: hidden;
        }
        
        .card-header {
            background: linear-gradient(135deg, #8e44ad 0%, #6c3483 100%);
            color: white;
            padding: 30px 25px;
            text-align: center;
            position: relative;
            overflow: hidden;
        }
        
        .card-header::before {
            content: '';
            position: absolute;
            top: -50%;
            right: -50%;
            width: 200%;
            height: 200%;
            background: radial-gradient(circle, rgba(255,255,255,0.1) 0%, transparent 70%);
            animation: rotate 20s linear infinite;
        }
        
        @keyframes rotate {
            from { transform: rotate(0deg); }
            to { transform: rotate(360deg); }
        }
        
        .profile-avatar-large {
            width: 120px;
            height: 120px;
            background: white;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            margin: 0 auto 20px;
            color: #8e44ad;
            font-weight: bold;
            font-size: 48px;
            box-shadow: 0 4px 15px rgba(0,0,0,0.2);
            border: 4px solid rgba(255,255,255,0.3);
            position: relative;
            z-index: 1;
        }
        
        .profile-name {
            font-size: 26px;
            font-weight: 600;
            margin-bottom: 8px;
            position: relative;
            z-index: 1;
        }
        
        .profile-role {
            opacity: 0.9;
            font-size: 14px;
            background: rgba(255,255,255,0.2);
            display: inline-block;
            padding: 6px 20px;
            border-radius: 25px;
            letter-spacing: 1px;
            position: relative;
            z-index: 1;
        }
        
        .card-body {
            padding: 25px;
        }
        
        .info-item {
            display: flex;
            align-items: center;
            gap: 15px;
            padding: 15px 0;
            border-bottom: 1px solid #f0f0f0;
        }
        
        .info-item:last-child {
            border-bottom: none;
        }
        
        .info-icon {
            width: 45px;
            height: 45px;
            background: #f3e5f5;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            color: #8e44ad;
            font-size: 20px;
        }
        
        .info-content {
            flex: 1;
        }
        
        .info-label {
            font-size: 12px;
            color: #999;
            margin-bottom: 4px;
            text-transform: uppercase;
            letter-spacing: 0.5px;
        }
        
        .info-value {
            font-size: 16px;
            color: #333;
            font-weight: 500;
        }
        
        /* Stats Grid in Profile */
        .stats-grid {
            display: grid;
            grid-template-columns: repeat(2, 1fr);
            gap: 15px;
            margin-top: 20px;
        }
        
        .stat-item {
            background: #f3e5f5;
            padding: 15px;
            border-radius: 10px;
            text-align: center;
            transition: transform 0.3s;
        }
        
        .stat-item:hover {
            transform: translateY(-3px);
            box-shadow: 0 5px 15px rgba(142, 68, 173, 0.2);
        }
        
        .stat-number {
            font-size: 28px;
            font-weight: bold;
            color: #8e44ad;
            margin-bottom: 5px;
        }
        
        .stat-label {
            font-size: 12px;
            color: #666;
            text-transform: uppercase;
            letter-spacing: 0.5px;
        }
        
        /* Form Card */
        .form-card {
            background: white;
            border-radius: 15px;
            box-shadow: 0 2px 10px rgba(0,0,0,0.05);
            overflow: hidden;
        }
        
        .form-header {
            background: #f3e5f5;
            padding: 20px 25px;
            border-bottom: 2px solid #8e44ad;
        }
        
        .form-header h3 {
            color: #8e44ad;
            font-size: 18px;
            display: flex;
            align-items: center;
            gap: 10px;
        }
        
        .form-body {
            padding: 30px 25px;
        }
        
        .form-group {
            margin-bottom: 25px;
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
            font-size: 15px;
            transition: all 0.3s;
        }
        
        .form-control:focus {
            outline: none;
            border-color: #8e44ad;
            box-shadow: 0 0 0 3px rgba(142, 68, 173, 0.1);
        }
        
        .form-control[readonly] {
            background: #f8f9fa;
            cursor: not-allowed;
        }
        
        .password-hint {
            font-size: 12px;
            color: #999;
            margin-top: 5px;
            display: flex;
            align-items: center;
            gap: 5px;
        }
        
        /* Submit Button */
        .submit-btn {
            width: 100%;
            padding: 14px;
            background: linear-gradient(135deg, #8e44ad 0%, #6c3483 100%);
            color: white;
            border: none;
            border-radius: 8px;
            font-size: 16px;
            font-weight: 600;
            cursor: pointer;
            transition: all 0.3s;
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 10px;
            margin-top: 20px;
        }
        
        .submit-btn:hover {
            transform: translateY(-2px);
            box-shadow: 0 10px 20px rgba(142, 68, 173, 0.3);
        }
        
        .submit-btn:disabled {
            opacity: 0.5;
            cursor: not-allowed;
            transform: none;
        }
        
        /* Recent Activity Section */
        .recent-section {
            background: white;
            border-radius: 15px;
            padding: 25px;
            box-shadow: 0 2px 10px rgba(0,0,0,0.05);
            margin-top: 25px;
        }
        
        .section-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 20px;
            border-bottom: 2px solid #f3e5f5;
            padding-bottom: 15px;
        }
        
        .section-header h3 {
            color: #8e44ad;
            font-size: 18px;
            display: flex;
            align-items: center;
            gap: 8px;
        }
        
        .view-all-link {
            color: #8e44ad;
            text-decoration: none;
            font-size: 14px;
            font-weight: 500;
            transition: color 0.3s;
        }
        
        .view-all-link:hover {
            color: #6c3483;
            text-decoration: underline;
        }
        
        .activity-list {
            list-style: none;
        }
        
        .activity-item {
            display: flex;
            align-items: center;
            gap: 15px;
            padding: 15px 0;
            border-bottom: 1px solid #f0f0f0;
            transition: background 0.3s;
        }
        
        .activity-item:hover {
            background: #f8f9fa;
        }
        
        .activity-item:last-child {
            border-bottom: none;
        }
        
        .activity-icon {
            width: 45px;
            height: 45px;
            background: #f3e5f5;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            color: #8e44ad;
            font-size: 20px;
        }
        
        .activity-content {
            flex: 1;
        }
        
        .activity-title {
            font-weight: 600;
            color: #333;
            margin-bottom: 5px;
        }
        
        .activity-meta {
            font-size: 12px;
            color: #999;
            display: flex;
            gap: 15px;
            flex-wrap: wrap;
        }
        
        .activity-status {
            padding: 2px 10px;
            border-radius: 4px;
            font-size: 11px;
            font-weight: 600;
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
        
        /* Divider */
        .divider {
            text-align: center;
            margin: 25px 0 15px;
            position: relative;
        }
        
        .divider::before {
            content: '';
            position: absolute;
            top: 50%;
            left: 0;
            right: 0;
            height: 1px;
            background: #e0e0e0;
            z-index: 1;
        }
        
        .divider span {
            background: white;
            padding: 0 20px;
            color: #8e44ad;
            font-size: 13px;
            font-weight: 600;
            position: relative;
            z-index: 2;
        }
        
        /* Back Link */
        .back-link {
            display: inline-flex;
            align-items: center;
            gap: 8px;
            color: #666;
            text-decoration: none;
            margin-top: 20px;
            padding: 10px;
            transition: all 0.3s;
        }
        
        .back-link:hover {
            color: #8e44ad;
            transform: translateX(-5px);
        }
        
        /* Responsive */
        @media (max-width: 768px) {
            .sidebar {
                display: none;
            }
            
            .main-content {
                margin-left: 0;
            }
            
            .profile-grid {
                grid-template-columns: 1fr;
            }
            
            .stats-grid {
                grid-template-columns: repeat(2, 1fr);
            }
            
            .activity-meta {
                flex-direction: column;
                gap: 5px;
            }
        }
    </style>
</head>
<body>
    <!-- Sidebar - Admin Purple Theme -->
    <div class="sidebar">
        <div class="sidebar-header">
            <h3>Admin Panel</h3>
            <p><?php echo htmlspecialchars($admin_name); ?></p>
        </div>
        
        <div class="sidebar-menu">
            <div class="menu-header">📊 MAIN</div>
            <a href="admin_dashboard.php">🏠 Dashboard</a>
            <a href="users.php">👥 Users</a>
            
            <div class="menu-header">📁 DOCUMENTS</div>
            <a href="admin_dashboard.php?status=All">📋 All Documents</a>
            <a href="admin_dashboard.php?status=Pending">⏳ Pending</a>
            <a href="admin_dashboard.php?status=Admin_Approved">✅ Approved</a>
            <a href="admin_dashboard.php?status=Admin_Rejected">❌ Rejected</a>
            
            <div class="menu-header">⚙️ SETTINGS</div>
            <a href="admin_profile.php" class="active">👤 Profile</a>
            <a href="logout.php">🚪 Logout</a>
        </div>
    </div>
    
    <!-- Main Content -->
    <div class="main-content">
        <!-- Header -->
        <div class="header">
            <h2>Admin Profile</h2>
            <div class="user-info">
                <span>Welcome, <?php echo htmlspecialchars($admin_name); ?></span>
                <div class="user-avatar">
                    <?php echo strtoupper(substr($admin_name, 0, 1)); ?>
                </div>
            </div>
        </div>
        
        <!-- Profile Container -->
        <div class="profile-container">
            <!-- Alert Message -->
            <?php if (!empty($msg)): ?>
                <div class="alert <?php echo $msg_type; ?>">
                    <span class="alert-icon"><?php echo $msg_type == 'success' ? '✅' : '❌'; ?></span>
                    <?php echo htmlspecialchars($msg); ?>
                </div>
            <?php endif; ?>
            
            <!-- Profile Grid -->
            <div class="profile-grid">
                <!-- Left Column - Profile Info Card -->
                <div class="profile-card">
                    <div class="card-header">
                        <div class="profile-avatar-large">
                            <?php echo strtoupper(substr($admin_name, 0, 1)); ?>
                        </div>
                        <div class="profile-name"><?php echo htmlspecialchars($admin_name); ?></div>
                        <div class="profile-role">ADMINISTRATOR</div>
                    </div>
                    
                    <div class="card-body">
                        <div class="info-item">
                            <div class="info-icon">📧</div>
                            <div class="info-content">
                                <div class="info-label">Email Address</div>
                                <div class="info-value"><?php echo htmlspecialchars($admin['email'] ?? 'Not set'); ?></div>
                            </div>
                        </div>
                        
                        <div class="info-item">
                            <div class="info-icon">👤</div>
                            <div class="info-content">
                                <div class="info-label">Username</div>
                                <div class="info-value"><?php echo htmlspecialchars($admin['username']); ?></div>
                            </div>
                        </div>
                        
                        <div class="info-item">
                            <div class="info-icon">📅</div>
                            <div class="info-content">
                                <div class="info-label">Member Since</div>
                                <div class="info-value"><?php echo $member_since; ?></div>
                            </div>
                        </div>
                        
                        <div class="info-item">
                            <div class="info-icon">🆔</div>
                            <div class="info-content">
                                <div class="info-label">Admin ID</div>
                                <div class="info-value">#<?php echo $admin_id; ?></div>
                            </div>
                        </div>
                        
                        <!-- Quick Stats -->
                        <div class="stats-grid">
                            <div class="stat-item">
                                <div class="stat-number"><?php echo (int)($stats['total_users'] ?? 0); ?></div>
                                <div class="stat-label">Total Users</div>
                            </div>
                            <div class="stat-item">
                                <div class="stat-number"><?php echo (int)($stats['total_docs'] ?? 0); ?></div>
                                <div class="stat-label">Documents</div>
                            </div>
                            <div class="stat-item">
                                <div class="stat-number"><?php echo (int)($stats['pending_docs'] ?? 0); ?></div>
                                <div class="stat-label">Pending</div>
                            </div>
                            <div class="stat-item">
                                <div class="stat-number"><?php echo (int)($stats['approved_docs'] ?? 0); ?></div>
                                <div class="stat-label">Approved</div>
                            </div>
                        </div>
                    </div>
                </div>
                
                <!-- Right Column - Edit Profile Form -->
                <div class="form-card">
                    <div class="form-header">
                        <h3>✏️ Edit Profile Information</h3>
                    </div>
                    
                    <div class="form-body">
                        <form method="POST" id="profileForm" onsubmit="return validateForm()">
                            <!-- Username (Read Only) -->
                            <div class="form-group">
                                <label class="form-label">Username</label>
                                <input type="text" class="form-control" value="<?php echo htmlspecialchars($admin['username']); ?>" readonly>
                                <div class="password-hint">ⓘ Username cannot be changed</div>
                            </div>
                            
                            <!-- Email -->
                            <div class="form-group">
                                <label class="form-label">Email Address <span style="color: #dc3545;">*</span></label>
                                <input type="email" name="email" class="form-control" value="<?php echo htmlspecialchars($admin['email'] ?? ''); ?>" required placeholder="Enter your email address">
                            </div>
                            
                            <!-- Password Change Section -->
                            <div class="divider">
                                <span>CHANGE PASSWORD (OPTIONAL)</span>
                            </div>
                            
                            <!-- Current Password -->
                            <div class="form-group">
                                <label class="form-label">Current Password</label>
                                <input type="password" name="current_password" class="form-control" id="currentPassword" placeholder="Enter current password">
                            </div>
                            
                            <!-- New Password -->
                            <div class="form-group">
                                <label class="form-label">New Password</label>
                                <input type="password" name="new_password" class="form-control" id="newPassword" placeholder="Enter new password">
                                <div class="password-hint">🔒 Minimum 6 characters recommended</div>
                            </div>
                            
                            <!-- Confirm Password -->
                            <div class="form-group">
                                <label class="form-label">Confirm New Password</label>
                                <input type="password" name="confirm_password" class="form-control" id="confirmPassword" placeholder="Confirm new password">
                            </div>
                            
                            <!-- Submit Button -->
                            <button type="submit" class="submit-btn" id="submitBtn">
                                <span>💾</span>
                                Save Changes
                            </button>
                        </form>
                        
                        <!-- Back Link -->
                        <a href="admin_dashboard.php" class="back-link">
                            ← Back to Dashboard
                        </a>
                    </div>
                </div>
            </div>
            
            <!-- Recent Activity Section -->
            <div class="recent-section">
                <div class="section-header">
                    <h3>📋 Recent Document Activity</h3>
                    <a href="admin_dashboard.php" class="view-all-link">View All →</a>
                </div>
                
                <div class="activity-list">
                    <?php if ($recent_result && $recent_result->num_rows > 0): ?>
                        <?php while ($activity = $recent_result->fetch_assoc()): ?>
                            <div class="activity-item">
                                <div class="activity-icon">
                                    <?php 
                                    if ($activity['status'] == 'Pending') echo '⏳';
                                    elseif (strpos($activity['status'], 'Approved') !== false) echo '✅';
                                    else echo '❌';
                                    ?>
                                </div>
                                <div class="activity-content">
                                    <div class="activity-title">
                                        <?php echo htmlspecialchars($activity['file_name']); ?>
                                    </div>
                                    <div class="activity-meta">
                                        <span>📁 ID: #<?php echo $activity['id']; ?></span>
                                        <span>👤 <?php echo htmlspecialchars($activity['staff_name'] ?? 'Unknown'); ?></span>
                                        <span>📅 <?php echo date('d M Y, H:i', strtotime($activity['created_at'])); ?></span>
                                        <span class="activity-status status-<?php 
                                            echo $activity['status'] == 'Pending' ? 'pending' : 
                                                (strpos($activity['status'], 'Approved') !== false ? 'approved' : 'rejected'); 
                                        ?>">
                                            <?php echo $activity['status']; ?>
                                        </span>
                                    </div>
                                </div>
                            </div>
                        <?php endwhile; ?>
                    <?php else: ?>
                        <div style="text-align: center; padding: 30px; color: #999;">
                            <div style="font-size: 48px; margin-bottom: 15px;">📭</div>
                            <div>No recent activity found</div>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>
    
    <script>
        // Form validation
        function validateForm() {
            const newPassword = document.getElementById('newPassword').value;
            const confirmPassword = document.getElementById('confirmPassword').value;
            const currentPassword = document.getElementById('currentPassword').value;
            
            // If any password field is filled, validate all
            if (newPassword || confirmPassword || currentPassword) {
                if (!currentPassword) {
                    alert('Please enter your current password');
                    return false;
                }
                
                if (!newPassword) {
                    alert('Please enter new password');
                    return false;
                }
                
                if (newPassword.length < 6) {
                    alert('New password must be at least 6 characters');
                    return false;
                }
                
                if (newPassword !== confirmPassword) {
                    alert('New passwords do not match');
                    return false;
                }
            }
            
            // Show loading state
            const submitBtn = document.getElementById('submitBtn');
            submitBtn.disabled = true;
            submitBtn.innerHTML = '<span>⏳</span> Saving...';
            
            return true;
        }
        
        // Auto-hide alerts after 5 seconds
        setTimeout(function() {
            const alerts = document.querySelectorAll('.alert');
            alerts.forEach(alert => {
                alert.style.transition = 'opacity 0.5s';
                alert.style.opacity = '0';
                setTimeout(() => {
                    alert.style.display = 'none';
                }, 500);
            });
        }, 5000);
        
        // Password visibility toggle (optional enhancement)
        function togglePassword(inputId, button) {
            const input = document.getElementById(inputId);
            if (input.type === 'password') {
                input.type = 'text';
                button.textContent = '🔓';
            } else {
                input.type = 'password';
                button.textContent = '🔒';
            }
        }
        
        // Add toggle buttons to password fields
        document.addEventListener('DOMContentLoaded', function() {
            const passwordFields = ['currentPassword', 'newPassword', 'confirmPassword'];
            
            passwordFields.forEach(fieldId => {
                const field = document.getElementById(fieldId);
                if (field) {
                    const wrapper = field.parentElement;
                    wrapper.style.position = 'relative';
                    
                    const toggleBtn = document.createElement('button');
                    toggleBtn.type = 'button';
                    toggleBtn.textContent = '🔒';
                    toggleBtn.style.position = 'absolute';
                    toggleBtn.style.right = '10px';
                    toggleBtn.style.top = '50%';
                    toggleBtn.style.transform = 'translateY(-50%)';
                    toggleBtn.style.background = 'none';
                    toggleBtn.style.border = 'none';
                    toggleBtn.style.cursor = 'pointer';
                    toggleBtn.style.fontSize = '16px';
                    toggleBtn.onclick = function() { togglePassword(fieldId, this); };
                    
                    wrapper.appendChild(toggleBtn);
                }
            });
        });
    </script>
</body>
</html>
<?php
$stats_result->close();
$recent_result->close();
?>