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
$msg = '';
$msg_type = '';

// Fetch current manager details - Single optimized query
$stmt = $conn->prepare("SELECT id, username, email, created_at FROM users WHERE id = ? AND role = 'manager'");
$stmt->bind_param("i", $manager_id);
$stmt->execute();
$result = $stmt->get_result();
$manager = $result->fetch_assoc();
$stmt->close();

if (!$manager) {
    // Invalid manager - logout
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
                $check_stmt->bind_param("i", $manager_id);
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
                    $update_stmt->bind_param("ssi", $email, $new_password, $manager_id);
                    
                    if ($update_stmt->execute()) {
                        $msg = "Profile updated successfully!";
                        $msg_type = "success";
                        // Refresh manager data
                        $manager['email'] = $email;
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
            $update_stmt->bind_param("si", $email, $manager_id);
            
            if ($update_stmt->execute()) {
                $msg = "Email updated successfully!";
                $msg_type = "success";
                $manager['email'] = $email;
            } else {
                $msg = "Failed to update email";
                $msg_type = "error";
            }
            $update_stmt->close();
        }
    }
}

// Get statistics for manager
$stats_sql = "SELECT 
    COUNT(*) as total_docs,
    SUM(CASE WHEN status = 'Pending' THEN 1 ELSE 0 END) as pending_count,
    SUM(CASE WHEN status = 'Mgr_Approved' THEN 1 ELSE 0 END) as approved_count,
    SUM(CASE WHEN status = 'Mgr_Rejected' THEN 1 ELSE 0 END) as rejected_count
    FROM documents";

$stats_result = $conn->query($stats_sql);
$stats = $stats_result->fetch_assoc();

// Get recent activity (last 5 documents)
$recent_sql = "SELECT id, file_name, status, created_at FROM documents ORDER BY created_at DESC LIMIT 5";
$recent_result = $conn->query($recent_sql);

// Get member since date
$member_since = date('F Y', strtotime($manager['created_at'] ?? 'now'));
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Manager Profile</title>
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
        
        /* Sidebar Styles - Matching manager dashboard */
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
        
        /* Profile Container */
        .profile-container {
            max-width: 1200px;
            margin: 0 auto;
        }
        
        /* Alert Message */
        .alert {
            padding: 15px 20px;
            border-radius: 8px;
            margin-bottom: 25px;
            display: flex;
            align-items: center;
            gap: 10px;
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
            background: linear-gradient(135deg, #e67e22 0%, #d35400 100%);
            color: white;
            padding: 30px 25px;
            text-align: center;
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
            color: #e67e22;
            font-weight: bold;
            font-size: 48px;
            box-shadow: 0 4px 15px rgba(0,0,0,0.2);
            border: 4px solid rgba(255,255,255,0.3);
        }
        
        .profile-name {
            font-size: 26px;
            font-weight: 600;
            margin-bottom: 8px;
        }
        
        .profile-role {
            opacity: 0.9;
            font-size: 14px;
            background: rgba(255,255,255,0.2);
            display: inline-block;
            padding: 6px 20px;
            border-radius: 25px;
            letter-spacing: 1px;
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
            background: #fef5e7;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            color: #e67e22;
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
            grid-template-columns: repeat(3, 1fr);
            gap: 15px;
            margin-top: 20px;
        }
        
        .stat-item {
            background: #fef5e7;
            padding: 15px;
            border-radius: 10px;
            text-align: center;
            transition: transform 0.3s;
        }
        
        .stat-item:hover {
            transform: translateY(-3px);
        }
        
        .stat-number {
            font-size: 28px;
            font-weight: bold;
            color: #e67e22;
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
            background: #fef5e7;
            padding: 20px 25px;
            border-bottom: 2px solid #e67e22;
        }
        
        .form-header h3 {
            color: #e67e22;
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
            border-color: #e67e22;
            box-shadow: 0 0 0 3px rgba(230, 126, 34, 0.1);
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
            background: linear-gradient(135deg, #e67e22 0%, #d35400 100%);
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
            box-shadow: 0 10px 20px rgba(230, 126, 34, 0.3);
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
            border-bottom: 2px solid #fef5e7;
            padding-bottom: 15px;
        }
        
        .section-header h3 {
            color: #e67e22;
            font-size: 18px;
            display: flex;
            align-items: center;
            gap: 8px;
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
        }
        
        .activity-item:last-child {
            border-bottom: none;
        }
        
        .activity-icon {
            width: 40px;
            height: 40px;
            background: #fef5e7;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            color: #e67e22;
        }
        
        .activity-content {
            flex: 1;
        }
        
        .activity-title {
            font-weight: 600;
            color: #333;
            margin-bottom: 3px;
        }
        
        .activity-meta {
            font-size: 12px;
            color: #999;
            display: flex;
            gap: 15px;
        }
        
        .activity-status {
            padding: 2px 8px;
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
            color: #e67e22;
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
            transition: color 0.3s;
        }
        
        .back-link:hover {
            color: #e67e22;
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
        }
    </style>
</head>
<body>
    <!-- Sidebar - Matching manager dashboard -->
    <div class="sidebar">
        <div class="sidebar-header">
            <h3>Manager Panel</h3>
            <p><?php echo htmlspecialchars($manager_name); ?></p>
        </div>
        
        <div class="sidebar-menu">
            <div class="menu-header">📊 MAIN</div>
            <a href="manager_dashboard.php">🏠 Dashboard</a>
            
            <div class="menu-header">📁 DOCUMENTS</div>
            <a href="manager_dashboard.php?status=All">📋 All Documents</a>
            <a href="manager_dashboard.php?status=Pending">⏳ Pending</a>
            <a href="manager_dashboard.php?status=Mgr_Approved">✅ Approved by Me</a>
            <a href="manager_dashboard.php?status=Mgr_Rejected">❌ Rejected by Me</a>
            
            <div class="menu-header">⚙️ SETTINGS</div>
            <a href="man_profile.php" class="active">👤 Profile</a>
            <a href="logout.php">🚪 Logout</a>
        </div>
    </div>
    
    <!-- Main Content -->
    <div class="main-content">
        <!-- Header -->
        <div class="header">
            <h2>Manager Profile</h2>
            <div class="user-info">
                <span>Welcome, <?php echo htmlspecialchars($manager_name); ?></span>
                <div class="user-avatar">
                    <?php echo strtoupper(substr($manager_name, 0, 1)); ?>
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
                            <?php echo strtoupper(substr($manager_name, 0, 1)); ?>
                        </div>
                        <div class="profile-name"><?php echo htmlspecialchars($manager_name); ?></div>
                        <div class="profile-role">MANAGER</div>
                    </div>
                    
                    <div class="card-body">
                        <div class="info-item">
                            <div class="info-icon">📧</div>
                            <div class="info-content">
                                <div class="info-label">Email Address</div>
                                <div class="info-value"><?php echo htmlspecialchars($manager['email'] ?? 'Not set'); ?></div>
                            </div>
                        </div>
                        
                        <div class="info-item">
                            <div class="info-icon">👤</div>
                            <div class="info-content">
                                <div class="info-label">Username</div>
                                <div class="info-value"><?php echo htmlspecialchars($manager['username']); ?></div>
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
                                <div class="info-label">Manager ID</div>
                                <div class="info-value">#<?php echo $manager_id; ?></div>
                            </div>
                        </div>
                        
                        <!-- Quick Stats -->
                        <div class="stats-grid">
                            <div class="stat-item">
                                <div class="stat-number"><?php echo (int)($stats['total_docs'] ?? 0); ?></div>
                                <div class="stat-label">Total Docs</div>
                            </div>
                            <div class="stat-item">
                                <div class="stat-number"><?php echo (int)($stats['pending_count'] ?? 0); ?></div>
                                <div class="stat-label">Pending</div>
                            </div>
                            <div class="stat-item">
                                <div class="stat-number"><?php echo (int)($stats['approved_count'] ?? 0); ?></div>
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
                                <input type="text" class="form-control" value="<?php echo htmlspecialchars($manager['username']); ?>" readonly>
                                <div class="password-hint">ⓘ Username cannot be changed</div>
                            </div>
                            
                            <!-- Email -->
                            <div class="form-group">
                                <label class="form-label">Email Address <span style="color: #dc3545;">*</span></label>
                                <input type="email" name="email" class="form-control" value="<?php echo htmlspecialchars($manager['email'] ?? ''); ?>" required placeholder="Enter your email address">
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
                        <a href="manager_dashboard.php" class="back-link">
                            ← Back to Dashboard
                        </a>
                    </div>
                </div>
            </div>
            
            <!-- Recent Activity Section -->
            <div class="recent-section">
                <div class="section-header">
                    <h3>📋 Recent Document Activity</h3>
                    <a href="manager_dashboard.php" style="color: #e67e22; text-decoration: none; font-size: 14px;">View All →</a>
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
                                        <span>ID: #<?php echo $activity['id']; ?></span>
                                        <span><?php echo date('d M Y, H:i', strtotime($activity['created_at'])); ?></span>
                                        <span class="activity-status status-<?php 
                                            echo strpos($activity['status'], 'Pending') !== false ? 'pending' : 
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
                            No recent activity found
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
                alert.style.opacity = '0';
                setTimeout(() => {
                    alert.style.display = 'none';
                }, 500);
            });
        }, 5000);
        
        // Password visibility toggle (optional enhancement)
        function togglePassword(inputId, icon) {
            const input = document.getElementById(inputId);
            if (input.type === 'password') {
                input.type = 'text';
            } else {
                input.type = 'password';
            }
        }
    </script>
</body>
</html>
<?php
$stats_result->close();
$recent_result->close();
?>