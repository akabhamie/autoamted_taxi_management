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

// Get chairman's stage_id
$chairman_id = $_SESSION['user_id'];
$stageStmt = $mysqli->prepare("SELECT stage_id FROM stage_chairmen WHERE chairman_id = ?");
$stageStmt->bind_param("i", $chairman_id);
$stageStmt->execute();
$stageStmt->bind_result($stage_id);
$stageStmt->fetch();
$stageStmt->close();

// Function to get current quarter
function getCurrentQuarter() {
    $month = date('n');
    $year = date('Y');
    
    if ($month >= 1 && $month <= 3) {
        return ['start' => "$year-01-01", 'end' => "$year-03-31", 'label' => "Q1-$year"];
    } elseif ($month >= 4 && $month <= 6) {
        return ['start' => "$year-04-01", 'end' => "$year-06-30", 'label' => "Q2-$year"];
    } elseif ($month >= 7 && $month <= 9) {
        return ['start' => "$year-07-01", 'end' => "$year-09-30", 'label' => "Q3-$year"];
    } else {
        return ['start' => "$year-10-01", 'end' => "$year-12-31", 'label' => "Q4-$year"];
    }
}

// Get all available quarters
$quarters = [];
$quarterQuery = $mysqli->query("SELECT DISTINCT quarter_label FROM driver_schedule ORDER BY quarter_label DESC");
while ($row = $quarterQuery->fetch_assoc()) {
    $quarters[] = $row['quarter_label'];
}

// Set selected quarter
$selectedQuarter = isset($_GET['quarter']) ? $_GET['quarter'] : getCurrentQuarter()['label'];

// Get all drivers for this chairman
$drivers = [];
$driverStmt = $mysqli->prepare("
    SELECT d.driver_id, d.full_name, d.license_number, d.vehicle_registration,
           v.vehicle_id, v.registration_number, v.vehicle_type
    FROM drivers d
    LEFT JOIN vehicles v ON d.vehicle_registration = v.registration_number
    WHERE d.chairman_id = ? AND d.is_active = 1
    ORDER BY d.full_name
");
$driverStmt->bind_param("i", $chairman_id);
$driverStmt->execute();
$driverResult = $driverStmt->get_result();

while ($row = $driverResult->fetch_assoc()) {
    $drivers[$row['driver_id']] = $row;
    $drivers[$row['driver_id']]['scheduled_days'] = [];
}
$driverStmt->close();

// Fetch all schedules for these drivers for the selected quarter
if (!empty($drivers)) {
    $driverIds = array_keys($drivers);
    $in = implode(',', array_fill(0, count($driverIds), '?'));
    $types = str_repeat('i', count($driverIds));
    $params = $driverIds;
    array_unshift($params, $selectedQuarter); // quarter_label first

    $scheduleSql = "
        SELECT driver_id, schedule_date 
        FROM driver_schedule 
        WHERE quarter_label = ? AND driver_id IN ($in)
        ORDER BY schedule_date
    ";
    $scheduleStmt = $mysqli->prepare($scheduleSql);

    // Bind parameters dynamically
    $bind_names[] = str_repeat('s', 1) . $types;
    foreach ($params as $k => $param) {
        $bind_name = 'bind' . $k;
        $$bind_name = $param;
        $bind_names[] = &$$bind_name;
    }
    call_user_func_array([$scheduleStmt, 'bind_param'], $bind_names);

    $scheduleStmt->execute();
    $scheduleResult = $scheduleStmt->get_result();
    while ($row = $scheduleResult->fetch_assoc()) {
        $drivers[$row['driver_id']]['scheduled_days'][] = $row['schedule_date'];
    }
    $scheduleStmt->close();
}

// Now $drivers contains all drivers, each with their scheduled_days array
$assignments = array_values($drivers);
$vehicleCount = count(array_unique(array_column($assignments, 'vehicle_registration')));
$driverCount = count($assignments);

// Always define $totalDays
$allDays = [];
if (!empty($assignments)) {
    foreach ($assignments as $driver) {
        foreach ($driver['scheduled_days'] as $day) {
            $allDays[$day] = true;
        }
    }
}
$totalDays = count($allDays);

$mysqli->close();
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Stage Chairman Dashboard | Vehicle Schedule</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.0/font/bootstrap-icons.css">
    <style>
        :root {
            --primary-color: #2c3e50;
            --secondary-color: #3498db;
            --accent-color: #e74c3c;
            --highlight-color: #2ecc71;
            --card-gradient: linear-gradient(135deg, #2c3e50 0%, #3498db 100%);
        }
        
        body {
            background-color: #f8f9fa;
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
            background: linear-gradient(rgba(255, 255, 255, 0.95), rgba(255, 255, 255, 0.95)), 
                        url('https://images.unsplash.com/photo-1503376780353-7e6692767b70?ixlib=rb-4.0.3&auto=format&fit=crop&w=1950&q=80');
            background-size: cover;
            background-position: center;
            background-attachment: fixed;
        }
        
        .dashboard-header {
            background: var(--card-gradient);
            color: white;
            padding: 25px 0;
            margin-bottom: 30px;
            box-shadow: 0 4px 12px rgba(0,0,0,0.1);
        }
        
        .card {
            border-radius: 12px;
            box-shadow: 0 6px 15px rgba(0,0,0,0.08);
            border: none;
            margin-bottom: 25px;
            transition: transform 0.3s ease;
        }
        
        .card:hover {
            transform: translateY(-5px);
        }
        
        .card-header {
            background: var(--primary-color);
            color: white;
            border-radius: 12px 12px 0 0 !important;
            padding: 15px 20px;
            font-weight: 600;
        }
        
        .driver-card {
            border-left: 4px solid var(--secondary-color);
        }
        
        .vehicle-card {
            border-left: 4px solid var(--highlight-color);
        }
        
        .schedule-grid {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(140px, 1fr));
            gap: 15px;
            margin-top: 15px;
        }
        
        .schedule-day {
            background: #f8f9fa;
            border-radius: 8px;
            padding: 12px;
            text-align: center;
            box-shadow: 0 2px 5px rgba(0,0,0,0.05);
            transition: all 0.3s ease;
            border: 1px solid #e9ecef;
        }
        
        .schedule-day:hover {
            transform: translateY(-3px);
            box-shadow: 0 5px 10px rgba(0,0,0,0.1);
            background: linear-gradient(135deg, #3498db 0%, #2c3e50 100%);
            color: white;
        }
        
        .schedule-day.active {
            background: linear-gradient(135deg, #2ecc71 0%, #27ae60 100%);
            color: white;
            border-color: #27ae60;
        }
        
        .day-date {
            font-weight: 700;
            font-size: 1.1rem;
            margin-bottom: 5px;
        }
        
        .day-name {
            font-size: 0.85rem;
            text-transform: uppercase;
            letter-spacing: 1px;
            opacity: 0.9;
        }
        
        .stats-card {
            text-align: center;
            padding: 20px;
        }
        
        .stat-value {
            font-size: 2.2rem;
            font-weight: 700;
            color: var(--primary-color);
        }
        
        .stat-label {
            font-size: 0.9rem;
            text-transform: uppercase;
            letter-spacing: 1px;
            color: #6c757d;
        }
        
        .quarter-selector {
            background: white;
            border-radius: 10px;
            padding: 20px;
            box-shadow: 0 4px 10px rgba(0,0,0,0.05);
        }
        
        .driver-avatar {
            width: 80px;
            height: 80px;
            border-radius: 50%;
            background: var(--secondary-color);
            display: flex;
            align-items: center;
            justify-content: center;
            color: white;
            font-size: 2rem;
            font-weight: 700;
            margin: 0 auto 15px;
        }
        
        .vehicle-icon {
            width: 60px;
            height: 60px;
            border-radius: 50%;
            background: var(--highlight-color);
            display: flex;
            align-items: center;
            justify-content: center;
            color: white;
            font-size: 1.8rem;
            margin: 0 auto 15px;
        }
        
        .table th {
            background: var(--primary-color);
            color: white;
        }
        
        .quarter-info-box {
            background: white;
            border-radius: 12px;
            padding: 20px;
            box-shadow: 0 5px 15px rgba(0,0,0,0.08);
            margin-bottom: 25px;
        }
        
        .quarter-title {
            font-weight: 700;
            color: var(--primary-color);
            margin-bottom: 15px;
        }
    </style>
</head>
<body>
    <!-- Dashboard Header -->
    <header class="dashboard-header">
        <div class="container">
            <div class="d-flex justify-content-between align-items-center">
                <div>
                    <h1><i class="bi bi-clipboard-data"></i> Stage Chairman Dashboard</h1>
                    <p class="lead mb-0">Vehicle Schedule Tracking System</p>
                </div>
                <div class="d-flex align-items-center">
                    <div class="me-3">
                        <span class="badge bg-light text-dark p-2">
                            <i class="bi bi-calendar-check me-1"></i> <?= $selectedQuarter ?>
                        </span>
                    </div>
                    <div>
                        <button class="btn btn-light">
                            <i class="bi bi-person-circle me-1"></i> <?= $_SESSION['full_name'] ?? 'Chairman' ?>
                        </button>
                    </div>
                </div>
            </div>
        </div>
    </header>

    <div class="container pb-5">
        <!-- Back to Dashboard Button -->
        <div class="container mt-3 mb-4">
            <a href="chairman_dashboard.php" class="btn btn-outline-primary">
                <i class="bi bi-arrow-left"></i> Back to Chairman Dashboard
            </a>
        </div>

        <!-- Quarter Selection -->
        <div class="row mb-4">
            <div class="col-md-8">
                <div class="quarter-selector">
                    <div class="d-flex align-items-center">
                        <div class="flex-grow-1">
                            <h4 class="mb-3">Select Quarter to View</h4>
                            <form method="GET" class="d-flex">
                                <select name="quarter" class="form-select form-select-lg me-3">
                                    <?php foreach ($quarters as $q): ?>
                                    <option value="<?= $q ?>" <?= $q === $selectedQuarter ? 'selected' : '' ?>>
                                        <?= $q ?>
                                    </option>
                                    <?php endforeach; ?>
                                </select>
                                <button type="submit" class="btn btn-primary btn-lg">
                                    <i class="bi bi-arrow-right-circle"></i> Load Schedule
                                </button>
                            </form>
                        </div>
                        <div class="ms-4">
                            <div class="vehicle-icon">
                                <i class="bi bi-truck"></i>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
            <div class="col-md-4">
                <div class="card stats-card">
                    <div class="stat-value"><?= $vehicleCount ?></div>
                    <div class="stat-label">Assigned Vehicles</div>
                    <div class="mt-3">
                        <span class="badge bg-success">
                            <i class="bi bi-check-circle"></i> <?= $driverCount ?> Drivers
                        </span>
                    </div>
                </div>
            </div>
        </div>

        <!-- Quarter Information -->
        <div class="quarter-info-box">
            <div class="row">
                <div class="col-md-4 mb-4 mb-md-0">
                    <h5 class="text-primary">
                        <i class="bi bi-calendar-minus"></i> Selected Quarter
                    </h5>
                    <h3 class="fw-bold"><?= $selectedQuarter ?></h3>
                    <p class="mb-0">
                        Vehicle assignments and schedules for this period
                    </p>
                </div>
                <div class="col-md-4 mb-4 mb-md-0">
                    <h5 class="text-primary">
                        <i class="bi bi-calendar-check"></i> Scheduled Days
                    </h5>
                    <h3 class="fw-bold"><?= $totalDays ?> Days</h3>
                    <p class="mb-0">
                        Total operational days in this quarter
                    </p>
                </div>
                <div class="col-md-4">
                    <h5 class="text-primary">
                        <i class="bi bi-people"></i> Driver Coverage
                    </h5>
                    <h3 class="fw-bold"><?= $driverCount ?> Drivers</h3>
                    <p class="mb-0">
                        Assigned to <?= $vehicleCount ?> vehicles
                    </p>
                </div>
            </div>
        </div>

        <!-- Driver and Vehicle Assignments -->
        <h3 class="mb-4"><i class="bi bi-person-badge me-2"></i> Driver & Vehicle Assignments</h3>
        
        <?php if (!empty($assignments)): ?>
        <div class="row">
            <?php foreach ($assignments as $driver): 
                $initials = '';
                $nameParts = explode(' ', $driver['full_name']);
                foreach ($nameParts as $part) {
                    $initials .= strtoupper(substr($part, 0, 1));
                }
            ?>
            <div class="col-md-6">
                <div class="card driver-card h-100">
                    <div class="card-header d-flex justify-content-between align-items-center">
                        <span><i class="bi bi-person-circle me-2"></i> Driver Information</span>
                        <span class="badge bg-light text-dark"><?= count($driver['scheduled_days']) ?> days</span>
                    </div>
                    <div class="card-body">
                        <div class="text-center mb-4">
                            <div class="driver-avatar">
                                <?= $initials ?>
                            </div>
                            <h4><?= $driver['full_name'] ?></h4>
                            <p class="text-muted mb-0">License: <?= $driver['license_number'] ?></p>
                        </div>
                        
                        <div class="mb-4">
                            <h5><i class="bi bi-car-front me-2"></i> Assigned Vehicle</h5>
                            <?php if (!empty($driver['vehicle_type'])): ?>
                            <div class="d-flex align-items-center bg-light p-3 rounded">
                                <div class="bg-success text-white p-2 rounded-circle me-3">
                                    <i class="bi bi-truck"></i>
                                </div>
                                <div>
                                    <p class="mb-0 fw-bold"><?= $driver['vehicle_type'] ?></p>
                                    <p class="mb-0">Registration: <?= $driver['registration_number'] ?></p>
                                </div>
                            </div>
                            <?php else: ?>
                            <div class="alert alert-warning">
                                <i class="bi bi-exclamation-triangle"></i> No vehicle assigned
                            </div>
                            <?php endif; ?>
                        </div>
                        
                        <div>
                            <h5><i class="bi bi-calendar3 me-2"></i> Scheduled Days</h5>
                            <div class="schedule-grid">
                                <?php 
                                $today = new DateTime();
                                foreach ($driver['scheduled_days'] as $day): 
                                    $date = new DateTime($day);
                                    $isActive = ($date >= $today);
                                ?>
                                <div class="schedule-day <?= $isActive ? 'active' : '' ?>">
                                    <div class="day-date"><?= $date->format('d') ?></div>
                                    <div class="day-name"><?= $date->format('D') ?></div>
                                    <div class="month"><?= $date->format('M') ?></div>
                                </div>
                                <?php endforeach; ?>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
            <?php endforeach; ?>
        </div>
        <?php else: ?>
        <div class="alert alert-info text-center py-5">
            <i class="bi bi-info-circle fs-1"></i>
            <h4 class="mt-3">No Schedule Data Available</h4>
            <p class="mb-0">No vehicle assignments found for <?= $selectedQuarter ?>.</p>
        </div>
        <?php endif; ?>

        <!-- Quarterly Schedule Overview -->
        <?php if (!empty($assignments)): ?>
        <div class="row mt-4">
            <div class="col-12">
                <div class="card">
                    <div class="card-header">
                        <i class="bi bi-table me-2"></i> Quarterly Schedule Overview
                    </div>
                    <div class="card-body">
                        <div class="table-responsive">
                            <table class="table table-hover">
                                <thead>
                                    <tr>
                                        <th>Driver</th>
                                        <th>License Number</th>
                                        <th>Vehicle Type</th>
                                        <th>Registration</th>
                                        <th>Scheduled Days</th>
                                        <th>Status</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($assignments as $driver): 
                                        $initials = '';
                                        $nameParts = explode(' ', $driver['full_name']);
                                        foreach ($nameParts as $part) {
                                            $initials .= strtoupper(substr($part, 0, 1));
                                        }
                                    ?>
                                    <tr>
                                        <td>
                                            <div class="d-flex align-items-center">
                                                <div class="bg-primary text-white rounded-circle p-2 me-3">
                                                    <?= $initials ?>
                                                </div>
                                                <div>
                                                    <div class="fw-bold"><?= $driver['full_name'] ?></div>
                                                </div>
                                            </div>
                                        </td>
                                        <td><?= $driver['license_number'] ?></td>
                                        <td><?= $driver['vehicle_type'] ?? 'N/A' ?></td>
                                        <td><?= $driver['registration_number'] ?? 'N/A' ?></td>
                                        <td>
                                            <span class="badge bg-primary"><?= count($driver['scheduled_days']) ?> days</span>
                                        </td>
                                        <td>
                                            <span class="badge bg-success">Active</span>
                                        </td>
                                    </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
            </div>
        </div>
        <?php endif; ?>
    </div>

    <!-- Bootstrap JS Bundle with Popper -->
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>