<?php
session_start();
require_once 'db_config.php';

// Verify secretary is logged in
if (!isset($_SESSION['user_id']) || !isset($_SESSION['role']) || $_SESSION['role'] !== 'secretary') {
    header('Location: login.php');
    exit();
}

// Database connection

// Get secretary details
$secretary_id = $_SESSION['user_id'];
$stmt = $mysqli->prepare("SELECT * FROM park_secretaries WHERE secretary_id = ?");
$stmt->bind_param("i", $secretary_id);
$stmt->execute();
$secretary = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$secretary) {
    session_destroy();
    header('Location: login.php');
    exit();
}

// Get current assignment
$stmt = $mysqli->prepare("
    SELECT sa.*, p.park_name, p.location, p.capacity, p.description, 
           p.boundary_lat, p.boundary_lng, p.boundary_radius,
           po.full_name AS assigned_by_name
    FROM secretary_assignments sa
    JOIN parks p ON sa.park_id = p.park_id
    JOIN park_officials po ON sa.assigned_by = po.official_id
    WHERE sa.secretary_id = ? AND sa.status = 'active'
");
$stmt->bind_param("i", $secretary_id);
$stmt->execute();
$assignment = $stmt->get_result()->fetch_assoc();
$stmt->close();

// Get park statistics
$total_chairmen = 0;
$active_stages = 0;
$total_drivers = 0;
$total_vehicles = 0;

if ($assignment) {
    $park_id = $assignment['park_id'];
    
    // Get total chairmen
    $stmt = $mysqli->prepare("
        SELECT COUNT(*) AS total 
        FROM stage_chairmen sc
        JOIN stages s ON sc.stage_location = s.stage_id
        WHERE s.park_id = ?
    ");
    $stmt->bind_param("i", $park_id);
    $stmt->execute();
    $result = $stmt->get_result()->fetch_assoc();
    $total_chairmen = $result['total'] ?? 0;
    $stmt->close();
    
    // Get active stages
    $stmt = $mysqli->prepare("SELECT COUNT(*) AS total FROM stages WHERE park_id = ? AND is_active = 1");
    $stmt->bind_param("i", $park_id);
    $stmt->execute();
    $result = $stmt->get_result()->fetch_assoc();
    $active_stages = $result['total'] ?? 0;
    $stmt->close();
    
    // Get total drivers
    $stmt = $mysqli->prepare("SELECT COUNT(*) AS total FROM drivers WHERE park_id = ?");
    $stmt->bind_param("i", $park_id);
    $stmt->execute();
    $result = $stmt->get_result()->fetch_assoc();
    $total_drivers = $result['total'] ?? 0;
    $stmt->close();
    
    // Get total vehicles
    $stmt = $mysqli->prepare("
        SELECT COUNT(*) AS total
        FROM vehicles v
        JOIN drivers d ON v.driver_id = d.driver_id
        JOIN stage_chairmen sc ON d.chairman_id = sc.chairman_id
        JOIN stages s ON sc.stage_location = s.stage_id
        WHERE s.park_id = ?
    ");
    $stmt->bind_param("i", $park_id);
    $stmt->execute();
    $result = $stmt->get_result()->fetch_assoc();
    $total_vehicles = $result['total'] ?? 0;
    $stmt->close();
}

$mysqli->close();
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>My Park | Park Secretary Dashboard</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.0/font/bootstrap-icons.css">
    <link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css">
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
        
        body {
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
            background-color: #f8f9fa;
            color: #333;
            background: linear-gradient(rgba(255,255,255,0.9), rgba(255,255,255,0.9)), url('https://images.unsplash.com/photo-1503376780353-7e6692767b70?ixlib=rb-4.0.3&auto=format&fit=crop&w=1950&q=80');
            background-size: cover;
            background-position: center;
            background-attachment: fixed;
        }
        
        .dashboard-header {
            background: linear-gradient(135deg, var(--primary) 0%, #1a2530 100%);
            color: white;
            padding: 25px 0;
            margin-bottom: 30px;
            box-shadow: 0 4px 12px rgba(0,0,0,0.1);
        }
        
        .park-card {
            border: none;
            border-radius: 15px;
            box-shadow: var(--card-shadow);
            overflow: hidden;
            background: white;
            margin-bottom: 30px;
            transition: var(--transition);
        }
        
        .park-card:hover {
            transform: translateY(-5px);
            box-shadow: 0 15px 30px rgba(0, 0, 0, 0.1);
        }
        
        .park-header {
            background: linear-gradient(135deg, var(--accent) 0%, #2980b9 100%);
            color: white;
            padding: 20px;
        }
        
        .park-stats {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(150px, 1fr));
            gap: 15px;
            margin: 20px 0;
        }
        
        .stat-card {
            background: white;
            border-radius: 12px;
            padding: 20px;
            text-align: center;
            box-shadow: var(--card-shadow);
            transition: var(--transition);
        }
        
        .stat-card:hover {
            transform: translateY(-3px);
        }
        
        .stat-value {
            font-size: 1.8rem;
            font-weight: 700;
            color: var(--primary);
            margin-bottom: 5px;
        }
        
        .stat-label {
            font-size: 0.9rem;
            color: var(--gray);
        }
        
        .map-container {
            height: 400px;
            border-radius: 12px;
            overflow: hidden;
            box-shadow: 0 5px 15px rgba(0,0,0,0.1);
            margin-top: 20px;
            border: 1px solid rgba(0,0,0,0.1);
            background: #e0e7ff;
        }
        
        .location-controls {
            background: white;
            border-radius: 10px;
            padding: 20px;
            box-shadow: var(--card-shadow);
            margin-bottom: 20px;
        }
        
        .btn-gps {
            background: linear-gradient(135deg, var(--success) 0%, #219653 100%);
            color: white;
            border: none;
            padding: 12px 20px;
            border-radius: 8px;
            font-weight: 500;
            transition: var(--transition);
            display: flex;
            align-items: center;
            justify-content: center;
        }
        
        .btn-gps:hover {
            transform: translateY(-3px);
            box-shadow: 0 5px 15px rgba(33, 150, 83, 0.3);
        }
        
        .info-item {
            display: flex;
            padding: 15px 0;
            border-bottom: 1px solid rgba(0, 0, 0, 0.05);
        }
        
        .info-item:last-child {
            border-bottom: none;
        }
        
        .info-label {
            flex: 0 0 40%;
            font-weight: 500;
            color: var(--dark);
        }
        
        .info-value {
            flex: 1;
            color: var(--gray);
        }
        
        .gps-status {
            padding: 15px;
            border-radius: 8px;
            margin-top: 15px;
            display: none;
        }
        
        .gps-active {
            background: rgba(39, 174, 96, 0.15);
            border: 1px solid rgba(39, 174, 96, 0.3);
            color: var(--success);
        }
        
        .gps-error {
            background: rgba(231, 76, 60, 0.15);
            border: 1px solid rgba(231, 76, 60, 0.3);
            color: var(--danger);
        }
        
        .location-badge {
            position: absolute;
            top: 15px;
            right: 15px;
            z-index: 1000;
            font-size: 0.8rem;
            padding: 5px 12px;
            border-radius: 20px;
        }
        
        .footer {
            background: var(--primary);
            color: white;
            text-align: center;
            padding: 20px;
            margin-top: 40px;
            border-radius: 12px 12px 0 0;
        }
        
        .park-details {
            background: white;
            border-radius: 12px;
            padding: 25px;
            box-shadow: var(--card-shadow);
            margin-bottom: 25px;
        }
        
        .distance-info {
            background: linear-gradient(135deg, #9b59b6 0%, #8e44ad 100%);
            color: white;
            border-radius: 12px;
            padding: 20px;
            margin-top: 20px;
            display: none;
        }
        
        .distance-value {
            font-size: 2.5rem;
            font-weight: 700;
            margin: 10px 0;
        }
    </style>
</head>
<body>
    <!-- Dashboard Header -->
    <header class="dashboard-header">
        <div class="container">
            <div class="d-flex justify-content-between align-items-center">
                <div>
                    <h1><i class="bi bi-geo-alt"></i> My Park Location</h1>
                    <p class="lead mb-0">View your assigned park and track your location</p>
                </div>
                <div class="d-flex align-items-center">
                    <div class="me-3">
                        <span class="badge bg-light text-dark p-2">
                            <i class="bi bi-person-circle me-1"></i> <?= htmlspecialchars($secretary['full_name'] ?? 'Secretary') ?>
                        </span>
                    </div>
                    <div>
                        <a href="park_secretary.php" class="btn btn-light">
                            <i class="bi bi-arrow-left"></i> Back to Dashboard
                        </a>
                    </div>
                </div>
            </div>
        </div>
    </header>

    <div class="container pb-5">
        <?php if ($assignment): ?>
            <div class="row">
                <div class="col-lg-8">
                    <div class="park-card">
                        <div class="park-header">
                            <div class="d-flex justify-content-between align-items-center">
                                <div>
                                    <h2><i class="bi bi-tree"></i> <?= htmlspecialchars($assignment['park_name']) ?></h2>
                                    <p class="mb-0">
                                        <i class="bi bi-geo-alt"></i> <?= htmlspecialchars($assignment['location']) ?>
                                    </p>
                                </div>
                                <span class="badge bg-success p-2">
                                    <i class="bi bi-check-circle"></i> Active Assignment
                                </span>
                            </div>
                        </div>
                        
                        <div class="p-4">
                            <div class="park-stats">
                                <div class="stat-card">
                                    <div class="stat-value"><?= $active_stages ?></div>
                                    <div class="stat-label">Active Stages</div>
                                </div>
                                <div class="stat-card">
                                    <div class="stat-value"><?= $total_chairmen ?></div>
                                    <div class="stat-label">Stage Chairmen</div>
                                </div>
                                <div class="stat-card">
                                    <div class="stat-value"><?= $total_vehicles ?></div>
                                    <div class="stat-label">Vehicles</div>
                                </div>
                                <div class="stat-card">
                                    <div class="stat-value"><?= $total_drivers ?></div>
                                    <div class="stat-label">Drivers</div>
                                </div>
                            </div>
                            
                            <p class="mb-4"><?= htmlspecialchars($assignment['description'] ?? 'No description available.') ?></p>
                            
                            <div class="location-controls">
                                <h4><i class="bi bi-geo-fill"></i> Location Tracking</h4>
                                <p>Track your location in relation to the park</p>
                                
                                <button id="getLocationBtn" class="btn-gps w-100">
                                    <i class="bi bi-geo-alt me-2"></i> Enable GPS Tracking
                                </button>
                                
                                <div id="gpsStatus" class="gps-status">
                                    <i class="bi bi-info-circle me-2"></i> <span id="statusText">Initializing GPS...</span>
                                </div>
                                
                                <div class="distance-info" id="distanceInfo">
                                    <h5><i class="bi bi-signpost-split"></i> Distance to Park</h5>
                                    <div class="distance-value" id="distanceValue">0 km</div>
                                    <p id="distanceDescription">Calculating distance...</p>
                                </div>
                            </div>
                            
                            <div class="map-container" id="map">
                                <div class="d-flex justify-content-center align-items-center h-100">
                                    <div class="text-center">
                                        <i class="bi bi-map text-primary" style="font-size: 3rem;"></i>
                                        <p class="mt-3">Loading map...</p>
                                        <div class="spinner-border text-primary" role="status">
                                            <span class="visually-hidden">Loading...</span>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
                
                <div class="col-lg-4">
                    <div class="park-details">
                        <h3 class="mb-4"><i class="bi bi-info-circle"></i> Park Details</h3>
                        
                        <div class="info-item">
                            <div class="info-label">Park Name:</div>
                            <div class="info-value"><?= htmlspecialchars($assignment['park_name']) ?></div>
                        </div>
                        
                        <div class="info-item">
                            <div class="info-label">Location:</div>
                            <div class="info-value"><?= htmlspecialchars($assignment['location']) ?></div>
                        </div>
                        
                        <div class="info-item">
                            <div class="info-label">Coordinates:</div>
                            <div class="info-value">
                                <?= htmlspecialchars($assignment['boundary_lat'] ?? 'N/A') ?>, 
                                <?= htmlspecialchars($assignment['boundary_lng'] ?? 'N/A') ?>
                            </div>
                        </div>
                        
                        <div class="info-item">
                            <div class="info-label">Capacity:</div>
                            <div class="info-value"><?= htmlspecialchars($assignment['capacity'] ?? 'N/A') ?> vehicles</div>
                        </div>
                        
                        <div class="info-item">
                            <div class="info-label">Assigned By:</div>
                            <div class="info-value"><?= htmlspecialchars($assignment['assigned_by_name']) ?></div>
                        </div>
                        
                        <div class="info-item">
                            <div class="info-label">Assignment Date:</div>
                            <div class="info-value">
                                <?= date('M j, Y', strtotime($assignment['assigned_at'])) ?>
                            </div>
                        </div>
                        
                        <div class="info-item">
                            <div class="info-label">Status:</div>
                            <div class="info-value">
                                <span class="badge bg-success">Active</span>
                            </div>
                        </div>
                        
                        <hr class="my-4">
                        
                        <h5 class="mb-3"><i class="bi bi-clock-history"></i> Recent Activities</h5>
                        <ul class="list-group">
                            <li class="list-group-item">
                                <small>Today, 10:30 AM</small>
                                <div>Updated stage assignments</div>
                            </li>
                            <li class="list-group-item">
                                <small>Yesterday, 3:45 PM</small>
                                <div>Added new vehicle registrations</div>
                            </li>
                            <li class="list-group-item">
                                <small>April 12, 10:15 AM</small>
                                <div>Assigned new chairman to Main Stage</div>
                            </li>
                        </ul>
                    </div>
                    
                    <div class="park-card">
                        <div class="park-header">
                            <h4><i class="bi bi-person-badge"></i> Your Information</h4>
                        </div>
                        <div class="p-4">
                            <div class="d-flex align-items-center mb-3">
                                <div class="bg-primary text-white rounded-circle p-3 me-3">
                                    <i class="bi bi-person" style="font-size: 1.5rem;"></i>
                                </div>
                                <div>
                                    <h5 class="mb-0"><?= htmlspecialchars($secretary['full_name']) ?></h5>
                                    <p class="mb-0 text-muted">Park Secretary</p>
                                </div>
                            </div>
                            
                            <div class="mb-3">
                                <div><i class="bi bi-envelope me-2"></i> <?= htmlspecialchars($secretary['email'] ?? 'N/A') ?></div>
                                <div><i class="bi bi-telephone me-2"></i> <?= htmlspecialchars($secretary['phone'] ?? 'N/A') ?></div>
                                <div><i class="bi bi-shield-check me-2"></i> <?= htmlspecialchars($secretary['badge_number']) ?></div>
                            </div>
                            
                            <div class="d-grid">
                                <a href="updatesec_profile.php" class="btn btn-outline-primary">
                                    <i class="bi bi-pencil-square me-1"></i> Edit Profile
                                </a>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        <?php else: ?>
            <div class="alert alert-warning text-center py-5">
                <i class="bi bi-exclamation-triangle display-4 mb-3"></i>
                <h3>No Park Assigned</h3>
                <p class="mb-4">You haven't been assigned to any park yet.</p>
                <p>Please contact your park official for assignment.</p>
                <button class="btn btn-primary mt-2">
                    <i class="bi bi-envelope"></i> Contact Official
                </button>
            </div>
        <?php endif; ?>
        
        <div class="footer">
            <p class="mb-0">© 2023 Park Secretary Dashboard | GPS Location Tracking System v1.0</p>
        </div>
    </div>

    <!-- Leaflet JS -->
    <script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js"></script>
    
    <script>
        // Initialize the map
        function initMap() {
            // Check if we have park coordinates
            <?php if ($assignment && isset($assignment['boundary_lat']) && isset($assignment['boundary_lng']) && $assignment['boundary_lat'] && $assignment['boundary_lng']): ?>
                const parkLat = <?= $assignment['boundary_lat'] ?>;
                const parkLng = <?= $assignment['boundary_lng'] ?>;
                
                const map = L.map('map').setView([parkLat, parkLng], 14);
                
                // Add tile layer
                L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
                    attribution: '&copy; <a href="https://www.openstreetmap.org/copyright">OpenStreetMap</a> contributors'
                }).addTo(map);
                
                // Add park marker
                const parkMarker = L.marker([parkLat, parkLng]).addTo(map);
                parkMarker.bindPopup(`
                    <b><?= htmlspecialchars($assignment['park_name']) ?></b><br>
                    <?= htmlspecialchars($assignment['location']) ?>
                `).openPopup();

                // Draw park boundary if radius is set
                <?php if (!empty($assignment['boundary_radius'])): ?>
                    L.circle([parkLat, parkLng], {
                        color: '#27ae60',
                        fillColor: '#27ae60',
                        fillOpacity: 0.1,
                        radius: <?= (int)$assignment['boundary_radius'] ?>
                    }).addTo(map);
                <?php endif; ?>

                // Store map reference
                window.parkMap = map;
                window.parkMarker = parkMarker;
                
                // Add user marker (initially hidden)
                window.userMarker = L.marker([0, 0], {
                    icon: L.divIcon({
                        className: 'user-marker',
                        html: '<div class="user-location-marker"><i class="bi bi-geo-alt-fill"></i></div>',
                        iconSize: [30, 30],
                        iconAnchor: [15, 30]
                    })
                }).addTo(map);
                window.userMarker.setOpacity(0);
                
                // Add distance line (initially hidden)
                window.distanceLine = L.polyline([], {color: '#3498db', weight: 3}).addTo(map);
                window.distanceLine.setStyle({opacity: 0});
                
            <?php else: ?>
                // Show error if no park coordinates
                document.getElementById('map').innerHTML = `
                    <div class="d-flex justify-content-center align-items-center h-100">
                        <div class="text-center p-4">
                            <i class="bi bi-map text-danger" style="font-size: 3rem;"></i>
                            <h4 class="mt-3">Park Location Unavailable</h4>
                            <p>This park doesn't have location coordinates set.</p>
                        </div>
                    </div>
                `;
            <?php endif; ?>
        }
        
        // Initialize map when page loads
        document.addEventListener('DOMContentLoaded', initMap);
        
        // Get user location
        document.getElementById('getLocationBtn').addEventListener('click', function() {
            const statusElement = document.getElementById('gpsStatus');
            const statusText = document.getElementById('statusText');
            
            // Show status
            statusElement.style.display = 'block';
            statusElement.className = 'gps-status';
            statusText.innerHTML = 'Accessing GPS...';
            
            if (navigator.geolocation) {
                navigator.geolocation.getCurrentPosition(
                    function(position) {
                        // Success
                        statusElement.className = 'gps-status gps-active';
                        statusText.innerHTML = 'GPS Active - Location Acquired';
                        
                        // Get coordinates
                        const userLat = position.coords.latitude;
                        const userLng = position.coords.longitude;
                        
                        // Update UI
                        updateUserLocation(userLat, userLng);
                    },
                    function(error) {
                        // Error
                        statusElement.className = 'gps-status gps-error';
                        
                        switch(error.code) {
                            case error.PERMISSION_DENIED:
                                statusText.innerHTML = 'Permission denied. Please enable location services.';
                                break;
                            case error.POSITION_UNAVAILABLE:
                                statusText.innerHTML = 'Location information is unavailable.';
                                break;
                            case error.TIMEOUT:
                                statusText.innerHTML = 'The request to get location timed out.';
                                break;
                            default:
                                statusText.innerHTML = 'An unknown error occurred.';
                        }
                    }
                );
            } else {
                // Browser doesn't support Geolocation
                statusElement.className = 'gps-status gps-error';
                statusText.innerHTML = 'Geolocation is not supported by your browser.';
            }
        });
        
        // Update map with user location
        function updateUserLocation(lat, lng) {
            // Check if we have a map
            if (!window.parkMap) return;
            
            // Update user marker
            window.userMarker.setLatLng([lat, lng]);
            window.userMarker.setOpacity(1);
            window.userMarker.bindPopup(`
                <b>Your Location</b><br>
                Latitude: ${lat.toFixed(6)}<br>
                Longitude: ${lng.toFixed(6)}
            `);
            
            // Get park location
            const parkLat = window.parkMarker.getLatLng().lat;
            const parkLng = window.parkMarker.getLatLng().lng;
            
            // Calculate distance
            const distance = calculateDistance(lat, lng, parkLat, parkLng);
            
            // Update distance info
            document.getElementById('distanceInfo').style.display = 'block';
            document.getElementById('distanceValue').textContent = distance.toFixed(2) + ' km';
            
            let description = '';
            if (distance < 0.5) {
                description = 'You are at the park!';
            } else if (distance < 5) {
                description = 'You are very close to the park.';
            } else if (distance < 20) {
                description = 'You are in the vicinity of the park.';
            } else {
                description = 'You are far from the park.';
            }
            document.getElementById('distanceDescription').textContent = description;
            
            // Draw line between user and park
            window.distanceLine.setLatLngs([[lat, lng], [parkLat, parkLng]]);
            window.distanceLine.setStyle({opacity: 1});
            
            // Adjust map view to show both points
            const bounds = L.latLngBounds([[lat, lng], [parkLat, parkLng]]);
            window.parkMap.fitBounds(bounds, {padding: [50, 50]});
        }
        
        // Calculate distance between two points in km
        function calculateDistance(lat1, lon1, lat2, lon2) {
            const R = 6371; // Earth radius in km
            const dLat = deg2rad(lat2 - lat1);
            const dLon = deg2rad(lon2 - lon1);
            
            const a = 
                Math.sin(dLat/2) * Math.sin(dLat/2) +
                Math.cos(deg2rad(lat1)) * Math.cos(deg2rad(lat2)) * 
                Math.sin(dLon/2) * Math.sin(dLon/2);
            
            const c = 2 * Math.atan2(Math.sqrt(a), Math.sqrt(1-a)); 
            return R * c; // Distance in km
        }
        
        function deg2rad(deg) {
            return deg * (Math.PI/180);
        }
    </script>
</body>
</html>