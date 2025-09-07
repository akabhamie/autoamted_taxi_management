<?php
session_start();
require_once 'db_config.php';

// Only allow logged-in chairman
if (!isset($_SESSION['user_id']) || !isset($_SESSION['role']) || $_SESSION['role'] !== 'chairman') {
    header('Location: login.php');
    exit();
}

$chairman_id = $_SESSION['user_id'];
$mysqli = new mysqli('localhost', 'root', '', 'ATMS');
if ($mysqli->connect_error) {
    die("Connection failed: " . $mysqli->connect_error);
}

$stmt = $mysqli->prepare("
    SELECT c.*, s.stage_name, p.park_name
    FROM stage_chairmen c
    JOIN stages s ON c.stage_location = s.stage_id
    JOIN parks p ON s.park_id = p.park_id
    WHERE c.chairman_id = ?
");
$stmt->bind_param("i", $chairman_id);
$stmt->execute();
$chairman = $stmt->get_result()->fetch_assoc();
$stmt->close();
$mysqli->close();

if (!$chairman) {
    echo "Profile not found.";
    exit();
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>My Profile</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
</head>
<body>
<div class="container mt-5">
    <div class="card mx-auto" style="max-width: 500px;">
        <div class="card-header bg-primary text-white">
            <h4 class="mb-0">My Profile</h4>
        </div>
        <div class="card-body">
            <div class="text-center mb-3">
                <?php if ($chairman['photo']): ?>
                    <img src="<?= htmlspecialchars($chairman['photo']) ?>" class="rounded-circle" width="100" height="100" alt="Profile">
                <?php else: ?>
                    <img src="https://ui-avatars.com/api/?name=<?= urlencode($chairman['full_name']) ?>&background=3498db&color=fff" class="rounded-circle" width="100" height="100" alt="Profile">
                <?php endif; ?>
            </div>
            <p><strong>Name:</strong> <?= htmlspecialchars($chairman['full_name']) ?></p>
            <p><strong>Badge Number:</strong> <?= htmlspecialchars($chairman['badge_number']) ?></p>
            <p><strong>Email:</strong> <?= htmlspecialchars($chairman['email']) ?></p>
            <p><strong>Phone:</strong> <?= htmlspecialchars($chairman['phone']) ?></p>
            <p><strong>Stage:</strong> <?= htmlspecialchars($chairman['stage_name']) ?></p>
            <p><strong>Park:</strong> <?= htmlspecialchars($chairman['park_name']) ?></p>
        </div>
    </div>
    <div class="text-center mt-3">
        <a href="chairman_dashboard.php" class="btn btn-secondary">
            <i class="bi bi-arrow-left"></i> Return to Dashboard
        </a>
    </div>
</div>
</body>
</html>