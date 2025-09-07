<?php
session_start();
require_once 'db_config.php';

header('Content-Type: application/json');

// Verify official is logged in
if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'official') {
    echo json_encode(['success' => false, 'message' => 'Unauthorized access']);
    exit();
}

$official_id = $_SESSION['user_id'];
$assignment_id = $_POST['assignment_id'] ?? null;
$new_status = $_POST['status'] ?? null;

if (!$assignment_id || !$new_status) {
    echo json_encode(['success' => false, 'message' => 'Invalid request']);
    exit();
}

try {
    // Verify assignment belongs to this official's secretaries
    $stmt = $mysqli->prepare("
        SELECT sa.assignment_id 
        FROM secretary_assignments sa
        JOIN park_secretaries ps ON sa.secretary_id = ps.secretary_id
        WHERE sa.assignment_id = ? AND ps.official_id = ?
    ");
    $stmt->bind_param("ii", $assignment_id, $official_id);
    $stmt->execute();
    $result = $stmt->get_result();
    
    if (!$result->fetch_assoc()) {
        throw new Exception('Assignment not found or unauthorized');
    }
    $stmt->close();
    
    // Update status
    $update_stmt = $mysqli->prepare("
        UPDATE secretary_assignments 
        SET status = ? 
        WHERE assignment_id = ?
    ");
    $update_stmt->bind_param("si", $new_status, $assignment_id);
    $update_stmt->execute();
    $update_stmt->close();
    
    // Log activity
    $log_stmt = $mysqli->prepare("
        INSERT INTO system_logs 
        (user_type, user_id, action, description)
        VALUES ('official', ?, ?, ?)
    ");
    $action = 'Updated assignment status';
    $description = "Changed assignment #$assignment_id to $new_status";
    $log_stmt->bind_param("iss", $official_id, $action, $description);
    $log_stmt->execute();
    $log_stmt->close();
    
    echo json_encode([
        'success' => true,
        'message' => 'Assignment updated successfully'
    ]);
    
} catch (Exception $e) {
    echo json_encode([
        'success' => false,
        'message' => $e->getMessage()
    ]);
}
?>