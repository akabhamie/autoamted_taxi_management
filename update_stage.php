<?php
session_start();
require_once 'db_config.php';

// Ensure chairman is logged in
if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'chairman') {
    header('Location: login.php');
    exit();
}

$chairman_id = $_SESSION['user_id'];
$error = '';
$success = '';

// Get chairman's assigned stage (using stage_location as stage_id)
$stmt = $mysqli->prepare("SELECT stage_location FROM stage_chairmen WHERE chairman_id = ?");
$stmt->bind_param("i", $chairman_id);
$stmt->execute();
$stmt->bind_result($stage_id);
$stmt->fetch();
$stmt->close();

if (!$stage_id) {
    $error = "No stage assigned to your account.";
} else {
    // Fetch stage info
    $stage = null;
    $stmt = $mysqli->prepare("SELECT * FROM stages WHERE stage_id = ?");
    $stmt->bind_param("i", $stage_id);
    $stmt->execute();
    $result = $stmt->get_result();
    $stage = $result->fetch_assoc();
    $stmt->close();

    if (!$stage) {
        $error = "Stage not found.";
    }
}

// Handle form submission
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $stage) {
    $stage_name = trim($_POST['stage_name']);
    $location = trim($_POST['location']);
    $capacity = isset($_POST['capacity']) && $_POST['capacity'] !== '' ? intval($_POST['capacity']) : null;
    $description = trim($_POST['description']);

    if (!$stage_name || !$location) {
        $error = "Stage name and location are required.";
    } else {
        if ($capacity === null) {
            $stmt = $mysqli->prepare("UPDATE stages SET stage_name=?, location=?, capacity=NULL, description=? WHERE stage_id=?");
            $stmt->bind_param("sssi", $stage_name, $location, $description, $stage_id);
        } else {
            $stmt = $mysqli->prepare("UPDATE stages SET stage_name=?, location=?, capacity=?, description=? WHERE stage_id=?");
            $stmt->bind_param("ssisi", $stage_name, $location, $capacity, $description, $stage_id);
        }
        if ($stmt->execute()) {
            $success = "Stage information updated successfully!";
            // Refresh stage info
            $stmt->close();
            $stmt = $mysqli->prepare("SELECT * FROM stages WHERE stage_id = ?");
            $stmt->bind_param("i", $stage_id);
            $stmt->execute();
            $result = $stmt->get_result();
            $stage = $result->fetch_assoc();
        } else {
            $error = "Failed to update stage information.";
        }
        $stmt->close();
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <title>Update Stage Info</title>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.0/font/bootstrap-icons.css">
    <style>
        body { background: #f8fafc; }
        .update-stage-card { max-width: 520px; margin: 60px auto; }
    </style>
</head>
<body>
    <div class="container">
        <div class="card update-stage-card shadow">
            <div class="card-header bg-info text-white">
                <h5 class="mb-0"><i class="bi bi-pencil-square"></i> Update Stage Info</h5>
            </div>
            <div class="card-body">
                <?php if ($error): ?>
                    <div class="alert alert-danger"><?= htmlspecialchars($error) ?></div>
                <?php endif; ?>
                <?php if ($success): ?>
                    <div class="alert alert-success"><?= htmlspecialchars($success) ?></div>
                <?php endif; ?>
                <?php if ($stage): ?>
                <form method="POST" autocomplete="off">
                    <div class="mb-3">
                        <label for="stage_name" class="form-label">Stage Name</label>
                        <input type="text" class="form-control" id="stage_name" name="stage_name" value="<?= htmlspecialchars($stage['stage_name']) ?>" required>
                    </div>
                    <div class="mb-3">
                        <label for="location" class="form-label">Location</label>
                        <input type="text" class="form-control" id="location" name="location" value="<?= htmlspecialchars($stage['location']) ?>" required>
                    </div>
                    <div class="mb-3">
                        <label for="capacity" class="form-label">Capacity</label>
                        <input type="number" class="form-control" id="capacity" name="capacity" value="<?= htmlspecialchars($stage['capacity']) ?>">
                    </div>
                    <div class="mb-3">
                        <label for="description" class="form-label">Description</label>
                        <textarea class="form-control" id="description" name="description" rows="3"><?= htmlspecialchars($stage['description']) ?></textarea>
                    </div>
                    <div class="d-grid">
                        <button type="submit" class="btn btn-info">
                            <i class="bi bi-save"></i> Save Changes
                        </button>
                    </div>
                </form>
                <?php endif; ?>
                <div class="mt-4 text-center">
                    <a href="my_stage.php" class="btn btn-outline-secondary btn-lg px-4">
                        <i class="bi bi-arrow-left-circle me-2"></i>
                        Back to My Stage
                    </a>
                </div>
            </div>
        </div>
    </div>
</body>
</html>