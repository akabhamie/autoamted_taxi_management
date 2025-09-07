<?php
session_start();
require_once 'db_config.php';

// Verify official is logged in
if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'official') {
    header('Location: login.php');
    exit();
}

$official_id = $_SESSION['user_id'];
$error = '';
$success = '';

// Get all active secretaries for this official
$secretaries_stmt = $mysqli->prepare("
    SELECT secretary_id, full_name, badge_number 
    FROM park_secretaries 
    WHERE official_id = ? AND is_active = TRUE
    ORDER BY full_name
");
$secretaries_stmt->bind_param("i", $official_id);
$secretaries_stmt->execute();
$secretaries_result = $secretaries_stmt->get_result();
$secretaries = $secretaries_result->fetch_all(MYSQLI_ASSOC);
$secretaries_stmt->close();

// Get all active parks
$parks_stmt = $mysqli->prepare("SELECT park_id, park_name, location FROM parks WHERE is_active = TRUE ORDER BY park_name");
$parks_stmt->execute();
$parks_result = $parks_stmt->get_result();
$parks = $parks_result->fetch_all(MYSQLI_ASSOC);
$parks_stmt->close();

// Get current assignments
$assignments_stmt = $mysqli->prepare("
    SELECT sa.assignment_id, sa.park_id, sa.secretary_id, 
           p.park_name, p.location, ps.full_name, ps.badge_number,
           sa.assigned_at, sa.status
    FROM secretary_assignments sa
    JOIN parks p ON sa.park_id = p.park_id
    JOIN park_secretaries ps ON sa.secretary_id = ps.secretary_id
    WHERE ps.official_id = ?
    ORDER BY sa.status, p.park_name
");
$assignments_stmt->bind_param("i", $official_id);
$assignments_stmt->execute();
$assignments_result = $assignments_stmt->get_result();
$assignments = $assignments_result->fetch_all(MYSQLI_ASSOC);
$assignments_stmt->close();

// Process form submission
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        $secretary_id = $_POST['secretary_id'];
        $park_id = $_POST['park_id'];
        $notes = trim($_POST['notes']);
        
        // Validate
        if (empty($secretary_id) || empty($park_id)) {
            throw new Exception('Please select both secretary and park');
        }
        
        // Check if secretary belongs to this official
        $valid_secretary = false;
        foreach ($secretaries as $s) {
            if ($s['secretary_id'] == $secretary_id) {
                $valid_secretary = true;
                break;
            }
        }
        if (!$valid_secretary) {
            throw new Exception('Invalid secretary selected');
        }
        
        // Check if park exists
        $valid_park = false;
        foreach ($parks as $p) {
            if ($p['park_id'] == $park_id) {
                $valid_park = true;
                break;
            }
        }
        if (!$valid_park) {
            throw new Exception('Invalid park selected');
        }
        
        // Check for existing active assignment
        $stmt = $mysqli->prepare("
            SELECT assignment_id FROM secretary_assignments 
            WHERE secretary_id = ? AND status = 'active'
        ");
        $stmt->bind_param("i", $secretary_id);
        $stmt->execute();
        $result = $stmt->get_result();
        if ($result->fetch_assoc()) {
            throw new Exception('This secretary already has an active assignment');
        }
        $stmt->close();
        
        // Create new assignment
        $stmt = $mysqli->prepare("
            INSERT INTO secretary_assignments 
            (secretary_id, park_id, assigned_by, notes)
            VALUES (?, ?, ?, ?)
        ");
        $stmt->bind_param("iiis", $secretary_id, $park_id, $official_id, $notes);
        $stmt->execute();
        $stmt->close();
        
        // Log activity
        $log_stmt = $mysqli->prepare("
            INSERT INTO system_logs 
            (user_type, user_id, action, description)
            VALUES ('official', ?, ?, ?)
        ");
        $action = 'Assigned park to secretary';
        $description = "Assigned park ID $park_id to secretary ID $secretary_id";
        $log_stmt->bind_param("iss", $official_id, $action, $description);
        $log_stmt->execute();
        $log_stmt->close();
        
        $success = 'Park assignment created successfully!';
        
        // Refresh assignments list
        $assignments_stmt = $mysqli->prepare("
            SELECT sa.assignment_id, sa.park_id, sa.secretary_id, 
                   p.park_name, p.location, ps.full_name, ps.badge_number,
                   sa.assigned_at, sa.status
            FROM secretary_assignments sa
            JOIN parks p ON sa.park_id = p.park_id
            JOIN park_secretaries ps ON sa.secretary_id = ps.secretary_id
            WHERE ps.official_id = ?
            ORDER BY sa.status, p.park_name
        ");
        $assignments_stmt->bind_param("i", $official_id);
        $assignments_stmt->execute();
        $assignments_result = $assignments_stmt->get_result();
        $assignments = $assignments_result->fetch_all(MYSQLI_ASSOC);
        $assignments_stmt->close();
        
    } catch (Exception $e) {
        $error = $e->getMessage();
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Assign Parks to Secretaries</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.0/font/bootstrap-icons.css">
    <style>
        .assignment-card {
            border-left: 4px solid #3498db;
            transition: all 0.3s;
        }
        .assignment-card:hover {
            transform: translateY(-3px);
            box-shadow: 0 5px 15px rgba(0,0,0,0.1);
        }
        .assignment-card.inactive {
            border-left-color: #95a5a6;
            opacity: 0.7;
        }
        .status-badge {
            font-size: 0.75rem;
        }
        .map-thumbnail {
            width: 100%;
            height: 120px;
            background-color: #f8f9fa;
            background-image: url('https://maps.googleapis.com/maps/api/staticmap?center=Kenya&zoom=6&size=300x120&key=YOUR_API_KEY');
            background-size: cover;
        }
    </style>
</head>
<body>
    <?php include 'navbar.php'; ?>
    
    <div class="container mt-4">
        <div class="d-flex justify-content-between align-items-center mb-4">
            <h2><i class="bi bi-geo-alt"></i> Park Assignments</h2>
        </div>
        
        <?php if ($error): ?>
            <div class="alert alert-danger"><?= htmlspecialchars($error) ?></div>
        <?php endif; ?>
        
        <?php if ($success): ?>
            <div class="alert alert-success"><?= htmlspecialchars($success) ?></div>
        <?php endif; ?>
        
        <div class="row">
            <div class="col-md-5">
                <div class="card mb-4">
                    <div class="card-header bg-primary text-white">
                        <h5 class="mb-0"><i class="bi bi-plus-circle"></i> New Assignment</h5>
                    </div>
                    <div class="card-body">
                        <form method="POST">
                            <div class="mb-3">
                                <label for="secretary_id" class="form-label">Secretary</label>
                                <select class="form-select" id="secretary_id" name="secretary_id" required>
                                    <option value="">Select Secretary</option>
                                    <?php foreach ($secretaries as $secretary): ?>
                                        <option value="<?= $secretary['secretary_id'] ?>">
                                            <?= htmlspecialchars($secretary['full_name']) ?> 
                                            (<?= htmlspecialchars($secretary['badge_number']) ?>)
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            
                            <div class="mb-3">
                                <label for="park_id" class="form-label">Park</label>
                                <select class="form-select" id="park_id" name="park_id" required>
                                    <option value="">Select Park</option>
                                    <?php foreach ($parks as $park): ?>
                                        <option value="<?= $park['park_id'] ?>">
                                            <?= htmlspecialchars($park['park_name']) ?> 
                                            (<?= htmlspecialchars($park['location']) ?>)
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            
                            <div class="mb-3">
                                <label for="notes" class="form-label">Notes (Optional)</label>
                                <textarea class="form-control" id="notes" name="notes" rows="2"></textarea>
                            </div>
                            
                            <button type="submit" class="btn btn-primary w-100">
                                <i class="bi bi-save"></i> Assign Park
                            </button>
                        </form>
                    </div>
                </div>
                
                <div class="card">
                    <div class="card-header bg-info text-white">
                        <h5 class="mb-0"><i class="bi bi-info-circle"></i> Assignment Statistics</h5>
                    </div>
                    <div class="card-body">
                        <div class="row text-center">
                            <div class="col-md-6 mb-3">
                                <div class="display-5 fw-bold"><?= count($secretaries) ?></div>
                                <div class="text-muted">Total Secretaries</div>
                            </div>
                            <div class="col-md-6 mb-3">
                                <div class="display-5 fw-bold"><?= count($parks) ?></div>
                                <div class="text-muted">Available Parks</div>
                            </div>
                        </div>
                        <div class="progress mb-3">
                            <?php 
                            $assigned_count = count(array_filter($assignments, fn($a) => $a['status'] === 'active'));
                            $percentage = count($secretaries) > 0 ? round(($assigned_count / count($secretaries)) * 100) : 0;
                            ?>
                            <div class="progress-bar bg-success" role="progressbar" 
                                 style="width: <?= $percentage ?>%" 
                                 aria-valuenow="<?= $percentage ?>" 
                                 aria-valuemin="0" 
                                 aria-valuemax="100">
                                <?= $percentage ?>%
                            </div>
                        </div>
                        <small class="text-muted"><?= $assigned_count ?> of <?= count($secretaries) ?> secretaries assigned to parks</small>
                    </div>
                </div>
            </div>
            
            <div class="col-md-7">
                <div class="card">
                    <div class="card-header bg-secondary text-white">
                        <h5 class="mb-0"><i class="bi bi-list-check"></i> Current Assignments</h5>
                    </div>
                    <div class="card-body">
                        <?php if (empty($assignments)): ?>
                            <div class="alert alert-info">No assignments found. Create your first assignment.</div>
                        <?php else: ?>
                            <div class="row">
                                <?php foreach ($assignments as $assignment): ?>
                                    <div class="col-md-6 mb-3">
                                        <div class="card assignment-card <?= $assignment['status'] !== 'active' ? 'inactive' : '' ?>">
                                            <div class="card-body">
                                                <div class="d-flex justify-content-between align-items-start">
                                                    <div>
                                                        <h6 class="card-title mb-1"><?= htmlspecialchars($assignment['park_name']) ?></h6>
                                                        <p class="text-muted small mb-2">
                                                            <i class="bi bi-geo-alt"></i> <?= htmlspecialchars($assignment['location']) ?>
                                                        </p>
                                                    </div>
                                                    <span class="badge <?= $assignment['status'] === 'active' ? 'bg-success' : 'bg-secondary' ?> status-badge">
                                                        <?= ucfirst($assignment['status']) ?>
                                                    </span>
                                                </div>
                                                
                                                <hr class="my-2">
                                                
                                                <div class="d-flex align-items-center mb-2">
                                                    <i class="bi bi-person-circle me-2"></i>
                                                    <div>
                                                        <strong><?= htmlspecialchars($assignment['full_name']) ?></strong>
                                                        <div class="text-muted small"><?= htmlspecialchars($assignment['badge_number']) ?></div>
                                                    </div>
                                                </div>
                                                
                                                <div class="small text-muted mb-2">
                                                    <i class="bi bi-calendar"></i> Assigned on <?= date('M j, Y', strtotime($assignment['assigned_at'])) ?>
                                                </div>
                                                
                                                <?php if (!empty($assignment['notes'])): ?>
                                                    <div class="alert alert-light p-2 small">
                                                        <i class="bi bi-chat-left-text"></i> <?= htmlspecialchars($assignment['notes']) ?>
                                                    </div>
                                                <?php endif; ?>
                                                
                                                <div class="d-flex justify-content-end">
                                                    <?php if ($assignment['status'] === 'active'): ?>
                                                        <button class="btn btn-sm btn-outline-danger me-2" 
                                                                onclick="updateAssignment(<?= $assignment['assignment_id'] ?>, 'inactive')">
                                                            <i class="bi bi-x-circle"></i> Deactivate
                                                        </button>
                                                    <?php else: ?>
                                                        <button class="btn btn-sm btn-outline-success me-2" 
                                                                onclick="updateAssignment(<?= $assignment['assignment_id'] ?>, 'active')">
                                                            <i class="bi bi-check-circle"></i> Activate
                                                        </button>
                                                    <?php endif; ?>
                                                    <button class="btn btn-sm btn-outline-primary"
                                                            onclick="editAssignment(<?= $assignment['assignment_id'] ?>)">
                                                        <i class="bi bi-pencil"></i> Edit
                                                    </button>
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Assignment Modal -->
    <div class="modal fade" id="assignmentModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">Edit Assignment</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body" id="modalBody">
                    Loading...
                </div>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        function updateAssignment(assignmentId, newStatus) {
            if (confirm(`Are you sure you want to ${newStatus === 'active' ? 'activate' : 'deactivate'} this assignment?`)) {
                fetch('update_assignment.php', {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/x-www-form-urlencoded',
                    },
                    body: `assignment_id=${assignmentId}&status=${newStatus}`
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
            }
        }
        
        function editAssignment(assignmentId) {
            const modal = new bootstrap.Modal(document.getElementById('assignmentModal'));
            fetch(`get_assignment.php?id=${assignmentId}`)
                .then(response => response.text())
                .then(html => {
                    document.getElementById('modalBody').innerHTML = html;
                    modal.show();
                })
                .catch(error => {
                    console.error('Error:', error);
                    document.getElementById('modalBody').innerHTML = 'Error loading assignment details';
                    modal.show();
                });
        }
    </script>
</body>
</html>