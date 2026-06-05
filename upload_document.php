<?php
session_start();
require_once 'db_connect.php';

$conn = db();

// Access Control
if (!isset($_SESSION['user_id']) || $_SESSION['role'] != 'staff') {
    header("Location: login.php");
    exit();
}

$staff_id = (int)$_SESSION['user_id'];
$staff_name = $_SESSION['username'] ?? 'Staff';
$msg = "";
$msg_type = "";

// File upload configuration
$allowed_types = ['pdf', 'doc', 'docx', 'jpg', 'jpeg', 'png', 'gif'];
$max_size = 5 * 1024 * 1024; // 5MB
$upload_dir = "uploads/";

// Create upload directory if it doesn't exist
if (!is_dir($upload_dir)) {
    mkdir($upload_dir, 0777, true);
}

// Handle file upload
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_FILES['document'])) {
    $category = trim($_POST['category'] ?? 'General');
    
    // File details
    $file_name = $_FILES['document']['name'];
    $file_tmp = $_FILES['document']['tmp_name'];
    $file_size = $_FILES['document']['size'];
    $file_error = $_FILES['document']['error'];
    
    // Get file extension
    $file_ext = strtolower(pathinfo($file_name, PATHINFO_EXTENSION));
    
    // Validate file
    if ($file_error !== UPLOAD_ERR_OK) {
        $msg = "Upload failed. Error code: $file_error";
        $msg_type = "error";
    } elseif (!in_array($file_ext, $allowed_types)) {
        $msg = "Invalid file type. Allowed: " . implode(', ', $allowed_types);
        $msg_type = "error";
    } elseif ($file_size > $max_size) {
        $msg = "File too large. Maximum size: 5MB";
        $msg_type = "error";
    } else {
        // Generate unique filename
        $new_file_name = time() . '_' . uniqid() . '.' . $file_ext;
        $file_path = $upload_dir . $new_file_name;
        
        // Move uploaded file
        if (move_uploaded_file($file_tmp, $file_path)) {
            // Calculate file hash
            $hash_value = hash_file("sha256", $file_path);
            
            // FIXED: Set alert_message as NULL initially, not "File is Safe"
            $stmt = $conn->prepare("INSERT INTO documents 
                (staff_id, staff_name, category, file_name, file_path, hash_value, alert_message, status, created_at) 
                VALUES (?, ?, ?, ?, ?, ?, NULL, 'Pending', NOW())");
            
            $stmt->bind_param("isssss", $staff_id, $staff_name, $category, $new_file_name, $file_path, $hash_value);
            
            if ($stmt->execute()) {
                $msg = "Document uploaded successfully!";
                $msg_type = "success";
            } else {
                $msg = "Database error: " . $conn->error;
                $msg_type = "error";
                // Delete file if database insert fails
                unlink($file_path);
            }
            $stmt->close();
        } else {
            $msg = "Failed to move uploaded file";
            $msg_type = "error";
        }
    }
}

// Get categories for dropdown
$categories = ['Report', 'Invoice', 'Letter', 'Contract', 'Proposal', 'Other'];
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Upload Document - Staff Panel</title>
    <style>
        /* Keep your existing CSS styles here */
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
        
        /* Upload Container */
        .upload-container {
            max-width: 800px;
            margin: 0 auto;
        }
        
        /* Upload Card */
        .upload-card {
            background: white;
            border-radius: 15px;
            box-shadow: 0 10px 30px rgba(0,0,0,0.1);
            overflow: hidden;
        }
        
        .card-header {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
            padding: 25px 30px;
        }
        
        .card-header h3 {
            font-size: 22px;
            margin-bottom: 5px;
        }
        
        .card-header p {
            opacity: 0.9;
            font-size: 14px;
        }
        
        .card-body {
            padding: 30px;
        }
        
        /* Form Styles */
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
            border-color: #667eea;
            box-shadow: 0 0 0 3px rgba(102, 126, 234, 0.1);
        }
        
        select.form-control {
            appearance: none;
            background-image: url("data:image/svg+xml;charset=UTF-8,%3csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 24 24' fill='none' stroke='currentColor' stroke-width='2' stroke-linecap='round' stroke-linejoin='round'%3e%3cpolyline points='6 9 12 15 18 9'%3e%3c/polyline%3e%3c/svg%3e");
            background-repeat: no-repeat;
            background-position: right 15px center;
            background-size: 15px;
        }
        
        /* File Upload Area */
        .file-upload-area {
            border: 3px dashed #e0e0e0;
            border-radius: 12px;
            padding: 40px;
            text-align: center;
            cursor: pointer;
            transition: all 0.3s;
            background: #fafafa;
        }
        
        .file-upload-area:hover {
            border-color: #667eea;
            background: #f5f5f5;
        }
        
        .file-upload-area.dragover {
            border-color: #27ae60;
            background: #e8f5e9;
        }
        
        .file-upload-area.warning {
            border-color: #e74c3c;
            background: #fef5e7;
        }
        
        .file-upload-area.success {
            border-color: #27ae60;
            background: #e8f5e9;
        }
        
        .upload-icon {
            font-size: 48px;
            color: #667eea;
            margin-bottom: 15px;
            transition: all 0.3s;
        }
        
        .file-upload-area.warning .upload-icon {
            color: #e74c3c;
        }
        
        .file-upload-area.success .upload-icon {
            color: #27ae60;
        }
        
        .upload-text {
            color: #333;
            font-size: 18px;
            margin-bottom: 5px;
        }
        
        .upload-hint {
            color: #999;
            font-size: 14px;
        }
        
        .file-info {
            margin-top: 15px;
            padding: 15px;
            background: #f0f2f5;
            border-radius: 6px;
            display: none;
        }
        
        .file-info.show {
            display: block;
            animation: slideDown 0.3s;
        }
        
        @keyframes slideDown {
            from {
                opacity: 0;
                transform: translateY(-10px);
            }
            to {
                opacity: 1;
                transform: translateY(0);
            }
        }
        
        .file-name {
            font-weight: 600;
            color: #333;
            margin-bottom: 5px;
            word-break: break-all;
        }
        
        .file-size {
            font-size: 12px;
            color: #666;
            margin-bottom: 10px;
        }
        
        .file-warning {
            margin-top: 10px;
            padding: 10px;
            background: #fef5e7;
            border-left: 4px solid #e74c3c;
            border-radius: 4px;
            font-size: 13px;
            color: #c0392b;
            white-space: pre-line;
        }
        
        .file-warning.success {
            background: #e8f5e9;
            border-left-color: #27ae60;
            color: #155724;
        }
        
        .file-info-grid {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 10px;
            margin-top: 10px;
        }
        
        .info-tag {
            background: white;
            padding: 5px 10px;
            border-radius: 4px;
            font-size: 12px;
        }
        
        .info-tag span {
            font-weight: 600;
            color: #1a237e;
        }
        
        /* File Input (hidden) */
        #fileInput {
            display: none;
        }
        
        /* Submit Button */
        .submit-btn {
            width: 100%;
            padding: 15px;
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
            margin-top: 20px;
        }
        
        .submit-btn:hover {
            transform: translateY(-2px);
            box-shadow: 0 10px 20px rgba(102, 126, 234, 0.3);
        }
        
        .submit-btn:disabled {
            opacity: 0.5;
            cursor: not-allowed;
            transform: none;
        }
        
        /* Guidelines */
        .guidelines {
            margin-top: 30px;
            background: #f8f9fa;
            border-radius: 10px;
            padding: 20px;
        }
        
        .guidelines h4 {
            color: #333;
            margin-bottom: 15px;
            display: flex;
            align-items: center;
            gap: 8px;
        }
        
        .guidelines ul {
            list-style: none;
            padding-left: 0;
        }
        
        .guidelines li {
            padding: 8px 0;
            color: #555;
            display: flex;
            align-items: center;
            gap: 10px;
        }
        
        .guidelines li::before {
            content: "✓";
            color: #27ae60;
            font-weight: bold;
        }
        
        .guidelines li.warning::before {
            content: "⚠️";
            color: #e74c3c;
        }
        
        .guidelines li.security::before {
            content: "🔒";
            color: #1a237e;
        }
        
        /* Toast Notification */
        .toast-notification {
            position: fixed;
            top: 20px;
            right: 20px;
            background: white;
            border-radius: 8px;
            padding: 15px 20px;
            box-shadow: 0 5px 20px rgba(0,0,0,0.15);
            z-index: 9999;
            animation: slideInRight 0.3s;
            max-width: 350px;
            display: flex;
            align-items: center;
            gap: 12px;
            border-left: 4px solid;
        }
        
        .toast-notification.success {
            border-left-color: #27ae60;
        }
        
        .toast-notification.error {
            border-left-color: #e74c3c;
        }
        
        .toast-notification.warning {
            border-left-color: #e67e22;
        }
        
        .toast-notification.info {
            border-left-color: #3498db;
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
        
        .toast-icon {
            font-size: 24px;
        }
        
        .toast-content {
            flex: 1;
        }
        
        .toast-title {
            font-weight: 600;
            margin-bottom: 3px;
        }
        
        .toast-message {
            font-size: 13px;
            color: #666;
        }
        
        .toast-close {
            cursor: pointer;
            color: #999;
            font-size: 18px;
        }
        
        .toast-close:hover {
            color: #333;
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
            max-width: 500px;
            padding: 30px;
            text-align: center;
            box-shadow: 0 20px 60px rgba(0,0,0,0.3);
            animation: slideUp 0.3s;
            max-height: 80vh;
            overflow-y: auto;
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
        
        .warning-title.success {
            color: #27ae60;
        }
        
        .warning-title.warning {
            color: #e67e22;
        }
        
        .warning-message {
            color: #666;
            margin-bottom: 20px;
            line-height: 1.6;
        }
        
        .warning-bullets {
            text-align: left;
            background: #f8f9fa;
            padding: 15px 20px;
            border-radius: 8px;
            margin-bottom: 25px;
            max-height: 300px;
            overflow-y: auto;
        }
        
        .warning-bullets ul {
            list-style: none;
        }
        
        .warning-bullets li {
            padding: 10px 0;
            color: #555;
            display: flex;
            align-items: flex-start;
            gap: 10px;
            border-bottom: 1px solid #eee;
            line-height: 1.4;
        }
        
        .warning-bullets li:last-child {
            border-bottom: none;
        }
        
        .warning-bullets li.warning-item::before {
            content: "⚠️";
            font-size: 16px;
            color: #e74c3c;
        }
        
        .warning-bullets li.info-item::before {
            content: "ℹ️";
            font-size: 16px;
            color: #3498db;
        }
        
        .warning-bullets li.success-item::before {
            content: "✅";
            font-size: 16px;
            color: #27ae60;
        }
        
        .warning-bullets li.error-item::before {
            content: "❌";
            font-size: 16px;
            color: #c0392b;
        }
        
        .warning-bullets li.security-item::before {
            content: "🔒";
            font-size: 16px;
            color: #1a237e;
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
        
        .warning-btn.upload {
            background: #27ae60;
            color: white;
        }
        
        .warning-btn.upload:hover {
            background: #219a52;
            transform: translateY(-2px);
            box-shadow: 0 5px 15px rgba(39, 174, 96, 0.3);
        }
        
        .warning-btn.blocked {
            background: #e74c3c;
            color: white;
            cursor: not-allowed;
            opacity: 0.6;
        }
        
        .warning-btn.blocked:hover {
            transform: none;
            box-shadow: none;
        }
        
        /* Progress Bar */
        .upload-progress {
            margin-top: 15px;
            display: none;
        }
        
        .progress-bar {
            height: 6px;
            background: #f0f0f0;
            border-radius: 3px;
            overflow: hidden;
        }
        
        .progress-fill {
            height: 100%;
            background: linear-gradient(90deg, #667eea, #764ba2);
            width: 0%;
            transition: width 0.3s;
        }
        
        .progress-text {
            font-size: 12px;
            color: #666;
            margin-top: 5px;
            text-align: right;
        }
        
        /* Responsive */
        @media (max-width: 768px) {
            .sidebar {
                display: none;
            }
            
            .main-content {
                margin-left: 0;
            }
            
            .warning-buttons {
                flex-direction: column;
            }
        }
    </style>
</head>
<body>
    <!-- Warning Modal -->
    <div class="warning-modal" id="warningModal">
        <div class="warning-content">
            <div class="warning-icon" id="warningIcon">⚠️</div>
            <div class="warning-title" id="warningTitle">Upload Warning</div>
            <div class="warning-message" id="warningMessage">Please review the file details before uploading.</div>
            <div class="warning-bullets" id="warningBullets">
                <ul id="bulletList"></ul>
            </div>
            <div class="warning-buttons">
                <button class="warning-btn cancel" id="cancelBtn">Cancel</button>
                <button class="warning-btn upload" id="confirmBtn">Upload File</button>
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
            <a href="staff_dashboard.php">🏠 Dashboard</a>
            <a href="upload_document.php" class="active">📤 Upload Document</a>
            
            <div class="menu-header">📁 DOCUMENTS</div>
            <a href="my_document.php?status=all">📋 All Documents</a>
            <a href="my_document.php?status=Pending">⏳ Pending</a>
            <a href="my_document.php?status=Admin_Approved">✅ Approved</a>
            <a href="my_document.php?status=Admin_Rejected">❌ Admin Rejected</a>
            <a href="my_document.php?status=Mgr_Rejected">❌ Manager Rejected</a>
            
            <div class="menu-header">⚙️ SETTINGS</div>
            <a href="staff_profile.php">👤 Profile</a>
            <a href="logout.php">🚪 Logout</a>
        </div>
    </div>
    
    <!-- Main Content -->
    <div class="main-content">
        <!-- Header -->
        <div class="header">
            <h2>Upload Document</h2>
            <div class="user-info">
                <span>Welcome, <?php echo htmlspecialchars($staff_name); ?></span>
                <div class="user-avatar">
                    <?php echo strtoupper(substr($staff_name, 0, 1)); ?>
                </div>
            </div>
        </div>
        
        <div class="upload-container">
            <!-- Alert Message -->
            <?php if (!empty($msg)): ?>
                <div class="alert <?php echo $msg_type; ?>">
                    <span class="alert-icon"><?php echo $msg_type == 'success' ? '✅' : '❌'; ?></span>
                    <?php echo htmlspecialchars($msg); ?>
                </div>
            <?php endif; ?>
            
            <!-- Upload Card -->
            <div class="upload-card">
                <div class="card-header">
                    <h3>Upload New Document</h3>
                    <p>Supported formats: PDF, DOC, DOCX, JPG, PNG, GIF (Max 5MB)</p>
                </div>
                
                <div class="card-body">
                    <form id="uploadForm" method="POST" enctype="multipart/form-data">
                        <!-- Category Selection -->
                        <div class="form-group">
                            <label class="form-label">Document Category <span style="color: #dc3545;">*</span></label>
                            <select name="category" class="form-control" required id="category">
                                <option value="">Select Category</option>
                                <?php foreach ($categories as $cat): ?>
                                    <option value="<?php echo $cat; ?>"><?php echo $cat; ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        
                        <!-- File Upload Area -->
                        <div class="form-group">
                            <label class="form-label">Choose File <span style="color: #dc3545;">*</span></label>
                            <div class="file-upload-area" id="dropArea">
                                <input type="file" name="document" id="fileInput" accept=".pdf,.doc,.docx,.jpg,.jpeg,.png,.gif" required>
                                <div class="upload-icon" id="uploadIcon">📁</div>
                                <div class="upload-text" id="uploadText">Drag & Drop file here</div>
                                <div class="upload-hint" id="uploadHint">or click to browse</div>
                                
                                <!-- File Info -->
                                <div class="file-info" id="fileInfo">
                                    <div class="file-name" id="fileName"></div>
                                    <div class="file-size" id="fileSize"></div>
                                    <div class="file-info-grid" id="fileInfoGrid"></div>
                                    <div class="file-warning" id="fileWarning" style="display: none;"></div>
                                </div>
                            </div>
                        </div>
                        
                        <!-- Progress Bar (hidden by default) -->
                        <div class="upload-progress" id="progressContainer">
                            <div class="progress-bar">
                                <div class="progress-fill" id="progressFill"></div>
                            </div>
                            <div class="progress-text" id="progressText">0%</div>
                        </div>
                        
                        <!-- Review Button -->
                        <button type="button" class="submit-btn" id="reviewBtn" onclick="reviewFile()">
                            <span>🔍</span>
                            Review & Upload
                        </button>
                    </form>
                    
                    <!-- Guidelines with Warnings -->
                    <div class="guidelines">
                        <h4>📋 Upload Guidelines & Security Warnings</h4>
                        <ul>
                            <li>Maximum file size: <strong>5MB</strong></li>
                            <li>Allowed formats: PDF, DOC, DOCX, JPG, PNG, GIF</li>
                            <li class="warning">⚠️ Files are automatically scanned for security threats</li>
                            <li class="warning">⚠️ Do not upload confidential or sensitive information</li>
                            <li class="warning">⚠️ Executable files (.exe, .bat, .sh, .php) are BLOCKED</li>
                            <li class="security">🔒 Files with suspicious content will be flagged</li>
                            <li class="security">🔒 Your upload will be reviewed by manager/admin</li>
                            <li>You'll be notified of approval/rejection via dashboard</li>
                        </ul>
                    </div>
                </div>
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
        let fileData = null;
        
        function showWarning(options) {
            // Set content
            warningIcon.textContent = options.icon || '⚠️';
            warningTitle.textContent = options.title || 'Warning';
            warningTitle.className = `warning-title ${options.titleClass || ''}`;
            warningMessage.textContent = options.message || 'Please review before proceeding.';
            
            // Set bullets
            if (options.bullets && options.bullets.length > 0) {
                bulletList.innerHTML = '';
                options.bullets.forEach(bullet => {
                    const li = document.createElement('li');
                    li.innerHTML = bullet.text || bullet;
                    li.className = bullet.class || 'info-item';
                    bulletList.appendChild(li);
                });
                warningBullets.style.display = 'block';
            } else {
                warningBullets.style.display = 'none';
            }
            
            // Set button
            confirmBtn.textContent = options.confirmText || 'Confirm';
            confirmBtn.className = `warning-btn ${options.confirmClass || 'upload'}`;
            confirmBtn.disabled = options.disableConfirm || false;
            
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
        
        // File upload drag & drop
        const dropArea = document.getElementById('dropArea');
        const fileInput = document.getElementById('fileInput');
        const fileInfo = document.getElementById('fileInfo');
        const fileName = document.getElementById('fileName');
        const fileSize = document.getElementById('fileSize');
        const fileWarning = document.getElementById('fileWarning');
        const fileInfoGrid = document.getElementById('fileInfoGrid');
        const uploadIcon = document.getElementById('uploadIcon');
        const uploadText = document.getElementById('uploadText');
        const uploadHint = document.getElementById('uploadHint');
        const reviewBtn = document.getElementById('reviewBtn');
        const progressContainer = document.getElementById('progressContainer');
        const progressFill = document.getElementById('progressFill');
        const progressText = document.getElementById('progressText');
        
        // Prevent default drag behaviors
        ['dragenter', 'dragover', 'dragleave', 'drop'].forEach(eventName => {
            dropArea.addEventListener(eventName, preventDefaults, false);
            document.body.addEventListener(eventName, preventDefaults, false);
        });
        
        function preventDefaults(e) {
            e.preventDefault();
            e.stopPropagation();
        }
        
        // Highlight drop area on drag over
        ['dragenter', 'dragover'].forEach(eventName => {
            dropArea.addEventListener(eventName, highlight, false);
        });
        
        ['dragleave', 'drop'].forEach(eventName => {
            dropArea.addEventListener(eventName, unhighlight, false);
        });
        
        function highlight() {
            dropArea.classList.add('dragover');
        }
        
        function unhighlight() {
            dropArea.classList.remove('dragover');
        }
        
        // Handle dropped files
        dropArea.addEventListener('drop', handleDrop, false);
        
        function handleDrop(e) {
            const dt = e.dataTransfer;
            const files = dt.files;
            fileInput.files = files;
            handleFiles(files);
        }
        
        // Handle click on drop area
        dropArea.addEventListener('click', function() {
            fileInput.click();
        });
        
        // Handle selected files
        fileInput.addEventListener('change', function() {
            handleFiles(this.files);
        });
        
        function handleFiles(files) {
            if (files.length > 0) {
                const file = files[0];
                fileData = file;
                
                // Basic file info
                fileName.textContent = `📄 ${file.name}`;
                fileSize.textContent = `📦 Size: ${formatFileSize(file.size)}`;
                
                // Add file type info
                const fileExt = file.name.split('.').pop().toLowerCase();
                const fileType = getFileType(fileExt);
                
                fileInfoGrid.innerHTML = `
                    <div class="info-tag"><span>Type:</span> ${fileExt.toUpperCase()}</div>
                    <div class="info-tag"><span>Category:</span> ${fileType}</div>
                `;
                
                fileInfo.classList.add('show');
                
                // Validate file
                const validation = validateFile(file);
                
                // Clear previous classes
                dropArea.classList.remove('warning', 'success');
                
                if (!validation.valid) {
                    // Blocked upload
                    dropArea.classList.add('warning');
                    uploadIcon.textContent = '🚫';
                    uploadText.textContent = 'File Rejected';
                    uploadHint.textContent = 'Security check failed';
                    
                    fileWarning.style.display = 'block';
                    fileWarning.className = 'file-warning';
                    fileWarning.innerHTML = validation.warnings.map(w => `❌ ${w}`).join('<br>');
                    
                    reviewBtn.disabled = true;
                    reviewBtn.style.opacity = '0.5';
                    reviewBtn.style.cursor = 'not-allowed';
                    
                    showToast('File blocked due to security reasons', '🚫', 'Upload Blocked', 'error');
                    
                } else if (validation.warnings.length > 0) {
                    // Warnings but can proceed
                    dropArea.classList.add('warning');
                    uploadIcon.textContent = '⚠️';
                    uploadText.textContent = 'File has warnings';
                    uploadHint.textContent = 'Review before upload';
                    
                    fileWarning.style.display = 'block';
                    fileWarning.className = 'file-warning';
                    fileWarning.innerHTML = validation.warnings.map(w => `⚠️ ${w}`).join('<br>');
                    
                    reviewBtn.disabled = false;
                    reviewBtn.style.opacity = '1';
                    reviewBtn.style.cursor = 'pointer';
                    
                } else {
                    // Safe file
                    dropArea.classList.add('success');
                    uploadIcon.textContent = '✅';
                    uploadText.textContent = 'File ready';
                    uploadHint.textContent = 'Click Review to continue';
                    
                    fileWarning.style.display = 'none';
                    
                    reviewBtn.disabled = false;
                    reviewBtn.style.opacity = '1';
                    reviewBtn.style.cursor = 'pointer';
                }
            }
        }
        
        function getFileType(ext) {
            const types = {
                'pdf': 'Document',
                'doc': 'Word Document',
                'docx': 'Word Document',
                'jpg': 'Image',
                'jpeg': 'Image',
                'png': 'Image',
                'gif': 'Image'
            };
            return types[ext] || 'Unknown';
        }
        
        function formatFileSize(bytes) {
            if (bytes === 0) return '0 Bytes';
            const k = 1024;
            const sizes = ['Bytes', 'KB', 'MB', 'GB'];
            const i = Math.floor(Math.log(bytes) / Math.log(k));
            return parseFloat((bytes / Math.pow(k, i)).toFixed(2)) + ' ' + sizes[i];
        }
        
        function validateFile(file) {
            const result = {
                valid: true,
                warnings: []
            };
            
            const fileName = file.name;
            const fileSize = file.size / 1024 / 1024; // MB
            const fileExt = fileName.split('.').pop().toLowerCase();
            
            // DANGEROUS - Blocked extensions
            const dangerousExtensions = ['exe', 'bat', 'cmd', 'sh', 'php', 'js', 'html', 'htm', 'jar', 'msi', 'vbs', 'ps1'];
            if (dangerousExtensions.includes(fileExt)) {
                result.valid = false;
                result.warnings.push(`🚫 DANGEROUS FILE TYPE DETECTED: .${fileExt}`);
                result.warnings.push(`   This file type can contain malicious code`);
                result.warnings.push(`   Upload blocked for security reasons`);
            }
            
            // Check file size
            if (fileSize > 5) {
                result.valid = false;
                result.warnings.push(`📦 FILE TOO LARGE: ${fileSize.toFixed(2)} MB`);
                result.warnings.push(`   Maximum allowed size is 5 MB`);
            }
            
            // Check allowed types (if not already blocked)
            const allowedTypes = ['pdf', 'doc', 'docx', 'jpg', 'jpeg', 'png', 'gif'];
            if (!allowedTypes.includes(fileExt) && result.valid) {
                result.valid = false;
                result.warnings.push(`❌ UNSUPPORTED FILE TYPE: .${fileExt}`);
                result.warnings.push(`   Allowed types: PDF, DOC, DOCX, JPG, PNG, GIF`);
            }
            
            // Check filename for suspicious characters (warning only)
            const suspiciousPatterns = [/[<>:"/\\|?*]/, /\.\./, /^\./];
            if (suspiciousPatterns.some(pattern => pattern.test(fileName))) {
                result.warnings.push(`⚠️ Filename contains invalid characters`);
                result.warnings.push(`   Avoid: < > : " / \\ | ? *`);
            }
            
            // Check for very long filename
            if (fileName.length > 100) {
                result.warnings.push(`⚠️ Filename is very long (${fileName.length} chars)`);
                result.warnings.push(`   Consider using a shorter name`);
            }
            
            // Check for spaces in filename
            if (fileName.includes(' ')) {
                result.warnings.push(`⚠️ Filename contains spaces`);
                result.warnings.push(`   Use underscores or hyphens instead`);
            }
            
            // Check for empty file
            if (file.size === 0) {
                result.valid = false;
                result.warnings.push(`❌ File is empty (0 bytes)`);
            }
            
            // Check for potential duplicate (by name pattern)
            const datePattern = /\d{8,}_/; // Looks like timestamp
            if (!datePattern.test(fileName)) {
                result.warnings.push(`ℹ️ Consider using a descriptive filename`);
                result.warnings.push(`   Files are automatically renamed on upload`);
            }
            
            return result;
        }
        
        function reviewFile() {
            const category = document.getElementById('category').value;
            
            if (!category) {
                showWarning({
                    icon: '⚠️',
                    title: 'Missing Category',
                    titleClass: 'warning',
                    message: 'Please select a document category before uploading.',
                    bullets: [
                        {text: 'Category helps organize your documents', class: 'info-item'},
                        {text: 'Choose from: Report, Invoice, Letter, etc.', class: 'info-item'},
                        {text: 'You can change category later if needed', class: 'info-item'}
                    ],
                    confirmClass: 'cancel',
                    confirmText: 'OK, Select Category'
                });
                return;
            }
            
            if (!fileData) {
                showWarning({
                    icon: '⚠️',
                    title: 'No File Selected',
                    titleClass: 'warning',
                    message: 'Please choose a file to upload.',
                    bullets: [
                        {text: 'Click the upload area to browse files', class: 'info-item'},
                        {text: 'Or drag and drop a file anywhere in the box', class: 'info-item'},
                        {text: 'Supported formats: PDF, DOC, DOCX, JPG, PNG, GIF', class: 'success-item'}
                    ],
                    confirmClass: 'cancel',
                    confirmText: 'OK, Select File'
                });
                return;
            }
            
            const validation = validateFile(fileData);
            
            if (!validation.valid) {
                // Blocked upload - show detailed error
                showWarning({
                    icon: '🚫',
                    title: '⚠️ UPLOAD BLOCKED ⚠️',
                    titleClass: 'warning',
                    message: 'This file cannot be uploaded due to security policies:',
                    bullets: validation.warnings.map(w => ({text: w, class: 'error-item'})),
                    confirmClass: 'blocked',
                    confirmText: 'Cannot Upload',
                    disableConfirm: true
                });
                
            } else if (validation.warnings.length > 0) {
                // Warnings but can proceed
                const warningBullets = validation.warnings.map(w => ({text: w, class: 'warning-item'}));
                
                // Add file info
                warningBullets.unshift(
                    {text: `📁 Category: ${category}`, class: 'success-item'},
                    {text: `📄 File: ${fileData.name}`, class: 'info-item'},
                    {text: `📦 Size: ${formatFileSize(fileData.size)}`, class: 'info-item'}
                );
                
                // Add final warning
                warningBullets.push(
                    {text: '⚠️ Are you sure you want to upload this file?', class: 'warning-item'}
                );
                
                showWarning({
                    icon: '⚠️',
                    title: 'Upload Warnings',
                    titleClass: 'warning',
                    message: 'Please review the following warnings before proceeding:',
                    bullets: warningBullets,
                    confirmClass: 'upload',
                    confirmText: 'Yes, Upload Anyway',
                    callback: function() {
                        startUpload();
                    }
                });
                
            } else {
                // Safe file - show confirmation with details
                showWarning({
                    icon: '✅',
                    title: 'Confirm Upload',
                    titleClass: 'success',
                    message: 'Please confirm the file details:',
                    bullets: [
                        {text: `📁 Category: ${category}`, class: 'success-item'},
                        {text: `📄 Filename: ${fileData.name}`, class: 'info-item'},
                        {text: `📦 Size: ${formatFileSize(fileData.size)}`, class: 'info-item'},
                        {text: `🔍 Type: ${fileData.type || 'Unknown'}`, class: 'info-item'},
                        {text: '✅ File passed security check', class: 'success-item'},
                        {text: '🔒 File will be scanned for threats', class: 'security-item'},
                        {text: '📋 You will be notified of decision', class: 'info-item'}
                    ],
                    confirmClass: 'upload',
                    confirmText: '✓ Upload Now',
                    callback: function() {
                        startUpload();
                    }
                });
            }
        }
        
        function startUpload() {
            // Show progress bar
            progressContainer.style.display = 'block';
            reviewBtn.disabled = true;
            
            // Simulate progress (in production, this would be real upload progress)
            let progress = 0;
            const interval = setInterval(() => {
                progress += 5;
                progressFill.style.width = progress + '%';
                progressText.textContent = progress + '%';
                
                if (progress >= 100) {
                    clearInterval(interval);
                    // Submit the form
                    document.getElementById('uploadForm').submit();
                }
            }, 100);
        }
        
        // Toast notification function
        function showToast(message, icon = 'ℹ️', title = 'Notice', type = 'info') {
            const toast = document.createElement('div');
            toast.className = `toast-notification ${type}`;
            toast.innerHTML = `
                <div class="toast-icon">${icon}</div>
                <div class="toast-content">
                    <div class="toast-title">${title}</div>
                    <div class="toast-message">${message}</div>
                </div>
                <div class="toast-close" onclick="this.parentElement.remove()">×</div>
            `;
            document.body.appendChild(toast);
            
            // Auto remove after 5 seconds
            setTimeout(() => {
                if (toast.parentNode) {
                    toast.style.animation = 'slideOutRight 0.3s';
                    setTimeout(() => {
                        if (toast.parentNode) {
                            toast.remove();
                        }
                    }, 300);
                }
            }, 5000);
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
            if (e.key === 'Escape' && warningModal.classList.contains('show')) {
                warningModal.classList.remove('show');
            }
        });
        
        // Warning for leaving page with unsaved changes
        let formChanged = false;
        
        document.getElementById('category').addEventListener('change', function() {
            formChanged = true;
        });
        
        fileInput.addEventListener('change', function() {
            formChanged = true;
        });
        
        window.addEventListener('beforeunload', function(e) {
            if (formChanged && !reviewBtn.disabled) {
                const message = '⚠️ You have unsaved changes! Leaving now will cancel your upload.';
                e.returnValue = message;
                return message;
            }
        });
        
        // Initialize tooltips or additional features
        document.addEventListener('DOMContentLoaded', function() {
            // Show welcome toast
            setTimeout(() => {
                showToast('Select a file to begin upload', '📤', 'Ready to Upload', 'info');
            }, 1000);
        });
    </script>
</body>
</html>
<?php
// Close any open statements if needed
?>