<?php
session_start();
require_once 'db_connect.php';

header('Content-Type: application/json');

// Only admin can access
if (!isset($_SESSION['user_id']) || $_SESSION['role'] != 'admin') {
    http_response_code(403);
    echo json_encode(['success' => false, 'error' => 'Access denied']);
    exit();
}

$conn = db();

if (isset($_GET['id'])) {
    $user_id = (int)$_GET['id'];
    
    // Don't allow editing own account through this endpoint
    if ($user_id == $_SESSION['user_id']) {
        echo json_encode(['success' => false, 'error' => 'Cannot edit your own account here']);
        exit();
    }
    
    $stmt = $conn->prepare("SELECT id, name, email, username, role FROM users WHERE id = ?");
    $stmt->bind_param("i", $user_id);
    $stmt->execute();
    $result = $stmt->get_result();
    
    if ($row = $result->fetch_assoc()) {
        echo json_encode(['success' => true, 'user' => $row]);
    } else {
        echo json_encode(['success' => false, 'error' => 'User not found']);
    }
    $stmt->close();
} else {
    echo json_encode(['success' => false, 'error' => 'No user ID provided']);
}
?>