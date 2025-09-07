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

// Get chairman details and assigned stage
$stmt = $mysqli->prepare("
    SELECT c.*, s.stage_name, s.stage_id, p.park_name 
    FROM stage_chairmen c
    JOIN stages s ON c.stage_location = s.stage_id
    JOIN parks p ON s.park_id = p.park_id
    WHERE c.chairman_id = ?
");
$stmt->bind_param("i", $chairman_id);
$stmt->execute();
$chairman = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$chairman) {
    session_destroy();
    header('Location: login.php');
    exit();
}

// Get currently serving driver (if any)
$current_driver = null;
$stmt = $mysqli->prepare("
    SELECT d.driver_id, d.full_name, d.license_number, 
           v.vehicle_type, v.registration_number
    FROM queue_tokens t
    JOIN drivers d ON t.driver_id = d.driver_id
    LEFT JOIN vehicles v ON d.driver_id = v.driver_id
    WHERE t.stage_id = ? AND t.status = 'active'
    ORDER BY t.created_at ASC
    LIMIT 1
");
$stmt->bind_param("i", $chairman['stage_id']);
$stmt->execute();
$current_driver = $stmt->get_result()->fetch_assoc();
$stmt->close();

// Get all drivers at this stage with token stats
$drivers = [];
$stmt = $mysqli->prepare("
    SELECT 
        d.driver_id,
        d.full_name,
        d.license_number,
        v.vehicle_type,
        v.registration_number,
        COALESCE(SUM(tgs.generation_count), 0) AS token_count
    FROM drivers d
    LEFT JOIN token_generation_stats tgs ON d.driver_id = tgs.driver_id AND tgs.stage_id = ?
    LEFT JOIN vehicles v ON d.driver_id = v.driver_id
    WHERE d.driver_id IN (
        SELECT DISTINCT driver_id 
        FROM queue_tokens 
        WHERE stage_id = ?
    )
    GROUP BY d.driver_id, d.full_name, d.license_number, v.vehicle_type, v.registration_number
    ORDER BY token_count ASC
");
$stmt->bind_param("ii", $chairman['stage_id'], $chairman['stage_id']);
$stmt->execute();
$drivers = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
$stmt->close();

// Move current driver to top if exists
if ($current_driver) {
    $current_driver_id = $current_driver['driver_id'];
    
    // Find current driver in the list and remove
    foreach ($drivers as $index => $driver) {
        if ($driver['driver_id'] == $current_driver_id) {
            unset($drivers[$index]);
            break;
        }
    }
    
    // Add current driver to the beginning
    array_unshift($drivers, $current_driver);
}

$mysqli->close();

// Initialize variables
$error = $error ?? '';
$success = $success ?? '';
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Stage Drivers | Chairman</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.0/font/bootstrap-icons.css">
    <style>
        :root {
            --primary-color: #2c3e50;
            --secondary-color: #34495e;
            --accent-color: #e74c3c;
            --highlight-color: #3498db;
            --sidebar-gradient: linear-gradient(180deg, #2c3e50 0%, #1a2530 100%);
        }
        
        body {
            background-color: #f8f9fa;
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
        }
        
        .sidebar {
            background: var(--sidebar-gradient);
            color: #fff;
            padding: 1.5rem 1rem 1rem 1rem;
            min-height: 100vh;
            box-shadow: 4px 0 18px rgba(44,62,80,0.10);
            width: 260px;
        }
        
        .sidebar .user-profile {
            text-align: center;
            margin-bottom: 2rem;
        }
        
        .sidebar .user-profile img {
            width: 80px;
            height: 80px;
            border-radius: 50%;
            object-fit: cover;
            margin-bottom: 0.5rem;
            border: 3px solid #fff;
            box-shadow: 0 2px 8px rgba(44,62,80,0.15);
        }
        
        .sidebar .user-profile h5 {
            font-weight: 700;
            margin-bottom: 0.25rem;
            color: #fff;
        }
        
        .sidebar .user-profile p {
            color: #bfc9d1;
            font-size: 0.95rem;
            margin-bottom: 0.5rem;
        }
        
        .sidebar .badge-role {
            background: var(--highlight-color);
            color: #fff;
            padding: 0.25rem 0.75rem;
            border-radius: 1rem;
            font-weight: 500;
        }
        
        .sidebar .nav-link {
            color: #e0e6ed;
            font-weight: 500;
            border-radius: 8px;
            margin-bottom: 0.5rem;
            padding: 0.75rem 1rem;
            display: flex;
            align-items: center;
            transition: background 0.2s, color 0.2s;
        }
        
        .sidebar .nav-link i {
            margin-right: 12px;
            font-size: 1.2rem;
            width: 24px;
            text-align: center;
        }
        
        .sidebar .nav-link.active, .sidebar .nav-link:hover {
            background: rgba(52, 152, 219, 0.18);
            color: #fff;
        }
        
        .card-header {
            background: var(--primary-color);
            color: white;
        }
        
        .stats-card {
            transition: transform 0.3s;
            border: none;
            border-radius: 10px;
            overflow: hidden;
            box-shadow: 0 4px 12px rgba(0,0,0,0.05);
        }
        
        .stats-card:hover {
            transform: translateY(-5px);
            box-shadow: 0 8px 16px rgba(0,0,0,0.1);
        }
        
        .stat-value {
            font-size: 2rem;
            font-weight: 700;
            color: var(--primary-color);
        }
        
        .stat-label {
            font-size: 0.9rem;
            color: #6c757d;
        }
        
        .driver-card {
            border-left: 4px solid var(--highlight-color);
            transition: all 0.3s;
            border-radius: 8px;
            overflow: hidden;
            margin-bottom: 15px;
        }
        
        .driver-card:hover {
            transform: translateX(5px);
            box-shadow: 0 5px 15px rgba(0,0,0,0.08);
        }
        
        .serving-driver {
            border-left: 4px solid #2ecc71;
            background-color: rgba(46, 204, 113, 0.05);
        }
        
        .low-tokens {
            border-left: 4px solid #3498db;
        }
        
        .medium-tokens {
            border-left: 4px solid #f39c12;
        }
        
        .high-tokens {
            border-left: 4px solid #e74c3c;
        }
        
        .token-count-badge {
            min-width: 30px;
            display: inline-block;
            text-align: center;
            font-weight: bold;
            border-radius: 10px;
        }
        
        .serving-badge {
            animation: pulse 1.5s infinite;
        }
        
        @keyframes pulse {
            0% { box-shadow: 0 0 0 0 rgba(46, 204, 113, 0.7); }
            70% { box-shadow: 0 0 0 10px rgba(46, 204, 113, 0); }
            100% { box-shadow: 0 0 0 0 rgba(46, 204, 113, 0); }
        }
        
        .driver-avatar {
            width: 50px;
            height: 50px;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            font-weight: bold;
            font-size: 1.2rem;
        }
        
        .driver-status {
            position: absolute;
            top: 10px;
            right: 10px;
        }
    </style>
</head>
<body>
    <div class="d-flex">
        <!-- Sidebar -->
        <div class="sidebar d-flex flex-column flex-shrink-0 p-3">
            <div class="user-profile">
                <?php if ($chairman['photo']): ?>
                    <img src="<?= htmlspecialchars($chairman['photo']) ?>" alt="Profile">
                <?php else: ?>
                    <img src="https://ui-avatars.com/api/?name=<?= urlencode($chairman['full_name']) ?>&background=3498db&color=fff" alt="Profile">
                <?php endif; ?>
                <h5><?= htmlspecialchars($chairman['full_name']) ?></h5>
                <p>Stage Chairman</p>
                <span class="badge badge-role">ID: <?= htmlspecialchars($chairman['badge_number']) ?></span>
            </div>
            <ul class="nav nav-pills flex-column mb-auto mt-3">
                <li class="nav-item">
                    <a href="chairman_dashboard.php" class="nav-link">
                        <i class="bi bi-house-door"></i>
                        Home
                    </a>
                </li>
                <li class="nav-item">
                    <a href="queue_management.php" class="nav-link">
                        <i class="bi bi-list-check"></i>
                        Queue
                    </a>
                </li>
                <li class="nav-item">
                    <a href="stage_drivers.php" class="nav-link active">
                        <i class="bi bi-people-fill"></i>
                        Stage Drivers
                    </a>
                </li>
                <li class="nav-item">
                    <a href="numberless_vehicle.php" class="nav-link">
                        <i class="bi bi-car-front"></i>
                        Numberless Vehicles
                    </a>
                </li>
                <li class="nav-item">
                    <a href="profile.php" class="nav-link">
                        <i class="bi bi-person"></i>
                        Profile
                    </a>
                </li>
            </ul>
            <hr>
            <div class="text-center">
                <a href="logout.php" class="btn btn-sm btn-outline-light">
                    <i class="bi bi-box-arrow-right"></i> Logout
                </a>
            </div>
        </div>
        
        <!-- Main Content -->
        <div class="flex-grow-1 p-4">
            <div class="d-flex justify-content-between align-items-center mb-4">
                <div>
                    <h2><i class="bi bi-people-fill"></i> Stage Drivers</h2>
                    <p class="text-muted">Drivers at <?= htmlspecialchars($chairman['stage_name']) ?> stage</p>
                </div>
                <div class="d-flex">
                    <div class="me-2">
                        <span class="badge bg-success serving-badge">Currently Serving</span>
                    </div>
                    <div class="ms-2">
                        <span class="badge bg-primary">Low Tokens</span>
                        <span class="badge bg-warning text-dark ms-1">Medium Tokens</span>
                        <span class="badge bg-danger ms-1">High Tokens</span>
                    </div>
                </div>
            </div>
            
            <!-- Stats Overview -->
            <div class="row mb-4">
                <div class="col-md-3">
                    <div class="stats-card card h-100">
                        <div class="card-body text-center">
                            <div class="stat-value"><?= count($drivers) ?></div>
                            <div class="stat-label">Total Drivers</div>
                            <i class="bi bi-people fs-1 mt-2 text-primary"></i>
                        </div>
                    </div>
                </div>
                <div class="col-md-3">
                    <div class="stats-card card h-100">
                        <div class="card-body text-center">
                            <div class="stat-value">
                                <?= $current_driver ? htmlspecialchars(explode(' ', $current_driver['full_name'])[0]) : 'None' ?>
                            </div>
                            <div class="stat-label">Currently Serving</div>
                            <i class="bi bi-person-check fs-1 mt-2 text-success"></i>
                        </div>
                    </div>
                </div>
                <div class="col-md-3">
                    <div class="stats-card card h-100">
                        <div class="card-body text-center">
                            <?php
                            $min_tokens = PHP_INT_MAX;
                            $max_tokens = 0;
                            
                            foreach ($drivers as $driver) {
                                if ($driver['token_count'] < $min_tokens) $min_tokens = $driver['token_count'];
                                if ($driver['token_count'] > $max_tokens) $max_tokens = $driver['token_count'];
                            }
                            ?>
                            <div class="stat-value"><?= $min_tokens ?></div>
                            <div class="stat-label">Min Tokens</div>
                            <i class="bi bi-graph-down fs-1 mt-2 text-info"></i>
                        </div>
                    </div>
                </div>
                <div class="col-md-3">
                    <div class="stats-card card h-100">
                        <div class="card-body text-center">
                            <div class="stat-value"><?= $max_tokens ?></div>
                            <div class="stat-label">Max Tokens</div>
                            <i class="bi bi-graph-up fs-1 mt-2 text-danger"></i>
                        </div>
                    </div>
                </div>
            </div>
            
            <!-- Driver List -->
            <div class="card">
                <div class="card-header">
                    <h5 class="mb-0">Drivers at <?= htmlspecialchars($chairman['stage_name']) ?></h5>
                </div>
                <div class="card-body">
                    <div class="row">
                        <?php if (!empty($drivers)): ?>
                            <?php foreach ($drivers as $index => $driver): ?>
                                <?php
                                $is_current = ($index === 0 && $current_driver && $driver['driver_id'] == $current_driver['driver_id']);
                                $token_count = $driver['token_count'] ?? 0;
                                
                                // Determine token category
                                $token_class = 'low-tokens';
                                $token_badge = 'bg-primary';
                                
                                if ($token_count >= 5 && $token_count < 15) {
                                    $token_class = 'medium-tokens';
                                    $token_badge = 'bg-warning text-dark';
                                } elseif ($token_count >= 15) {
                                    $token_class = 'high-tokens';
                                    $token_badge = 'bg-danger';
                                }
                                ?>
                                
                                <div class="col-md-6 mb-4">
                                    <div class="driver-card card h-100 <?= $is_current ? 'serving-driver' : $token_class ?>">
                                        <div class="card-body">
                                            <div class="d-flex">
                                                <div class="driver-avatar bg-light text-dark me-3">
                                                    <?= strtoupper(substr($driver['full_name'], 0, 1)) ?>
                                                </div>
                                                <div class="flex-grow-1">
                                                    <div class="d-flex justify-content-between align-items-start">
                                                        <div>
                                                            <h5 class="mb-1">
                                                                <?= htmlspecialchars($driver['full_name']) ?>
                                                                <?php if ($is_current): ?>
                                                                    <span class="badge bg-success ms-2">Serving</span>
                                                                <?php endif; ?>
                                                            </h5>
                                                            <p class="mb-1">
                                                                <small class="text-muted">
                                                                    <?= htmlspecialchars($driver['vehicle_type'] ?? 'No vehicle') ?>
                                                                    (<?= htmlspecialchars($driver['registration_number'] ?? 'No reg') ?>)
                                                                </small>
                                                            </p>
                                                        </div>
                                                        <div>
                                                            <span class="token-count-badge badge <?= $token_badge ?>">
                                                                <?= $token_count ?> tokens
                                                            </span>
                                                        </div>
                                                    </div>
                                                    <div class="mt-2">
                                                        <div class="text-muted small mb-1">
                                                            <i class="bi bi-person-badge"></i> 
                                                            <?= htmlspecialchars($driver['license_number']) ?>
                                                        </div>
                                                        <div class="progress" style="height: 8px;">
                                                            <div class="progress-bar <?= $token_badge ?>" 
                                                                role="progressbar" 
                                                                style="width: <?= min($token_count * 5, 100) ?>%" 
                                                                aria-valuenow="<?= $token_count ?>" 
                                                                aria-valuemin="0" 
                                                                aria-valuemax="<?= $max_tokens + 5 ?>">
                                                            </div>
                                                        </div>
                                                    </div>
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        <?php else: ?>
                            <div class="col-12">
                                <div class="alert alert-info text-center py-5">
                                    <i class="bi bi-people fs-1 text-info"></i>
                                    <h4 class="mt-3">No Drivers Found</h4>
                                    <p class="mb-0">There are currently no drivers registered at your stage.</p>
                                </div>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
            
            <!-- Token Distribution Info -->
            <div class="card mt-4">
                <div class="card-header">
                    <h5 class="mb-0"><i class="bi bi-info-circle"></i> Driver Priority System</h5>
                </div>
                <div class="card-body">
                    <div class="row">
                        <div class="col-md-4">
                            <div class="card border-primary mb-3">
                                <div class="card-header bg-primary text-white">
                                    <i class="bi bi-1-circle"></i> Priority 1: Currently Serving
                                </div>
                                <div class="card-body">
                                    <p>The driver currently being served appears at the top regardless of token count.</p>
                                    <div class="d-flex align-items-center">
                                        <span class="badge bg-success me-2">Serving</span>
                                        <span>Always at the top</span>
                                    </div>
                                </div>
                            </div>
                        </div>
                        <div class="col-md-4">
                            <div class="card border-primary mb-3">
                                <div class="card-header bg-primary text-white">
                                    <i class="bi bi-2-circle"></i> Priority 2: Low Token Count
                                </div>
                                <div class="card-body">
                                    <p>Drivers with 0-4 tokens generated appear next in the list.</p>
                                    <div class="d-flex align-items-center">
                                        <span class="badge bg-primary me-2">0-4 tokens</span>
                                        <span>Higher priority</span>
                                    </div>
                                </div>
                            </div>
                        </div>
                        <div class="col-md-4">
                            <div class="card border-primary mb-3">
                                <div class="card-header bg-primary text-white">
                                    <i class="bi bi-3-circle"></i> Priority 3: Higher Token Count
                                </div>
                                <div class="card-body">
                                    <p>Drivers with 5+ tokens appear last in the list.</p>
                                    <div class="d-flex align-items-center">
                                        <span class="badge bg-warning text-dark me-2">5-14 tokens</span>
                                        <span class="badge bg-danger me-2">15+ tokens</span>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                    <div class="alert alert-info mt-3">
                        <i class="bi bi-lightbulb"></i> 
                        <strong>System Insight:</strong> This prioritization ensures drivers with fewer opportunities 
                        get served first, promoting fairness in the token distribution system.
                    </div>
                </div>
            </div>
        </div>
    </div>
    
    <!-- Bootstrap JS Bundle with Popper -->
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        // Auto-refresh the page every 2 minutes to keep data current
        setInterval(() => {
            window.location.reload();
        }, 120000);
    </script>
</body>
</html>