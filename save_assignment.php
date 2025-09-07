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
$park_id = $_POST['park_id'] ?? null;
$notes = trim($_POST['notes'] ?? '');

if (!$assignment_id || !$park_id) {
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
    
    // Verify park exists
    $park_stmt = $mysqli->prepare("SELECT park_id FROM parks WHERE park_id = ?");
    $park_stmt->bind_param("i", $park_id);
    $park_stmt->execute();
    $park_result = $park_stmt->get_result();
    if (!$park_result->fetch_assoc()) {
        throw new Exception('Invalid park selected');
    }
    $park_stmt->close();
    
    // Update assignment
    $update_stmt = $mysqli->prepare("
        UPDATE secretary_assignments 
        SET park_id = ?, notes = ?
        WHERE assignment_id = ?
    ");
    $update_stmt->bind_param("isi", $park_id, $notes, $assignment_id);
    $update_stmt->execute();
    $update_stmt->close();
    
    // Log activity
    $log_stmt = $mysqli->prepare("
        INSERT INTO system_logs 
        (user_type, user_id, action, description)
        VALUES ('official', ?, ?, ?)
    ");
    $action = 'Updated assignment';
    $description = "Modified assignment #$assignment_id";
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