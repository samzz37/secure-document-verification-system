<?php
// scan_ajax.php - Optimized version
header('Content-Type: text/plain'); // Return plain text

if(isset($_POST['file_path'], $_POST['doc_id'])){
    $file_path = $_POST['file_path'];
    $doc_id = (int)$_POST['doc_id'];

    // Validate file path exists
    if(!file_exists($file_path)){
        echo "File Not Found";
        exit;
    }

    // Execute Python scan safely
    $escaped_path = escapeshellarg($file_path);
    $alert = trim(shell_exec("python scan_file.py $escaped_path"));

    // Connect to DB
    $conn = new mysqli("localhost","root","","digital");
    if($conn->connect_error){
        echo "DB Connection Error";
        exit;
    }

    // Use prepared statement for safety
    $stmt = $conn->prepare("UPDATE documents SET alert_message=? WHERE id=?");
    $stmt->bind_param("si", $alert, $doc_id);
    if(!$stmt->execute()){
        echo "DB Update Error";
        exit;
    }
    $stmt->close();
    $conn->close();

    // Return the alert message
    echo $alert;
} else {
    echo "Invalid Request";
}
?>