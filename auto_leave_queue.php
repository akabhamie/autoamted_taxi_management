<?php
session_start();
require_once 'db_config.php';
header('Content-Type: application/json');

if (!isset($_SESSION['user_id'])) {
    echo json_encode(['success' => false, 'message' => 'Not authenticated']);
    exit();
}
if (!isset($_POST['token_id'])) {
    echo json_encode(['success' => false, 'message' => 'Token ID required']);
    exit();
}

$mysqli = new mysqli('localhost', 'root', '', 'ATMS');
if ($mysqli->connect_error) {
    echo json_encode(['success' => false, 'message' => 'Database connection failed']);
    exit();
}

$token_id = $mysqli->real_escape_string($_POST['token_id']);
$driver_id = $_SESSION['user_id'];

$stmt = $mysqli->prepare("
    UPDATE queue_tokens 
    SET status = 'completed', completed_at = NOW(), auto_removed = 1
    WHERE token_id = ? AND driver_id = ? AND status = 'active'
");
$stmt->bind_param("ii", $token_id, $driver_id);

if ($stmt->execute()) {
    $log_stmt = $mysqli->prepare("
        INSERT INTO system_logs 
        (user_type, user_id, action, description)
        VALUES ('system', ?, ?, ?)
    ");
    $log_action = "Auto-removed from queue";
    $log_desc = "Driver left park boundary";
    $log_stmt->bind_param("iss", $driver_id, $log_action, $log_desc);
    $log_stmt->execute();
    $log_stmt->close();
    echo json_encode(['success' => true]);
} else {
    echo json_encode(['success' => false, 'message' => 'Failed to update queue']);
}
$stmt->close();
$mysqli->close();
?>