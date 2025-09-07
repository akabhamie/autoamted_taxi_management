<?php
session_start();
require_once 'db_config.php';

if (!isset($_SESSION['user_id'])) {
    header('Location: login.php');
    exit();
}

$secretary_id = $_SESSION['user_id'];
$stmt = $mysqli->prepare("SELECT * FROM park_secretaries WHERE secretary_id = ?");
$stmt->bind_param("i", $secretary_id);
$stmt->execute();
$secretary = $stmt->get_result()->fetch_assoc();
$stmt->close();
$mysqli->close();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <title>My Profile</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.0/font/bootstrap-icons.css">
    <style>
        body { background: #f8fafc; font-family: 'Poppins', sans-serif; }
        .profile-card { max-width: 500px; margin: 40px auto; }
        .profile-img { width: 110px; height: 110px; border-radius: 50%; object-fit: cover; border: 3px solid #3498db; }
    </style>
</head>
<body>
    <div class="container">
        <a href="park_secretary.php" class="btn btn-outline-primary mt-4 mb-3"><i class="bi bi-arrow-left"></i> Back to Dashboard</a>
        <div class="card profile-card shadow">
            <div class="card-header bg-primary text-white">
                <h4 class="mb-0"><i class="bi bi-person"></i> My Profile</h4>
            </div>
            <div class="card-body text-center">
                <?php if ($secretary['photo']): ?>
                    <img src="<?= htmlspecialchars($secretary['photo']) ?>" class="profile-img mb-3" alt="Profile">
                <?php else: ?>
                    <div class="profile-img bg-secondary text-white d-flex align-items-center justify-content-center mb-3" style="font-size:2.5rem;">
                        <?= strtoupper(substr($secretary['full_name'], 0, 1)) ?>
                    </div>
                <?php endif; ?>
                <h5><?= htmlspecialchars($secretary['full_name']) ?></h5>
                <p class="text-muted mb-1">Park Secretary</p>
                <div class="mb-2"><span class="badge bg-info">ID: <?= htmlspecialchars($secretary['badge_number']) ?></span></div>
                <div class="mb-2"><i class="bi bi-envelope"></i> <?= htmlspecialchars($secretary['email'] ?? 'Not provided') ?></div>
                <div class="mb-2"><i class="bi bi-telephone"></i> <?= htmlspecialchars($secretary['phone'] ?? 'Not provided') ?></div>
                <a href="updatesec_profile.php" class="btn btn-outline-success mt-2"><i class="bi bi-pencil"></i> Update Profile</a>
            </div>
        </div>
    </div>
</body>
</html>