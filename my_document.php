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

// Get status filter from URL
$status_filter = isset($_GET['status']) ? $_GET['status'] : 'all';

// Base query
$sql = "SELECT * FROM documents WHERE staff_id = ?";
$params = [$staff_id];
$types = "i";

// Add status filter if not 'all'
if ($status_filter != 'all') {
    // Validate status to prevent SQL injection
    $valid_statuses = ['Pending', 'Admin_Approved', 'Admin_Rejected', 'Mgr_Rejected'];
    if (in_array($status_filter, $valid_statuses)) {
        $sql .= " AND status = ?";
        $params[] = $status_filter;
        $types .= "s";
    } else {
        $status_filter = 'all';
    }
}

$sql .= " ORDER BY created_at DESC";

// Prepare and execute query
$stmt = $conn->prepare($sql);
$stmt->bind_param($types, ...$params);
$stmt->execute();
$result = $stmt->get_result();

// Get counts for summary
$counts_sql = "SELECT 
    COUNT(*) as total,
    SUM(CASE WHEN status = 'Pending' THEN 1 ELSE 0 END) as pending,
    SUM(CASE WHEN status = 'Admin_Approved' THEN 1 ELSE 0 END) as approved,
    SUM(CASE WHEN status = 'Admin_Rejected' THEN 1 ELSE 0 END) as admin_rejected,
    SUM(CASE WHEN status = 'Mgr_Rejected' THEN 1 ELSE 0 END) as mgr_rejected
    FROM documents WHERE staff_id = ?";

$counts_stmt = $conn->prepare($counts_sql);
$counts_stmt->bind_param("i", $staff_id);
$counts_stmt->execute();
$counts_result = $counts_stmt->get_result();
$counts = $counts_result->fetch_assoc();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>My Documents - Staff Panel</title>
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
        
        /* Stats Cards */
        .stats-container {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 20px;
            margin-bottom: 30px;
        }
        
        .stat-card {
            background: white;
            padding: 25px;
            border-radius: 12px;
            box-shadow: 0 2px 10px rgba(0,0,0,0.05);
            text-align: center;
            transition: transform 0.3s;
        }
        
        .stat-card:hover {
            transform: translateY(-5px);
            box-shadow: 0 5px 20px rgba(0,0,0,0.1);
        }
        
        .stat-card .stat-value {
            font-size: 36px;
            font-weight: bold;
            color: #1a237e;
            margin-bottom: 5px;
        }
        
        .stat-card .stat-label {
            color: #666;
            font-size: 14px;
            text-transform: uppercase;
            letter-spacing: 1px;
        }
        
        .stat-card.pending { border-bottom: 4px solid #ffc107; }
        .stat-card.approved { border-bottom: 4px solid #28a745; }
        .stat-card.rejected { border-bottom: 4px solid #dc3545; }
        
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
            background: #1a237e;
            color: white;
        }
        
        .filter-tab.pending.active { background: #ffc107; color: #333; }
        .filter-tab.approved.active { background: #28a745; color: white; }
        .filter-tab.rejected.active { background: #dc3545; color: white; }
        
        /* Table Styles */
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
        
        .status-Admin_Approved {
            background: #d4edda;
            color: #155724;
        }
        
        .status-Admin_Rejected, .status-Mgr_Rejected {
            background: #f8d7da;
            color: #721c24;
        }
        
        /* Alert Badges */
        .alert-safe {
            color: #28a745;
            font-weight: 600;
        }
        
        .alert-danger {
            color: #dc3545;
            font-weight: 600;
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
        
        .file-icon {
            font-size: 18px;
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
                width: 0;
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
    <!-- Sidebar -->
    <div class="sidebar">
        <div class="sidebar-header">
            <h3>Staff Panel</h3>
            <p><?php echo htmlspecialchars($staff_name); ?></p>
        </div>
        
        <div class="sidebar-menu">
            <div class="menu-header">📊 MAIN</div>
            <a href="staff_dashboard.php">🏠 Dashboard</a>
            <a href="upload_document.php">📤 Upload Document</a>
            
            <div class="menu-header">📁 MY DOCUMENTS</div>
            <a href="my_document.php?status=all" class="<?php echo $status_filter == 'all' ? 'active' : ''; ?>">📋 All Documents</a>
            <a href="my_document.php?status=Pending" class="<?php echo $status_filter == 'Pending' ? 'active' : ''; ?>">⏳ Pending</a>
            <a href="my_document.php?status=Admin_Approved" class="<?php echo $status_filter == 'Admin_Approved' ? 'active' : ''; ?>">✅ Approved</a>
            <a href="my_document.php?status=Admin_Rejected" class="<?php echo $status_filter == 'Admin_Rejected' ? 'active' : ''; ?>">❌ Admin Rejected</a>
            <a href="my_document.php?status=Mgr_Rejected" class="<?php echo $status_filter == 'Mgr_Rejected' ? 'active' : ''; ?>">❌ Manager Rejected</a>
            
            <div class="menu-header">⚙️ SETTINGS</div>
            <a href="logout.php">🚪 Logout</a>
        </div>
    </div>
    
    <!-- Main Content -->
    <div class="main-content">
        <!-- Header -->
        <div class="header">
            <h2>My Documents</h2>
            <div class="user-info">
                <span>Welcome, <?php echo htmlspecialchars($staff_name); ?></span>
                <div class="user-avatar">
                    <?php echo strtoupper(substr($staff_name, 0, 1)); ?>
                </div>
            </div>
        </div>
        
        <!-- Stats Cards -->
        <div class="stats-container">
            <div class="stat-card pending">
                <div class="stat-value"><?php echo (int)($counts['pending'] ?? 0); ?></div>
                <div class="stat-label">Pending</div>
            </div>
            <div class="stat-card approved">
                <div class="stat-value"><?php echo (int)($counts['approved'] ?? 0); ?></div>
                <div class="stat-label">Approved</div>
            </div>
            <div class="stat-card rejected">
                <div class="stat-value">
                    <?php 
                    $total_rejected = ($counts['admin_rejected'] ?? 0) + ($counts['mgr_rejected'] ?? 0);
                    echo (int)$total_rejected;
                    ?>
                </div>
                <div class="stat-label">Rejected</div>
            </div>
            <div class="stat-card">
                <div class="stat-value"><?php echo (int)($counts['total'] ?? 0); ?></div>
                <div class="stat-label">Total</div>
            </div>
        </div>
        
        <!-- Filter Tabs -->
        <div class="filter-tabs">
            <a href="my_document.php?status=all" class="filter-tab <?php echo $status_filter == 'all' ? 'active' : ''; ?>">All</a>
            <a href="my_document.php?status=Pending" class="filter-tab pending <?php echo $status_filter == 'Pending' ? 'active' : ''; ?>">Pending</a>
            <a href="my_document.php?status=Admin_Approved" class="filter-tab approved <?php echo $status_filter == 'Admin_Approved' ? 'active' : ''; ?>">Approved</a>
            <a href="my_document.php?status=Admin_Rejected" class="filter-tab rejected <?php echo $status_filter == 'Admin_Rejected' ? 'active' : ''; ?>">Admin Rejected</a>
            <a href="my_document.php?status=Mgr_Rejected" class="filter-tab rejected <?php echo $status_filter == 'Mgr_Rejected' ? 'active' : ''; ?>">Manager Rejected</a>
        </div>
        
        <!-- Documents Table -->
        <div class="table-container">
            <table>
                <thead>
                    <tr>
                        <th>ID</th>
                        <th>Category</th>
                        <th>File</th>
                        <th>Status</th>
                        <th>Alert</th>
                        <th>Manager Note</th>
                        <th>Admin Note</th>
                        <th>Uploaded At</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if ($result && $result->num_rows > 0): ?>
                        <?php while ($row = $result->fetch_assoc()): ?>
                            <tr>
                                <td>#<?php echo (int)$row['id']; ?></td>
                                <td>
                                    <span style="background: #e3f2fd; padding: 4px 8px; border-radius: 4px; font-size: 12px;">
                                        <?php echo htmlspecialchars($row['category'] ?? 'General'); ?>
                                    </span>
                                </td>
                                <td>
                                    <a href="<?php echo htmlspecialchars($row['file_path']); ?>" target="_blank" class="file-link">
                                        <span class="file-icon">📄</span>
                                        <?php echo htmlspecialchars($row['file_name']); ?>
                                    </a>
                                </td>
                                <td>
                                    <span class="status-badge status-<?php echo $row['status']; ?>">
                                        <?php 
                                        $status_display = $row['status'];
                                        if ($status_display == 'Admin_Approved') $status_display = 'Approved';
                                        if ($status_display == 'Admin_Rejected') $status_display = 'Admin Rejected';
                                        if ($status_display == 'Mgr_Rejected') $status_display = 'Manager Rejected';
                                        echo $status_display;
                                        ?>
                                    </span>
                                </td>
                                <td>
                                    <?php if (!empty($row['alert_message'])): ?>
                                        <span class="<?php echo strpos($row['alert_message'], 'Danger') !== false ? 'alert-danger' : 'alert-safe'; ?>">
                                            <?php echo htmlspecialchars($row['alert_message']); ?>
                                        </span>
                                    <?php else: ?>
                                        -
                                    <?php endif; ?>
                                </td>
                                <td><?php echo htmlspecialchars($row['manager_note'] ?? '-'); ?></td>
                                <td><?php echo htmlspecialchars($row['admin_note'] ?? '-'); ?></td>
                                <td>
                                    <span style="font-size: 12px; color: #666;">
                                        <?php echo date('d M Y, H:i', strtotime($row['created_at'])); ?>
                                    </span>
                                </td>
                            </tr>
                        <?php endwhile; ?>
                    <?php else: ?>
                        <tr>
                            <td colspan="8" class="empty-state">
                                <div>📂 No documents found</div>
                                <p style="margin-top: 10px; color: #999;">
                                    <?php if ($status_filter != 'all'): ?>
                                        No documents with status "<?php echo htmlspecialchars($status_filter); ?>"
                                    <?php else: ?>
                                        You haven't uploaded any documents yet
                                    <?php endif; ?>
                                </p>
                                <a href="upload_document.php" style="display: inline-block; margin-top: 15px; padding: 8px 20px; background: #1a237e; color: white; text-decoration: none; border-radius: 5px;">
                                    Upload Document
                                </a>
                            </td>
                        </tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</body>
</html>
<?php
$stmt->close();
if (isset($counts_stmt)) $counts_stmt->close();
?>