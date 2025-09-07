<?php

session_start();
require_once 'db_config.php';

$driver_id = intval($_GET['id'] ?? 0);
if ($driver_id <= 0) {
    echo "Invalid driver ID.";
    exit;
}

$stmt = $mysqli->prepare("SELECT * FROM drivers WHERE driver_id = ?");
$stmt->bind_param("i", $driver_id);
$stmt->execute();
$result = $stmt->get_result();
$driver = $result->fetch_assoc();
$stmt->close();

if (!$driver) {
    echo "Driver not found.";
    exit;
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <title>View Driver</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
</head>
<body>
<div class="container mt-4">
    <h2>Driver Details</h2>
    <table class="table table-bordered">
        <tr><th>Full Name</th><td><?= htmlspecialchars($driver['full_name']) ?></td></tr>
        <tr><th>License Number</th><td><?= htmlspecialchars($driver['license_number']) ?></td></tr>
        <tr><th>Email</th><td><?= htmlspecialchars($driver['email']) ?></td></tr>
        <tr><th>Phone</th><td><?= htmlspecialchars($driver['phone']) ?></td></tr>
        <tr><th>Status</th><td><?= $driver['is_active'] ? 'Active' : 'Inactive' ?></td></tr>
    </table>
    <a href="manage_drivers.php" class="btn btn-secondary">Back</a>
</div>
</body>
</html>