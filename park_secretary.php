<?php
session_start();
require_once 'db_config.php';

// Verify secretary is logged in
if (!isset($_SESSION['user_id'])) {
    header('Location: login.php');
    exit();
}

// // Create database connection
// $mysqli = new mysqli(DB_HOST, DB_USER, DB_PASSWORD, DB_NAME);
// if ($mysqli->connect_error) {
//     die("Connection failed: " . $mysqli->connect_error);
// }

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

// Get recent activities for this secretary
$stmt = $mysqli->prepare("
    SELECT * FROM system_logs 
    WHERE (user_type = 'secretary' AND user_id = ?)
    OR (user_type = 'official' AND description LIKE ?)
    ORDER BY log_date DESC LIMIT 5
");
$search_term = "%Secretary ID: $secretary_id%";
$stmt->bind_param("is", $secretary_id, $search_term);
$stmt->execute();
$activities = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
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

// Close connection
$mysqli->close();
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Park Secretary Dashboard</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.0/font/bootstrap-icons.css">
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700&display=swap" rel="stylesheet">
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
        
        /* Layout */
        .app-container {
            display: flex;
            min-height: 100vh;
        }
        
        /* Sidebar */
        .sidebar {
            width: 260px;
            background: linear-gradient(180deg, var(--primary) 0%, #1a2530 100%);
            color: white;
            position: fixed;
            height: 100vh;
            z-index: 1000;
            transition: var(--transition);
            box-shadow: 4px 0 15px rgba(0, 0, 0, 0.1);
        }
        
        .sidebar-header {
            padding: 20px 15px;
            border-bottom: 1px solid rgba(255, 255, 255, 0.1);
            display: flex;
            align-items: center;
        }
        
        .sidebar-header h3 {
            font-weight: 600;
            font-size: 1.2rem;
            margin: 0;
            color: white;
        }
        
        .sidebar-header i {
            margin-right: 10px;
            font-size: 1.4rem;
        }
        
        .user-profile {
            text-align: center;
            padding: 25px 15px;
            border-bottom: 1px solid rgba(255, 255, 255, 0.1);
        }
        
        .profile-img {
            width: 90px;
            height: 90px;
            border-radius: 50%;
            object-fit: cover;
            border: 3px solid rgba(255, 255, 255, 0.2);
            margin: 0 auto 15px;
            box-shadow: 0 5px 15px rgba(0, 0, 0, 0.2);
        }
        
        .user-profile h5 {
            font-weight: 600;
            margin-bottom: 5px;
            color: white;
        }
        
        .user-profile p {
            color: rgba(255, 255, 255, 0.7);
            font-size: 0.85rem;
            margin-bottom: 10px;
        }
        
        .badge-role {
            background: rgba(255, 255, 255, 0.15);
            color: white;
            font-weight: 500;
            padding: 5px 12px;
            border-radius: 20px;
            font-size: 0.8rem;
        }
        
        .nav-link {
            color: rgba(255, 255, 255, 0.8);
            margin-bottom: 5px;
            border-radius: 8px;
            padding: 12px 15px;
            transition: var(--transition);
            display: flex;
            align-items: center;
            font-weight: 500;
        }
        
        .nav-link i {
            font-size: 1.1rem;
            margin-right: 10px;
            width: 24px;
            text-align: center;
        }
        
        .nav-link:hover, .nav-link.active {
            background: rgba(255, 255, 255, 0.15);
            color: white;
            transform: translateX(5px);
        }
        
        /* Main Content */
        .main-content {
            flex: 1;
            margin-left: 260px;
            transition: var(--transition);
            padding: 20px;
        }
        
        /* Top Navigation */
        .top-nav {
            background: white;
            border-radius: 12px;
            padding: 15px 20px;
            margin-bottom: 20px;
            display: flex;
            justify-content: space-between;
            align-items: center;
            box-shadow: var(--card-shadow);
        }
        
        .page-title h1 {
            font-size: 1.8rem;
            font-weight: 700;
            color: var(--dark);
            margin: 0;
        }
        
        .page-title p {
            color: var(--gray);
            font-size: 0.9rem;
            margin-bottom: 0;
        }
        
        .nav-buttons .btn {
            margin-left: 10px;
            border-radius: 8px;
            font-weight: 500;
            padding: 8px 16px;
        }
        
        /* Cards */
        .card {
            border: none;
            border-radius: 12px;
            box-shadow: var(--card-shadow);
            transition: var(--transition);
            margin-bottom: 24px;
            overflow: hidden;
            background: white;
        }
        
        .card:hover {
            transform: translateY(-5px);
            box-shadow: 0 15px 30px rgba(0, 0, 0, 0.1);
        }
        
        .card-header {
            background: white;
            border-bottom: 1px solid rgba(0, 0, 0, 0.05);
            padding: 16px 20px;
            font-weight: 600;
            color: var(--dark);
            display: flex;
            align-items: center;
            justify-content: space-between;
        }
        
        .card-header h5 {
            font-weight: 600;
            margin: 0;
            font-size: 1.1rem;
        }
        
        .card-body {
            padding: 20px;
        }
        
        /* Park Card */
        .park-card {
            border-left: 4px solid var(--success);
        }
        
        .park-info h3 {
            font-weight: 700;
            color: var(--dark);
            margin-bottom: 10px;
        }
        
        .park-meta {
            display: flex;
            margin: 15px 0;
        }
        
        .park-meta-item {
            flex: 1;
            padding: 10px;
            border-right: 1px solid rgba(0, 0, 0, 0.05);
        }
        
        .park-meta-item:last-child {
            border-right: none;
        }
        
        .park-meta-item small {
            display: block;
            color: var(--gray);
            font-size: 0.85rem;
            margin-bottom: 5px;
        }
        
        .park-meta-item div {
            font-weight: 600;
            font-size: 1.1rem;
            color: var(--dark);
        }
        
        .map-thumbnail {
            height: 200px;
            border-radius: 10px;
            overflow: hidden;
            background-color: #e0e7ff;
            display: flex;
            align-items: center;
            justify-content: center;
            flex-direction: column;
        }
        
        .map-thumbnail i {
            font-size: 3rem;
            color: var(--accent);
            margin-bottom: 10px;
        }
        
        .map-thumbnail span {
            color: var(--gray);
        }
        
        /* Activity */
        .activity-item {
            display: flex;
            padding: 12px 0;
            border-bottom: 1px solid rgba(0, 0, 0, 0.05);
        }
        
        .activity-icon {
            width: 40px;
            height: 40px;
            border-radius: 50%;
            background: rgba(52, 152, 219, 0.1);
            display: flex;
            align-items: center;
            justify-content: center;
            margin-right: 15px;
            color: var(--accent);
            font-size: 1.1rem;
        }
        
        .activity-content {
            flex: 1;
        }
        
        .activity-content h6 {
            font-weight: 600;
            margin-bottom: 5px;
            color: var(--dark);
        }
        
        .activity-content p {
            font-size: 0.9rem;
            color: var(--gray);
            margin-bottom: 5px;
        }
        
        .activity-time {
            font-size: 0.8rem;
            color: var(--gray);
        }
        
        /* Quick Actions */
        .action-card .btn {
            margin-bottom: 12px;
            padding: 12px;
            text-align: left;
            border-radius: 8px;
            font-weight: 500;
            display: flex;
            align-items: center;
            transition: var(--transition);
        }
        
        .action-card .btn i {
            font-size: 1.3rem;
            margin-right: 10px;
            width: 24px;
        }
        
        /* Info Card */
        .info-item {
            display: flex;
            margin-bottom: 15px;
            padding-bottom: 15px;
            border-bottom: 1px solid rgba(0, 0, 0, 0.05);
        }
        
        .info-item:last-child {
            margin-bottom: 0;
            padding-bottom: 0;
            border-bottom: none;
        }
        
        .info-icon {
            width: 36px;
            height: 36px;
            border-radius: 10px;
            background: rgba(52, 152, 219, 0.1);
            display: flex;
            align-items: center;
            justify-content: center;
            margin-right: 15px;
            color: var(--accent);
            font-size: 1rem;
        }
        
        .info-content small {
            display: block;
            color: var(--gray);
            font-size: 0.85rem;
            margin-bottom: 2px;
        }
        
        .info-content div {
            font-weight: 500;
            color: var(--dark);
        }
        
        /* Stats */
        .stats-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 20px;
            margin-bottom: 25px;
        }
        
        .stat-card {
            background: white;
            border-radius: 12px;
            padding: 20px;
            box-shadow: var(--card-shadow);
            display: flex;
            align-items: center;
        }
        
        .stat-icon {
            width: 60px;
            height: 60px;
            border-radius: 12px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 1.8rem;
            margin-right: 15px;
        }
        
        .stat-content h3 {
            font-weight: 700;
            margin: 0;
            color: var(--dark);
            line-height: 1.2;
        }
        
        .stat-content p {
            margin: 0;
            color: var(--gray);
            font-size: 0.9rem;
        }
        
        .icon-chairmen {
            background: rgba(231, 76, 60, 0.1);
            color: var(--danger);
        }
        
        .icon-stages {
            background: rgba(155, 89, 182, 0.1);
            color: #9b59b6;
        }
        
        .icon-drivers {
            background: rgba(46, 204, 113, 0.1);
            color: #2ecc71;
        }
        
        .icon-vehicles {
            background: rgba(241, 196, 15, 0.1);
            color: #f1c40f;
        }
        
        /* Footer */
        .footer {
            text-align: center;
            padding: 20px;
            color: var(--gray);
            font-size: 0.9rem;
            border-top: 1px solid rgba(0, 0, 0, 0.05);
            margin-top: 20px;
        }
        
        /* Responsive */
        @media (max-width: 992px) {
            .sidebar {
                transform: translateX(-100%);
            }
            
            .sidebar.active {
                transform: translateX(0);
            }
            
            .main-content {
                margin-left: 0;
            }
            
            .menu-toggle {
                display: block !important;
            }
        }
        
        @media (max-width: 768px) {
            .stats-grid {
                grid-template-columns: 1fr;
            }
            
            .park-meta {
                flex-direction: column;
            }
            
            .park-meta-item {
                border-right: none;
                border-bottom: 1px solid rgba(0, 0, 0, 0.05);
                padding: 15px 0;
            }
        }
        
        /* Menu Toggle Button */
        .menu-toggle {
            display: none;
            background: var(--accent);
            color: white;
            border: none;
            width: 40px;
            height: 40px;
            border-radius: 50%;
            font-size: 1.2rem;
            cursor: pointer;
            transition: var(--transition);
            position: fixed;
            bottom: 20px;
            right: 20px;
            z-index: 1001;
            box-shadow: 0 5px 15px rgba(0, 0, 0, 0.2);
        }
        
        .menu-toggle:hover {
            transform: scale(1.1);
        }
        
        /* No Assignment Styling */
        .no-assignment {
            background: linear-gradient(135deg, #fdfcfb 0%, #e2d1c3 100%);
            border-left: 4px solid var(--warning);
        }
    </style>
</head>
<body>
    <div class="app-container">
        <!-- Sidebar -->
        <div class="sidebar">
            <div class="sidebar-header">
                <i class="bi bi-tree"></i>
                <h3>Park Secretary Dashboard</h3>
            </div>
            
            <div class="user-profile">
                <?php if ($secretary['photo']): ?>
                    <img src="<?= htmlspecialchars($secretary['photo']) ?>" class="profile-img" alt="Profile">
                <?php else: ?>
                    <div class="profile-img bg-secondary text-white d-flex align-items-center justify-content-center">
                        <?= strtoupper(substr($secretary['full_name'], 0, 1)) ?>
                    </div>
                <?php endif; ?>
                <h5><?= htmlspecialchars($secretary['full_name']) ?></h5>
                <p>Park Secretary</p>
                <span class="badge-role">ID: <?= htmlspecialchars($secretary['badge_number']) ?></span>
            </div>
            
            <div class="sidebar-nav">
                <ul class="nav flex-column">
                    <li class="nav-item">
                        <a href="#" class="nav-link active">
                            <i class="bi bi-speedometer2"></i>
                            Dashboard
                        </a>
                    </li>
                    <?php if ($assignment): ?>
                        <li class="nav-item">
                            <a href="park_details.php" class="nav-link">
                                <i class="bi bi-tree"></i>
                                My Park
                            </a>
                        </li>
                        <li class="nav-item">
                            <a href="manage_chairmen.php" class="nav-link">
                                <i class="bi bi-people-fill"></i>
                                Manage Chairmen & Stages
                            </a>
                        </li>
                    <?php endif; ?>
                    <li class="nav-item">
                        <a href="secretary_report.php" class="nav-link">
                            <i class="bi bi-file-earmark-bar-graph"></i>
                            Reports
                        </a>
                    </li>
                    <li class="nav-item">
                        <a href="sec_profile.php" class="nav-link">
                            <i class="bi bi-person"></i>
                            My Profile
                        </a>
                    </li>
                    <li class="nav-item">
                        <a href="sec_changepswrd.php" class="nav-link">
                            <i class="bi bi-shield-lock"></i>
                            Change Password
                        </a>
                    </li>
                    <li class="nav-item">
                        <a href="login.php" class="nav-link">
                            <i class="bi bi-box-arrow-right"></i>
                            Logout
                        </a>
                    </li>
                </ul>
            </div>
        </div>
        
        <!-- Main Content -->
        <div class="main-content">
            <!-- Top Navigation -->
            <div class="top-nav">
                <div class="page-title">
                    <h1>Park Secretary Dashboard</h1>
                    <p>Welcome back, <?= htmlspecialchars(explode(' ', $secretary['full_name'])[0]) ?>! Here's your park management overview.</p>
                </div>
                <div class="nav-buttons">
                    <button class="btn btn-light">
                        <i class="bi bi-bell"></i>
                    </button>
                    <button class="btn btn-light">
                        <i class="bi bi-question-circle"></i>
                    </button>
                    <button class="btn btn-primary">
                        <i class="bi bi-calendar"></i> <?= date('F j, Y') ?>
                    </button>
                </div>
            </div>
            
            <?php if ($assignment): ?>
                <!-- Stats Grid -->
                <div class="stats-grid">
                    <div class="stat-card">
                        <div class="stat-icon icon-chairmen">
                            <i class="bi bi-person-badge"></i>
                        </div>
                        <div class="stat-content">
                            <h3><?= $total_chairmen ?></h3>
                            <p>Stage Chairmen</p>
                        </div>
                    </div>
                    
                    <div class="stat-card">
                        <div class="stat-icon icon-stages">
                            <i class="bi bi-signpost-split"></i>
                        </div>
                        <div class="stat-content">
                            <h3><?= $active_stages ?></h3>
                            <p>Active Stages</p>
                        </div>
                    </div>
                    
                    <div class="stat-card">
                        <div class="stat-icon icon-drivers">
                            <i class="bi bi-people"></i>
                        </div>
                        <div class="stat-content">
                            <h3><?= $total_vehicles ?></h3>
                            <p>Registered Drivers</p>
                        </div>
                    </div>
                    
                    <div class="stat-card">
                        <div class="stat-icon icon-vehicles">
                            <i class="bi bi-truck"></i>
                        </div>
                        <div class="stat-content">
                            <h3><?= $total_vehicles ?></h3>
                            <p>Registered Vehicles</p>
                        </div>
                    </div>
                </div>
            <?php endif; ?>
            
            <div class="row">
                <div class="col-lg-8">
                    <?php if ($assignment): ?>
                        <div class="card park-card">
                            <div class="card-header">
                                <h5>My Assigned Park</h5>
                                <span class="badge bg-success">Active</span>
                            </div>
                            <div class="card-body">
                                <div class="row">
                                    <div class="col-md-7">
                                        <div class="park-info">
                                            <h3><?= htmlspecialchars($assignment['park_name']) ?></h3>
                                            <p class="text-muted">
                                                <i class="bi bi-geo-alt"></i> <?= htmlspecialchars($assignment['location']) ?>
                                            </p>
                                            <p class="text-muted"><?= htmlspecialchars($assignment['description']) ?></p>
                                            
                                            <div class="park-meta">
                                                <div class="park-meta-item">
                                                    <small>Capacity</small>
                                                    <div><?= htmlspecialchars($assignment['capacity'] ?? 'N/A') ?></div>
                                                </div>
                                                <div class="park-meta-item">
                                                    <small>Assigned By</small>
                                                    <div><?= htmlspecialchars($assignment['assigned_by_name']) ?></div>
                                                </div>
                                                <div class="park-meta-item">
                                                    <small>Assigned On</small>
                                                    <div><?= date('M j, Y', strtotime($assignment['assigned_at'])) ?></div>
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                    <div class="col-md-5">
                                        <div class="map-thumbnail">
                                            <i class="bi bi-map"></i>
                                            <span>Park Location Map</span>
                                        </div>
                                    </div>
                                </div>
                            </div>
                            <div class="card-footer bg-transparent text-end">
                                <a href="park_details.php" class="btn btn-primary">
                                    <i class="bi bi-tree"></i> View Park Details
                                </a>
                            </div>
                        </div>
                    <?php else: ?>
                        <div class="card no-assignment">
                            <div class="card-body text-center py-5">
                                <i class="bi bi-exclamation-triangle display-4 text-warning mb-3"></i>
                                <h3>No Park Assigned</h3>
                                <p class="text-muted">You haven't been assigned to any park yet.</p>
                                <p>Please contact your park official for assignment.</p>
                                <button class="btn btn-primary mt-2">
                                    <i class="bi bi-envelope"></i> Contact Official
                                </button>
                            </div>
                        </div>
                    <?php endif; ?>
                    
                    <div class="card">
                        <div class="card-header">
                            <h5>Recent Activities</h5>
                        </div>
                        <div class="card-body">
                            <?php if (!empty($activities)): ?>
                                <?php foreach ($activities as $activity): ?>
                                    <div class="activity-item">
                                        <div class="activity-icon">
                                            <i class="bi bi-activity"></i>
                                        </div>
                                        <div class="activity-content">
                                            <h6><?= htmlspecialchars($activity['action']) ?></h6>
                                            <p><?= htmlspecialchars($activity['description']) ?></p>
                                            <div class="activity-time"><?= date('M j, Y g:i A', strtotime($activity['log_date'])) ?></div>
                                        </div>
                                    </div>
                                <?php endforeach; ?>
                            <?php else: ?>
                                <div class="text-center py-4">
                                    <i class="bi bi-journal-x display-4 text-muted mb-3"></i>
                                    <h5>No Recent Activities</h5>
                                    <p class="text-muted">Your activity log is currently empty</p>
                                </div>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
                
                <div class="col-lg-4">
                    <div class="card action-card">
                        <div class="card-header">
                            <h5>Quick Actions</h5>
                        </div>
                        <div class="card-body">
                            <?php if ($assignment): ?>
                                <a href="manage_chairmen.php" class="btn btn-primary">
                                    <i class="bi bi-person-plus"></i> Add Chairman
                                </a>
                                <a href="manage_chairmen.php" class="btn btn-outline-primary">
                                    <i class="bi bi-plus-circle"></i> Create Stage
                                </a>
                                <a href="secretary_report.php" class="btn btn-outline-primary">
                                    <i class="bi bi-file-earmark-text"></i> Generate Report
                                </a>
                            <?php endif; ?>
                            <a href="updatesec_profile.php" class="btn btn-outline-secondary">
                                <i class="bi bi-person"></i> Update Profile
                            </a>
                            <a href="sec_changepswrd.php" class="btn btn-outline-warning">
                                <i class="bi bi-key"></i> Change Password
                            </a>
                        </div>
                    </div>
                    
                    <div class="card">
                        <div class="card-header">
                            <h5>My Information</h5>
                        </div>
                        <div class="card-body">
                            <div class="info-item">
                                <div class="info-icon">
                                    <i class="bi bi-person"></i>
                                </div>
                                <div class="info-content">
                                    <small>Full Name</small>
                                    <div><?= htmlspecialchars($secretary['full_name']) ?></div>
                                </div>
                            </div>
                            
                            <div class="info-item">
                                <div class="info-icon">
                                    <i class="bi bi-person-badge"></i>
                                </div>
                                <div class="info-content">
                                    <small>Username</small>
                                    <div><?= htmlspecialchars($secretary['username']) ?></div>
                                </div>
                            </div>
                            
                            <div class="info-item">
                                <div class="info-icon">
                                    <i class="bi bi-shield-check"></i>
                                </div>
                                <div class="info-content">
                                    <small>Badge Number</small>
                                    <div><?= htmlspecialchars($secretary['badge_number']) ?></div>
                                </div>
                            </div>
                            
                            <div class="info-item">
                                <div class="info-icon">
                                    <i class="bi bi-envelope"></i>
                                </div>
                                <div class="info-content">
                                    <small>Email</small>
                                    <div><?= htmlspecialchars($secretary['email'] ?? 'Not provided') ?></div>
                                </div>
                            </div>
                            
                            <div class="info-item">
                                <div class="info-icon">
                                    <i class="bi bi-telephone"></i>
                                </div>
                                <div class="info-content">
                                    <small>Phone</small>
                                    <div><?= htmlspecialchars($secretary['phone'] ?? 'Not provided') ?></div>
                                </div>
                            </div>
                        </div>
                    </div>
                    
                    <div class="card">
                        <div class="card-header">
                            <h5>System Status</h5>
                        </div>
                        <div class="card-body">
                            <div class="info-item">
                                <div class="info-icon">
                                    <i class="bi bi-check-circle text-success"></i>
                                </div>
                                <div class="info-content">
                                    <small>Database</small>
                                    <div>Operational</div>
                                </div>
                            </div>
                            
                            <div class="info-item">
                                <div class="info-icon">
                                    <i class="bi bi-check-circle text-success"></i>
                                </div>
                                <div class="info-content">
                                    <small>API Services</small>
                                    <div>Running</div>
                                </div>
                            </div>
                            
                            <div class="info-item">
                                <div class="info-icon">
                                    <i class="bi bi-exclamation-triangle text-warning"></i>
                                </div>
                                <div class="info-content">
                                    <small>Security</small>
                                    <div>Update Required</div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
            
            <div class="footer">
                <p>© 2025 Automated Transport Management System | Park Secretary Dashboard v2.1</p>
            </div>
        </div>
    </div>
    
    <!-- Mobile Menu Toggle -->
    <button class="menu-toggle" id="menuToggle">
        <i class="bi bi-list"></i>
    </button>

    <!-- Bootstrap JS Bundle with Popper -->
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    
    <script>
        // Mobile menu toggle
        document.getElementById('menuToggle').addEventListener('click', function() {
            document.querySelector('.sidebar').classList.toggle('active');
        });
        
        // Add hover effects to cards
        const cards = document.querySelectorAll('.card');
        cards.forEach(card => {
            card.addEventListener('mouseenter', () => {
                card.style.transform = 'translateY(-5px)';
            });
            
            card.addEventListener('mouseleave', () => {
                card.style.transform = '';
            });
        });
    </script>
</body>
</html>