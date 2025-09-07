<?php
session_start();
require_once 'db_config.php';

// Verify chairman is logged in
if (!isset($_SESSION['user_id']) || !isset($_SESSION['role']) || $_SESSION['role'] !== 'chairman') {
    header('Location: login.php');
    exit();
}

// Create database connection
$mysqli = new mysqli('localhost', 'root', '', 'ATMS');
if ($mysqli->connect_error) {
    die("Connection failed: " . $mysqli->connect_error);
}

$chairman_id = $_SESSION['user_id'];

// Get chairman details
$stmt = $mysqli->prepare("SELECT * FROM stage_chairmen WHERE chairman_id = ?");
$stmt->bind_param("i", $chairman_id);
$stmt->execute();
$chairman = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$chairman) {
    session_destroy();
    header('Location: login.php');
    exit();
}

// Get assigned stage details and park secretary's coordinates
$stage = null;
if ($chairman['stage_location']) {
    $stmt = $mysqli->prepare("
        SELECT s.*, p.park_name, ps.full_name AS secretary_name, 
               ps.secretary_id, p.boundary_lat, p.boundary_lng, p.boundary_radius
        FROM stages s
        JOIN parks p ON s.park_id = p.park_id
        JOIN park_secretaries ps ON s.created_by = ps.secretary_id
        WHERE s.stage_id = ?
    ");
    $stmt->bind_param("i", $chairman['stage_location']);
    $stmt->execute();
    $stage = $stmt->get_result()->fetch_assoc();
    $stmt->close();
}

// Get assigned drivers for this stage
$assigned_drivers = [];
if ($stage) {
    $mysqli = new mysqli('localhost', 'root', '', 'ATMS');
    if (!$mysqli->connect_error) {
        $driver_stmt = $mysqli->prepare("
            SELECT full_name, phone, is_active
            FROM drivers
            WHERE chairman_id = ? AND is_active = 1
            ORDER BY full_name
        ");
        $driver_stmt->bind_param("i", $chairman_id);
        $driver_stmt->execute();
        $result = $driver_stmt->get_result();
        while ($row = $result->fetch_assoc()) {
            $assigned_drivers[] = $row;
        }
        $driver_stmt->close();
        $mysqli->close();
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>My Stage Location</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.0/font/bootstrap-icons.css">
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css" />
    <style>
        :root {
            --primary: #2c3e50;
            --secondary: #34495e;
            --accent: #3498db;
            --success: #27ae60;
            --warning: #f39c12;
            --danger: #e74c3c;
            --light: #ecf0f1;
            --dark: #2c3e50;
            --gray: #95a5a6;
            --card-shadow: 0 10px 20px rgba(0, 0, 0, 0.05);
            --transition: all 0.3s ease;
        }
        
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }
        
        body {
            font-family: 'Poppins', sans-serif;
            background-color: #f8fafc;
            color: #333;
            overflow-x: hidden;
        }
        
        .header {
            background: linear-gradient(120deg, var(--primary), var(--secondary));
            color: white;
            padding: 25px 0;
            text-align: center;
            margin-bottom: 30px;
            box-shadow: 0 4px 12px rgba(0, 0, 0, 0.1);
        }
        
        .header h1 {
            font-weight: 700;
            margin-bottom: 10px;
        }
        
        .header p {
            font-size: 1.1rem;
            opacity: 0.9;
            max-width: 700px;
            margin: 0 auto;
        }
        
        .container-custom {
            max-width: 1200px;
            margin: 0 auto;
            padding: 0 20px;
        }
        
        .stage-card {
            border-radius: 15px;
            overflow: hidden;
            box-shadow: var(--card-shadow);
            margin-bottom: 30px;
            background: white;
            transition: var(--transition);
        }
        
        .stage-card:hover {
            transform: translateY(-5px);
            box-shadow: 0 15px 30px rgba(0, 0, 0, 0.1);
        }
        
        .stage-header {
            background: white;
            padding: 20px 25px;
            border-bottom: 1px solid rgba(0, 0, 0, 0.05);
        }
        
        .stage-header h3 {
            color: var(--primary);
            font-weight: 700;
            margin: 0;
        }
        
        .stage-body {
            padding: 25px;
        }
        
        .stage-info {
            display: flex;
            flex-wrap: wrap;
            margin-bottom: 25px;
        }
        
        .info-item {
            flex: 1 1 250px;
            margin: 0 15px 15px 0;
            padding: 15px;
            border-radius: 10px;
            background: #f8fafd;
        }
        
        .info-item h6 {
            color: var(--gray);
            font-size: 0.9rem;
            margin-bottom: 5px;
            font-weight: 500;
        }
        
        .info-item p {
            font-weight: 600;
            font-size: 1.1rem;
            color: var(--dark);
            margin: 0;
        }
        
        .map-container {
            height: 500px;
            border-radius: 12px;
            overflow: hidden;
            box-shadow: 0 5px 15px rgba(0, 0, 0, 0.1);
            margin-bottom: 25px;
            background: #e0e7ff;
            position: relative;
        }
        
        #stage-map {
            width: 100%;
            height: 100%;
        }
        
        .map-overlay {
            position: absolute;
            top: 15px;
            left: 15px;
            background: white;
            padding: 15px;
            border-radius: 10px;
            box-shadow: 0 4px 12px rgba(0, 0, 0, 0.1);
            z-index: 100;
            max-width: 300px;
        }
        
        .action-buttons {
            display: flex;
            gap: 15px;
            margin-top: 20px;
            flex-wrap: wrap;
        }
        
        .btn-action {
            flex: 1;
            min-width: 200px;
            padding: 15px;
            border-radius: 12px;
            font-weight: 600;
            display: flex;
            align-items: center;
            justify-content: center;
            transition: var(--transition);
            text-decoration: none;
        }
        
        .btn-action i {
            margin-right: 10px;
            font-size: 1.4rem;
        }
        
        .btn-action:hover {
            transform: translateY(-3px);
        }
        
        .drivers-section {
            margin-top: 40px;
        }
        
        .drivers-section h4 {
            color: var(--primary);
            margin-bottom: 20px;
            padding-bottom: 10px;
            border-bottom: 2px solid var(--accent);
        }
        
        .driver-card {
            border-radius: 12px;
            padding: 20px;
            margin-bottom: 15px;
            background: white;
            box-shadow: var(--card-shadow);
            display: flex;
            align-items: center;
            transition: var(--transition);
        }
        
        .driver-card:hover {
            transform: translateY(-3px);
            box-shadow: 0 8px 20px rgba(0, 0, 0, 0.08);
        }
        
        .driver-avatar {
            width: 60px;
            height: 60px;
            border-radius: 50%;
            background: var(--light);
            display: flex;
            align-items: center;
            justify-content: center;
            font-weight: 700;
            font-size: 1.5rem;
            color: var(--dark);
            margin-right: 20px;
        }
        
        .driver-info {
            flex: 1;
        }
        
        .driver-info h5 {
            font-weight: 700;
            margin-bottom: 5px;
            color: var(--dark);
        }
        
        .driver-contact {
            color: var(--gray);
            font-size: 0.95rem;
        }
        
        .status-badge {
            padding: 6px 15px;
            border-radius: 20px;
            font-weight: 500;
        }
        
        .badge-active {
            background: rgba(39, 174, 96, 0.15);
            color: var(--success);
        }
        
        .footer {
            text-align: center;
            padding: 30px 0;
            margin-top: 50px;
            color: var(--gray);
            font-size: 0.9rem;
            border-top: 1px solid rgba(0, 0, 0, 0.05);
        }
        
        @media (max-width: 768px) {
            .map-container {
                height: 400px;
            }
            
            .info-item {
                flex: 1 1 100%;
            }
            
            .action-buttons {
                flex-direction: column;
            }
            
            .btn-action {
                width: 100%;
            }
        }
    </style>
</head>
<body>
    <div class="header">
        <div class="container-custom">
            <h1>My Stage Location</h1>
            <p>View your assigned taxi park location and manage stage operations</p>
        </div>
    </div>
    
    <div class="container-custom mb-3">
        <a href="chairman_dashboard.php" class="btn btn-outline-primary">
            <i class="bi bi-arrow-left"></i> Back to Chairman Dashboard
        </a>
    </div>
    
    <div class="container-custom">
        <?php if ($stage): ?>
            <div class="stage-card">
                <div class="stage-header">
                    <h3><?= htmlspecialchars($stage['stage_name']) ?></h3>
                </div>
                <div class="stage-body">
                    <div class="stage-info">
                        <div class="info-item">
                            <h6>Park Name</h6>
                            <p><?= htmlspecialchars($stage['park_name']) ?></p>
                        </div>
                        <div class="info-item">
                            <h6>Stage Location</h6>
                            <p><?= htmlspecialchars($stage['location']) ?></p>
                        </div>
                        <div class="info-item">
                            <h6>Stage Capacity</h6>
                            <p><?= htmlspecialchars($stage['capacity'] ?? 'N/A') ?> vehicles</p>
                        </div>
                        <div class="info-item">
                            <h6>Assigned Secretary</h6>
                            <p><?= htmlspecialchars($stage['secretary_name']) ?></p>
                        </div>
                    </div>
                    
                    <div class="map-container">
                        <div id="stage-map"></div>
                        <div class="map-overlay">
                            <h6>Stage Information</h6>
                            <p class="mb-1"><strong><?= htmlspecialchars($stage['stage_name']) ?></strong></p>
                            <p class="mb-1"><?= htmlspecialchars($stage['park_name']) ?></p>
                            <p class="mb-0"><?= htmlspecialchars($stage['location']) ?></p>
                        </div>
                    </div>
                    
                    <p class="mb-4"><?= htmlspecialchars($stage['description'] ?? 'Taxi park serving various routes in the city center') ?></p>
                    
                    <div class="action-buttons">
                        <a href="manage_drivers.php" class="btn-action btn btn-primary">
                            <i class="bi bi-people"></i> Manage Drivers
                        </a>
                        <a href="queue_management.php" class="btn-action btn btn-success">
                            <i class="bi bi-bar-chart"></i> View Reports
                        </a>
                        <a href="#" class="btn-action btn btn-warning">
                            <i class="bi bi-megaphone"></i> Send Announcement
                        </a>
                        <a href="update_stage.php" class="btn-action btn btn-info">
                            <i class="bi bi-pencil-square"></i> Update Stage Info
                        </a>
                    </div>
                </div>
            </div>
            
            <div class="drivers-section">
                <h4>Assigned Drivers</h4>
                <?php if (!empty($assigned_drivers)): ?>
                    <?php foreach ($assigned_drivers as $driver): 
                        $nameParts = explode(' ', $driver['full_name']);
                        $initials = '';
                        foreach ($nameParts as $part) {
                            $initials .= strtoupper(substr($part, 0, 1));
                        }
                    ?>
                    <div class="driver-card">
                        <div class="driver-avatar"><?= $initials ?></div>
                        <div class="driver-info">
                            <h5><?= htmlspecialchars($driver['full_name']) ?></h5>
                            <div class="driver-contact">
                                <i class="bi bi-telephone"></i> <?= htmlspecialchars($driver['phone']) ?>
                            </div>
                        </div>
                        <div class="driver-status">
                            <span class="status-badge badge-active">
                                <?= $driver['is_active'] ? 'Active' : 'Inactive' ?>
                            </span>
                        </div>
                    </div>
                    <?php endforeach; ?>
                <?php else: ?>
                    <div class="alert alert-info">No drivers assigned to this stage.</div>
                <?php endif; ?>
            </div>
        <?php else: ?>
            <div class="alert alert-warning text-center py-5">
                <i class="bi bi-exclamation-triangle display-4 d-block mb-3"></i>
                <h3>No Stage Assigned</h3>
                <p>You haven't been assigned to any stage yet.</p>
                <p>Please contact your park secretary for assignment.</p>
                <a href="#" class="btn btn-primary mt-3">
                    <i class="bi bi-envelope"></i> Contact Secretary
                </a>
            </div>
        <?php endif; ?>
    </div>
    
    <div class="footer">
        <div class="container-custom">
            <p>Taxi Park Management System &copy; <?= date('Y') ?> | All rights reserved</p>
        </div>
    </div>

    <!-- Leaflet JS -->
    <script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js"></script>
    <script>
        document.addEventListener("DOMContentLoaded", function() {
            <?php if ($stage && !empty($stage['boundary_lat']) && !empty($stage['boundary_lng'])): ?>
                const stageLat = <?= floatval($stage['boundary_lat']) ?>;
                const stageLng = <?= floatval($stage['boundary_lng']) ?>;
                const map = L.map('stage-map').setView([stageLat, stageLng], 16);

                L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
                    attribution: '&copy; <a href="https://www.openstreetmap.org/copyright">OpenStreetMap</a> contributors'
                }).addTo(map);

                const marker = L.marker([stageLat, stageLng]).addTo(map);
                marker.bindPopup(`
                    <b><?= htmlspecialchars($stage['stage_name']) ?></b><br>
                    <?= htmlspecialchars($stage['park_name']) ?><br>
                    <?= htmlspecialchars($stage['location']) ?>
                `).openPopup();

                <?php if (!empty($stage['boundary_radius'])): ?>
                    L.circle([stageLat, stageLng], {
                        color: '#3498db',
                        fillColor: '#3498db',
                        fillOpacity: 0.1,
                        radius: <?= (int)$stage['boundary_radius'] ?>
                    }).addTo(map);
                <?php endif; ?>
            <?php else: ?>
                document.getElementById('stage-map').innerHTML = `
                    <div class="d-flex justify-content-center align-items-center h-100">
                        <div class="text-center p-4">
                            <i class="bi bi-map text-danger" style="font-size: 3rem;"></i>
                            <h4 class="mt-3">Stage Location Unavailable</h4>
                            <p>This stage doesn't have location coordinates set.</p>
                        </div>
                    </div>
                `;
            <?php endif; ?>
        });
    </script>
</body>
</html>