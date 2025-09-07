<?php
session_start();
require_once 'db_config.php';

if (!isset($_SESSION['user_id'])) {
    header('Location: login.php');
    exit();
}

$secretary_id = $_SESSION['user_id'];
$error = '';
$success = '';

$stmt = $mysqli->prepare("SELECT * FROM park_secretaries WHERE secretary_id = ?");
$stmt->bind_param("i", $secretary_id);
$stmt->execute();
$secretary = $stmt->get_result()->fetch_assoc();
$stmt->close();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $full_name = trim($_POST['full_name']);
    $email = trim($_POST['email']);
    $phone = trim($_POST['phone']);

    if (!$full_name) {
        $error = "Full name is required.";
    } else {
        $stmt = $mysqli->prepare("UPDATE park_secretaries SET full_name=?, email=?, phone=? WHERE secretary_id=?");
        $stmt->bind_param("sssi", $full_name, $email, $phone, $secretary_id);
        if ($stmt->execute()) {
            $success = "Profile updated successfully!";
            $secretary['full_name'] = $full_name;
            $secretary['email'] = $email;
            $secretary['phone'] = $phone;
        } else {
            $error = "Failed to update profile.";
        }
        $stmt->close();
    }
}
$mysqli->close();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <title>Update Profile</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.0/font/bootstrap-icons.css">
    <style>
        body { background: #f8fafc; font-family: 'Poppins', sans-serif; }
        .update-profile-card { max-width: 420px; margin: 60px auto; }
    </style>
</head>
<body>
    <div class="container">
        <a href="sec_profile.php" class="btn btn-outline-primary mt-4 mb-3"><i class="bi bi-arrow-left"></i> Back to Profile</a>
        <div class="card update-profile-card shadow">
            <div class="card-header bg-success text-white">
                <h5 class="mb-0"><i class="bi bi-pencil"></i> Update Profile</h5>
            </div>
            <div class="card-body">
                <?php if ($error): ?>
                    <div class="alert alert-danger"><?= htmlspecialchars($error) ?></div>
                <?php endif; ?>
                <?php if ($success): ?>
                    <div class="alert alert-success"><?= htmlspecialchars($success) ?></div>
                <?php endif; ?>
                <form method="POST" autocomplete="off">
                    <div class="mb-3">
                        <label for="full_name" class="form-label">Full Name</label>
                        <input type="text" class="form-control" id="full_name" name="full_name" value="<?= htmlspecialchars($secretary['full_name']) ?>" required>
                    </div>
                    <div class="mb-3">
                        <label for="email" class="form-label">Email</label>
                        <input type="email" class="form-control" id="email" name="email" value="<?= htmlspecialchars($secretary['email']) ?>">
                    </div>
                    <div class="mb-3">
                        <label for="phone" class="form-label">Phone</label>
                        <input type="text" class="form-control" id="phone" name="phone" value="<?= htmlspecialchars($secretary['phone']) ?>">
                    </div>
                    <div class="d-grid">
                        <button type="submit" class="btn btn-success">
                            <i class="bi bi-save"></i> Save Changes
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>
</body>
</html>