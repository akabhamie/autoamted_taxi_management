<?php
session_start();
require_once 'db_config.php';

// Verify official is logged in
if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'official') {
    die('Unauthorized access');
}

$official_id = $_SESSION['user_id'];
$assignment_id = $_GET['id'] ?? null;

if (!$assignment_id) {
    die('Invalid request');
}

try {
    // Get assignment details
    $stmt = $mysqli->prepare("
        SELECT sa.*, p.park_name, p.location, ps.full_name, ps.badge_number
        FROM secretary_assignments sa
        JOIN parks p ON sa.park_id = p.park_id
        JOIN park_secretaries ps ON sa.secretary_id = ps.secretary_id
        WHERE sa.assignment_id = ? AND ps.official_id = ?
    ");
    $stmt->bind_param("ii", $assignment_id, $official_id);
    $stmt->execute();
    $result = $stmt->get_result();
    $assignment = $result->fetch_assoc();
    
    if (!$assignment) {
        die('Assignment not found or unauthorized');
    }
    $stmt->close();
    
    // Get all parks for dropdown
    $parks_stmt = $mysqli->prepare("SELECT park_id, park_name, location FROM parks WHERE is_active = TRUE ORDER BY park_name");
    $parks_stmt->execute();
    $parks_result = $parks_stmt->get_result();
    $parks = [];
    while ($row = $parks_result->fetch_assoc()) {
        $parks[] = $row;
    }
    $parks_stmt->close();
    
    ?>
    <form id="editAssignmentForm" action="save_assignment.php" method="POST">
        <input type="hidden" name="assignment_id" value="<?= $assignment['assignment_id'] ?>">
        
        <div class="mb-3">
            <label class="form-label">Secretary</label>
            <input type="text" class="form-control" value="<?= htmlspecialchars($assignment['full_name']) ?> (<?= htmlspecialchars($assignment['badge_number']) ?>)" readonly>
        </div>
        
        <div class="mb-3">
            <label for="park_id" class="form-label">Park</label>
            <select class="form-select" id="park_id" name="park_id" required>
                <?php foreach ($parks as $park): ?>
                    <option value="<?= $park['park_id'] ?>" <?= $park['park_id'] == $assignment['park_id'] ? 'selected' : '' ?>>
                        <?= htmlspecialchars($park['park_name']) ?> (<?= htmlspecialchars($park['location']) ?>)
                    </option>
                <?php endforeach; ?>
            </select>
        </div>
        
        <div class="mb-3">
            <label for="notes" class="form-label">Notes</label>
            <textarea class="form-control" id="notes" name="notes" rows="3"><?= htmlspecialchars($assignment['notes']) ?></textarea>
        </div>
        
        <div class="d-flex justify-content-end">
            <button type="button" class="btn btn-outline-secondary me-2" data-bs-dismiss="modal">Cancel</button>
            <button type="submit" class="btn btn-primary">Save Changes</button>
        </div>
    </form>
    
    <script>
        document.getElementById('editAssignmentForm').addEventListener('submit', function(e) {
            e.preventDefault();
            const formData = new FormData(this);
            
            fetch(this.action, {
                method: 'POST',
                body: formData
            })
            .then(response => response.json())
            .then(data => {
                if (data.success) {
                    alert(data.message);
                    location.reload();
                } else {
                    alert('Error: ' + data.message);
                }
            })
            .catch(error => {
                console.error('Error:', error);
                alert('An error occurred');
            });
        });
    </script>
    <?php
    
} catch (Exception $e) {
    die('Error: ' . $e->getMessage());
}
?>