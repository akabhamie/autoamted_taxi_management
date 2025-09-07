<?php
session_start();
require_once 'db_config.php';

// Verify driver is logged in
if (!isset($_SESSION['user_id']) || !isset($_SESSION['role']) || $_SESSION['role'] !== 'driver') {
    header('Location: login.php');
    exit();
}

// Create database connection
$mysqli = new mysqli('localhost', 'root', '', 'ATMS');
if ($mysqli->connect_error) {
    die("Connection failed: " . $mysqli->connect_error);
}

$driver_id = $_SESSION['user_id'];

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

// Function to get previous quarter
function getPreviousQuarter() {
    $month = date('n');
    $year = date('Y');
    
    if ($month >= 1 && $month <= 3) {
        return ['start' => ($year-1)."-10-01", 'end' => ($year-1)."-12-31", 'label' => "Q4-".($year-1)];
    } elseif ($month >= 4 && $month <= 6) {
        return ['start' => "$year-01-01", 'end' => "$year-03-31", 'label' => "Q1-$year"];
    } elseif ($month >= 7 && $month <= 9) {
        return ['start' => "$year-04-01", 'end' => "$year-06-30", 'label' => "Q2-$year"];
    } else {
        return ['start' => "$year-07-01", 'end' => "$year-09-30", 'label' => "Q3-$year"];
    }
}

// Function to generate schedule for upcoming quarter
function generateQuarterSchedule($mysqli) {
    // Get previous quarter dates
    $prevQuarter = getPreviousQuarter();
    $prevStart = $prevQuarter['start'];
    $prevEnd = $prevQuarter['end'];
    
    // Get upcoming quarter dates
    $currentQuarter = getCurrentQuarter();
    $upcomingStart = $currentQuarter['start'];
    $upcomingEnd = $currentQuarter['end'];
    $quarterLabel = $currentQuarter['label'];
    
    // Check if schedule already exists
    $checkStmt = $mysqli->prepare("SELECT COUNT(*) FROM driver_schedule WHERE quarter_label = ?");
    $checkStmt->bind_param("s", $quarterLabel);
    $checkStmt->execute();
    $count = 0;
    $checkStmt->bind_result($count);
    $checkStmt->fetch();
    $checkStmt->close();
    
    if ($count > 0) return; // Schedule already exists
    
    // Get token counts for drivers from previous quarter
    $tokenStmt = $mysqli->prepare("
        SELECT d.driver_id, COUNT(t.token_id) as token_count
        FROM drivers d
        LEFT JOIN queue_tokens t ON d.driver_id = t.driver_id 
            AND t.created_at BETWEEN ? AND ?
        GROUP BY d.driver_id
        ORDER BY token_count ASC
    ");
    $tokenStmt->bind_param("ss", $prevStart, $prevEnd);
    $tokenStmt->execute();
    $result = $tokenStmt->get_result();
    
    $drivers = [];
    while ($row = $result->fetch_assoc()) {
        $drivers[] = $row;
    }
    $tokenStmt->close();
    
    if (empty($drivers)) return;
    
    // Create date range for upcoming quarter
    $startDate = new DateTime($upcomingStart);
    $endDate = new DateTime($upcomingEnd);
    $interval = new DateInterval('P1D');
    $dateRange = new DatePeriod($startDate, $interval, $endDate->modify('+1 day'));
    
    $daysInQuarter = iterator_count($dateRange);
    $driversCount = count($drivers);
    
    // Assign drivers to days (drivers with fewer tokens get more days)
    $schedule = [];
    $driverIndex = 0;
    
    foreach ($dateRange as $date) {
        $driver = $drivers[$driverIndex];
        $schedule[] = [
            'driver_id' => $driver['driver_id'],
            'schedule_date' => $date->format('Y-m-d'),
            'quarter_label' => $quarterLabel
        ];
        
        // Move to next driver (prioritize drivers with fewer tokens)
        $driverIndex = ($driverIndex + 1) % $driversCount;
    }
    
    // Insert schedule into database
    $insertStmt = $mysqli->prepare("
        INSERT INTO driver_schedule (driver_id, schedule_date, quarter_label) 
        VALUES (?, ?, ?)
    ");
    
    foreach ($schedule as $entry) {
        $insertStmt->bind_param("iss", 
            $entry['driver_id'], 
            $entry['schedule_date'], 
            $entry['quarter_label']
        );
        $insertStmt->execute();
    }
    $insertStmt->close();
}

// Generate schedule for upcoming quarter if needed
generateQuarterSchedule($mysqli);

// Get driver details
$stmt = $mysqli->prepare("
    SELECT d.*, v.vehicle_type, v.registration_number
    FROM drivers d
    LEFT JOIN vehicles v ON d.driver_id = v.driver_id
    WHERE d.driver_id = ?
");
$stmt->bind_param("i", $driver_id);
$stmt->execute();
$driver = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$driver) {
    session_destroy();
    header('Location: login.php');
    exit();
}

// Get current quarter schedule for the driver
$quarter = getCurrentQuarter();
$quarterLabel = $quarter['label'];

$scheduleStmt = $mysqli->prepare("
    SELECT schedule_date 
    FROM driver_schedule 
    WHERE driver_id = ? AND quarter_label = ?
    ORDER BY schedule_date
");
$scheduleStmt->bind_param("is", $driver_id, $quarterLabel);
$scheduleStmt->execute();
$scheduledDays = $scheduleStmt->get_result()->fetch_all(MYSQLI_ASSOC);
$scheduleStmt->close();

$mysqli->close();

// Format scheduled days for display
$formattedSchedule = [];
foreach ($scheduledDays as $day) {
    $date = new DateTime($day['schedule_date']);
    $formattedSchedule[] = $date->format('M j, Y');
}

// Initialize variables
$error = $error ?? '';
$success = $success ?? '';
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Your Queue Position | Driver</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.0/font/bootstrap-icons.css">
    <style>
        :root {
            --primary-color: #3498db;
            --secondary-color: #2980b9;
            --accent-color: #e74c3c;
            --highlight-color: #2ecc71;
            --card-gradient: linear-gradient(135deg, #3498db 0%, #2c3e50 100%);
        }
        
        body {
            background-color: #f8f9fa;
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
            background: linear-gradient(rgba(255, 255, 255, 0.9), rgba(255, 255, 255, 0.9)), 
                        url('https://images.unsplash.com/photo-1503376780353-7e6692767b70?ixlib=rb-4.0.3&auto=format&fit=crop&w=1950&q=80');
            background-size: cover;
            background-position: center;
            background-attachment: fixed;
        }
        
        .schedule-card {
            border-radius: 15px;
            box-shadow: 0 10px 20px rgba(0,0,0,0.1);
            overflow: hidden;
            margin-bottom: 25px;
            border: none;
        }
        
        .schedule-header {
            background: var(--card-gradient);
            color: white;
            padding: 20px;
            border-radius: 15px 15px 0 0;
        }
        
        .schedule-body {
            background: white;
            padding: 25px;
            border-radius: 0 0 15px 15px;
        }
        
        .schedule-grid {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(120px, 1fr));
            gap: 15px;
            margin-top: 20px;
        }
        
        .schedule-day {
            background: #f8f9fa;
            border-radius: 10px;
            padding: 15px;
            text-align: center;
            box-shadow: 0 4px 8px rgba(0,0,0,0.05);
            transition: all 0.3s ease;
            border: 1px solid #e9ecef;
        }
        
        .schedule-day:hover {
            transform: translateY(-5px);
            box-shadow: 0 8px 15px rgba(0,0,0,0.1);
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
            font-size: 1.2rem;
            margin-bottom: 5px;
        }
        
        .day-name {
            font-size: 0.9rem;
            text-transform: uppercase;
            letter-spacing: 1px;
            opacity: 0.8;
        }
        
        .priority-info {
            background: white;
            border-radius: 12px;
            padding: 20px;
            box-shadow: 0 5px 15px rgba(0,0,0,0.08);
            margin-bottom: 25px;
        }
        
        .quarter-info {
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
        
        .priority-icon {
            width: 60px;
            height: 60px;
            border-radius: 50%;
            background: var(--card-gradient);
            display: flex;
            align-items: center;
            justify-content: center;
            margin: 0 auto 15px;
            color: white;
            font-size: 1.8rem;
        }
    </style>
</head>
<body>
    <div class="container py-4">
        <div class="text-center mb-4">
            <h1 class="display-5 fw-bold text-primary">
                <i class="bi bi-calendar-check"></i> Driver Schedule
            </h1>
            <p class="lead">Your scheduled days for the current quarter</p>
        </div>
        
        <!-- Schedule Card -->
        <div class="schedule-card">
            <div class="schedule-header">
                <div class="d-flex justify-content-between align-items-center">
                    <div>
                        <h3><i class="bi bi-calendar-range"></i> Current Quarter Schedule</h3>
                        <p class="mb-0">Your assigned days based on previous quarter performance</p>
                    </div>
                    <div class="quarter-title bg-white text-primary px-3 py-2 rounded-pill">
                        <?= $quarterLabel ?>
                    </div>
                </div>
            </div>
            <div class="schedule-body">
                <?php if (!empty($formattedSchedule)): ?>
                    <div class="schedule-grid">
                        <?php 
                        $today = new DateTime();
                        foreach ($formattedSchedule as $day): 
                            $dayDate = new DateTime($day);
                            $isActive = ($dayDate >= $today);
                        ?>
                            <div class="schedule-day <?= $isActive ? 'active' : '' ?>">
                                <div class="day-date"><?= $dayDate->format('d') ?></div>
                                <div class="day-name"><?= $dayDate->format('D') ?></div>
                                <div class="month"><?= $dayDate->format('M') ?></div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php else: ?>
                    <div class="alert alert-info text-center py-5">
                        <i class="bi bi-info-circle fs-1"></i>
                        <h4 class="mt-3">No Scheduled Days</h4>
                        <p class="mb-0">You don't have any scheduled days for this quarter.</p>
                    </div>
                <?php endif; ?>
            </div>
        </div>
        
        <!-- Priority System Information -->
        <div class="priority-info">
            <div class="row">
                <div class="col-md-8">
                    <h4 class="text-primary mb-4">
                        <i class="bi bi-star"></i> Priority Assignment System
                    </h4>
                    <p class="lead">
                        Our scheduling system prioritizes drivers who generated fewer tokens in the previous quarter.
                    </p>
                    
                    <div class="d-flex mb-3">
                        <div class="flex-shrink-0">
                            <i class="bi bi-1-circle fs-3 text-primary"></i>
                        </div>
                        <div class="flex-grow-1 ms-3">
                            <h5>Fair Rotation</h5>
                            <p class="mb-0">
                                Drivers are assigned days based on their token generation in the previous quarter. 
                                Those with fewer tokens get higher priority.
                            </p>
                        </div>
                    </div>
                    
                    <div class="d-flex mb-3">
                        <div class="flex-shrink-0">
                            <i class="bi bi-2-circle fs-3 text-primary"></i>
                        </div>
                        <div class="flex-grow-1 ms-3">
                            <h5>Quarterly Updates</h5>
                            <p class="mb-0">
                                The schedule is automatically regenerated every 6 months to ensure fairness 
                                and adapt to changing driver performance.
                            </p>
                        </div>
                    </div>
                    
                    <div class="d-flex">
                        <div class="flex-shrink-0">
                            <i class="bi bi-3-circle fs-3 text-primary"></i>
                        </div>
                        <div class="flex-grow-1 ms-3">
                            <h5>Transparent Process</h5>
                            <p class="mb-0">
                                The system operates independently from the current queue to ensure unbiased 
                                scheduling decisions.
                            </p>
                        </div>
                    </div>
                </div>
                <div class="col-md-4 d-flex align-items-center justify-content-center">
                    <div class="priority-icon">
                        <i class="bi bi-arrow-repeat"></i>
                    </div>
                </div>
            </div>
        </div>
        
        <!-- Quarter Information -->
        <div class="quarter-info">
            <div class="row">
                <div class="col-md-4 mb-4 mb-md-0">
                    <h5 class="text-primary">
                        <i class="bi bi-calendar-minus"></i> Previous Quarter
                    </h5>
                    <?php 
                    $prevQuarter = getPreviousQuarter();
                    $prevLabel = $prevQuarter['label'];
                    ?>
                    <h3 class="fw-bold"><?= $prevLabel ?></h3>
                    <p class="mb-0">
                        Token generation during this period determined your current schedule priority.
                    </p>
                </div>
                <div class="col-md-4 mb-4 mb-md-0">
                    <h5 class="text-primary">
                        <i class="bi bi-calendar"></i> Current Quarter
                    </h5>
                    <h3 class="fw-bold"><?= $quarterLabel ?></h3>
                    <p class="mb-0">
                        You have <strong><?= count($formattedSchedule) ?> days</strong> scheduled this quarter.
                    </p>
                </div>
                <div class="col-md-4">
                    <h5 class="text-primary">
                        <i class="bi bi-calendar-plus"></i> Next Schedule Update
                    </h5>
                    <?php
                    $nextUpdate = new DateTime();
                    $nextUpdate->modify('+6 months');
                    ?>
                    <h3 class="fw-bold"><?= $nextUpdate->format('M Y') ?></h3>
                    <p class="mb-0">
                        Your next schedule will be based on this quarter's token generation.
                    </p>
                </div>
            </div>
        </div>
        
        <div class="text-center mt-4">
            <a href="driver_dashboard.php" class="btn btn-primary btn-lg">
                <i class="bi bi-house-door"></i> Back to Dashboard
            </a>
        </div>
    </div>
    
    <!-- Bootstrap JS Bundle with Popper -->
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>