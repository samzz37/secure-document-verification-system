<?php
session_start();
require_once 'db_connect.php';

// Get database connection
$conn = db();

// Access Control - Only staff can access
if (!isset($_SESSION['user_id']) || $_SESSION['role'] != 'staff') {
    header("Location: login.php");
    exit();
}

$staff_id = (int)$_SESSION['user_id'];
$staff_name = $_SESSION['username'] ?? 'Staff';
$msg = '';
$msg_type = '';

// Fetch current staff details - Single query
$stmt = $conn->prepare("SELECT username, email, created_at FROM users WHERE id = ?");
$stmt->bind_param("i", $staff_id);
$stmt->execute();
$result = $stmt->get_result();
$user = $result->fetch_assoc();
$stmt->close();

if (!$user) {
    // Invalid user - logout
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
                $check_stmt->bind_param("i", $staff_id);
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
                    $update_stmt->bind_param("ssi", $email, $new_password, $staff_id);
                    
                    if ($update_stmt->execute()) {
                        $msg = "Profile updated successfully!";
                        $msg_type = "success";
                        // Refresh user data
                        $user['email'] = $email;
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
            $update_stmt->bind_param("si", $email, $staff_id);
            
            if ($update_stmt->execute()) {
                $msg = "Email updated successfully!";
                $msg_type = "success";
                $user['email'] = $email;
            } else {
                $msg = "Failed to update email";
                $msg_type = "error";
            }
            $update_stmt->close();
        }
    }
}

// Get document count for display
$count_stmt = $conn->prepare("SELECT COUNT(*) as total FROM documents WHERE staff_id = ?");
$count_stmt->bind_param("i", $staff_id);
$count_stmt->execute();
$count_result = $count_stmt->get_result();
$doc_count = $count_result->fetch_assoc()['total'];
$count_stmt->close();

// Get member since date
$member_since = date('F Y', strtotime($user['created_at'] ?? 'now'));
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>My Profile - Staff Panel</title>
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
        
        /* Sidebar Styles - Exactly matching your previous design */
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
        
        /* Profile Container */
        .profile-container {
            max-width: 900px;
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
        }
        
        /* Profile Card */
        .profile-card {
            background: white;
            border-radius: 15px;
            box-shadow: 0 2px 10px rgba(0,0,0,0.05);
            overflow: hidden;
        }
        
        .card-header {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
            padding: 25px;
            text-align: center;
        }
        
        .profile-avatar-large {
            width: 100px;
            height: 100px;
            background: white;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            margin: 0 auto 15px;
            color: #1a237e;
            font-weight: bold;
            font-size: 42px;
            box-shadow: 0 4px 10px rgba(0,0,0,0.2);
        }
        
        .profile-name {
            font-size: 24px;
            font-weight: 600;
            margin-bottom: 5px;
        }
        
        .profile-role {
            opacity: 0.9;
            font-size: 14px;
            background: rgba(255,255,255,0.2);
            display: inline-block;
            padding: 5px 15px;
            border-radius: 20px;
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
            width: 40px;
            height: 40px;
            background: #f0f2f5;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            color: #667eea;
            font-size: 18px;
        }
        
        .info-content {
            flex: 1;
        }
        
        .info-label {
            font-size: 12px;
            color: #999;
            margin-bottom: 3px;
        }
        
        .info-value {
            font-size: 16px;
            color: #333;
            font-weight: 500;
        }
        
        /* Stats Card */
        .stats-grid {
            display: grid;
            grid-template-columns: repeat(2, 1fr);
            gap: 15px;
            margin-top: 20px;
        }
        
        .stat-item {
            background: #f8f9fa;
            padding: 15px;
            border-radius: 10px;
            text-align: center;
        }
        
        .stat-number {
            font-size: 28px;
            font-weight: bold;
            color: #1a237e;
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
            background: #f8f9fa;
            padding: 20px 25px;
            border-bottom: 1px solid #e0e0e0;
        }
        
        .form-header h3 {
            color: #333;
            font-size: 18px;
            display: flex;
            align-items: center;
            gap: 8px;
        }
        
        .form-body {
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
            font-size: 15px;
            transition: all 0.3s;
        }
        
        .form-control:focus {
            outline: none;
            border-color: #667eea;
            box-shadow: 0 0 0 3px rgba(102, 126, 234, 0.1);
        }
        
        .form-control[readonly] {
            background: #f8f9fa;
            cursor: not-allowed;
        }
        
        .password-hint {
            font-size: 12px;
            color: #999;
            margin-top: 5px;
        }
        
        /* Submit Button */
        .submit-btn {
            width: 100%;
            padding: 14px;
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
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
        }
        
        .submit-btn:hover {
            transform: translateY(-2px);
            box-shadow: 0 10px 20px rgba(102, 126, 234, 0.3);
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
            color: #1a237e;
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
            padding: 0 15px;
            color: #999;
            font-size: 12px;
            position: relative;
            z-index: 2;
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
        }
    </style>
</head>
<body>
    <!-- Sidebar - Matching previous design exactly -->
    <div class="sidebar">
        <div class="sidebar-header">
            <h3>Staff Panel</h3>
            <p><?php echo htmlspecialchars($staff_name); ?></p>
        </div>
        
        <div class="sidebar-menu">
            <div class="menu-header">📊 MAIN</div>
            <a href="staff_dashboard.php">🏠 Dashboard</a>
            <a href="upload_document.php">📤 Upload Document</a>
            
            <div class="menu-header">📁 DOCUMENTS</div>
            <a href="my_document.php?status=all">📋 All Documents</a>
            <a href="my_document.php?status=Pending">⏳ Pending</a>
            <a href="my_document.php?status=Admin_Approved">✅ Approved</a>
            <a href="my_document.php?status=Admin_Rejected">❌ Admin Rejected</a>
            <a href="my_document.php?status=Mgr_Rejected">❌ Manager Rejected</a>
            
            <div class="menu-header">⚙️ SETTINGS</div>
            <a href="staff_profile.php" class="active">👤 Profile</a>
            <a href="logout.php">🚪 Logout</a>
        </div>
    </div>
    
    <!-- Main Content -->
    <div class="main-content">
        <!-- Header -->
        <div class="header">
            <h2>My Profile</h2>
            <div class="user-info">
                <span>Welcome, <?php echo htmlspecialchars($staff_name); ?></span>
                <div class="user-avatar">
                    <?php echo strtoupper(substr($staff_name, 0, 1)); ?>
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
                <!-- Left Column - Profile Info -->
                <div class="profile-card">
                    <div class="card-header">
                        <div class="profile-avatar-large">
                            <?php echo strtoupper(substr($staff_name, 0, 1)); ?>
                        </div>
                        <div class="profile-name"><?php echo htmlspecialchars($staff_name); ?></div>
                        <div class="profile-role">Staff Member</div>
                    </div>
                    
                    <div class="card-body">
                        <div class="info-item">
                            <div class="info-icon">📧</div>
                            <div class="info-content">
                                <div class="info-label">Email Address</div>
                                <div class="info-value"><?php echo htmlspecialchars($user['email'] ?? 'Not set'); ?></div>
                            </div>
                        </div>
                        
                        <div class="info-item">
                            <div class="info-icon">👤</div>
                            <div class="info-content">
                                <div class="info-label">Username</div>
                                <div class="info-value"><?php echo htmlspecialchars($user['username']); ?></div>
                            </div>
                        </div>
                        
                        <div class="info-item">
                            <div class="info-icon">📅</div>
                            <div class="info-content">
                                <div class="info-label">Member Since</div>
                                <div class="info-value"><?php echo $member_since; ?></div>
                            </div>
                        </div>
                        
                        <!-- Quick Stats -->
                        <div class="stats-grid">
                            <div class="stat-item">
                                <div class="stat-number"><?php echo $doc_count; ?></div>
                                <div class="stat-label">Documents</div>
                            </div>
                            <div class="stat-item">
                                <div class="stat-number">⚡</div>
                                <div class="stat-label">Active</div>
                            </div>
                        </div>
                    </div>
                </div>
                
                <!-- Right Column - Edit Profile Form -->
                <div class="form-card">
                    <div class="form-header">
                        <h3>✏️ Edit Profile</h3>
                    </div>
                    
                    <div class="form-body">
                        <form method="POST" id="profileForm">
                            <!-- Username (Read Only) -->
                            <div class="form-group">
                                <label class="form-label">Username</label>
                                <input type="text" class="form-control" value="<?php echo htmlspecialchars($user['username']); ?>" readonly>
                            </div>
                            
                            <!-- Email -->
                            <div class="form-group">
                                <label class="form-label">Email Address <span style="color: #dc3545;">*</span></label>
                                <input type="email" name="email" class="form-control" value="<?php echo htmlspecialchars($user['email'] ?? ''); ?>" required placeholder="Enter your email">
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
                                <div class="password-hint">Minimum 6 characters</div>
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
                        <a href="staff_dashboard.php" class="back-link">
                            ← Back to Dashboard
                        </a>
                    </div>
                </div>
            </div>
        </div>
    </div>
    
    <script>
        // Form validation
        document.getElementById('profileForm').addEventListener('submit', function(e) {
            const newPassword = document.getElementById('newPassword').value;
            const confirmPassword = document.getElementById('confirmPassword').value;
            const currentPassword = document.getElementById('currentPassword').value;
            
            // If any password field is filled, validate all
            if (newPassword || confirmPassword || currentPassword) {
                if (!currentPassword) {
                    e.preventDefault();
                    alert('Please enter your current password');
                    return;
                }
                
                if (!newPassword) {
                    e.preventDefault();
                    alert('Please enter new password');
                    return;
                }
                
                if (newPassword.length < 6) {
                    e.preventDefault();
                    alert('New password must be at least 6 characters');
                    return;
                }
                
                if (newPassword !== confirmPassword) {
                    e.preventDefault();
                    alert('New passwords do not match');
                    return;
                }
            }
        });
        
        // Show/hide password toggle (optional enhancement)
        function togglePassword(inputId, icon) {
            const input = document.getElementById(inputId);
            if (input.type === 'password') {
                input.type = 'text';
                icon.textContent = '👁️';
            } else {
                input.type = 'password';
                icon.textContent = '👁️‍🗨️';
            }
        }
    </script>
</body>
</html>