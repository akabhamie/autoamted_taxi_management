<?php
session_start();
require_once 'db_config.php';

// Check if user is logged in as park official
if (!isset($_SESSION['user_id']) || !isset($_SESSION['role']) || $_SESSION['role'] !== 'official') {
    header('Location: login.php');
    exit();
}

$official_id = $_SESSION['user_id'];
$error = '';
$success = '';

// Process form submission
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        // Validate and sanitize inputs
        $full_name = trim($_POST['full_name']);
        $username = trim($_POST['username']);
        $email = filter_var(trim($_POST['email']), FILTER_SANITIZE_EMAIL);
        $phone = trim($_POST['phone']);
        $badge_number = trim($_POST['badge_number']);
        
        // Validate required fields
        if (empty($full_name) || empty($username) || empty($badge_number)) {
            throw new Exception('Full name, username, and badge number are required.');
        }
        
        // Check if username exists
        $stmt = $mysqli->prepare("SELECT secretary_id FROM park_secretaries WHERE username = ?");
        $stmt->bind_param("s", $username);
        $stmt->execute();
        $stmt->store_result();
        if ($stmt->num_rows > 0) {
            throw new Exception('Username already exists.');
        }
        $stmt->close();
        
        // Check if badge number exists
        if (!empty($badge_number)) {
            $stmt = $mysqli->prepare("SELECT secretary_id FROM park_secretaries WHERE badge_number = ?");
            $stmt->bind_param("s", $badge_number);
            $stmt->execute();
            $stmt->store_result();
            if ($stmt->num_rows > 0) {
                throw new Exception('Badge number already exists.');
            }
            $stmt->close();
        }
        
        // Handle password
        $password = $_POST['password'];
        if (empty($password)) {
            // Generate random password
            $password = bin2hex(random_bytes(8)); // 16 character password
            $generated_password = $password;
        }
        $hashed_password = password_hash($password, PASSWORD_BCRYPT);
        
        // Handle photo upload
        $photo_path = null;
        if (isset($_FILES['photo']) && $_FILES['photo']['error'] === UPLOAD_ERR_OK) {
            $upload_dir = 'uploads/secretaries/';
            if (!is_dir($upload_dir)) {
                mkdir($upload_dir, 0755, true);
            }
            
            $file_ext = pathinfo($_FILES['photo']['name'], PATHINFO_EXTENSION);
            $filename = uniqid() . '.' . $file_ext;
            $destination = $upload_dir . $filename;
            
            // Validate image
            $allowed_types = ['jpg', 'jpeg', 'png', 'gif'];
            if (!in_array(strtolower($file_ext), $allowed_types)) {
                throw new Exception('Only JPG, PNG, and GIF images are allowed.');
            }
            
            if (move_uploaded_file($_FILES['photo']['tmp_name'], $destination)) {
                $photo_path = $destination;
            }
        }
        
        // Insert into database
        $stmt = $mysqli->prepare("INSERT INTO park_secretaries 
                                  (username, password, full_name, email, phone, official_id, photo, badge_number) 
                                  VALUES (?, ?, ?, ?, ?, ?, ?, ?)");
        $stmt->bind_param("ssssssss", $username, $hashed_password, $full_name, $email, $phone, $official_id, $photo_path, $badge_number);
        $stmt->execute();
        
        // Log the activity
        $log_action = "Added new secretary: $full_name";
        $log_stmt = $mysqli->prepare("INSERT INTO system_logs 
                                      (user_type, user_id, action, description) 
                                      VALUES ('official', ?, ?, ?)");
        $log_stmt->bind_param("iss", $official_id, $log_action, $description);
        $description = "Secretary ID: " . $stmt->insert_id;
        $log_stmt->execute();
        
        $success = "Secretary added successfully!";
        if (isset($generated_password)) {
            $success .= " Generated password: $generated_password";
        }
        
    } catch (Exception $e) {
        $error = $e->getMessage();
    }
}

// Get official's current secretaries for badge number suggestion
$stmt = $mysqli->prepare("SELECT badge_number FROM park_secretaries WHERE official_id = ? ORDER BY created_at DESC");
$stmt->bind_param("i", $official_id);
$stmt->execute();
$result = $stmt->get_result();
$existing_badges = [];
while ($row = $result->fetch_assoc()) {
    $existing_badges[] = $row['badge_number'];
}
$stmt->close();
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Add New Secretary</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.0/font/bootstrap-icons.css">
    <style>
        .photo-preview {
            width: 150px;
            height: 150px;
            object-fit: cover;
            border-radius: 50%;
            border: 3px solid #ddd;
            display: none;
        }
        .password-toggle {
            cursor: pointer;
        }
    </style>
</head>
<body>
<?php include 'navbar.php'; ?>
    <div class="container mt-4">
        <div class="row justify-content-center">
            <div class="col-md-8">
                <div class="card">
                    <div class="card-header bg-primary text-white">
                        <h4 class="mb-0"><i class="bi bi-person-plus"></i> Add New Secretary</h4>
                    </div>
                    
                    <div class="card-body">
                        <?php if ($error): ?>
                            <div class="alert alert-danger"><?= htmlspecialchars($error) ?></div>
                        <?php endif; ?>
                        
                        <?php if ($success): ?>
                            <div class="alert alert-success"><?= htmlspecialchars($success) ?></div>
                        <?php endif; ?>
                        
                        <form method="POST" enctype="multipart/form-data">
                            <div class="row">
                                <div class="col-md-4 text-center mb-3">
                                    <img id="photoPreview" class="photo-preview mb-2" src="#" alt="Preview">
                                    <div class="form-group">
                                        <label for="photo" class="btn btn-outline-primary w-100">
                                            <i class="bi bi-camera"></i> Upload Photo
                                        </label>
                                        <input type="file" id="photo" name="photo" accept="image/*" class="d-none" onchange="previewImage(this)">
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
                                    <label for="badge_number">Badge Number</label>
                                    <input type="text" class="form-control" id="badge_number" name="badge_number" required>
                                    <small class="text-muted">Suggested: <?= suggestBadgeNumber($existing_badges, 'SEC') ?></small>
                                </div>
                                
                                <div class="col-md-6 form-group mb-3">
                                    <label for="password">Password</label>
                                    <div class="input-group">
                                        <input type="password" class="form-control" id="password" name="password">
                                        <span class="input-group-text password-toggle" onclick="togglePassword()">
                                            <i class="bi bi-eye-slash"></i>
                                        </span>
                                    </div>
                                    <small class="text-muted">Leave blank to generate random password</small>
                                </div>
                            </div>
                            
                            <div class="form-group mt-4">
                                <button type="submit" class="btn btn-primary px-4">
                                    <i class="bi bi-save"></i> Save Secretary
                                </button>
                                <a href="manage_secretaries.php" class="btn btn-outline-secondary ms-2">
                                    <i class="bi bi-x-circle"></i> Cancel
                                </a>
                            </div>
                        </form>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        function previewImage(input) {
            const preview = document.getElementById('photoPreview');
            if (input.files && input.files[0]) {
                const reader = new FileReader();
                reader.onload = function(e) {
                    preview.src = e.target.result;
                    preview.style.display = 'block';
                }
                reader.readAsDataURL(input.files[0]);
            }
        }
        
        function togglePassword() {
            const password = document.getElementById('password');
            const icon = document.querySelector('.password-toggle i');
            if (password.type === 'password') {
                password.type = 'text';
                icon.classList.remove('bi-eye-slash');
                icon.classList.add('bi-eye');
            } else {
                password.type = 'password';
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
    </script>
</body>
</html>

<?php
// Helper function to suggest badge number
function suggestBadgeNumber($existing_badges, $prefix) {
    $max_num = 0;
    foreach ($existing_badges as $badge) {
        if (preg_match("/^{$prefix}-(\d+)$/", $badge, $matches)) {
            $num = (int)$matches[1];
            if ($num > $max_num) {
                $max_num = $num;
            }
        }
    }
    return $prefix . '-' . str_pad($max_num + 1, 3, '0', STR_PAD_LEFT);
}
?>