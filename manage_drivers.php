<?php
session_start();
require_once 'db_config.php';

// Verify chairman is logged in
if (!isset($_SESSION['user_id'])) {
    header('Location: login.php');
    exit();
}

// Create database connection
$mysqli = new mysqli('localhost', 'root', '', 'ATMS');
if ($mysqli->connect_error) {
    die("Connection failed: " . $mysqli->connect_error);
}
   
$chairman_id = $_SESSION['user_id'];
$error = '';
$success = '';

// Show success message after redirect
if (isset($_SESSION['success'])) {
    $success = $_SESSION['success'];
    unset($_SESSION['success']);
}

// Handle actions
if (isset($_GET['action']) && isset($_GET['id'])) {
    $driver_id = intval($_GET['id']);
    if ($_GET['action'] === 'deactivate') {
        $stmt = $mysqli->prepare("UPDATE drivers SET is_active=0 WHERE driver_id=?");
        $stmt->bind_param("i", $driver_id);
        $stmt->execute();
        $stmt->close();
        $success = "Driver deactivated!";
    }
    if ($_GET['action'] === 'activate') {
        $stmt = $mysqli->prepare("UPDATE drivers SET is_active=1 WHERE driver_id=?");
        $stmt->bind_param("i", $driver_id);
        $stmt->execute();
        $stmt->close();
        $success = "Driver activated!";
    }
    if ($_GET['action'] === 'reset') {
        $new_password = '123';
        $hashed = password_hash($new_password, PASSWORD_BCRYPT);
        $stmt = $mysqli->prepare("UPDATE drivers SET password=? WHERE driver_id=?");
        $stmt->bind_param("si", $hashed, $driver_id);
        $stmt->execute();
        $stmt->close();
        $success = "Password reset! New password: <strong>$new_password</strong>";
    }
}

// Handle edit form submission
if (isset($_POST['edit_driver'])) {
    $driver_id = intval($_POST['driver_id']);
    $full_name = trim($_POST['full_name']);
    $license_number = trim($_POST['license_number']);
    $email = filter_var(trim($_POST['email']), FILTER_SANITIZE_EMAIL);
    $phone = trim($_POST['phone']);
    $vehicle_type = trim($_POST['vehicle_type']);
    $registration_number = trim($_POST['registration_number']);
    $stmt = $mysqli->prepare("UPDATE drivers SET full_name=?, license_number=?, email=?, phone=? WHERE driver_id=?");
    $stmt->bind_param("ssssi", $full_name, $license_number, $email, $phone, $driver_id);
    $stmt->execute();
    $stmt->close();
    // Update vehicle if provided
    if (!empty($vehicle_type) && !empty($registration_number)) {
        $stmt = $mysqli->prepare("UPDATE vehicles SET vehicle_type=?, registration_number=? WHERE driver_id=?");
        $stmt->bind_param("ssi", $vehicle_type, $registration_number, $driver_id);
        $stmt->execute();
        $stmt->close();
    }
    $success = "Driver updated!";
}

// Handle new driver form submission
if (isset($_POST['add_driver'])) {
    $full_name = trim($_POST['full_name']);
    $license_number = trim($_POST['license_number']);
    $email = filter_var(trim($_POST['email']), FILTER_SANITIZE_EMAIL);
    $phone = trim($_POST['phone']);
    $vehicle_type = trim($_POST['vehicle_type']);
    $registration_number = trim($_POST['registration_number']);
    $password = trim($_POST['password']);

    // Generate username from full name (e.g., john.doe)
    $username = strtolower(preg_replace('/\s+/', '.', $full_name));
    // Ensure username is unique
    $check_stmt = $mysqli->prepare("SELECT COUNT(*) FROM drivers WHERE username=?");
    $check_stmt->bind_param("s", $username);
    $check_stmt->execute();
    $check_stmt->bind_result($count);
    $check_stmt->fetch();
    $check_stmt->close();
    if ($count > 0) {
        $username .= rand(100, 999);
    }

    // Handle photo upload
    $photo_path = '';
    if (isset($_FILES['photo']) && $_FILES['photo']['error'] === UPLOAD_ERR_OK) {
        $ext = pathinfo($_FILES['photo']['name'], PATHINFO_EXTENSION);
        $photo_path = 'uploads/drivers/' . uniqid('driver_', true) . '.' . $ext;
        if (!is_dir('uploads/drivers')) mkdir('uploads/drivers', 0777, true);
        move_uploaded_file($_FILES['photo']['tmp_name'], $photo_path);
    }

    // Generate random password if blank
    if (empty($password)) {
        $password = substr(str_shuffle('abcdefghijklmnopqrstuvwxyzABCDEFGHIJKLMNOPQRSTUVWXYZ0123456789'), 0, 8);
    }
    $hashed = password_hash($password, PASSWORD_BCRYPT);

    // Use registration_number as vehicle_registration for driver table
    $vehicle_registration = !empty($registration_number) ? $registration_number : null;

    // Insert driver (add username and vehicle_registration)
    $stmt = $mysqli->prepare("INSERT INTO drivers (username, password, full_name, email, phone, chairman_id, license_number, vehicle_registration, photo, is_active) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, 1)");
    $stmt->bind_param("sssssssss", $username, $hashed, $full_name, $email, $phone, $chairman_id, $license_number, $vehicle_registration, $photo_path);
    if ($stmt->execute()) {
        $driver_id = $stmt->insert_id;
        $stmt->close();

        // Insert vehicle if provided
        if (!empty($vehicle_type) && !empty($registration_number)) {
            $stmt = $mysqli->prepare("INSERT INTO vehicles (driver_id, vehicle_type, registration_number) VALUES (?, ?, ?)");
            $stmt->bind_param("iss", $driver_id, $vehicle_type, $registration_number);
            $stmt->execute();
            $stmt->close();
        }

        $_SESSION['success'] = "Driver added! Username: <strong>$username</strong> Password: <strong>$password</strong>";
        header("Location: manage_drivers.php");
        exit();
    } else {
        $error = "Failed to add driver: " . $stmt->error;
        $stmt->close();
    }
}

// Get chairman's assigned stage
$stage_stmt = $mysqli->prepare("
    SELECT s.stage_id, s.stage_name, s.location 
    FROM stage_chairmen c
    JOIN stages s ON c.stage_location = s.stage_id
    WHERE c.chairman_id = ?
");
$stage_stmt->bind_param("i", $chairman_id);
$stage_stmt->execute();
$stage_result = $stage_stmt->get_result();
$stage = $stage_result->fetch_assoc();
$stage_stmt->close();

if (!$stage) {
    $error = "You must be assigned to a stage to manage drivers";
}

// Get drivers for this chairman's stage
$drivers = [];
if ($stage) {
    $drivers_stmt = $mysqli->prepare("
        SELECT d.*, v.vehicle_type, v.registration_number,
               COUNT(t.trip_id) AS total_trips
        FROM drivers d
        LEFT JOIN vehicles v ON d.driver_id = v.driver_id
        LEFT JOIN trips t ON d.driver_id = t.driver_id
        WHERE d.chairman_id = ?
        GROUP BY d.driver_id
        ORDER BY d.is_active DESC, d.full_name
    ");
    $drivers_stmt->bind_param("i", $chairman_id);
    $drivers_stmt->execute();
    $drivers = $drivers_stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $drivers_stmt->close();
}

$mysqli->close();
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Manage Drivers</title>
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
        .driver-avatar {
            width: 40px;
            height: 40px;
            border-radius: 50%;
            object-fit: cover;
        }
        .badge-trips {
            background-color: #6c757d;
        }
        .navbar-custom {
            background: linear-gradient(120deg, #2c3e50, #3498db);
            color: #fff;
        }
        .navbar-custom .navbar-brand,
        .navbar-custom .nav-link {
            color: #fff !important;
        }
        .navbar-custom .nav-link.active {
            font-weight: bold;
            text-decoration: underline;
        }
    </style>
</head>
<body>
    <!-- Navbar -->
    <nav class="navbar navbar-expand-lg navbar-custom">
        <div class="container">
            <a class="navbar-brand" href="chairman_dashboard.php">
                <i class="bi bi-speedometer2"></i> Chairman Dashboard
            </a>
            <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#navbarNav">
                <span class="navbar-toggler-icon"></span>
            </button>
            <div class="collapse navbar-collapse" id="navbarNav">
                <ul class="navbar-nav ms-auto">
                    <li class="nav-item">
                        <a class="nav-link<?= basename($_SERVER['PHP_SELF']) === 'manage_drivers.php' ? ' active' : '' ?>" href="manage_drivers.php">
                            <i class="bi bi-people-fill"></i> Manage Drivers
                        </a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link" href="my_stage.php">
                            <i class="bi bi-geo-alt"></i> My Stage
                        </a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link" href="numberless_vehicle.php">
                            <i class="bi bi-car-front"></i> Numberless Vehicles
                        </a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link" href="queue_management.php">
                            <i class="bi bi-file-earmark-bar-graph"></i> Reports
                        </a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link" href="change_password.php">
                            <i class="bi bi-shield-lock"></i> Change Password
                        </a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link" href="login.php?logout=1">
                            <i class="bi bi-box-arrow-right"></i> Logout
                        </a>
                    </li>
                </ul>
            </div>
        </div>
    </nav>
    
    <div class="container mt-4">
        <div class="d-flex justify-content-between align-items-center mb-4">
            <h2><i class="bi bi-people-fill"></i> Manage Drivers</h2>
            <?php if ($stage): ?>
                <span class="badge bg-primary">
                    <i class="bi bi-geo-alt"></i> <?= htmlspecialchars($stage['stage_name']) ?>
                </span>
            <?php endif; ?>
        </div>
        
        <?php if ($error): ?>
            <div class="alert alert-danger"><?= htmlspecialchars($error) ?></div>
        <?php endif; ?>
        
        <?php if ($success): ?>
            <div class="alert alert-success"><?= htmlspecialchars($success) ?></div>
        <?php endif; ?>
        
        <?php if (!$stage): ?>
            <div class="alert alert-warning">
                <i class="bi bi-exclamation-triangle"></i> You must be assigned to a stage to manage drivers.
            </div>
        <?php else: ?>
            <div class="row">
                <div class="col-md-5">
                    <div class="card mb-4">
                        <div class="card-header bg-primary text-white">
                            <h5 class="mb-0"><i class="bi bi-person-plus"></i> Add New Driver</h5>
                        </div>
                        <div class="card-body">
                            <form method="POST" enctype="multipart/form-data">
                                <div class="row mb-3">
                                    <div class="col-md-4 text-center">
                                        <img id="driverPhotoPreview" class="photo-preview mb-2" src="#" alt="Preview">
                                        <div class="form-group">
                                            <label for="photo" class="btn btn-outline-primary w-100">
                                                <i class="bi bi-camera"></i> Upload Photo
                                            </label>
                                            <input type="file" id="photo" name="photo" accept="image/*" class="d-none" onchange="previewDriverImage(this)">
                                        </div>
                                    </div>
                                    <div class="col-md-8">
                                        <div class="form-group mb-3">
                                            <label for="full_name">Full Name</label>
                                            <input type="text" class="form-control" id="full_name" name="full_name" required>
                                        </div>
                                        
                                        <div class="form-group mb-3">
                                            <label for="license_number">License Number</label>
                                            <input type="text" class="form-control" id="license_number" name="license_number" required>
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
                                        <input type="tel" class="form-control" id="phone" name="phone" required>
                                    </div>
                                </div>
                                
                                <div class="row">
                                    <div class="col-md-6 form-group mb-3">
                                        <label for="vehicle_type">Vehicle Type</label>
                                        <input type="text" class="form-control" id="vehicle_type" name="vehicle_type">
                                    </div>
                                    
                                    <div class="col-md-6 form-group mb-3">
                                        <label for="registration_number">Registration Number</label>
                                        <input type="text" class="form-control" id="registration_number" name="registration_number">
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
                                
                                <button type="submit" name="add_driver" class="btn btn-primary w-100">
                                    <i class="bi bi-save"></i> Add Driver
                                </button>
                            </form>
                        </div>
                    </div>
                </div>
                
                <div class="col-md-7">
                    <div class="card">
                        <div class="card-header bg-secondary text-white">
                            <h5 class="mb-0"><i class="bi bi-list-check"></i> Current Drivers (<?= count($drivers) ?>)</h5>
                        </div>
                        <div class="card-body">
                            <?php if (empty($drivers)): ?>
                                <div class="alert alert-info">No drivers found. Add your first driver.</div>
                            <?php else: ?>
                                <div class="table-responsive">
                                    <table class="table table-hover">
                                        <thead>
                                            <tr>
                                                <th></th>
                                                <th>Driver</th>
                                                <th>Vehicle</th>
                                                <th>Contact</th>
                                                <th>Trips</th>
                                                <th>Status</th>
                                                <th>Actions</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            <?php foreach ($drivers as $driver): ?>
                                                <tr>
                                                    <td>
                                                        <?php if ($driver['photo']): ?>
                                                            <img src="<?= htmlspecialchars($driver['photo']) ?>" class="driver-avatar">
                                                        <?php else: ?>
                                                            <div class="driver-avatar bg-secondary text-white d-flex align-items-center justify-content-center">
                                                                <?= strtoupper(substr($driver['full_name'], 0, 1)) ?>
                                                            </div>
                                                        <?php endif; ?>
                                                    </td>
                                                    <td>
                                                        <strong><?= htmlspecialchars($driver['full_name']) ?></strong>
                                                        <div class="text-muted small"><?= htmlspecialchars($driver['license_number']) ?></div>
                                                    </td>
                                                    <td>
                                                        <?php if ($driver['vehicle_type']): ?>
                                                            <?= htmlspecialchars($driver['vehicle_type']) ?>
                                                            <div class="text-muted small"><?= htmlspecialchars($driver['registration_number']) ?></div>
                                                        <?php else: ?>
                                                            <span class="text-muted">No vehicle</span>
                                                        <?php endif; ?>
                                                    </td>
                                                    <td>
                                                        <?= htmlspecialchars($driver['phone']) ?>
                                                        <?php if ($driver['email']): ?>
                                                            <div class="text-muted small"><?= htmlspecialchars($driver['email']) ?></div>
                                                        <?php endif; ?>
                                                    </td>
                                                    <td>
                                                        <span class="badge badge-trips"><?= htmlspecialchars($driver['total_trips']) ?> trips</span>
                                                    </td>
                                                    <td>
                                                        <?php if ($driver['is_active']): ?>
                                                            <span class="badge bg-success">Active</span>
                                                        <?php else: ?>
                                                            <span class="badge bg-secondary">Inactive</span>
                                                        <?php endif; ?>
                                                    </td>
                                                    <td class="text-nowrap">
                                                        <a href="view_driver.php?id=<?= $driver['driver_id'] ?>" class="btn btn-sm btn-outline-primary" title="View">
                                                            <i class="bi bi-eye"></i>
                                                        </a>
                                                        <a href="?edit=<?= $driver['driver_id'] ?>" class="btn btn-sm btn-outline-secondary" title="Edit">
                                                            <i class="bi bi-pencil"></i>
                                                        </a>
                                                        <a href="?action=reset&id=<?= $driver['driver_id'] ?>" class="btn btn-sm btn-outline-warning" title="Reset Password" onclick="return confirm('Reset password for this driver?');">
                                                            <i class="bi bi-key"></i>
                                                        </a>
                                                        <?php if ($driver['is_active']): ?>
                                                            <a href="?action=deactivate&id=<?= $driver['driver_id'] ?>" class="btn btn-sm btn-outline-danger" title="Deactivate" onclick="return confirm('Deactivate this driver?');">
                                                                <i class="bi bi-person-x"></i>
                                                            </a>
                                                        <?php else: ?>
                                                            <a href="?action=activate&id=<?= $driver['driver_id'] ?>" class="btn btn-sm btn-outline-success" title="Activate" onclick="return confirm('Activate this driver?');">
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
        <?php endif; ?>
    </div>

    <!-- Bootstrap JS Bundle with Popper -->
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    
    <script>
        function previewDriverImage(input) {
            const preview = document.getElementById('driverPhotoPreview');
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
            const fullName = this.value.trim();
            if (fullName) {
                // Convert to lowercase and replace spaces with dots
                const generatedUsername = fullName.toLowerCase().replace(/\s+/g, '.');
                // Don't auto-fill, but show suggestion
                console.log('Suggested username:', generatedUsername);
            }
        });
    </script>
</body>
</html>

<?php if (isset($_GET['edit'])): 
    $edit_id = intval($_GET['edit']);
    foreach ($drivers as $d) {
        if ($d['driver_id'] == $edit_id) $edit_driver = $d;
    }
?>
<!-- Edit Modal -->
<div class="modal show" tabindex="-1" style="display:block; background:rgba(0,0,0,0.3);">
    <div class="modal-dialog">
        <div class="modal-content">
            <form method="POST">
                <div class="modal-header">
                    <h5 class="modal-title">Edit Driver</h5>
                    <a href="manage_drivers.php" class="btn-close"></a>
                </div>
                <div class="modal-body">
                    <input type="hidden" name="driver_id" value="<?= $edit_driver['driver_id'] ?>">
                    <div class="mb-3">
                        <label>Full Name</label>
                        <input name="full_name" class="form-control" value="<?= htmlspecialchars($edit_driver['full_name']) ?>" required>
                    </div>
                    <div class="mb-3">
                        <label>License Number</label>
                        <input name="license_number" class="form-control" value="<?= htmlspecialchars($edit_driver['license_number']) ?>" required>
                    </div>
                    <div class="mb-3">
                        <label>Email</label>
                        <input name="email" class="form-control" value="<?= htmlspecialchars($edit_driver['email']) ?>">
                    </div>
                    <div class="mb-3">
                        <label>Phone</label>
                        <input name="phone" class="form-control" value="<?= htmlspecialchars($edit_driver['phone']) ?>" required>
                    </div>
                    <div class="mb-3">
                        <label>Vehicle Type</label>
                        <input name="vehicle_type" class="form-control" value="<?= htmlspecialchars($edit_driver['vehicle_type']) ?>">
                    </div>
                    <div class="mb-3">
                        <label>Registration Number</label>
                        <input name="registration_number" class="form-control" value="<?= htmlspecialchars($edit_driver['registration_number']) ?>">
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="submit" name="edit_driver" class="btn btn-primary">Save Changes</button>
                    <a href="manage_drivers.php" class="btn btn-secondary">Cancel</a>
                </div>
            </form>
        </div>
    </div>
</div>
<?php endif; ?>