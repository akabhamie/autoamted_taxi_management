<?php
session_start();
if (isset($_GET['debug']) && $_GET['debug'] === 'true') {
    var_dump($_SESSION);
    exit();
}
require_once 'db_config.php';

// Check if user is logged in as park official
if (!isset($_SESSION['user_id']) || !isset($_SESSION['role']) || $_SESSION['role'] !== 'official') {
    header('Location: login.php');
    exit();
}

$official_id = $_SESSION['user_id'];

// Handle form submissions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action_type'] ?? '';
    $secretary_id = intval($_POST['secretary_id'] ?? 0);

    if ($secretary_id > 0) {
        switch ($action) {
            case 'reset_password':
                $new_password = password_hash('123', PASSWORD_DEFAULT);
                $stmt = $mysqli->prepare("UPDATE park_secretaries SET password = ? WHERE secretary_id = ?");
                $stmt->bind_param("si", $new_password, $secretary_id);
                $stmt->execute();
                $stmt->close();
                $success = "Password reset successfully!";
                break;

            case 'activate':
                $stmt = $mysqli->prepare("UPDATE park_secretaries SET is_active = 1 WHERE secretary_id = ?");
                $stmt->bind_param("i", $secretary_id);
                $stmt->execute();
                $stmt->close();
                $success = "Secretary activated successfully!";
                break;

            case 'deactivate':
                $stmt = $mysqli->prepare("UPDATE park_secretaries SET is_active = 0 WHERE secretary_id = ?");
                $stmt->bind_param("i", $secretary_id);
                $stmt->execute();
                $stmt->close();
                $success = "Secretary deactivated successfully!";
                break;

            case 'edit':
                $_SESSION['edit_secretary_id'] = $secretary_id;
                header("Location: manage_secretaries.php");
                exit();
                $success = "Secretary loaded for editing.";

            case 'save_edit':
                $name = trim($_POST['full_name'] ?? '');
                $email = trim($_POST['email'] ?? '');
                $phone = trim($_POST['phone'] ?? '');
                $photo_path = null;

                // Handle photo upload
                if (isset($_FILES['photo']) && $_FILES['photo']['error'] === UPLOAD_ERR_OK) {
                    $upload_dir = 'uploads/secretaries/';
                    if (!is_dir($upload_dir)) {
                        mkdir($upload_dir, 0755, true);
                    }
                    $file_ext = pathinfo($_FILES['photo']['name'], PATHINFO_EXTENSION);
                    $filename = uniqid() . '.' . $file_ext;
                    $destination = $upload_dir . $filename;

                    if (move_uploaded_file($_FILES['photo']['tmp_name'], $destination)) {
                        $photo_path = $destination;
                    }
                }

                // Update the database
                if ($photo_path) {
                    $stmt = $mysqli->prepare("UPDATE park_secretaries SET full_name = ?, email = ?, phone = ?, photo = ? WHERE secretary_id = ?");
                    $stmt->bind_param("ssssi", $name, $email, $phone, $photo_path, $secretary_id);
                } else {
                    $stmt = $mysqli->prepare("UPDATE park_secretaries SET full_name = ?, email = ?, phone = ? WHERE secretary_id = ?");
                    $stmt->bind_param("sssi", $name, $email, $phone, $secretary_id);
                }
                $stmt->execute();
                $stmt->close();
                $success = "Secretary details updated successfully!";
                break;

            case 'secretary':
                $table = 'park_secretaries';
                $id_field = 'secretary_id';
                $redirect = 'park_secretary.php';
                break;
        }
        // Redirect with success message
        $_SESSION['success'] = $success;
        header("Location: manage_secretaries.php");
        exit();
    }

    // Handle adding a new park
    if ($action === 'add_park') {
        $park_name = trim($_POST['park_name'] ?? '');
        $location = trim($_POST['location'] ?? '');
        $description = trim($_POST['description'] ?? '');
        $capacity = intval($_POST['capacity'] ?? 0);
        $boundary_lat = !empty($_POST['boundary_lat']) ? floatval($_POST['boundary_lat']) : null;
        $boundary_lng = !empty($_POST['boundary_lng']) ? floatval($_POST['boundary_lng']) : null;
        $boundary_radius = !empty($_POST['boundary_radius']) ? intval($_POST['boundary_radius']) : 300;

        if ($park_name && $location && $capacity > 0) {
            $stmt = $mysqli->prepare("INSERT INTO parks (official_id, park_name, location, description, capacity, boundary_lat, boundary_lng, boundary_radius) VALUES (?, ?, ?, ?, ?, ?, ?, ?)");
            $stmt->bind_param("isssiddi", $official_id, $park_name, $location, $description, $capacity, $boundary_lat, $boundary_lng, $boundary_radius);
            $stmt->execute();
            $stmt->close();
        }

        header("Location: manage_secretaries.php");
        exit();
    }

    // Handle editing a park
    if ($action === 'edit_park') {
        $park_id = intval($_POST['park_id'] ?? 0);
        $park_name = trim($_POST['park_name'] ?? '');
        $location = trim($_POST['location'] ?? '');
        $description = trim($_POST['description'] ?? '');
        $capacity = intval($_POST['capacity'] ?? 0);
        $boundary_lat = !empty($_POST['boundary_lat']) ? floatval($_POST['boundary_lat']) : null;
        $boundary_lng = !empty($_POST['boundary_lng']) ? floatval($_POST['boundary_lng']) : null;
        $boundary_radius = !empty($_POST['boundary_radius']) ? intval($_POST['boundary_radius']) : 300;

        if ($park_id > 0 && $park_name && $location && $capacity > 0) {
            $stmt = $mysqli->prepare("UPDATE parks SET park_name = ?, location = ?, description = ?, capacity = ?, boundary_lat = ?, boundary_lng = ?, boundary_radius = ? WHERE park_id = ?");
            $stmt->bind_param("sssiddii", $park_name, $location, $description, $capacity, $boundary_lat, $boundary_lng, $boundary_radius, $park_id);
            $stmt->execute();
            $stmt->close();
        }

        header("Location: manage_secretaries.php");
        exit();
    }

    // Handle deleting a park
    if ($action === 'delete_park') {
        $park_id = intval($_POST['park_id'] ?? 0);

        if ($park_id > 0) {
            // First, delete assignments referencing this park
            $stmt = $mysqli->prepare("DELETE FROM secretary_assignments WHERE park_id = ?");
            $stmt->bind_param("i", $park_id);
            $stmt->execute();
            $stmt->close();

            // Now, delete the park itself
            $stmt = $mysqli->prepare("DELETE FROM parks WHERE park_id = ?");
            $stmt->bind_param("i", $park_id);
            $stmt->execute();
            $stmt->close();
        }

        header("Location: manage_secretaries.php");
        exit();
    }
}

// Get all secretaries for this official
$stmt = $mysqli->prepare("SELECT * FROM park_secretaries WHERE official_id = ? ORDER BY full_name");
$stmt->bind_param("i", $official_id);
$stmt->execute();
$result = $stmt->get_result();
$secretaries = [];
while ($row = $result->fetch_assoc()) {
    $secretaries[] = $row;
}
$stmt->close();

// Get all parks for this official
$stmt = $mysqli->prepare("SELECT * FROM parks WHERE official_id = ? ORDER BY park_name");
$stmt->bind_param("i", $official_id);
$stmt->execute();
$result = $stmt->get_result();
$parks = [];
while ($row = $result->fetch_assoc()) {
    $parks[] = $row;
}
$stmt->close();
?>

<?php
if (isset($_SESSION['edit_secretary_id'])):
    $edit_id = $_SESSION['edit_secretary_id'];
    $stmt = $mysqli->prepare("SELECT * FROM park_secretaries WHERE secretary_id = ?");
    $stmt->bind_param("i", $edit_id);
    $stmt->execute();
    $result = $stmt->get_result();
    $editSecretary = $result->fetch_assoc();
    $stmt->close();
    unset($_SESSION['edit_secretary_id']);
?>

<!-- Edit Secretary Modal -->
<div class="modal fade show" id="editNowModal" tabindex="-1" aria-modal="true" style="display: block;">
    <div class="modal-dialog">
        <div class="modal-content">
            <form method="POST" enctype="multipart/form-data">
                <input type="hidden" name="action_type" value="save_edit">
                <input type="hidden" name="secretary_id" value="<?= $editSecretary['secretary_id'] ?>">
                <input type="hidden" id="userRole" name="user_role" value="<?php echo htmlspecialchars($selected_role); ?>">
                <div class="modal-header">
                    <h5 class="modal-title">Edit Secretary</h5>
                </div>
                <div class="modal-body">
                    <div class="mb-3">
                        <label>Full Name</label>
                        <input type="text" name="full_name" class="form-control" value="<?= htmlspecialchars($editSecretary['full_name']) ?>" required>
                    </div>
                    <div class="mb-3">
                        <label>Email</label>
                        <input type="email" name="email" class="form-control" value="<?= htmlspecialchars($editSecretary['email']) ?>" required>
                    </div>
                    <div class="mb-3">
                        <label>Phone</label>
                        <input type="text" name="phone" class="form-control" value="<?= htmlspecialchars($editSecretary['phone']) ?>">
                    </div>
                    <div class="mb-3">
                        <label>Photo</label>
                        <input type="file" name="photo" class="form-control">
                        <?php if (!empty($editSecretary['photo'])): ?>
                            <img src="<?= htmlspecialchars($editSecretary['photo']) ?>" alt="Secretary Photo" class="img-thumbnail mt-2" width="100">
                        <?php endif; ?>
                    </div>
                </div>
                <div class="modal-footer">
                    <a href="manage_secretaries.php" class="btn btn-secondary">Cancel</a>
                    <button type="submit" class="btn btn-primary">Save Changes</button>
                </div>
            </form>
        </div>
    </div>
</div>
<div class="modal-backdrop fade show"></div>

<?php endif; ?>

<?php
$stmt = $mysqli->prepare("SELECT * FROM park_secretaries WHERE username = ? AND is_active = TRUE");
$stmt->bind_param("s", $username);
$stmt->execute();
$result = $stmt->get_result();
$user = $result->fetch_assoc();

if ($user && password_verify($password, $user['password'])) {
    $_SESSION['user_id'] = $user['secretary_id']; // Explicitly set for secretary
    $_SESSION['username'] = $user['username'];
    $_SESSION['role'] = 'secretary'; // Explicitly set role
    $_SESSION['full_name'] = $user['full_name'];

    header("Location: park_secretary.php");
    exit();
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Manage Secretaries</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.0/font/bootstrap-icons.css">
    <style>
.boundary-status {
    padding: 8px 12px;
    border-radius: 4px;
    font-size: 0.9rem;
}
.boundary-status.set {
    background-color: #e6f7ee;
    color: #0d6e41;
    border: 1px solid #b8e0cc;
}
.boundary-status.not-set {
    background-color: #fff8e6;
    color: #856404;
    border: 1px solid #ffeeba;
}
</style>
</head>
<body>
    <?php include 'navbar.php'; ?>

    <?php
    // Show success message if set
    if (isset($_SESSION['success'])): ?>
        <div class="alert alert-success alert-dismissible fade show mt-3" role="alert">
            <?= htmlspecialchars($_SESSION['success']) ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
        </div>
    <?php unset($_SESSION['success']); endif; ?>

    <div class="container mt-4">
        <div class="d-flex justify-content-between align-items-center mb-4">
            <h2><i class="bi bi-people-fill"></i> Manage Secretaries and Parks</h2>
            <a href="add_secretary.php" class="btn btn-primary">
                <i class="bi bi-person-plus"></i> Add New Secretary
            </a>
        </div>

        <!-- Button to Open Add Park Modal -->
        <button type="button" class="btn btn-success" data-bs-toggle="modal" data-bs-target="#addParkModal">
            <i class="bi bi-tree"></i> Add Park
        </button>

        <!-- Add Park Modal -->
        <div class="modal fade" id="addParkModal" tabindex="-1" aria-labelledby="addParkModalLabel" aria-hidden="true">
            <div class="modal-dialog">
                <form method="POST">
                    <div class="modal-content">
                        <div class="modal-header">
                            <h5 class="modal-title" id="addParkModalLabel">Add New Park</h5>
                            <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                        </div>
                        <div class="modal-body">
                            <input type="hidden" name="action_type" value="add_park">
                            <div class="mb-3">
                                <label for="park_name" class="form-label">Park Name</label>
                                <input type="text" class="form-control" name="park_name" required>
                            </div>
                            <div class="mb-3">
                                <label for="location" class="form-label">Location</label>
                                <input type="text" class="form-control" name="location" id="parkLocation" required>
                            </div>
                            <div class="mb-3">
                                <label class="form-label">Park Boundary</label>
                                <div class="alert alert-info">
                                    <p>Click the button below to set the park's center point and boundary radius</p>
                                    <button type="button" class="btn btn-sm btn-primary" id="setBoundaryBtn">
                                        <i class="bi bi-geo-alt"></i> Set Park Boundary
                                    </button>
                                    <div class="mt-2">
                                        <small>Boundary Radius (meters):</small>
                                        <input type="number" class="form-control" name="boundary_radius" value="300" min="50" max="1000">
                                    </div>
                                </div>
                                <input type="hidden" name="boundary_lat" id="boundaryLat">
                                <input type="hidden" name="boundary_lng" id="boundaryLng">
                            </div>
                            <div class="mb-3">
                                <label for="description" class="form-label">Description</label>
                                <textarea class="form-control" name="description"></textarea>
                            </div>
                            <div class="mb-3">
                                <label for="capacity" class="form-label">Capacity</label>
                                <input type="number" class="form-control" name="capacity" required>
                            </div>
                        </div>
                        <div class="modal-footer">
                            <button type="submit" class="btn btn-success">Add Park</button>
                        </div>
                    </div>
                </form>
            </div>
        </div>

        <!-- Two Columns for Secretaries and Parks -->
        <div class="row">
            <!-- Secretaries Table -->
            <div class="col-md-6">
                <div class="card">
                    <div class="card-body">
                        <h3><i class="bi bi-people-fill"></i> Secretaries</h3>
                        <?php if (empty($secretaries)): ?>
                            <div class="alert alert-info">No secretaries found. Add your first secretary.</div>
                        <?php else: ?>
                            <div class="table-responsive">
                                <table class="table table-hover">
                                    <thead class="table-light">
                                        <tr>
                                            <th>Photo</th>
                                            <th>Name</th>
                                            <th>Status</th>
                                            <th>Actions</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php foreach ($secretaries as $secretary): ?>
                                            <tr>
                                                <td>
                                                    <?php if ($secretary['photo']): ?>
                                                        <img src="<?= htmlspecialchars($secretary['photo']) ?>" width="40" height="40" class="rounded-circle">
                                                    <?php else: ?>
                                                        <div class="bg-secondary text-white rounded-circle d-flex align-items-center justify-content-center" style="width: 40px; height: 40px;">
                                                            <?= strtoupper(substr($secretary['full_name'], 0, 1)) ?>
                                                        </div>
                                                    <?php endif; ?>
                                                </td>
                                                <td><?= htmlspecialchars($secretary['full_name']) ?></td>
                                                <td>
                                                    <?php if ($secretary['is_active']): ?>
                                                        <span class="badge bg-success">Active</span>
                                                    <?php else: ?>
                                                        <span class="badge bg-secondary">Inactive</span>
                                                    <?php endif; ?>
                                                </td>
                                                <td>
                                                    <!-- Edit Button -->
                                                    <button type="button" class="btn btn-sm btn-outline-primary" title="Edit" data-bs-toggle="modal" data-bs-target="#editModal<?= $secretary['secretary_id'] ?>">
                                                        <i class="bi bi-pencil"></i>
                                                    </button>
                                                    <!-- Reset Password Button -->
                                                    <button type="button" class="btn btn-sm btn-outline-warning" title="Reset Password" data-bs-toggle="modal" data-bs-target="#resetModal<?= $secretary['secretary_id'] ?>">
                                                        <i class="bi bi-key"></i>
                                                    </button>
                                                    <?php if ($secretary['is_active']): ?>
                                                        <!-- Deactivate Button -->
                                                        <button type="button" class="btn btn-sm btn-outline-danger" title="Deactivate" data-bs-toggle="modal" data-bs-target="#deactivateModal<?= $secretary['secretary_id'] ?>">
                                                            <i class="bi bi-person-x"></i>
                                                        </button>
                                                    <?php else: ?>
                                                        <!-- Activate Button -->
                                                        <button type="button" class="btn btn-sm btn-outline-success" title="Activate" data-bs-toggle="modal" data-bs-target="#activateModal<?= $secretary['secretary_id'] ?>">
                                                            <i class="bi bi-person-check"></i>
                                                        </button>
                                                    <?php endif; ?>
                                                </td>
                                            </tr>

                                            <!-- Edit Modal -->
                                            <div class="modal fade" id="editModal<?= $secretary['secretary_id'] ?>" tabindex="-1" aria-labelledby="editModalLabel<?= $secretary['secretary_id'] ?>" aria-hidden="true">
                                                <div class="modal-dialog">
                                                    <form method="POST" enctype="multipart/form-data">
                                                        <input type="hidden" name="action_type" value="save_edit">
                                                        <input type="hidden" name="secretary_id" value="<?= $secretary['secretary_id'] ?>">
                                                        <div class="modal-content">
                                                            <div class="modal-header">
                                                                <h5 class="modal-title" id="editModalLabel<?= $secretary['secretary_id'] ?>">Edit Secretary</h5>
                                                                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                                                            </div>
                                                            <div class="modal-body">
                                                                <div class="mb-3">
                                                                    <label>Full Name</label>
                                                                    <input type="text" name="full_name" class="form-control" value="<?= htmlspecialchars($secretary['full_name']) ?>" required>
                                                                </div>
                                                                <div class="mb-3">
                                                                    <label>Email</label>
                                                                    <input type="email" name="email" class="form-control" value="<?= htmlspecialchars($secretary['email']) ?>" required>
                                                                </div>
                                                                <div class="mb-3">
                                                                    <label>Phone</label>
                                                                    <input type="text" name="phone" class="form-control" value="<?= htmlspecialchars($secretary['phone']) ?>">
                                                                </div>
                                                                <div class="mb-3">
                                                                    <label>Photo</label>
                                                                    <input type="file" name="photo" class="form-control">
                                                                    <?php if (!empty($secretary['photo'])): ?>
                                                                        <img src="<?= htmlspecialchars($secretary['photo']) ?>" alt="Secretary Photo" class="img-thumbnail mt-2" width="100">
                                                                    <?php endif; ?>
                                                                </div>
                                                            </div>
                                                            <div class="modal-footer">
                                                                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                                                                <button type="submit" class="btn btn-primary">Save Changes</button>
                                                            </div>
                                                        </div>
                                                    </form>
                                                </div>
                                            </div>

                                            <!-- Reset Password Modal -->
                                            <div class="modal fade" id="resetModal<?= $secretary['secretary_id'] ?>" tabindex="-1" aria-labelledby="resetModalLabel<?= $secretary['secretary_id'] ?>" aria-hidden="true">
                                                <div class="modal-dialog">
                                                    <form method="POST">
                                                        <input type="hidden" name="action_type" value="reset_password">
                                                        <input type="hidden" name="secretary_id" value="<?= $secretary['secretary_id'] ?>">
                                                        <div class="modal-content">
                                                            <div class="modal-header">
                                                                <h5 class="modal-title" id="resetModalLabel<?= $secretary['secretary_id'] ?>">Reset Password</h5>
                                                                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                                                            </div>
                                                            <div class="modal-body">
                                                                <p>Are you sure you want to reset the password for <strong><?= htmlspecialchars($secretary['full_name']) ?></strong>?<br>
                                                                The new password will be <code>123</code>.</p>
                                                            </div>
                                                            <div class="modal-footer">
                                                                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                                                                <button type="submit" class="btn btn-warning">Reset Password</button>
                                                            </div>
                                                        </div>
                                                    </form>
                                                </div>
                                            </div>

                                            <!-- Deactivate Modal -->
                                            <div class="modal fade" id="deactivateModal<?= $secretary['secretary_id'] ?>" tabindex="-1" aria-labelledby="deactivateModalLabel<?= $secretary['secretary_id'] ?>" aria-hidden="true">
                                                <div class="modal-dialog">
                                                    <form method="POST">
                                                        <input type="hidden" name="action_type" value="deactivate">
                                                        <input type="hidden" name="secretary_id" value="<?= $secretary['secretary_id'] ?>">
                                                        <div class="modal-content">
                                                            <div class="modal-header">
                                                                <h5 class="modal-title" id="deactivateModalLabel<?= $secretary['secretary_id'] ?>">Deactivate Secretary</h5>
                                                                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                                                            </div>
                                                            <div class="modal-body">
                                                                <p>Are you sure you want to deactivate <strong><?= htmlspecialchars($secretary['full_name']) ?></strong>?</p>
                                                            </div>
                                                            <div class="modal-footer">
                                                                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                                                                <button type="submit" class="btn btn-danger">Deactivate</button>
                                                            </div>
                                                        </div>
                                                    </form>
                                                </div>
                                            </div>

                                            <!-- Activate Modal -->
                                            <div class="modal fade" id="activateModal<?= $secretary['secretary_id'] ?>" tabindex="-1" aria-labelledby="activateModalLabel<?= $secretary['secretary_id'] ?>" aria-hidden="true">
                                                <div class="modal-dialog">
                                                    <form method="POST">
                                                        <input type="hidden" name="action_type" value="activate">
                                                        <input type="hidden" name="secretary_id" value="<?= $secretary['secretary_id'] ?>">
                                                        <div class="modal-content">
                                                            <div class="modal-header">
                                                                <h5 class="modal-title" id="activateModalLabel<?= $secretary['secretary_id'] ?>">Activate Secretary</h5>
                                                                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                                                            </div>
                                                            <div class="modal-body">
                                                                <p>Are you sure you want to activate <strong><?= htmlspecialchars($secretary['full_name']) ?></strong>?</p>
                                                            </div>
                                                            <div class="modal-footer">
                                                                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                                                                <button type="submit" class="btn btn-success">Activate</button>
                                                            </div>
                                                        </div>
                                                    </form>
                                                </div>
                                            </div>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>
            </div>

            <!-- Parks Table -->
            <div class="col-md-6">
                <div class="card">
                    <div class="card-body">
                        <h3><i class="bi bi-tree"></i> Parks</h3>
                        <?php if (empty($parks)): ?>
                            <div class="alert alert-info">No parks found. Add your first park.</div>
                        <?php else: ?>
                            <div class="table-responsive">
                                <table class="table table-hover">
                                    <thead class="table-light">
                                        <tr>
                                            <th>Name</th>
                                            <th>Location</th>
                                            <th>Boundary</th>
                                            <th>Capacity</th>
                                            <th>Actions</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php foreach ($parks as $park): ?>
                                            <tr>
                                                <td><?= htmlspecialchars($park['park_name']) ?></td>
                                                <td><?= htmlspecialchars($park['location']) ?></td>
                                                <td>
                                                    <?php if ($park['boundary_lat'] && $park['boundary_lng']): ?>
                                                        <small>
                                                            Center: <?= round($park['boundary_lat'], 6) ?>, <?= round($park['boundary_lng'], 6) ?><br>
                                                            Radius: <?= $park['boundary_radius'] ?>m
                                                        </small>
                                                    <?php else: ?>
                                                        <span class="badge bg-warning">Not set</span>
                                                    <?php endif; ?>
                                                </td>
                                                <td><?= htmlspecialchars($park['capacity']) ?></td>
                                                <td>
                                                    <!-- Action Buttons -->
                                                    <button type="button" class="btn btn-sm btn-outline-primary" title="Edit" data-bs-toggle="modal" data-bs-target="#editParkModal<?= $park['park_id'] ?>">
                                                        <i class="bi bi-pencil"></i>
                                                    </button>
                                                    <button type="button" class="btn btn-sm btn-outline-danger" title="Delete" data-bs-toggle="modal" data-bs-target="#deleteParkModal<?= $park['park_id'] ?>">
                                                        <i class="bi bi-trash"></i>
                                                    </button>
                                                </td>
                                            </tr>
                                            <!-- Edit Park Modal -->
                                            <div class="modal fade" id="editParkModal<?= $park['park_id'] ?>" tabindex="-1" aria-labelledby="editParkModalLabel<?= $park['park_id'] ?>" aria-hidden="true">
                                                <div class="modal-dialog">
                                                    <form method="POST">
                                                        <div class="modal-content">
                                                            <div class="modal-header">
                                                                <h5 class="modal-title">Edit Park: <?= htmlspecialchars($park['park_name']) ?></h5>
                                                                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                                                            </div>
                                                            <div class="modal-body">
                                                                <input type="hidden" name="action_type" value="edit_park">
                                                                <input type="hidden" name="park_id" value="<?= $park['park_id'] ?>">
                                                                
                                                                <div class="mb-3">
                                                                    <label class="form-label">Park Name</label>
                                                                    <input type="text" class="form-control" name="park_name" value="<?= htmlspecialchars($park['park_name']) ?>" required>
                                                                </div>
                                                                
                                                                <div class="mb-3">
                                                                    <label class="form-label">Location</label>
                                                                    <input type="text" class="form-control" name="location" id="editLocation<?= $park['park_id'] ?>" value="<?= htmlspecialchars($park['location']) ?>" required>
                                                                </div>
                                                                
                                                                <div class="mb-3">
                                                                    <label class="form-label">Boundary Settings</label>
                                                                    <div class="card p-3">
                                                                        <div class="d-flex justify-content-between align-items-center mb-2">
                                                                            <span class="fw-bold">Current Boundary:</span>
                                                                            <?php if ($park['boundary_lat'] && $park['boundary_lng']): ?>
                                                                                <span class="boundary-status set">
                                                                                    Set (<?= round($park['boundary_lat'], 6) ?>, <?= round($park['boundary_lng'], 6) ?>)
                                                                                </span>
                                                                            <?php else: ?>
                                                                                <span class="boundary-status not-set">Not Set</span>
                                                                            <?php endif; ?>
                                                                        </div>
                                                                        <div class="mb-3">
                                                                            <label class="form-label">Boundary Radius (meters)</label>
                                                                            <input type="number" class="form-control" name="boundary_radius" value="<?= $park['boundary_radius'] ?? 300 ?>" min="50" max="1000" required>
                                                                        </div>
                                                                        <div class="d-flex justify-content-between">
                                                                            <button type="button" class="btn btn-primary btn-sm" onclick="setCurrentLocationForPark('<?= $park['park_id'] ?>')">
                                                                                <i class="bi bi-geo-alt"></i> Use Current Location
                                                                            </button>
                                                                            <button type="button" class="btn btn-secondary btn-sm" onclick="showOnMap('<?= $park['park_id'] ?>', '<?= $park['boundary_lat'] ?? 0 ?>', '<?= $park['boundary_lng'] ?? 0 ?>', '<?= $park['boundary_radius'] ?? 300 ?>')">
                                                                                <i class="bi bi-map"></i> View on Map
                                                                            </button>
                                                                        </div>
                                                                        <input type="hidden" name="boundary_lat" id="editBoundaryLat<?= $park['park_id'] ?>" value="<?= $park['boundary_lat'] ?>">
                                                                        <input type="hidden" name="boundary_lng" id="editBoundaryLng<?= $park['park_id'] ?>" value="<?= $park['boundary_lng'] ?>">
                                                                    </div>
                                                                </div>
                                                                
                                                                <div class="mb-3">
                                                                    <label class="form-label">Description</label>
                                                                    <textarea class="form-control" name="description" rows="3"><?= htmlspecialchars($park['description']) ?></textarea>
                                                                </div>
                                                                
                                                                <div class="mb-3">
                                                                    <label class="form-label">Capacity</label>
                                                                    <input type="number" class="form-control" name="capacity" value="<?= htmlspecialchars($park['capacity']) ?>" required>
                                                                </div>
                                                            </div>
                                                            <div class="modal-footer">
                                                                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                                                                <button type="submit" class="btn btn-primary">Save Changes</button>
                                                            </div>
                                                        </div>
                                                    </form>
                                                </div>
                                            </div>

                                            <!-- Delete Park Modal -->
                                            <div class="modal fade" id="deleteParkModal<?= $park['park_id'] ?>" tabindex="-1" aria-labelledby="deleteParkModalLabel<?= $park['park_id'] ?>" aria-hidden="true">
                                                <div class="modal-dialog">
                                                    <div class="modal-content">
                                                        <div class="modal-header">
                                                            <h5 class="modal-title" id="deleteParkModalLabel<?= $park['park_id'] ?>">Delete Park - <?= htmlspecialchars($park['park_name']) ?></h5>
                                                            <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                                                        </div>
                                                        <div class="modal-body">
                                                            <p>Are you sure you want to delete this park? This action cannot be undone.</p>
                                                        </div>
                                                        <div class="modal-footer">
                                                            <form method="POST">
                                                                <input type="hidden" name="action_type" value="delete_park">
                                                                <input type="hidden" name="park_id" value="<?= $park['park_id'] ?>">
                                                                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                                                                <button type="submit" class="btn btn-danger">Delete Park</button>
                                                            </form>
                                                        </div>
                                                    </div>
                                                </div>
                                            </div>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script>
document.addEventListener('DOMContentLoaded', function() {
    // Add Park Modal
    const setBoundaryBtn = document.getElementById('setBoundaryBtn');
    if (setBoundaryBtn) {
        setBoundaryBtn.addEventListener('click', function() {
            setParkBoundary('parkLocation', 'boundaryLat', 'boundaryLng');
        });
    }

    // Edit Park Modals
    document.querySelectorAll('.set-boundary-btn').forEach(btn => {
        btn.addEventListener('click', function() {
            const parkId = this.getAttribute('data-park-id');
            setParkBoundary(`editLocation${parkId}`, `editBoundaryLat${parkId}`, `editBoundaryLng${parkId}`);
        });
    });

    function setParkBoundary(locationFieldId, latFieldId, lngFieldId) {
        if (navigator.geolocation) {
            navigator.geolocation.getCurrentPosition(function(position) {
                document.getElementById(latFieldId).value = position.coords.latitude;
                document.getElementById(lngFieldId).value = position.coords.longitude;
                document.getElementById(locationFieldId).value =
                    `Lat: ${position.coords.latitude.toFixed(6)}, Lng: ${position.coords.longitude.toFixed(6)}`;
                alert('Park boundary center set successfully!');
            }, function(error) {
                alert('Error getting location: ' + error.message);
            });
        } else {
            alert('Geolocation is not supported by your browser.');
        }
    }
});

function setCurrentLocationForPark(parkId) {
    if (navigator.geolocation) {
        navigator.geolocation.getCurrentPosition(
            function(position) {
                const lat = position.coords.latitude;
                const lng = position.coords.longitude;
                document.getElementById(`editBoundaryLat${parkId}`).value = lat;
                document.getElementById(`editBoundaryLng${parkId}`).value = lng;
                document.getElementById(`editLocation${parkId}`).value = `Lat: ${lat.toFixed(6)}, Lng: ${lng.toFixed(6)}`;
                showAlert('success', 'Boundary center updated successfully!');
            },
            function(error) {
                showAlert('danger', `Error getting location: ${error.message}`);
            },
            { enableHighAccuracy: true, timeout: 10000 }
        );
    } else {
        showAlert('danger', 'Geolocation is not supported by your browser.');
    }
}

function showOnMap(parkId, lat, lng, radius) {
    if (!lat || !lng || lat == 0 || lng == 0) {
        showAlert('warning', 'Please set the boundary center first.');
        return;
    }
    const mapUrl = `https://www.google.com/maps/@${lat},${lng},18z?q=${lat},${lng}`;
    window.open(mapUrl, '_blank');
}

function showAlert(type, message) {
    const alertDiv = document.createElement('div');
    alertDiv.className = `alert alert-${type} alert-dismissible fade show`;
    alertDiv.role = 'alert';
    alertDiv.innerHTML = `
        ${message}
        <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
    `;
    const modal = document.querySelector('.modal.show');
    if (modal) {
        const modalBody = modal.querySelector('.modal-body');
        modalBody.prepend(alertDiv);
        setTimeout(() => {
            const bsAlert = new bootstrap.Alert(alertDiv);
            bsAlert.close();
        }, 5000);
    }
}
</script>
</body>
</html>

