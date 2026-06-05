<?php
session_start();
require_once 'db_connect.php';

header('Content-Type: application/json');
$response = ['success' => false, 'message' => '', 'redirect' => ''];
$conn = db();

// Access control
if(!isset($_SESSION['user_id']) || $_SESSION['role'] != 'manager'){
    http_response_code(403);
    $response['message'] = '❌ Access Denied';
    echo json_encode($response);
    exit;
}

// Validate inputs
if(!isset($_POST['doc_id'], $_POST['note'], $_POST['action'])){
    http_response_code(400);
    $response['message'] = '⚠️ Invalid request. Missing required fields.';
    echo json_encode($response);
    exit;
}

$doc_id = (int)$_POST['doc_id'];
$note = trim($_POST['note']);
$action = $_POST['action'];
$alert = isset($_POST['alert']) ? trim($_POST['alert']) : '';

// Validate action
if(!in_array($action, ['approve', 'reject'])){
    http_response_code(400);
    $response['message'] = '⚠️ Invalid action';
    echo json_encode($response);
    exit;
}

// Get current alert if not provided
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

$stmt = $conn->prepare("UPDATE documents SET status=?, manager_note=?, alert_message=? WHERE id=?");
$stmt->bind_param("sssi", $status, $note, $alert, $doc_id);

if($stmt->execute()){
    $stmt->close();
    $response['success'] = true;
    $response['message'] = ($action === 'approve') 
        ? '✅ Document Approved Successfully!' 
        : '✅ Document Rejected Successfully!';
    $response['redirect'] = 'manager_dashboard.php';
    http_response_code(200);
} else {
    http_response_code(500);
    $response['message'] = '❌ Failed to update document. Please try again.';
}

echo json_encode($response);
$stmt->close();
?>