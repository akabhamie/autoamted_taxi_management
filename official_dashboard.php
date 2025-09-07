<?php
// dashboard.php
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

// Count total secretaries
$stmt = $mysqli->prepare("SELECT COUNT(*) FROM park_secretaries WHERE official_id = ?");
$stmt->bind_param("i", $official_id);
$stmt->execute();
$stmt->bind_result($total_secretaries);
$stmt->fetch();
$stmt->close();

// Count total chairmen (through secretaries)
$stmt = $mysqli->prepare("SELECT COUNT(*) FROM stage_chairmen sc 
                          JOIN park_secretaries ps ON sc.secretary_id = ps.secretary_id 
                          WHERE ps.official_id = ?");
$stmt->bind_param("i", $official_id);
$stmt->execute();
$stmt->bind_result($total_chairmen);
$stmt->fetch();
$stmt->close();

// Count total drivers (through chairmen)
$stmt = $mysqli->prepare("SELECT COUNT(*) FROM drivers d
                          JOIN stage_chairmen sc ON d.chairman_id = sc.chairman_id
                          JOIN park_secretaries ps ON sc.secretary_id = ps.secretary_id
                          WHERE ps.official_id = ?");
$stmt->bind_param("i", $official_id);
$stmt->execute();
$stmt->bind_result($total_drivers);
$stmt->fetch();
$stmt->close();

// Get recent activities
$stmt = $mysqli->prepare("SELECT * FROM system_logs 
                          WHERE user_type = 'official' AND user_id = ?
                          ORDER BY log_date DESC LIMIT 5");
$stmt->bind_param("i", $official_id);
$stmt->execute();
$result = $stmt->get_result();
$recent_activities = $result->fetch_all(MYSQLI_ASSOC);
$stmt->close();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Park Official Dashboard</title>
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
        
        .user-profile {
            text-align: center;
            padding: 30px 20px;
            border-bottom: 1px solid rgba(255, 255, 255, 0.1);
            background: rgba(0, 0, 0, 0.1);
            margin-bottom: 20px;
        }
        
        .user-profile img {
            width: 100px;
            height: 100px;
            border-radius: 50%;
            object-fit: cover;
            border: 4px solid rgba(255, 255, 255, 0.2);
            box-shadow: 0 5px 15px rgba(0, 0, 0, 0.2);
        }
        
        .user-profile h5 {
            margin-top: 15px;
            margin-bottom: 5px;
            font-weight: 600;
            color: white;
        }
        
        .user-profile p {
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
        
        .header-actions .btn {
            margin-left: 10px;
            border-radius: 50px;
            font-weight: 500;
            padding: 8px 20px;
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
        
        .stat-card {
            position: relative;
            border-left: 5px solid var(--secondary-color);
            transition: var(--transition);
        }
        
        .stat-card:hover {
            border-left-color: var(--success-color);
        }
        
        .stat-card .stat-number {
            font-size: 2.2rem;
            font-weight: 700;
            color: var(--primary-color);
            margin-bottom: 5px;
        }
        
        .stat-card .stat-label {
            color: #6c757d;
            font-size: 1rem;
            font-weight: 500;
        }
        
        .stat-icon {
            position: absolute;
            top: 25px;
            right: 25px;
            width: 60px;
            height: 60px;
            border-radius: 12px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 1.8rem;
            color: white;
            opacity: 0.9;
        }
        
        .stat-secretaries .stat-icon {
            background: linear-gradient(45deg, #3498db, #2c3e50);
        }
        
        .stat-chairmen .stat-icon {
            background: linear-gradient(45deg, #e74c3c, #c0392b);
        }
        
        .stat-drivers .stat-icon {
            background: linear-gradient(45deg, #2ecc71, #27ae60);
        }
        
        /* Activity Styles */
        .activity-item {
            display: flex;
            padding: 15px 0;
            border-bottom: 1px solid rgba(0, 0, 0, 0.05);
        }
        
        .activity-item:last-child {
            border-bottom: none;
        }
        
        .activity-icon {
            width: 45px;
            height: 45px;
            border-radius: 10px;
            background: rgba(52, 152, 219, 0.1);
            display: flex;
            align-items: center;
            justify-content: center;
            margin-right: 15px;
            color: var(--secondary-color);
            font-size: 1.2rem;
        }
        
        .activity-content h6 {
            font-weight: 600;
            margin-bottom: 5px;
            color: var(--primary-color);
        }
        
        .activity-content p {
            margin-bottom: 5px;
            font-size: 0.95rem;
        }
        
        .activity-time {
            font-size: 0.85rem;
            color: #6c757d;
        }
        
        /* Quick Actions */
        .quick-actions .btn {
            width: 100%;
            margin-bottom: 15px;
            padding: 12px;
            border-radius: 12px;
            font-weight: 500;
            display: flex;
            align-items: center;
            justify-content: center;
            transition: var(--transition);
        }
        
        .quick-actions .btn i {
            margin-right: 10px;
            font-size: 1.2rem;
        }
        
        .quick-actions .btn:hover {
            transform: translateY(-3px);
        }
        
        /* System Status */
        .status-item {
            display: flex;
            align-items: center;
            padding: 15px 0;
            border-bottom: 1px solid rgba(0, 0, 0, 0.05);
        }
        
        .status-item:last-child {
            border-bottom: none;
        }
        
        .status-icon {
            width: 40px;
            height: 40px;
            border-radius: 10px;
            display: flex;
            align-items: center;
            justify-content: center;
            margin-right: 15px;
            background: rgba(46, 204, 113, 0.1);
            color: var(--success-color);
        }
        
        .status-content {
            flex: 1;
        }
        
        .status-content small {
            color: #6c757d;
            font-size: 0.9rem;
        }
        
        .status-content div {
            font-weight: 600;
            color: var(--primary-color);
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
            
            .sidebar .user-profile {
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
            
            .header-actions {
                margin-top: 15px;
            }
        }
        
        /* Animations */
        @keyframes fadeIn {
            from { opacity: 0; transform: translateY(20px); }
            to { opacity: 1; transform: translateY(0); }
        }
        
        .fade-in {
            animation: fadeIn 0.6s ease forwards;
        }
        
        .delay-1 { animation-delay: 0.1s; }
        .delay-2 { animation-delay: 0.2s; }
        .delay-3 { animation-delay: 0.3s; }
        .delay-4 { animation-delay: 0.4s; }
    </style>
</head>
<body>
    <div class="d-flex">
        <!-- Sidebar -->
        <div class="sidebar d-flex flex-column flex-shrink-0 p-3" style="width: 250px;">
            <div class="user-profile">
                <img src="https://ui-avatars.com/api/?name=<?= urlencode($official['full_name']) ?>&background=3498db&color=fff" alt="Profile">
                <h5><?= htmlspecialchars($official['full_name']) ?></h5>
                <p>Park Official</p>
                <span class="badge badge-role">ID: <?= htmlspecialchars($official['badge_number']) ?></span>
            </div>
            
            <ul class="nav nav-pills flex-column mb-auto mt-3">
                <li class="nav-item">
                    <a href="#" class="nav-link active">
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
                    <a href="assign_park.php" class="nav-link">
                        <i class="bi bi-list-task"></i>
                        <span>Assignment</span>
                    </a>
                </li>
                <li class="nav-item">
                    <a href="reportdash.php" class="nav-link">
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
                    <li><a class="dropdown-item" href="login.php"><i class="bi bi-box-arrow-right me-2"></i> Sign out</a></li>
                </ul>
            </div>
        </div>
        
        <!-- Main Content -->
        <div class="main-content">
            <!-- Header -->
            <div class="header">
                <h1>Dashboard Overview</h1>
                <div class="header-actions">
                    <button type="button" class="btn btn-outline-secondary">
                        <i class="bi bi-calendar"></i> <?= date('F j, Y') ?>
                    </button>
                    <button type="button" class="btn btn-primary">
                        <a href="generate " style="color: #fff; text-decoration: none;">
                            <i class="bi bi-plus-circle"></i> New Report
                        </a>
                    </button>
                </div>
            </div>
            
            <!-- Stats Cards -->
            <div class="row">
                <div class="col-lg-4 col-md-6 fade-in delay-1">
                    <div class="card stat-card stat-secretaries">
                        <div class="card-body">
                            <div class="stat-number"><?= $total_secretaries ?></div>
                            <div class="stat-label">Secretaries</div>
                            <div class="stat-icon">
                                <i class="bi bi-people"></i>
                            </div>
                        </div>
                        <div class="card-footer bg-transparent border-top-0">
                            <a href="manage_secretaries.php" class="btn btn-link text-decoration-none p-0">
                                View All <i class="bi bi-arrow-right"></i>
                            </a>
                        </div>
                    </div>
                </div>
                
                <div class="col-lg-4 col-md-6 fade-in delay-2">
                    <div class="card stat-card stat-chairmen">
                        <div class="card-body">
                            <div class="stat-number"><?= $total_chairmen ?></div>
                            <div class="stat-label">Stage Chairmen</div>
                            <div class="stat-icon">
                                <i class="bi bi-person-badge"></i>
                            </div>
                        </div>
                        <div class="card-footer bg-transparent border-top-0">
                            <a href="manage_chairmen.php" class="btn btn-link text-decoration-none p-0">
                                View All <i class="bi bi-arrow-right"></i>
                            </a>
                        </div>
                    </div>
                </div>
                
                <div class="col-lg-4 col-md-6 fade-in delay-3">
                    <div class="card stat-card stat-drivers">
                        <div class="card-body">
                            <div class="stat-number"><?= $total_drivers ?></div>
                            <div class="stat-label">Registered Drivers</div>
                            <div class="stat-icon">
                                <i class="bi bi-car-front"></i>
                            </div>
                        </div>
                        <div class="card-footer bg-transparent border-top-0">
                            <a href="manage_drivers.php" class="btn btn-link text-decoration-none p-0">
                                View All <i class="bi bi-arrow-right"></i>
                            </a>
                        </div>
                    </div>
                </div>
            </div>
            
            <div class="row mt-4">
                <div class="col-lg-8 fade-in delay-1">
                    <div class="card">
                        <div class="card-header">
                            <i class="bi bi-clock-history"></i> Recent Activities
                        </div>
                        <div class="card-body">
                            <?php if (count($recent_activities) > 0): ?>
                                <?php foreach ($recent_activities as $activity): ?>
                                    <div class="activity-item">
                                        <div class="activity-icon">
                                            <i class="bi bi-activity"></i>
                                        </div>
                                        <div class="activity-content">
                                            <h6><?= htmlspecialchars($activity['action']) ?></h6>
                                            <p><?= htmlspecialchars($activity['description']) ?></p>
                                            <div class="activity-time">
                                                <?= date('M j, Y g:i A', strtotime($activity['log_date'])) ?>
                                            </div>
                                        </div>
                                    </div>
                                <?php endforeach; ?>
                            <?php else: ?>
                                <div class="text-center py-4">
                                    <i class="bi bi-inbox" style="font-size: 3rem; color: #ddd;"></i>
                                    <p class="mt-3">No recent activities found</p>
                                </div>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
                
                <div class="col-lg-4 fade-in delay-2">
                    <div class="card">
                        <div class="card-header">
                            <i class="bi bi-lightning"></i> Quick Actions
                        </div>
                        <div class="card-body quick-actions">
                            <a href="add_secretary.php" class="btn btn-primary">
                                <i class="bi bi-person-plus"></i> Add New Secretary
                            </a>
                            <a href="reportdash.php" class="btn btn-outline-primary">
                                <i class="bi bi-file-earmark-pdf"></i> Generate Report
                            </a>
                            <a href="announcements.php" class="btn btn-outline-secondary">
                                <i class="bi bi-megaphone"></i> Send Announcement
                            </a>
                        </div>
                    </div>
                    
                    <div class="card mt-4 fade-in delay-3">
                        <div class="card-header">
                            <i class="bi bi-graph-up"></i> System Status
                        </div>
                        <div class="card-body">
                            <div class="status-item">
                                <div class="status-icon">
                                    <i class="bi bi-arrow-repeat"></i>
                                </div>
                                <div class="status-content">
                                    <small>Last System Update</small>
                                    <div>April 15, 2023</div>
                                </div>
                            </div>
                            
                            <div class="status-item">
                                <div class="status-icon">
                                    <i class="bi bi-people"></i>
                                </div>
                                <div class="status-content">
                                    <small>Active Users</small>
                                    <div>24</div>
                                </div>
                            </div>
                            
                            <div class="status-item">
                                <div class="status-icon">
                                    <i class="bi bi-clock"></i>
                                </div>
                                <div class="status-content">
                                    <small>Pending Approvals</small>
                                    <div>3</div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
            
            <div class="footer fade-in delay-4">
                <p>Park Management System &copy; <?= date('Y') ?> | All rights reserved</p>
            </div>
        </div>
    </div>

    <!-- Bootstrap JS Bundle with Popper -->
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        // Simple animations for elements
        document.addEventListener('DOMContentLoaded', function() {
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
            
            // Add toggle for sidebar on mobile
            const sidebarToggle = document.createElement('button');
            sidebarToggle.className = 'btn btn-primary d-md-none position-fixed';
            sidebarToggle.style.top = '15px';
            sidebarToggle.style.left = '15px';
            sidebarToggle.style.zIndex = '1050';
            sidebarToggle.innerHTML = '<i class="bi bi-list"></i>';
            document.body.appendChild(sidebarToggle);
            
            sidebarToggle.addEventListener('click', () => {
                document.querySelector('.sidebar').classList.toggle('active');
            });
        });
    </script>
</body>
</html>