<?php
session_start();
require_once 'db_config.php';

// Verify secretary is logged in
if (!isset($_SESSION['user_id'])) {
    header('Location: login.php');
    exit();
}

// Create database connection
$mysqli = new mysqli('localhost', 'root', '', 'ATMS');
if ($mysqli->connect_error) {
    die("Connection failed: " . $mysqli->connect_error);
}

$secretary_id = $_SESSION['user_id'];
$error = '';
$success = '';

// Get secretary's assigned park
$park_stmt = $mysqli->prepare("
    SELECT p.park_id, p.park_name 
    FROM secretary_assignments sa
    JOIN parks p ON sa.park_id = p.park_id
    WHERE sa.secretary_id = ? AND sa.status = 'active'
");
$park_stmt->bind_param("i", $secretary_id);
$park_stmt->execute();
$park_result = $park_stmt->get_result();
$park = $park_result->fetch_assoc();
$park_stmt->close();

if (!$park) {
    $error = "You must be assigned to a park to manage chairmen";
}

// Get stages for this park
$stages = [];
if ($park) {
    $stage_stmt = $mysqli->prepare("
        SELECT stage_id, stage_name, location, capacity
        FROM stages 
        WHERE park_id = ? AND is_active = TRUE
        ORDER BY stage_name
    ");
    $stage_stmt->bind_param("i", $park['park_id']);
    $stage_stmt->execute();
    $stages = $stage_stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stage_stmt->close();
}

// Get existing chairmen
$chairmen = [];
$chairmen_stmt = $mysqli->prepare("
    SELECT c.*, s.stage_name, s.location 
    FROM stage_chairmen c
    LEFT JOIN stages s ON c.stage_location = s.stage_id
    WHERE c.secretary_id = ?
    ORDER BY c.is_active DESC, c.full_name
");
$chairmen_stmt->bind_param("i", $secretary_id);
$chairmen_stmt->execute();
$chairmen = $chairmen_stmt->get_result()->fetch_all(MYSQLI_ASSOC);
$chairmen_stmt->close();

// Process form submissions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action_type'] ?? '';
    $chairman_id = intval($_POST['chairman_id'] ?? 0);
    $stage_id = intval($_POST['stage_id'] ?? 0);

    if ($chairman_id > 0) {
        switch ($action) {
            case 'edit_chairman':
                // Update chairman details
                $full_name = trim($_POST['full_name']);
                $email = trim($_POST['email']);
                $phone = trim($_POST['phone']);
                $badge_number = trim($_POST['badge_number']);
                $stmt = $mysqli->prepare("UPDATE stage_chairmen SET full_name=?, email=?, phone=?, badge_number=? WHERE chairman_id=?");
                $stmt->bind_param("ssssi", $full_name, $email, $phone, $badge_number, $chairman_id);
                $stmt->execute();
                $stmt->close();
                $success = "Chairman details updated successfully!";
                break;
            case 'reset_password':
                $new_password = password_hash('123', PASSWORD_DEFAULT);
                $stmt = $mysqli->prepare("UPDATE stage_chairmen SET password=? WHERE chairman_id=?");
                $stmt->bind_param("si", $new_password, $chairman_id);
                $stmt->execute();
                $stmt->close();
                $success = "Password reset successfully!";
                break;
            case 'activate':
                $stmt = $mysqli->prepare("UPDATE stage_chairmen SET is_active=1 WHERE chairman_id=?");
                $stmt->bind_param("i", $chairman_id);
                $stmt->execute();
                $stmt->close();
                $success = "Chairman activated successfully!";
                break;
            case 'deactivate':
                $stmt = $mysqli->prepare("UPDATE stage_chairmen SET is_active=0 WHERE chairman_id=?");
                $stmt->bind_param("i", $chairman_id);
                $stmt->execute();
                $stmt->close();
                $success = "Chairman deactivated successfully!";
                break;
        }
        // Set success message in session and redirect to show it
        $_SESSION['success'] = $success;
        header("Location: manage_chairmen.php");
        exit();
    } elseif ($stage_id > 0) {
        switch ($action) {
            case 'edit_stage':
                $stage_name = trim($_POST['stage_name']);
                $location = trim($_POST['location']);
                $capacity = isset($_POST['capacity']) && $_POST['capacity'] !== '' ? intval($_POST['capacity']) : null;
                $description = trim($_POST['description'] ?? '');

                if ($capacity === null) {
                    $stmt = $mysqli->prepare("UPDATE stages SET stage_name=?, location=?, capacity=NULL, description=? WHERE stage_id=?");
                    $stmt->bind_param("sssi", $stage_name, $location, $description, $stage_id);
                } else {
                    $stmt = $mysqli->prepare("UPDATE stages SET stage_name=?, location=?, capacity=?, description=? WHERE stage_id=?");
                    $stmt->bind_param("ssisi", $stage_name, $location, $capacity, $description, $stage_id);
                }
                $stmt->execute();
                $stmt->close();
                $success = "Stage updated successfully!";
                break;
            case 'deactivate_stage':
                $stmt = $mysqli->prepare("UPDATE stages SET is_active=0 WHERE stage_id=?");
                $stmt->bind_param("i", $stage_id);
                $stmt->execute();
                $stmt->close();
                $success = "Stage removed successfully!";
                break;
        }
        $_SESSION['success'] = $success;
        header("Location: manage_chairmen.php");
        exit();
    } elseif (isset($_POST['add_stage'])) {
        $stage_name = trim($_POST['stage_name']);
        $location = trim($_POST['location']);
        $capacity = isset($_POST['capacity']) && $_POST['capacity'] !== '' ? intval($_POST['capacity']) : null;
        $description = trim($_POST['description'] ?? '');
        $park_id = $park['park_id'];
        $created_by = $secretary_id;

        if ($stage_name && $location && $park_id) {
            if ($capacity === null) {
                $stmt = $mysqli->prepare("INSERT INTO stages (stage_name, location, park_id, description, is_active, created_by) VALUES (?, ?, ?, ?, 1, ?)");
                $stmt->bind_param("ssisi", $stage_name, $location, $park_id, $description, $created_by);
            } else {
                $stmt = $mysqli->prepare("INSERT INTO stages (stage_name, location, capacity, park_id, description, is_active, created_by) VALUES (?, ?, ?, ?, ?, 1, ?)");
                $stmt->bind_param("ssissi", $stage_name, $location, $capacity, $park_id, $description, $created_by);
            }
            $stmt->execute();
            $stmt->close();
            $_SESSION['success'] = "Stage added successfully!";
            header("Location: manage_chairmen.php");
            exit();
        } else {
            $error = "Please fill all required fields.";
        }
    } elseif (isset($_POST['add_chairman'])) {
        $full_name = trim($_POST['full_name']);
        $username = trim($_POST['username']);
        $email = trim($_POST['email']);
        $phone = trim($_POST['phone']);
        $stage_id = intval($_POST['stage_id']);
        $badge_number = trim($_POST['badge_number']);
        $password = trim($_POST['password']);
        $secretary_id = $_SESSION['user_id'];

        // If password is blank, generate a random one
        if (!$password) {
            $password = bin2hex(random_bytes(4));
        }
        $hashed = password_hash($password, PASSWORD_DEFAULT);

        // Check that stage_id and secretary_id exist
        $stage_check = $mysqli->prepare("SELECT stage_id FROM stages WHERE stage_id=?");
        $stage_check->bind_param("i", $stage_id);
        $stage_check->execute();
        $stage_check->store_result();
        if ($stage_check->num_rows === 0) {
            $error = "Selected stage does not exist.";
        } else {
            // Just before your INSERT statement for chairman
error_log("Adding chairman: stage_id=$stage_id, secretary_id=$secretary_id");

            $stmt = $mysqli->prepare("INSERT INTO stage_chairmen (full_name, username, email, phone, stage_location, badge_number, password, secretary_id, is_active) VALUES (?, ?, ?, ?, ?, ?, ?, ?, 1)");
            $stmt->bind_param("ssssissi", $full_name, $username, $email, $phone, $stage_id, $badge_number, $hashed, $secretary_id);
            if (!$stmt->execute()) {
                $_SESSION['error'] = "Error adding chairman: " . $stmt->error;
                header("Location: manage_chairmen.php");
                exit();
            } else {
                $stmt->close();
                $_SESSION['success'] = "Chairman added successfully!";
                header("Location: manage_chairmen.php");
                exit();
            }
        }
        $stage_check->close();
    }
}

$mysqli->close();
?>

<?php
if (isset($_GET['check_badge']) && isset($_GET['badge_number'])) {
    require_once 'db_config.php';
    $badge_number = $_GET['badge_number'];
    $stmt = $mysqli->prepare("SELECT chairman_id FROM stage_chairmen WHERE badge_number = ?");
    $stmt->bind_param("s", $badge_number);
    $stmt->execute();
    $result = $stmt->get_result();
    echo $result->num_rows > 0 ? 'exists' : 'unique';
    $stmt->close();
    exit;
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Manage Stage Chairmen</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.0/font/bootstrap-icons.css">
    <style>
        .photo-preview {
            width: 120px;
            height: 120px;
            object-fit: cover;
            border-radius: 50%;
            border: 2px solid #ddd;
            display: none;
        }
        .password-toggle {
            cursor: pointer;
        }
        .status-badge {
            font-size: 0.75rem;
        }
        .tab-content {
            padding: 20px;
            border-left: 1px solid #dee2e6;
            border-right: 1px solid #dee2e6;
            border-bottom: 1px solid #dee2e6;
            border-radius: 0 0 5px 5px;
        }
        .nav-tabs .nav-link.active {
            font-weight: 600;
        }
    </style>
</head>
<body>
    <!-- Beautified Navbar -->
    <?php
    // Start session if not already started
    if (session_status() === PHP_SESSION_NONE) {
        session_start();
    }
    $user_role = isset($_SESSION['role']) ? ucfirst($_SESSION['role']) : 'Guest';
    ?>
    <nav class="navbar navbar-expand-lg navbar-dark bg-primary shadow-sm" style="border-radius:0 0 18px 18px;">
        <div class="container-fluid">
            <a class="navbar-brand fw-bold" href="#">
                <i class="bi bi-pin-map"></i> Park Management
            </a>
            <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#navbarNav">
                <span class="navbar-toggler-icon"></span>
            </button>
            
            <div class="collapse navbar-collapse" id="navbarNav">
                <ul class="navbar-nav me-auto">
                    <li class="nav-item">
                        <a class="nav-link" href="park_secretary.php">
                            <i class="bi bi-speedometer2"></i> Dashboard
                        </a>
                    </li>
                    <!-- Add more nav links as needed -->
                </ul>
                <ul class="navbar-nav ms-auto align-items-center">
                    <li class="nav-item">
                        <span class="navbar-text text-white me-3 fw-semibold">
                            <i class="bi bi-person-circle"></i> Role: <?= htmlspecialchars($user_role) ?>
                        </span>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link btn btn-outline-light btn-sm px-3" href="logout.php">
                            <i class="bi bi-box-arrow-right"></i> Logout
                        </a>
                    </li>
                </ul>
            </div>
        </div>
    </nav>
    <!-- End Navbar -->
    
    <div class="container mt-4">
        <div class="d-flex justify-content-between align-items-center mb-4">
            <h2><i class="bi bi-people-fill"></i> Manage Stage Chairmen</h2>
            <?php if ($park): ?>
                <span class="badge bg-primary">
                    <i class="bi bi-geo-alt"></i> <?= htmlspecialchars($park['park_name']) ?>
                </span>
            <?php endif; ?>
        </div>
        
        <?php if ($error): ?>
            <div class="alert alert-danger"><?= htmlspecialchars($error) ?></div>
        <?php endif; ?>
        
        <!-- Show error message if set -->
        <?php if (isset($_SESSION['error'])): ?>
            <div class="alert alert-danger alert-dismissible fade show mt-3" role="alert">
                <?= htmlspecialchars($_SESSION['error']) ?>
                <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
            </div>
            <?php unset($_SESSION['error']); ?>
        <?php endif; ?>
        <!-- Show success message at the top of the page -->
        <?php if (isset($_SESSION['success'])): ?>
            <div class="alert alert-success alert-dismissible fade show mt-3" role="alert">
                <?= htmlspecialchars($_SESSION['success']) ?>
                <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
            </div>
            <?php unset($_SESSION['success']); ?>
        <?php endif; ?>
        
        <?php if (!$park): ?>
            <div class="alert alert-warning">
                <i class="bi bi-exclamation-triangle"></i> You must be assigned to a park to manage chairmen.
            </div>
        <?php else: ?>
            <ul class="nav nav-tabs" id="managementTabs" role="tablist">
                <li class="nav-item" role="presentation">
                    <button class="nav-link active" id="chairmen-tab" data-bs-toggle="tab" data-bs-target="#chairmen" type="button" role="tab">
                        <i class="bi bi-people-fill"></i> Chairmen
                    </button>
                </li>
                <li class="nav-item" role="presentation">
                    <button class="nav-link" id="stages-tab" data-bs-toggle="tab" data-bs-target="#stages" type="button" role="tab">
                        <i class="bi bi-geo-alt"></i> Stages
                    </button>
                </li>
            </ul>
            
            <div class="tab-content" id="managementTabsContent">
                <!-- Chairmen Tab -->
                <div class="tab-pane fade show active" id="chairmen" role="tabpanel">
                    <div class="row">
                        <div class="col-md-5">
                            <div class="card mb-4">
                                <div class="card-header bg-primary text-white">
                                    <h5 class="mb-0"><i class="bi bi-person-plus"></i> Add New Chairman</h5>
                                </div>
                                <div class="card-body">
                                    <form method="POST" enctype="multipart/form-data">
                                        <div class="row mb-3">
                                            <div class="col-md-4 text-center">
                                                <img id="chairmanPhotoPreview" class="photo-preview mb-2" src="#" alt="Preview">
                                                <div class="form-group">
                                                    <label for="photo" class="btn btn-outline-primary w-100">
                                                        <i class="bi bi-camera"></i> Upload Photo
                                                    </label>
                                                    <input type="file" id="photo" name="photo" accept="image/*" class="d-none" onchange="previewChairmanImage(this)">
                                                </div>
                                            </div>
                                            <div class="col-md-8">
                                                <div class="form-group mb-3">
                                                    <label for="full_name">Full Name</label>
                                                    <input type="text" class="form-control" id="full_name" name="full_name" required>
                                                </div>
                                                
                                                <div class="form-group mb-3">
                                                    <label for="username">Username</label>
                                                    <input type="text" class="form-control" id="username" name="username" required>
                                                    <small class="text-muted">Must be unique</small>
                                                </div>
                                            </div>
                                        </div>
                                        
                                        <div class="row">
                                            <div class="col-md-6 form-group mb-3">
                                                <label for="email">Email</label>
                                                <input type="email" class="form-control" id="email" name="email">
                                            </div>
                                            
                                            <div class="col-md-6 form-group mb-3">
                                                <label for="phone">Phone Number</label>
                                                <input type="tel" class="form-control" id="phone" name="phone">
                                            </div>
                                        </div>
                                    
                                        <div class="row">
                                            <div class="col-md-6 form-group mb-3">
                                                <label for="stage_id">Stage</label>
                                                <select class="form-select" id="stage_id" name="stage_id" required>
                                                    <option value="">Select Stage</option>
                                                    <?php foreach ($stages as $stage): ?>
                                                        <option value="<?= $stage['stage_id'] ?>">
                                                            <?= htmlspecialchars($stage['stage_name']) ?> 
                                                            (<?= htmlspecialchars($stage['location']) ?>)
                                                        </option>
                                                    <?php endforeach; ?>
                                                </select>
                                            </div>
                                            
                                            <div class="col-md-6 form-group mb-3">
                                                <label for="badge_number">Badge Number</label>
                                                <input type="text" class="form-control" id="badge_number" name="badge_number" required>
                                            </div>
                                        </div>
                                        
                                        <div class="form-group mb-3">
                                            <label for="password">Password</label>
                                            <div class="input-group">
                                                <input type="password" class="form-control" id="password" name="password">
                                                <span class="input-group-text password-toggle" onclick="togglePassword('password')">
                                                    <i class="bi bi-eye-slash"></i>
                                                </span>
                                            </div>
                                            <small class="text-muted">Leave blank to generate random password</small>
                                        </div>
                                        
                                        <button type="submit" name="add_chairman" class="btn btn-primary w-100">
                                            <i class="bi bi-save"></i> Add Chairman
                                        </button>
                                    </form>
                                </div>
                            </div>
                        </div>
                        
                        <div class="col-md-7">
                            <div class="card">
                                <div class="card-header bg-secondary text-white">
                                    <h5 class="mb-0"><i class="bi bi-list-check"></i> Current Chairmen</h5>
                                </div>
                                <div class="card-body">
                                    <?php if (empty($chairmen)): ?>
                                        <div class="alert alert-info">No chairmen found. Add your first chairman.</div>
                                    <?php else: ?>
                                        <div class="table-responsive">
                                            <table class="table table-hover">
                                                <thead>
                                                    <tr>
                                                        <th>Photo</th>
                                                        <th>Name</th>
                                                        <th>Stage</th>
                                                        <th>Status</th>
                                                        <th>Actions</th>
                                                    </tr>
                                                </thead>
                                                <tbody>
                                                    <?php foreach ($chairmen as $chairman): ?>
                                                        <tr>
                                                            <td>
                                                                <?php if ($chairman['photo']): ?>
                                                                    <img src="<?= htmlspecialchars($chairman['photo']) ?>" width="40" height="40" class="rounded-circle">
                                                                <?php else: ?>
                                                                    <div class="bg-secondary rounded-circle d-flex align-items-center justify-content-center" style="width: 40px; height: 40px;">
                                                                        <?= strtoupper(substr($chairman['full_name'], 0, 1)) ?>
                                                                    </div>
                                                                <?php endif; ?>
                                                            </td>
                                                            <td>
                                                                <strong><?= htmlspecialchars($chairman['full_name']) ?></strong>
                                                                <div class="text-muted small"><?= htmlspecialchars($chairman['username']) ?></div>
                                                            </td>
                                                            <td>
                                                                <?php if ($chairman['stage_name']): ?>
                                                                    <?= htmlspecialchars($chairman['stage_name']) ?>
                                                                    <div class="text-muted small"><?= htmlspecialchars($chairman['location']) ?></div>
                                                                <?php else: ?>
                                                                    <span class="text-danger">Not assigned</span>
                                                                <?php endif; ?>
                                                            </td>
                                                            <td>
                                                                <?php if ($chairman['is_active']): ?>
                                                                    <span class="badge bg-success">Active</span>
                                                                <?php else: ?>
                                                                    <span class="badge bg-secondary">Inactive</span>
                                                                <?php endif; ?>
                                                            </td>
                                                            <td class="text-nowrap">
                                                                <!-- Edit Button -->
                                                                <button type="button" class="btn btn-sm btn-outline-primary" title="Edit"
                                                                    data-bs-toggle="modal" data-bs-target="#editChairmanModal<?= $chairman['chairman_id'] ?>">
                                                                    <i class="bi bi-pencil"></i>
                                                                </button>
                                                                <!-- Reset Password Button -->
                                                                <button type="button" class="btn btn-sm btn-outline-warning" title="Reset Password"
                                                                    data-bs-toggle="modal" data-bs-target="#resetChairmanModal<?= $chairman['chairman_id'] ?>">
                                                                    <i class="bi bi-key"></i>
                                                                </button>
                                                                <?php if ($chairman['is_active']): ?>
                                                                    <!-- Deactivate Button -->
                                                                    <button type="button" class="btn btn-sm btn-outline-danger" title="Deactivate"
                                                                        data-bs-toggle="modal" data-bs-target="#deactivateChairmanModal<?= $chairman['chairman_id'] ?>">
                                                                        <i class="bi bi-person-x"></i>
                                                                    </button>
                                                                <?php else: ?>
                                                                    <!-- Activate Button -->
                                                                    <button type="button" class="btn btn-sm btn-outline-success" title="Activate"
                                                                        data-bs-toggle="modal" data-bs-target="#activateChairmanModal<?= $chairman['chairman_id'] ?>">
                                                                        <i class="bi bi-person-check"></i>
                                                                    </button>
                                                                <?php endif; ?>
                                                            </td>
                                                        </tr>
                                                        <!-- Edit Modal -->
                                                        <div class="modal fade" id="editChairmanModal<?= $chairman['chairman_id'] ?>" tabindex="-1" aria-labelledby="editChairmanModalLabel<?= $chairman['chairman_id'] ?>" aria-hidden="true">
                                                            <div class="modal-dialog">
                                                                <form method="POST">
                                                                    <input type="hidden" name="action_type" value="edit_chairman">
                                                                    <input type="hidden" name="chairman_id" value="<?= $chairman['chairman_id'] ?>">
                                                                    <div class="modal-content">
                                                                        <div class="modal-header">
                                                                            <h5 class="modal-title" id="editChairmanModalLabel<?= $chairman['chairman_id'] ?>">Edit Chairman</h5>
                                                                            <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                                                                        </div>
                                                                        <div class="modal-body">
                                                                            <div class="mb-3">
                                                                                <label>Full Name</label>
                                                                                <input type="text" name="full_name" class="form-control" value="<?= htmlspecialchars($chairman['full_name']) ?>" required>
                                                                            </div>
                                                                            <div class="mb-3">
                                                                                <label>Email</label>
                                                                                <input type="email" name="email" class="form-control" value="<?= htmlspecialchars($chairman['email']) ?>">
                                                                            </div>
                                                                            <div class="mb-3">
                                                                                <label>Phone</label>
                                                                                <input type="text" name="phone" class="form-control" value="<?= htmlspecialchars($chairman['phone']) ?>">
                                                                            </div>
                                                                            <div class="mb-3">
                                                                                <label>Badge Number</label>
                                                                                <input type="text" name="badge_number" class="form-control" value="<?= htmlspecialchars($chairman['badge_number']) ?>" required>
                                                                            </div>
                                                                            <!-- Add more fields as needed -->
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
                                                        <div class="modal fade" id="resetChairmanModal<?= $chairman['chairman_id'] ?>" tabindex="-1" aria-labelledby="resetChairmanModalLabel<?= $chairman['chairman_id'] ?>" aria-hidden="true">
                                                            <div class="modal-dialog">
                                                                <form method="POST">
                                                                    <input type="hidden" name="action_type" value="reset_password">
                                                                    <input type="hidden" name="chairman_id" value="<?= $chairman['chairman_id'] ?>">
                                                                    <div class="modal-content">
                                                                        <div class="modal-header">
                                                                            <h5 class="modal-title" id="resetChairmanModalLabel<?= $chairman['chairman_id'] ?>">Reset Password</h5>
                                                                            <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                                                                        </div>
                                                                        <div class="modal-body">
                                                                            <p>Are you sure you want to reset the password for <strong><?= htmlspecialchars($chairman['full_name']) ?></strong>?<br>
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
                                                        <div class="modal fade" id="deactivateChairmanModal<?= $chairman['chairman_id'] ?>" tabindex="-1" aria-labelledby="deactivateChairmanModalLabel<?= $chairman['chairman_id'] ?>" aria-hidden="true">
                                                            <div class="modal-dialog">
                                                                <form method="POST">
                                                                    <input type="hidden" name="action_type" value="deactivate">
                                                                    <input type="hidden" name="chairman_id" value="<?= $chairman['chairman_id'] ?>">
                                                                    <div class="modal-content">
                                                                        <div class="modal-header">
                                                                            <h5 class="modal-title" id="deactivateChairmanModalLabel<?= $chairman['chairman_id'] ?>">Deactivate Chairman</h5>
                                                                            <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                                                                        </div>
                                                                        <div class="modal-body">
                                                                            <p>Are you sure you want to deactivate <strong><?= htmlspecialchars($chairman['full_name']) ?></strong>?</p>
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
                                                        <div class="modal fade" id="activateChairmanModal<?= $chairman['chairman_id'] ?>" tabindex="-1" aria-labelledby="activateChairmanModalLabel<?= $chairman['chairman_id'] ?>" aria-hidden="true">
                                                            <div class="modal-dialog">
                                                                <form method="POST">
                                                                    <input type="hidden" name="action_type" value="activate">
                                                                    <input type="hidden" name="chairman_id" value="<?= $chairman['chairman_id'] ?>">
                                                                    <div class="modal-content">
                                                                        <div class="modal-header">
                                                                            <h5 class="modal-title" id="activateChairmanModalLabel<?= $chairman['chairman_id'] ?>">Activate Chairman</h5>
                                                                            <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                                                                        </div>
                                                                        <div class="modal-body">
                                                                            <p>Are you sure you want to activate <strong><?= htmlspecialchars($chairman['full_name']) ?></strong>?</p>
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
                    </div>
                </div>
                
                <!-- Stages Tab -->
                <div class="tab-pane fade" id="stages" role="tabpanel">
                    <div class="row">
                        <div class="col-md-5">
                            <div class="card mb-4">
                                <div class="card-header bg-primary text-white">
                                    <h5 class="mb-0"><i class="bi bi-plus-circle"></i> Add New Stage</h5>
                                </div>
                                <div class="card-body">
                                    <form method="POST">
                                        <div class="form-group mb-3">
                                            <label for="stage_name">Stage Name</label>
                                            <input type="text" class="form-control" id="stage_name" name="stage_name" required>
                                        </div>
                                        
                                        <div class="form-group mb-3">
                                            <label for="location">Location</label>
                                            <input type="text" class="form-control" id="location" name="location" required>
                                        </div>
                                        
                                        <div class="row">
                                            <div class="col-md-6 form-group mb-3">
                                                <label for="capacity">Capacity</label>
                                                <input type="number" class="form-control" id="capacity" name="capacity" min="1">
                                            </div>
                                        </div>
                                        
                                        <div class="form-group mb-3">
                                            <label for="description">Description</label>
                                            <textarea class="form-control" id="description" name="description" rows="2"></textarea>
                                        </div>
                                        
                                        <button type="submit" name="add_stage" class="btn btn-primary w-100">
                                            <i class="bi bi-save"></i> Add Stage
                                        </button>
                                    </form>
                                </div>
                            </div>
                        </div>
                        
                        <div class="col-md-7">
                            <div class="card">
                                <div class="card-header bg-secondary text-white">
                                    <h5 class="mb-0"><i class="bi bi-list-check"></i> Current Stages</h5>
                                </div>
                                <div class="card-body">
                                    <?php if (empty($stages)): ?>
                                        <div class="alert alert-info">No stages found. Add your first stage.</div>
                                    <?php else: ?>
                                        <div class="table-responsive">
                                            <table class="table table-hover">
                                                <thead>
                                                    <tr>
                                                        <th>Stage Name</th>
                                                        <th>Location</th>
                                                        <th>Capacity</th>
                                                        <th>Actions</th>
                                                    </tr>
                                                </thead>
                                                <tbody>
                                                    <?php foreach ($stages as $stage): ?>
                                                        <tr>
                                                            <td>
                                                                <strong><?= htmlspecialchars($stage['stage_name']) ?></strong>
                                                            </td>
                                                            <td><?= htmlspecialchars($stage['location']) ?></td>
                                                            <td><?= htmlspecialchars($stage['capacity'] ?? 'N/A') ?></td>
                                                            <td class="text-nowrap">
                                                                <!-- Edit Button -->
                                                                <button type="button" class="btn btn-sm btn-outline-primary" title="Edit"
                                                                    data-bs-toggle="modal" data-bs-target="#editStageModal<?= $stage['stage_id'] ?>">
                                                                    <i class="bi bi-pencil"></i>
                                                                </button>
                                                                <!-- Remove/Deactivate Button -->
                                                                <button type="button" class="btn btn-sm btn-outline-danger" title="Remove"
                                                                    data-bs-toggle="modal" data-bs-target="#removeStageModal<?= $stage['stage_id'] ?>">
                                                                    <i class="bi bi-trash"></i>
                                                                </button>
                                                            </td>
                                                        </tr>
                                                        <!-- Edit Stage Modal -->
                                                        <div class="modal fade" id="editStageModal<?= $stage['stage_id'] ?>" tabindex="-1" aria-labelledby="editStageModalLabel<?= $stage['stage_id'] ?>" aria-hidden="true">
                                                            <div class="modal-dialog">
                                                                <form method="POST">
                                                                    <input type="hidden" name="action_type" value="edit_stage">
                                                                    <input type="hidden" name="stage_id" value="<?= $stage['stage_id'] ?>">
                                                                    <div class="modal-content">
                                                                        <div class="modal-header">
                                                                            <h5 class="modal-title" id="editStageModalLabel<?= $stage['stage_id'] ?>">Edit Stage</h5>
                                                                            <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                                                                        </div>
                                                                        <div class="modal-body">
                                                                            <div class="mb-3">
                                                                                <label>Stage Name</label>
                                                                                <input type="text" name="stage_name" class="form-control" value="<?= htmlspecialchars($stage['stage_name']) ?>" required>
                                                                            </div>
                                                                            <div class="mb-3">
                                                                                <label>Location</label>
                                                                                <input type="text" name="location" class="form-control" value="<?= htmlspecialchars($stage['location']) ?>" required>
                                                                            </div>
                                                                            <div class="mb-3">
                                                                                <label>Capacity</label>
                                                                                <input type="number" name="capacity" class="form-control" value="<?= htmlspecialchars($stage['capacity'] ?? '') ?>">
                                                                            </div>
                                                                            <div class="mb-3">
                                                                                <label>Description</label>
                                                                                <textarea name="description" class="form-control"><?= htmlspecialchars($stage['description'] ?? '') ?></textarea>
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
                                                        <!-- Remove/Deactivate Stage Modal -->
                                                        <div class="modal fade" id="removeStageModal<?= $stage['stage_id'] ?>" tabindex="-1" aria-labelledby="removeStageModalLabel<?= $stage['stage_id'] ?>" aria-hidden="true">
                                                            <div class="modal-dialog">
                                                                <form method="POST">
                                                                    <input type="hidden" name="action_type" value="deactivate_stage">
                                                                    <input type="hidden" name="stage_id" value="<?= $stage['stage_id'] ?>">
                                                                    <div class="modal-content">
                                                                        <div class="modal-header">
                                                                            <h5 class="modal-title" id="removeStageModalLabel<?= $stage['stage_id'] ?>">Remove Stage</h5>
                                                                            <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                                                                        </div>
                                                                        <div class="modal-body">
                                                                            <p>Are you sure you want to remove <strong><?= htmlspecialchars($stage['stage_name']) ?></strong>?</p>
                                                                        </div>
                                                                        <div class="modal-footer">
                                                                            <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                                                                            <button type="submit" class="btn btn-danger">Remove</button>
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
                    </div>
                </div>
            </div>
        <?php endif; ?>
    </div>

    <!-- Bootstrap JS Bundle with Popper -->
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    
    <script>
        function previewChairmanImage(input) {
            const preview = document.getElementById('chairmanPhotoPreview');
            if (input.files && input.files[0]) {
                const reader = new FileReader();
                reader.onload = function(e) {
                    preview.src = e.target.result;
                    preview.style.display = 'block';
                }
                reader.readAsDataURL(input.files[0]);
            }
        }
        
        function togglePassword(fieldId) {
            const field = document.getElementById(fieldId);
            const icon = field.nextElementSibling.querySelector('i');
            if (field.type === 'password') {
                field.type = 'text';
                icon.classList.remove('bi-eye-slash');
                icon.classList.add('bi-eye');
            } else {
                field.type = 'password';
                icon.classList.remove('bi-eye');
                icon.classList.add('bi-eye-slash');
            }
        }
        
        // Generate username from full name
        document.getElementById('full_name').addEventListener('blur', function() {
            const usernameInput = document.getElementById('username');
            if (!usernameInput.value) {
                const fullName = this.value.trim();
                if (fullName) {
                    // Convert to lowercase and replace spaces with dots
                    const generatedUsername = fullName.toLowerCase().replace(/\s+/g, '.');
                    usernameInput.value = generatedUsername;
                }
            }
        });
        
        document.addEventListener('DOMContentLoaded', function() {
            const stageSelect = document.getElementById('stage_id');
            const badgeInput = document.getElementById('badge_number');

            async function generateUniqueBadge(stageName) {
                if (stageName.length < 3) {
                    badgeInput.value = '';
                    return;
                }
                const firstThree = stageName.substring(0, 3).toLowerCase();
                let badgeNumber, isUnique = false, attempts = 0;
                while (!isUnique && attempts < 10) { // avoid infinite loop
                    const randomNum = Math.floor(10000 + Math.random() * 90000); // random 5-digit number
                    badgeNumber = `${firstThree}-${randomNum}`;
                    // Check uniqueness via AJAX (same page)
                    const response = await fetch(`manage_chairmen.php?check_badge=1&badge_number=${badgeNumber}`);
                    const result = await response.text();
                    if (result === 'unique') {
                        isUnique = true;
                    }
                    attempts++;
                }
                badgeInput.value = badgeNumber;
            }

            stageSelect.addEventListener('change', function() {
                const selectedOption = stageSelect.options[stageSelect.selectedIndex];
                const stageName = selectedOption.textContent.trim().split(' (')[0];
                generateUniqueBadge(stageName);
            });
        });
    </script>
</body>
</html>