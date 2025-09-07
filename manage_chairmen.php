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
    if (isset($_POST['add_chairman'])) {
        // Add new chairman
        $full_name = trim($_POST['full_name']);
        $username = trim($_POST['username']);
        $email = filter_var(trim($_POST['email']), FILTER_SANITIZE_EMAIL);
        $phone = trim($_POST['phone']);
        $stage_id = $_POST['stage_id'];
        $badge_number = trim($_POST['badge_number']);
        $password = $_POST['password'] ?? '';
        
        try {
            // Validate required fields
            if (empty($full_name) || empty($username) || empty($stage_id) || empty($badge_number)) {
                throw new Exception('Full name, username, stage, and badge number are required');
            }
            
            // Check if username exists
            $check_stmt = $mysqli->prepare("SELECT chairman_id FROM stage_chairmen WHERE username = ?");
            $check_stmt->bind_param("s", $username);
            $check_stmt->execute();
            if ($check_stmt->get_result()->fetch_assoc()) {
                throw new Exception('Username already exists');
            }
            $check_stmt->close();
            
            // Check if badge number exists
            $check_stmt = $mysqli->prepare("SELECT chairman_id FROM stage_chairmen WHERE badge_number = ?");
            $check_stmt->bind_param("s", $badge_number);
            $check_stmt->execute();
            if ($check_stmt->get_result()->fetch_assoc()) {
                throw new Exception('Badge number already exists');
            }
            $check_stmt->close();
            
            // Generate password if empty
            if (empty($password)) {
                $password = bin2hex(random_bytes(8)); // 16 character password
                $generated_password = $password;
            }
            $hashed_password = password_hash($password, PASSWORD_BCRYPT);
            
            // Handle photo upload
            $photo_path = null;
            if (isset($_FILES['photo']) && $_FILES['photo']['error'] === UPLOAD_ERR_OK) {
                $upload_dir = 'uploads/chairmen/';
                if (!is_dir($upload_dir)) {
                    mkdir($upload_dir, 0755, true);
                }
                
                $file_ext = strtolower(pathinfo($_FILES['photo']['name'], PATHINFO_EXTENSION));
                $allowed_types = ['jpg', 'jpeg', 'png', 'gif'];
                
                if (!in_array($file_ext, $allowed_types)) {
                    throw new Exception('Only JPG, PNG, and GIF images are allowed');
                }
                
                $filename = uniqid() . '.' . $file_ext;
                $destination = $upload_dir . $filename;
                
                if (move_uploaded_file($_FILES['photo']['tmp_name'], $destination)) {
                    $photo_path = $destination;
                }
            }
            
            // Insert chairman
            $insert_stmt = $mysqli->prepare("
                INSERT INTO stage_chairmen 
                (username, password, full_name, email, phone, secretary_id, stage_location, photo, badge_number)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)
            ");
            $insert_stmt->bind_param(
                "sssssisss", 
                $username, 
                $hashed_password, 
                $full_name, 
                $email, 
                $phone, 
                $secretary_id, 
                $stage_id, 
                $photo_path, 
                $badge_number
            );
            
            if (!$insert_stmt->execute()) {
                throw new Exception('Failed to create chairman: ' . $insert_stmt->error);
            }
            
            $insert_stmt->close();
            
            // Log activity
            $log_stmt = $mysqli->prepare("
                INSERT INTO system_logs 
                (user_type, user_id, action, description)
                VALUES ('secretary', ?, ?, ?)
            ");
            $log_action = "Added new chairman";
            $log_desc = "Chairman: $full_name, Stage ID: $stage_id";
            $log_stmt->bind_param("iss", $secretary_id, $log_action, $log_desc);
            $log_stmt->execute();
            $log_stmt->close();
            
            $success = "Chairman added successfully!";
            if (isset($generated_password)) {
                $success .= " Generated password: $generated_password";
            }
            
            // Refresh chairmen list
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
            
        } catch (Exception $e) {
            $error = $e->getMessage();
        }
    }
    elseif (isset($_POST['add_stage'])) {
        // Add new stage
        $stage_name = trim($_POST['stage_name']);
        $location = trim($_POST['location']);
        $capacity = $_POST['capacity'];
        $description = trim($_POST['description']);
        
        try {
            if (empty($stage_name) || empty($location)) {
                throw new Exception('Stage name and location are required');
            }
            
            $insert_stmt = $mysqli->prepare("
                INSERT INTO stages 
                (stage_name, location, park_id, capacity, description, created_by)
                VALUES (?, ?, ?, ?, ?, ?)
            ");
            $insert_stmt->bind_param(
                "ssiisi",
                $stage_name,
                $location,
                $park['park_id'],
                $capacity,
                $description,
                $secretary_id
            );
            
            if (!$insert_stmt->execute()) {
                throw new Exception('Failed to create stage: ' . $insert_stmt->error);
            }
            
            $insert_stmt->close();
            
            // Log activity
            $log_stmt = $mysqli->prepare("
                INSERT INTO system_logs 
                (user_type, user_id, action, description)
                VALUES ('secretary', ?, ?, ?)
            ");
            $log_action = "Added new stage";
            $log_desc = "Stage: $stage_name at $location";
            $log_stmt->bind_param("iss", $secretary_id, $log_action, $log_desc);
            $log_stmt->execute();
            $log_stmt->close();
            
            $success = "Stage added successfully!";
            
            // Refresh stages list
            $stage_stmt = $mysqli->prepare("
                SELECT stage_id, stage_name, location 
                FROM stages 
                WHERE park_id = ? AND is_active = TRUE
                ORDER BY stage_name
            ");
            $stage_stmt->bind_param("i", $park['park_id']);
            $stage_stmt->execute();
            $stages = $stage_stmt->get_result()->fetch_all(MYSQLI_ASSOC);
            $stage_stmt->close();
            
        } catch (Exception $e) {
            $error = $e->getMessage();
        }
    }
}

// Handle chairman actions
if (isset($_GET['action']) && isset($_GET['id'])) {
    $chairman_id = intval($_GET['id']);
    if ($_GET['action'] === 'deactivate') {
        $stmt = $mysqli->prepare("UPDATE stage_chairmen SET is_active=0 WHERE chairman_id=?");
        $stmt->bind_param("i", $chairman_id);
        $stmt->execute();
        $stmt->close();
        $_SESSION['success'] = "Chairman deactivated!";
        header("Location: manage_chairmen.php");
        exit();
    }
    if ($_GET['action'] === 'activate') {
        $stmt = $mysqli->prepare("UPDATE stage_chairmen SET is_active=1 WHERE chairman_id=?");
        $stmt->bind_param("i", $chairman_id);
        $stmt->execute();
        $stmt->close();
        $_SESSION['success'] = "Chairman activated!";
        header("Location: manage_chairmen.php");
        exit();
    }
    if ($_GET['action'] === 'reset') {
        $new_password = '123';
        $hashed = password_hash($new_password, PASSWORD_BCRYPT);
        $stmt = $mysqli->prepare("UPDATE stage_chairmen SET password=? WHERE chairman_id=?");
        $stmt->bind_param("si", $hashed, $chairman_id);
        $stmt->execute();
        $stmt->close();
        $_SESSION['success'] = "Password reset! New password: <strong>$new_password</strong>";
        header("Location: manage_chairmen.php");
        exit();
    }
}
    
// Handle stage actions
if (isset($_GET['action']) && isset($_GET['id'])) {
    $stage_id = intval($_GET['id']);
    if ($_GET['action'] === 'deactivate_stage') {
        $stmt = $mysqli->prepare("UPDATE stages SET is_active=0 WHERE stage_id=?");
        $stmt->bind_param("i", $stage_id);
        $stmt->execute();
        $stmt->close();
        $_SESSION['success'] = "Stage removed!";
        header("Location: manage_chairmen.php#stages");
        exit();
    } 
    // You can add edit_stage logic here later
}

// Handle edit form submission
if (isset($_POST['edit_chairman'])) {
    $chairman_id = intval($_POST['chairman_id']);
    $full_name = trim($_POST['full_name']);
    $username = trim($_POST['username']);
    $email = filter_var(trim($_POST['email']), FILTER_SANITIZE_EMAIL);
    $phone = trim($_POST['phone']);
    $stage_id = intval($_POST['stage_id']);
    $badge_number = trim($_POST['badge_number']);
    $stmt = $mysqli->prepare("UPDATE stage_chairmen SET full_name=?, username=?, email=?, phone=?, stage_location=?, badge_number=? WHERE chairman_id=?");
    $stmt->bind_param("ssssisi", $full_name, $username, $email, $phone, $stage_id, $badge_number, $chairman_id);
    $stmt->execute();
    $stmt->close();
    $_SESSION['success'] = "Chairman updated!";
    header("Location: manage_chairmen.php");
    exit();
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
    <!-- Internal Navbar -->
    <nav class="navbar navbar-expand-lg navbar-dark bg-primary mb-4">
        <div class="container-fluid">
            <a class="navbar-brand" href="dashboard.php">
                <i class="bi bi-house-door"></i> ATMS Park Secretary
            </a>
            <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#navbarNav">
                <span class="navbar-toggler-icon"></span>
            </button>
            <div class="collapse navbar-collapse" id="navbarNav">
                <ul class="navbar-nav ms-auto">
                    <li class="nav-item">
                        <a class="nav-link" href="park_secretary.php">
                            <i class="bi bi-arrow-left"></i> back to dashboard
                        </a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link" href="logout.php">
                            <i class="bi bi-box-arrow-right"></i> Logout
                        </a>
                    </li>
                </ul>
            </div>
        </div>
    </nav>
    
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
        
        <?php if ($success): ?>
            <div class="alert alert-success"><?= htmlspecialchars($success) ?></div>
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
                                                                <a href="?edit=<?= $chairman['chairman_id'] ?>" class="btn btn-sm btn-outline-primary" title="Edit">
                                                                    <i class="bi bi-pencil"></i>
                                                                </a>
                                                                <a href="?action=reset&id=<?= $chairman['chairman_id'] ?>" class="btn btn-sm btn-outline-warning" title="Reset Password" onclick="return confirm('Reset password for this chairman?');">
                                                                    <i class="bi bi-key"></i>
                                                                </a>
                                                                <?php if ($chairman['is_active']): ?>
                                                                    <a href="?action=deactivate&id=<?= $chairman['chairman_id'] ?>" class="btn btn-sm btn-outline-danger" title="Deactivate" onclick="return confirm('Deactivate this chairman?');">
                                                                        <i class="bi bi-person-x"></i>
                                                                    </a>
                                                                <?php else: ?>
                                                                    <a href="?action=activate&id=<?= $chairman['chairman_id'] ?>" class="btn btn-sm btn-outline-success" title="Activate" onclick="return confirm('Activate this chairman?');">
                                                                        <i class="bi bi-person-check"></i>
                                                                    </a>
                                                                <?php endif; ?>
                                                            </td>
                                                        </tr>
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
                                                                <a href="?action=edit_stage&id=<?= $stage['stage_id'] ?>" class="btn btn-sm btn-outline-primary" title="Edit">
                                                                    <i class="bi bi-pencil"></i>
                                                                </a>
                                                                <a href="?action=deactivate_stage&id=<?= $stage['stage_id'] ?>" class="btn btn-sm btn-outline-danger" title="Remove" onclick="return confirm('Remove this stage?');">
                                                                    <i class="bi bi-trash"></i>
                                                                </a>
                                                            </td>
                                                        </tr>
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
    
    <?php
    $edit_chairman = null;
    if (isset($_GET['edit'])) {
        $edit_id = intval($_GET['edit']);
        foreach ($chairmen as $c) {
            if ($c['chairman_id'] == $edit_id) {
                $edit_chairman = $c;
                break;
            }
        }
    }
    ?>

    <?php if ($edit_chairman): ?>
    <!-- Edit Modal -->
    <div class="modal fade show" id="editChairmanModal" tabindex="-1" style="display:block; background:rgba(0,0,0,0.3);" aria-modal="true" role="dialog">
        <div class="modal-dialog">
            <div class="modal-content">
                <form method="POST">
                    <div class="modal-header">
                        <h5 class="modal-title">Edit Chairman</h5>
                        <a href="manage_chairmen.php" class="btn-close"></a>
                    </div>
                    <div class="modal-body">
                        <input type="hidden" name="chairman_id" value="<?= $edit_chairman['chairman_id'] ?>">
                        <div class="mb-3">
                            <label>Full Name</label>
                            <input name="full_name" class="form-control" value="<?= htmlspecialchars($edit_chairman['full_name']) ?>" required>
                        </div>
                        <div class="mb-3">
                            <label>Username</label>
                            <input name="username" class="form-control" value="<?= htmlspecialchars($edit_chairman['username']) ?>" required>
                        </div>
                        <div class="mb-3">
                            <label>Email</label>
                            <input name="email" class="form-control" value="<?= htmlspecialchars($edit_chairman['email']) ?>">
                        </div>
                        <div class="mb-3">
                            <label>Phone</label>
                            <input name="phone" class="form-control" value="<?= htmlspecialchars($edit_chairman['phone']) ?>">
                        </div>
                        <div class="mb-3">
                            <label>Stage</label>
                            <select name="stage_id" class="form-select" required>
                                <?php foreach ($stages as $stage): ?>
                                    <option value="<?= $stage['stage_id'] ?>" <?= $edit_chairman['stage_location'] == $stage['stage_id'] ? 'selected' : '' ?>>
                                        <?= htmlspecialchars($stage['stage_name']) ?> (<?= htmlspecialchars($stage['location']) ?>)
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="mb-3">
                            <label>Badge Number</label>
                            <input name="badge_number" class="form-control" value="<?= htmlspecialchars($edit_chairman['badge_number']) ?>" required>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="submit" name="edit_chairman" class="btn btn-primary">Save Changes</button>
                        <a href="manage_chairmen.php" class="btn btn-secondary">Cancel</a>
                    </div>
                </form>
            </div>
        </div>
    </div>
    <!-- Prevent background scrolling when modal is open -->
    <script>
        document.body.style.overflow = 'hidden';
    </script>
    <?php endif; ?>
    
    <?php include 'edit_chairman_modal.php'; ?>
</body>
</html>