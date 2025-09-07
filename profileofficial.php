<?php
// profileofficial.php
session_start();
require_once 'db_config.php';

// Check if user is logged in as park official
if (!isset($_SESSION['user_id']) || !isset($_SESSION['role']) || $_SESSION['role'] !== 'official') {
    header('Location: login.php');
    exit();
}

// Get official details
$official_id = $_SESSION['user_id'];
$stmt = $mysqli->prepare("SELECT * FROM park_officials WHERE official_id = ?");
$stmt->bind_param("i", $official_id);
$stmt->execute();
$result = $stmt->get_result();
$official = $result->fetch_assoc();
$stmt->close();

// Handle profile update
$update_success = false;
$password_error = '';
$profile_error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (isset($_POST['update_profile'])) {
        // Handle profile update
        $full_name = $_POST['full_name'];
        $email = $_POST['email'];
        $phone = $_POST['phone'];
        
        $stmt = $mysqli->prepare("UPDATE park_officials SET full_name = ?, email = ?, phone = ? WHERE official_id = ?");
        $stmt->bind_param("sssi", $full_name, $email, $phone, $official_id);
        
        if ($stmt->execute()) {
            $update_success = true;
            // Update session data
            $official['full_name'] = $full_name;
            $official['email'] = $email;
            $official['phone'] = $phone;
        } else {
            $profile_error = "Failed to update profile. Please try again.";
        }
        $stmt->close();
    } 
    elseif (isset($_POST['change_password'])) {
        // Handle password change
        $current_password = $_POST['current_password'];
        $new_password = $_POST['new_password'];
        $confirm_password = $_POST['confirm_password'];
        
        // Verify current password
        if (password_verify($current_password, $official['password'])) {
            if ($new_password === $confirm_password) {
                // Update password
                $hashed_password = password_hash($new_password, PASSWORD_DEFAULT);
                $stmt = $mysqli->prepare("UPDATE park_officials SET password = ? WHERE official_id = ?");
                $stmt->bind_param("si", $hashed_password, $official_id);
                
                if ($stmt->execute()) {
                    $update_success = true;
                } else {
                    $password_error = "Failed to update password. Please try again.";
                }
                $stmt->close();
            } else {
                $password_error = "New passwords do not match.";
            }
        } else {
            $password_error = "Current password is incorrect.";
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Park Official Profile</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.0/font/bootstrap-icons.css">
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <style>
        :root {
            --primary-color: #2c3e50;
            --secondary-color: #3498db;
            --accent-color: #e74c3c;
            --success-color: #2ecc71;
            --warning-color: #f39c12;
            --light-color: #f8f9fa;
            --dark-color: #212529;
            --sidebar-bg: #1a2a3a;
            --card-shadow: 0 8px 16px rgba(0, 0, 0, 0.1);
            --transition: all 0.3s ease;
        }
        
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
            font-family: 'Poppins', sans-serif;
        }
        
        body {
            background: linear-gradient(135deg, #f5f7fa 0%, #e4e7eb 100%);
            min-height: 100vh;
            color: var(--dark-color);
            overflow-x: hidden;
        }
        
        /* Sidebar Styles */
        .sidebar {
            background: var(--sidebar-bg);
            color: white;
            height: 100vh;
            position: fixed;
            padding-top: 20px;
            transition: var(--transition);
            box-shadow: 4px 0 10px rgba(0, 0, 0, 0.1);
            z-index: 1000;
        }
        
        .sidebar .nav-link {
            color: rgba(255, 255, 255, 0.85);
            margin-bottom: 8px;
            border-radius: 8px;
            padding: 12px 20px;
            transition: var(--transition);
            display: flex;
            align-items: center;
        }
        
        .sidebar .nav-link:hover, 
        .sidebar .nav-link.active {
            background: rgba(255, 255, 255, 0.1);
            color: white;
            transform: translateX(5px);
        }
        
        .sidebar .nav-link i {
            margin-right: 15px;
            font-size: 1.2rem;
            width: 24px;
            text-align: center;
        }
        
        .user-profile-sidebar {
            text-align: center;
            padding: 30px 20px;
            border-bottom: 1px solid rgba(255, 255, 255, 0.1);
            background: rgba(0, 0, 0, 0.1);
            margin-bottom: 20px;
        }
        
        .user-profile-sidebar img {
            width: 100px;
            height: 100px;
            border-radius: 50%;
            object-fit: cover;
            border: 4px solid rgba(255, 255, 255, 0.2);
            box-shadow: 0 5px 15px rgba(0, 0, 0, 0.2);
        }
        
        .user-profile-sidebar h5 {
            margin-top: 15px;
            margin-bottom: 5px;
            font-weight: 600;
            color: white;
        }
        
        .user-profile-sidebar p {
            color: rgba(255, 255, 255, 0.7);
            font-size: 0.9rem;
            margin-bottom: 10px;
        }
        
        .badge-role {
            background: var(--secondary-color);
            padding: 5px 15px;
            border-radius: 20px;
            font-size: 0.85rem;
            font-weight: 500;
        }
        
        /* Main Content Styles */
        .main-content {
            margin-left: 250px;
            padding: 30px;
            transition: var(--transition);
        }
        
        .header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            padding: 20px 0;
            margin-bottom: 30px;
            border-bottom: 1px solid rgba(0, 0, 0, 0.05);
        }
        
        .header h1 {
            font-weight: 700;
            color: var(--primary-color);
            font-size: 1.8rem;
            margin: 0;
        }
        
        /* Card Styles */
        .card {
            border: none;
            border-radius: 15px;
            box-shadow: var(--card-shadow);
            transition: var(--transition);
            margin-bottom: 25px;
            overflow: hidden;
            background: white;
        }
        
        .card:hover {
            transform: translateY(-5px);
            box-shadow: 0 12px 20px rgba(0, 0, 0, 0.15);
        }
        
        .card-header {
            background: white;
            border-bottom: 1px solid rgba(0, 0, 0, 0.05);
            font-weight: 600;
            padding: 20px 25px;
            font-size: 1.2rem;
            color: var(--primary-color);
            display: flex;
            align-items: center;
        }
        
        .card-header i {
            margin-right: 10px;
            color: var(--secondary-color);
        }
        
        .card-body {
            padding: 25px;
        }
        
        .profile-section {
            display: flex;
            flex-direction: column;
            align-items: center;
            padding: 30px 20px;
            border-bottom: 1px solid rgba(0, 0, 0, 0.05);
        }
        
        .profile-picture {
            width: 150px;
            height: 150px;
            border-radius: 50%;
            object-fit: cover;
            border: 5px solid white;
            box-shadow: 0 5px 15px rgba(0, 0, 0, 0.1);
            margin-bottom: 20px;
        }
        
        .profile-info {
            text-align: center;
            margin-bottom: 20px;
        }
        
        .profile-info h2 {
            font-weight: 700;
            margin-bottom: 5px;
            color: var(--primary-color);
        }
        
        .profile-info p {
            color: #6c757d;
            font-size: 1rem;
            margin-bottom: 0;
        }
        
        .badge-position {
            background: var(--secondary-color);
            color: white;
            padding: 5px 15px;
            border-radius: 20px;
            font-size: 0.9rem;
            font-weight: 500;
        }
        
        .info-row {
            display: flex;
            padding: 15px 0;
            border-bottom: 1px solid rgba(0, 0, 0, 0.05);
        }
        
        .info-label {
            width: 200px;
            font-weight: 600;
            color: var(--primary-color);
        }
        
        .info-value {
            flex: 1;
            color: #495057;
        }
        
        .form-group {
            margin-bottom: 20px;
        }
        
        .form-label {
            font-weight: 600;
            margin-bottom: 8px;
            color: var(--primary-color);
        }
        
        .btn-primary {
            background: var(--secondary-color);
            border: none;
            padding: 10px 20px;
            font-weight: 500;
        }
        
        .btn-primary:hover {
            background: #2980b9;
        }
        
        .password-toggle {
            position: relative;
        }
        
        .password-toggle i {
            position: absolute;
            top: 50%;
            right: 15px;
            transform: translateY(-50%);
            cursor: pointer;
            color: #6c757d;
        }
        
        .alert {
            border-radius: 10px;
        }
        
        /* Footer */
        .footer {
            text-align: center;
            padding: 20px;
            color: #6c757d;
            font-size: 0.9rem;
            margin-top: 30px;
        }
        
        /* Responsive */
        @media (max-width: 992px) {
            .sidebar {
                width: 80px;
                overflow: hidden;
            }
            
            .sidebar .nav-link span {
                display: none;
            }
            
            .sidebar .user-profile-sidebar {
                display: none;
            }
            
            .main-content {
                margin-left: 80px;
            }
        }
        
        @media (max-width: 768px) {
            .sidebar {
                width: 250px;
                left: -250px;
            }
            
            .sidebar.active {
                left: 0;
            }
            
            .main-content {
                margin-left: 0;
                padding: 15px;
            }
            
            .header {
                flex-direction: column;
                align-items: flex-start;
            }
            
            .info-row {
                flex-direction: column;
            }
            
            .info-label {
                width: 100%;
                margin-bottom: 5px;
            }
        }
    </style>
</head>
<body>
    <div class="d-flex">
        <!-- Sidebar -->
        <div class="sidebar d-flex flex-column flex-shrink-0 p-3" style="width: 250px;">
            <div class="user-profile-sidebar">
                <img src="https://ui-avatars.com/api/?name=<?= urlencode($official['full_name']) ?>&background=3498db&color=fff" alt="Profile">
                <h5><?= htmlspecialchars($official['full_name']) ?></h5>
                <p>Park Official</p>
                <span class="badge-role">ID: <?= htmlspecialchars($official['badge_number']) ?></span>
            </div>
            
            <ul class="nav nav-pills flex-column mb-auto mt-3">
                <li class="nav-item">
                    <a href="official_dashboard.php" class="nav-link">
                        <i class="bi bi-speedometer2"></i>
                        <span>Dashboard</span>
                    </a>
                </li>
                <li class="nav-item">
                    <a href="manage_secretaries.php" class="nav-link">
                        <i class="bi bi-people-fill"></i>
                        <span>Manage Secretaries</span>
                    </a>
                </li>
                <li class="nav-item">
                    <a href="reports.php" class="nav-link">
                        <i class="bi bi-file-earmark-bar-graph"></i>
                        <span>Reports</span>
                    </a>
                </li>
                <li class="nav-item">
                    <a href="profileofficial.php" class="nav-link">
                        <i class="bi bi-gear"></i>
                        <span>Settings</span>
                    </a>
                </li>
            </ul>
            
            <hr>
            <div class="dropdown">
                <a href="#" class="d-flex align-items-center text-white text-decoration-none dropdown-toggle" data-bs-toggle="dropdown">
                    <img src="https://ui-avatars.com/api/?name=<?= urlencode($official['full_name']) ?>&background=3498db&color=fff" alt="Profile" width="40" height="40" class="rounded-circle me-2">
                    <strong><?= htmlspecialchars(explode(' ', $official['full_name'])[0]) ?></strong>
                </a>
                <ul class="dropdown-menu dropdown-menu-dark text-small shadow">
                    <li><a class="dropdown-item" href="profileofficial.php"><i class="bi bi-person me-2"></i> Profile</a></li>
                    <li><hr class="dropdown-divider"></li>
                    <li><a class="dropdown-item" href="logout.php"><i class="bi bi-box-arrow-right me-2"></i> Sign out</a></li>
                </ul>
            </div>
        </div>
        
        <!-- Main Content -->
        <div class="main-content">
            <!-- Header -->
            <div class="header">
                <h1>My Settings</h1>
            </div>
            
            <?php if ($update_success): ?>
                <div class="alert alert-success alert-dismissible fade show" role="alert">
                    <i class="bi bi-check-circle me-2"></i> Profile updated successfully!
                    <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
                </div>
            <?php endif; ?>
            
            <div class="row">
                <div class="col-lg-4">
                    <!-- Profile Card -->
                    <div class="card">
                        <div class="profile-section">
                            <img src="https://ui-avatars.com/api/?name=<?= urlencode($official['full_name']) ?>&background=3498db&color=fff" class="profile-picture" alt="Profile">
                            <div class="profile-info">
                                <h2><?= htmlspecialchars($official['full_name']) ?></h2>
                                <p><?= htmlspecialchars($official['email']) ?></p>
                                <div class="mt-3">
                                    <span class="badge-position">Park Official</span>
                                </div>
                            </div>
                        </div>
                        
                        <div class="card-body">
                            <div class="info-row">
                                <div class="info-label">Badge Number:</div>
                                <div class="info-value"><?= htmlspecialchars($official['badge_number']) ?></div>
                            </div>
                            <div class="info-row">
                                <div class="info-label">Email:</div>
                                <div class="info-value"><?= htmlspecialchars($official['email']) ?></div>
                            </div>
                            <div class="info-row">
                                <div class="info-label">Phone:</div>
                                <div class="info-value"><?= htmlspecialchars($official['phone'] ?? 'Not provided') ?></div>
                            </div>
                            <div class="info-row">
                                <div class="info-label">Account Created:</div>
                                <div class="info-value"><?= date('M d, Y', strtotime($official['created_at'])) ?></div>
                            </div>
                            <div class="info-row" style="border-bottom: none;">
                                <div class="info-label">Last Updated:</div>
                                <div class="info-value">
                                    <?= isset($official['updated_at']) && $official['updated_at'] ? date('M d, Y', strtotime($official['updated_at'])) : 'N/A' ?>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
                
                <div class="col-lg-8">
                    <!-- Update Profile Form -->
                    <div class="card">
                        <div class="card-header">
                            <i class="bi bi-person-lines-fill"></i> Update Profile Information
                        </div>
                        <div class="card-body">
                            <?php if ($profile_error): ?>
                                <div class="alert alert-danger mb-4"><?= $profile_error ?></div>
                            <?php endif; ?>
                            
                            <form method="POST" action="profileofficial.php">
                                <div class="row mb-3">
                                    <div class="col-md-6">
                                        <div class="form-group">
                                            <label class="form-label">Full Name</label>
                                            <input type="text" name="full_name" class="form-control" 
                                                   value="<?= htmlspecialchars($official['full_name']) ?>" required>
                                        </div>
                                    </div>
                                    <div class="col-md-6">
                                        <div class="form-group">
                                            <label class="form-label">Email Address</label>
                                            <input type="email" name="email" class="form-control" 
                                                   value="<?= htmlspecialchars($official['email']) ?>" required>
                                        </div>
                                    </div>
                                </div>
                                
                                <div class="row mb-3">
                                    <div class="col-md-6">
                                        <div class="form-group">
                                            <label class="form-label">Phone Number</label>
                                            <input type="tel" name="phone" class="form-control" 
                                                   value="<?= htmlspecialchars($official['phone'] ?? '') ?>">
                                        </div>
                                    </div>
                                    <div class="col-md-6">
                                        <div class="form-group">
                                            <label class="form-label">Badge Number</label>
                                            <input type="text" class="form-control" 
                                                   value="<?= htmlspecialchars($official['badge_number']) ?>" readonly>
                                        </div>
                                    </div>
                                </div>
                                
                                <div class="d-flex justify-content-end mt-4">
                                    <button type="submit" name="update_profile" class="btn btn-primary">
                                        <i class="bi bi-save me-2"></i> Save Changes
                                    </button>
                                </div>
                            </form>
                        </div>
                    </div>
                    
                    <!-- Change Password Form -->
                    <div class="card mt-4">
                        <div class="card-header">
                            <i class="bi bi-shield-lock"></i> Change Password
                        </div>
                        <div class="card-body">
                            <?php if ($password_error): ?>
                                <div class="alert alert-danger mb-4"><?= $password_error ?></div>
                            <?php endif; ?>
                            
                            <form method="POST" action="profileofficial.php">
                                <div class="row mb-3">
                                    <div class="col-md-12">
                                        <div class="form-group">
                                            <label class="form-label">Current Password</label>
                                            <input type="password" name="current_password" class="form-control" required>
                                        </div>
                                    </div>
                                </div>
                                
                                <div class="row mb-3">
                                    <div class="col-md-6">
                                        <div class="form-group">
                                            <label class="form-label">New Password</label>
                                            <input type="password" name="new_password" class="form-control" required>
                                        </div>
                                    </div>
                                    <div class="col-md-6">
                                        <div class="form-group">
                                            <label class="form-label">Confirm New Password</label>
                                            <input type="password" name="confirm_password" class="form-control" required>
                                        </div>
                                    </div>
                                </div>
                                
                                <div class="d-flex justify-content-end mt-4">
                                    <button type="submit" name="change_password" class="btn btn-primary">
                                        <i class="bi bi-key me-2"></i> Update Password
                                    </button>
                                </div>
                            </form>
                        </div>
                    </div>
                </div>
            </div>
            
            <div class="footer">
                <p>Park Management System &copy; <?= date('Y') ?> | All rights reserved</p>
            </div>
        </div>
    </div>

    <!-- Bootstrap JS Bundle with Popper -->
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        // Toggle password visibility
        function togglePasswordVisibility(inputId, toggleId) {
            const passwordInput = document.getElementById(inputId);
            const toggleIcon = document.getElementById(toggleId);
            
            if (passwordInput.type === 'password') {
                passwordInput.type = 'text';
                toggleIcon.classList.replace('bi-eye-slash', 'bi-eye');
            } else {
                passwordInput.type = 'password';
                toggleIcon.classList.replace('bi-eye', 'bi-eye-slash');
            }
        }
        
        // Setup password toggles
        document.getElementById('toggleCurrentPassword').addEventListener('click', function() {
            togglePasswordVisibility('current_password', 'toggleCurrentPassword');
        });
        
        document.getElementById('toggleNewPassword').addEventListener('click', function() {
            togglePasswordVisibility('new_password', 'toggleNewPassword');
        });
        
        document.getElementById('toggleConfirmPassword').addEventListener('click', function() {
            togglePasswordVisibility('confirm_password', 'toggleConfirmPassword');
        });
        
        // Add hover effect to cards
        const cards = document.querySelectorAll('.card');
        cards.forEach(card => {
            card.addEventListener('mouseenter', () => {
                card.style.transform = 'translateY(-5px)';
            });
            card.addEventListener('mouseleave', () => {
                card.style.transform = 'translateY(0)';
            });
        });
    </script>
</body>
</html>