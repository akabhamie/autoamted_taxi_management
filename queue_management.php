<?php
session_start();
require_once 'db_config.php';
require_once 'tcpdf/tcpdf.php'; // TCPDF library for PDF generation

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
    SELECT c.*, s.stage_name, s.stage_id, p.park_name, 
           p.boundary_lat, p.boundary_lng, p.boundary_radius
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

// Get current queue for this chairman's stage
$queue = [];
$stmt = $mysqli->prepare("
    SELECT t.*, d.full_name AS driver_name, d.phone, d.license_number,
           v.vehicle_type, v.registration_number
    FROM queue_tokens t
    JOIN drivers d ON t.driver_id = d.driver_id
    LEFT JOIN vehicles v ON d.driver_id = v.driver_id
    WHERE t.stage_id = ? AND t.status = 'active'
    ORDER BY t.created_at ASC
");
$stmt->bind_param("i", $chairman['stage_id']);
$stmt->execute();
$queue = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
$stmt->close();

// Get recently completed tokens (last 24 hours)
$completed_tokens = [];
$stmt = $mysqli->prepare("
    SELECT t.*, d.full_name AS driver_name, v.vehicle_type, v.registration_number
    FROM queue_tokens t
    JOIN drivers d ON t.driver_id = d.driver_id
    LEFT JOIN vehicles v ON d.driver_id = v.driver_id
    WHERE t.stage_id = ? AND t.status = 'completed' 
    AND t.completed_at >= DATE_SUB(NOW(), INTERVAL 1 DAY)
    ORDER BY t.completed_at DESC
    LIMIT 50
");
$stmt->bind_param("i", $chairman['stage_id']);
$stmt->execute();
$completed_tokens = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
$stmt->close();

// Get token generation statistics for today (from queue_tokens)
$generation_stats = [];
$stmt = $mysqli->prepare("
    SELECT d.driver_id, d.full_name, d.license_number, 
           v.registration_number, COUNT(t.token_id) AS token_count
    FROM queue_tokens t
    JOIN drivers d ON t.driver_id = d.driver_id
    LEFT JOIN vehicles v ON d.driver_id = v.driver_id
    WHERE t.stage_id = ? AND DATE(t.created_at) = CURDATE()
    GROUP BY d.driver_id, d.full_name, d.license_number, v.registration_number
    ORDER BY token_count DESC
");
$stmt->bind_param("i", $chairman['stage_id']);
$stmt->execute();
$generation_stats = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
$stmt->close();

// Process form submissions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (isset($_POST['remove_from_queue'])) {
        try {
            $token_id = $_POST['token_id'];
            // Verify token belongs to this chairman's stage
            $stmt = $mysqli->prepare("
                SELECT * FROM queue_tokens 
                WHERE token_id = ? AND stage_id = ? AND status = 'active'
            ");
            $stmt->bind_param("ii", $token_id, $chairman['stage_id']);
            $stmt->execute();
            $token = $stmt->get_result()->fetch_assoc();
            $stmt->close();

            if (!$token) {
                throw new Exception('Invalid token or already processed');
            }

            // Update token status
            $stmt = $mysqli->prepare("
                UPDATE queue_tokens 
                SET status = 'completed', completed_at = NOW(), auto_removed = 0
                WHERE token_id = ?
            ");
            $stmt->bind_param("i", $token_id);

            if (!$stmt->execute()) {
                throw new Exception('Failed to remove from queue: ' . $stmt->error);
            }

            $stmt->close();

            // Log activity
            $log_stmt = $mysqli->prepare("
                INSERT INTO system_logs 
                (user_type, user_id, action, description)
                VALUES ('chairman', ?, ?, ?)
            ");
            $log_action = "Manually removed from queue";
            $log_desc = "Token: {$token['token_number']}";
            $log_stmt->bind_param("iss", $chairman_id, $log_action, $log_desc);
            $log_stmt->execute();
            $log_stmt->close();

            $success = "Driver removed from queue successfully!";

            // Refresh queue data
            $stmt = $mysqli->prepare("
                SELECT t.*, d.full_name AS driver_name, v.vehicle_type, v.registration_number
                FROM queue_tokens t
                JOIN drivers d ON t.driver_id = d.driver_id
                LEFT JOIN vehicles v ON d.driver_id = v.driver_id
                WHERE t.stage_id = ? AND t.status = 'active'
                ORDER BY t.created_at ASC
            ");
            $stmt->bind_param("i", $chairman['stage_id']);
            $stmt->execute();
            $queue = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
            $stmt->close();

        } catch (Exception $e) {
            $error = $e->getMessage();
        }
    }
    elseif (isset($_POST['generate_report'])) {
        try {
            $report_type = $_POST['report_type'];
            $date_range = $_POST['date_range'] ?? 'today';

            // Generate PDF report
            $pdf = new TCPDF(PDF_PAGE_ORIENTATION, PDF_UNIT, PDF_PAGE_FORMAT, true, 'UTF-8', false);
            $pdf->SetCreator('ATMS');
            $pdf->SetAuthor('Park Management System');
            $pdf->SetTitle('Token Generation Report');
            $pdf->SetSubject('Token Generation Statistics');
            $pdf->AddPage();
            $pdf->SetFont('helvetica', 'B', 16);
            $pdf->Cell(0, 10, 'Token Generation Report', 0, 1, 'C');
            $pdf->SetFont('helvetica', '', 12);
            $pdf->Cell(0, 10, 'Stage: ' . $chairman['stage_name'], 0, 1);
            $pdf->Cell(0, 10, 'Date: ' . date('F j, Y'), 0, 1);
            $pdf->Ln(10);

            // Generate content based on report type
            if ($report_type === 'daily_stats') {
                $pdf->SetFont('helvetica', 'B', 14);
                $pdf->Cell(0, 10, 'Token Generation Statistics', 0, 1);
                $pdf->SetFont('helvetica', '', 12);

                // Get stats for the selected date range
                $date_condition = "";
                if ($date_range === 'today') {
                    $date_condition = "AND DATE(t.created_at) = CURDATE()";
                } elseif ($date_range === 'week') {
                    $date_condition = "AND t.created_at >= DATE_SUB(CURDATE(), INTERVAL 7 DAY)";
                } elseif ($date_range === 'month') {
                    $date_condition = "AND t.created_at >= DATE_SUB(CURDATE(), INTERVAL 30 DAY)";
                }

                $stmt = $mysqli->prepare("
                    SELECT DATE(t.created_at) AS generation_date, 
                           d.full_name, d.license_number, 
                           v.registration_number, COUNT(t.token_id) AS token_count
                    FROM queue_tokens t
                    JOIN drivers d ON t.driver_id = d.driver_id
                    LEFT JOIN vehicles v ON d.driver_id = v.driver_id
                    WHERE t.stage_id = ? $date_condition
                    GROUP BY generation_date, d.driver_id, d.full_name, d.license_number, v.registration_number
                    ORDER BY generation_date DESC, token_count DESC
                ");
                $stmt->bind_param("i", $chairman['stage_id']);
                $stmt->execute();
                $report_data = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
                $stmt->close();

                // Create table header
                $pdf->SetFillColor(220, 220, 220);
                $pdf->Cell(40, 7, 'Date', 1, 0, 'C', 1);
                $pdf->Cell(50, 7, 'Driver Name', 1, 0, 'C', 1);
                $pdf->Cell(30, 7, 'License', 1, 0, 'C', 1);
                $pdf->Cell(30, 7, 'Vehicle', 1, 0, 'C', 1);
                $pdf->Cell(40, 7, 'Token Count', 1, 1, 'C', 1);

                // Fill table
                $pdf->SetFont('helvetica', '', 10);
                foreach ($report_data as $row) {
                    $pdf->Cell(40, 6, date('M j', strtotime($row['generation_date'])), 1);
                    $pdf->Cell(50, 6, $row['full_name'], 1);
                    $pdf->Cell(30, 6, $row['license_number'], 1);
                    $pdf->Cell(30, 6, $row['registration_number'] ?? 'N/A', 1);
                    $pdf->Cell(40, 6, $row['token_count'], 1, 1);
                }
            }

            // Output PDF
            $pdf->Output('token_report_' . date('Ymd') . '.pdf', 'D');
            exit();

        } catch (Exception $e) {
            $error = $e->getMessage();
        }
    }
    // NEW: Search driver performance by registration number
    elseif (isset($_POST['search_driver'])) {
        $registration_number = trim($_POST['registration_number']);

        try {
            if (empty($registration_number)) {
                throw new Exception("Please enter a registration number");
            }

            // Get driver details and token statistics
            $stmt = $mysqli->prepare("
                SELECT d.driver_id, d.full_name, d.license_number, 
                       v.registration_number, 
                       COUNT(t.token_id) AS total_tokens,
                       MAX(t.created_at) AS last_token_date
                FROM drivers d
                JOIN vehicles v ON d.driver_id = v.driver_id
                LEFT JOIN queue_tokens t ON d.driver_id = t.driver_id AND t.stage_id = ?
                WHERE UPPER(v.registration_number) = UPPER(?)
                GROUP BY d.driver_id, d.full_name, d.license_number, v.registration_number
            ");
            $stmt->bind_param("is", $chairman['stage_id'], $registration_number);
            $stmt->execute();
            $driver_performance = $stmt->get_result()->fetch_assoc();
            $stmt->close();

            if (!$driver_performance) {
                throw new Exception("No driver found with registration number: " . htmlspecialchars($registration_number));
            }

            // Get daily token counts
            $stmt = $mysqli->prepare("
                SELECT DATE(t.created_at) AS token_date, COUNT(t.token_id) AS token_count
                FROM queue_tokens t
                JOIN drivers d ON t.driver_id = d.driver_id
                JOIN vehicles v ON d.driver_id = v.driver_id
                WHERE t.stage_id = ? AND UPPER(v.registration_number) = UPPER(?)
                GROUP BY token_date
                ORDER BY token_date ASC
            ");
            $stmt->bind_param("is", $chairman['stage_id'], $registration_number);
            $stmt->execute();
            $daily_counts = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
            $stmt->close();

            // Store results for display
            $search_results = [
                'driver' => $driver_performance,
                'daily_counts' => $daily_counts
            ];

        } catch (Exception $e) {
            $error = $e->getMessage();
        }
    }
    // NEW: Clear recent activity
    elseif (isset($_POST['clear_recent_activity'])) {
        // Remove completed tokens for this stage in the last 24 hours
        $stmt = $mysqli->prepare("
            DELETE FROM queue_tokens 
            WHERE stage_id = ? AND status = 'completed' 
            AND completed_at >= DATE_SUB(NOW(), INTERVAL 1 DAY)
        ");
        $stmt->bind_param("i", $chairman['stage_id']);
        $stmt->execute();
        $stmt->close();
        $success = "Recent activities cleared!";
        // Refresh completed_tokens
        $stmt = $mysqli->prepare("
            SELECT t.*, d.full_name AS driver_name, v.vehicle_type, v.registration_number
            FROM queue_tokens t
            JOIN drivers d ON t.driver_id = d.driver_id
            LEFT JOIN vehicles v ON d.driver_id = v.driver_id
            WHERE t.stage_id = ? AND t.status = 'completed' 
            AND t.completed_at >= DATE_SUB(NOW(), INTERVAL 1 DAY)
            ORDER BY t.completed_at DESC
            LIMIT 50
        ");
        $stmt->bind_param("i", $chairman['stage_id']);
        $stmt->execute();
        $completed_tokens = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $stmt->close();
    }
}

$mysqli->close();

// Initialize variables
$error = $error ?? '';
$success = $success ?? '';
$search_results = $search_results ?? null; // NEW: For search results
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Chairman Queue Dashboard</title>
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
            border-radius: 1rem 0 0 1rem;
            min-height: 100vh;
            box-shadow: 4px 0 18px rgba(44,62,80,0.10);
            width: 260px;
            transition: all 0.3s;
            display: flex;
            flex-direction: column;
            align-items: stretch;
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
            letter-spacing: 0.5px;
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
            font-size: 0.9rem;
            font-weight: 500;
            box-shadow: 0 1px 4px rgba(52,152,219,0.10);
        }
        
        .sidebar .nav {
            margin-bottom: 2rem;
        }
        
        .sidebar .nav-link {
            color: #e0e6ed;
            font-weight: 500;
            border-radius: 8px;
            margin-bottom: 0.5rem;
            padding: 0.75rem 1rem;
            display: flex;
            align-items: center;
            transition: background 0.2s, color 0.2s, transform 0.2s;
            font-size: 1.05rem;
            letter-spacing: 0.2px;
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
            transform: translateX(6px) scale(1.03);
            box-shadow: 0 2px 8px rgba(52,152,219,0.08);
        }
        
        .sidebar hr {
            border-color: rgba(255,255,255,0.08);
            margin: 1.5rem 0;
        }
        
        .sidebar .dropdown-toggle {
            color: #fff;
            font-weight: 600;
            display: flex;
            align-items: center;
            gap: 0.5rem;
        }
        
        .sidebar .dropdown-toggle img,
        .sidebar .dropdown-toggle .bg-secondary {
            width: 32px;
            height: 32px;
            border-radius: 50%;
            object-fit: cover;
            margin-right: 8px;
        }
        
        .sidebar .dropdown-menu {
            background: #232b36;
            border: none;
            border-radius: 0.5rem;
            box-shadow: 0 4px 16px rgba(44,62,80,0.15);
        }
        
        .sidebar .dropdown-item {
            color: #e0e6ed;
            font-size: 1rem;
            border-radius: 0.3rem;
            transition: background 0.2s;
        }
        
        .sidebar .dropdown-item:hover {
            background: var(--highlight-color);
            color: #fff;
        }
        
        @media (max-width: 991px) {
            .sidebar {
                border-radius: 0;
                width: 100vw;
                min-height: auto;
                flex-direction: row;
                align-items: flex-start;
                padding: 1rem 0.5rem;
            }
            .sidebar .user-profile {
                display: none;
            }
            .sidebar .nav {
                flex-direction: row;
                gap: 0.5rem;
            }
            .sidebar .nav-link {
                padding: 0.5rem 0.75rem;
                font-size: 1rem;
                margin-bottom: 0;
            }
            .sidebar hr, .sidebar .dropdown {
                display: none;
            }
        }

        /* NEW: Add styles for search results */
.performance-card {
    border: 1px solid #dee2e6;
    border-radius: 0.5rem;
    padding: 1.5rem;
    margin-top: 1.5rem;
    background-color: #f8f9fa;
}
.performance-header {
    border-bottom: 2px solid #0d6efd;
    padding-bottom: 0.75rem;
    margin-bottom: 1.25rem;
}
.stats-grid {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
    gap: 1.5rem;
    margin-bottom: 1.5rem;
}
.stat-card {
    background: white;
    border-radius: 0.5rem;
    padding: 1rem;
    box-shadow: 0 0.125rem 0.25rem rgba(0,0,0,0.075);
    text-align: center;
}
.stat-value {
    font-size: 1.75rem;
    font-weight: 700;
    color: #0d6efd;
}
.stat-label {
    font-size: 0.9rem;
    color: #6c757d;
}
    </style>
</head>
<body>
    <div class="d-flex">
        <!-- Sidebar -->
        <div class="sidebar d-flex flex-column flex-shrink-0 p-3" style="width: 250px; min-height: 100vh;">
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
                    <a href="chairman_dashboard.php" class="nav-link<?= basename($_SERVER['PHP_SELF']) == 'chairman_dashboard.php' ? ' active' : '' ?>">
                        <i class="bi bi-speedometer2"></i>
                        Dashboard
                    </a>
                </li>
                <?php if (isset($stage) && $stage): ?>
                    <li class="nav-item">
                        <a href="my_stage.php" class="nav-link<?= basename($_SERVER['PHP_SELF']) == 'my_stage.php' ? ' active' : '' ?>">
                            <i class="bi bi-geo-alt"></i>
                            My Stage
                        </a>
                    </li>
                    <li class="nav-item">
                        <a href="manage_drivers.php" class="nav-link<?= basename($_SERVER['PHP_SELF']) == 'manage_drivers.php' ? ' active' : '' ?>">
                            <i class="bi bi-people-fill"></i>
                            Manage Drivers
                        </a>
                    </li>
                <?php endif; ?>
                <li class="nav-item">
                    <a href="queue_management.php" class="nav-link<?= basename($_SERVER['PHP_SELF']) == 'queue_management.php' ? ' active' : '' ?>">
                        <i class="bi bi-file-earmark-bar-graph"></i>
                        Reports
                    </a>
                </li>
                <li class="nav-item">
                    <a href="profile.php" class="nav-link<?= basename($_SERVER['PHP_SELF']) == 'profile.php' ? ' active' : '' ?>">
                        <i class="bi bi-person"></i>
                        My Profile
                    </a>
                </li>
            </ul>
            <hr>
            <div class="dropdown">
                <a href="#" class="d-flex align-items-center text-white text-decoration-none dropdown-toggle" data-bs-toggle="dropdown">
                    <?php if ($chairman['photo']): ?>
                        <img src="<?= htmlspecialchars($chairman['photo']) ?>" width="32" height="32" class="rounded-circle me-2">
                    <?php else: ?>
                        <div class="bg-secondary rounded-circle d-flex align-items-center justify-content-center me-2" style="width: 32px; height: 32px;">
                            <?= strtoupper(substr($chairman['full_name'], 0, 1)) ?>
                        </div>
                    <?php endif; ?>
                    <strong><?= htmlspecialchars(explode(' ', $chairman['full_name'])[0]) ?></strong>
                </a>
                <ul class="dropdown-menu dropdown-menu-dark text-small shadow">
                    <li><a class="dropdown-item" href="profile.php">Profile</a></li>
                    <li><hr class="dropdown-divider"></li>
                    <li><a class="dropdown-item" href="logout.php">Sign out</a></li>
                </ul>
            </div>
        </div>
        <!-- Main Content -->
        <div class="flex-grow-1">
            <div class="container-fluid py-4">
                <div class="d-flex justify-content-between flex-wrap flex-md-nowrap align-items-center pt-3 pb-2 mb-3 border-bottom">
                    <h1 class="h2">Queue Management</h1>
                    <div class="btn-toolbar mb-2 mb-md-0">
                        <div class="btn-group me-2">
                            <button type="button" class="btn btn-sm btn-outline-secondary" onclick="window.print()">
                                <i class="bi bi-printer"></i> Print
                            </button>
                            <button type="button" class="btn btn-sm btn-outline-secondary" onclick="location.reload()">
                                <i class="bi bi-arrow-clockwise"></i> Refresh
                            </button>
                        </div>
                    </div>
                </div>
                <?php if ($error): ?>
                    <div class="alert alert-danger"><?= htmlspecialchars($error) ?></div>
                <?php endif; ?>
                <?php if ($success): ?>
                    <div class="alert alert-success"><?= htmlspecialchars($success) ?></div>
                <?php endif; ?>
                <div class="row mb-4">
                    <div class="col-md-12">
                        <div class="card stage-info-card">
                            <div class="card-body">
                                <div class="row">
                                    <div class="col-md-6">
                                        <h5 class="card-title">Stage Information</h5>
                                        <p class="card-text">
                                            <strong>Stage:</strong> <?= htmlspecialchars($chairman['stage_name']) ?><br>
                                            <strong>Park:</strong> <?= htmlspecialchars($chairman['park_name']) ?><br>
                                            <strong>Boundary:</strong> 
                                            <?= round($chairman['boundary_lat'], 6) ?>, <?= round($chairman['boundary_lng'], 6) ?>
                                            (Radius: <?= $chairman['boundary_radius'] ?>m)
                                        </p>
                                    </div>
                                    <div class="col-md-6">
                                        <h5 class="card-title">Queue Statistics</h5>
                                        <p class="card-text">
                                            <strong>Current Queue:</strong> <?= count($queue) ?> drivers<br>
                                            <strong>Processed Today:</strong> <?= count($completed_tokens) ?> tokens<br>
                                            <strong>Chairman:</strong> <?= htmlspecialchars($chairman['full_name']) ?>
                                        </p>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
                <div class="row">
                    <!-- Current Queue -->
                    <div class="col-md-8">
                        <div class="card">
                            <div class="queue-header">
                                <h5 class="mb-0">
                                    <i class="bi bi-list-ol"></i> Current Queue (<?= count($queue) ?>)
                                </h5>
                            </div>
                            <div class="card-body">
                                <?php if (!empty($queue)): ?>
                                    <div class="list-group">
                                        <?php foreach ($queue as $index => $item): ?>
                                            <div class="list-group-item queue-item <?= $index === 0 ? 'current-serving' : '' ?>">
                                                <div class="d-flex w-100 justify-content-between">
                                                    <div class="d-flex align-items-center">
                                                        <span class="badge bg-primary position-badge me-3">#<?= $index + 1 ?></span>
                                                        <div>
                                                            <h6 class="mb-1"><?= htmlspecialchars($item['driver_name']) ?></h6>
                                                            <small class="text-muted">
                                                                <?= htmlspecialchars($item['vehicle_type']) ?> (<?= htmlspecialchars($item['registration_number']) ?>)
                                                                <br>License: <?= htmlspecialchars($item['license_number']) ?>
                                                            </small>
                                                        </div>
                                                    </div>
                                                    <div class="text-end">
                                                        <span class="badge bg-secondary token-badge mb-2"><?= htmlspecialchars($item['token_number']) ?></span>
                                                        <form method="POST" class="d-inline">
                                                            <input type="hidden" name="token_id" value="<?= $item['token_id'] ?>">
                                                            <!-- <button type="submit" name="remove_from_queue" class="btn btn-sm btn-danger">
                                                                <i class="bi bi-person-dash"></i> Remove
                                                            </button> -->
                                                        </form>
                                                    </div>
                                                </div>
                                                <small class="text-muted">
                                                    Joined: <?= date('M j, g:i A', strtotime($item['created_at'])) ?>
                                                    <?php if ($index === 0): ?>
                                                        <span class="badge bg-success ms-2">Currently Serving</span>
                                                    <?php endif; ?>
                                                </small>
                                            </div>
                                        <?php endforeach; ?>
                                    </div>
                                <?php else: ?>
                                    <div class="alert alert-info">
                                        <i class="bi bi-info-circle"></i> No drivers currently in queue.
                                    </div>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>
                    <!-- Recent Activity -->
                    <div class="col-md-4">
                        <div class="card">
                            <div class="card-header bg-secondary text-white d-flex justify-content-between align-items-center">
                                <h5 class="mb-0"><i class="bi bi-clock-history"></i> Recent Activity</h5>
                                <form method="POST" onsubmit="return confirm('Are you sure you want to clear all recent activities?');" class="mb-0">
                                    <button type="submit" name="clear_recent_activity" class="btn btn-white border-white text-dark btn-sm bg-white">
                                        <i class="bi bi-trash"></i> Clear
                                    </button>
                                </form>
                            </div>
                            <div class="card-body recent-tokens">
                                <?php if (!empty($completed_tokens)): ?>
                                    <ul class="list-group list-group-flush">
                                        <?php foreach ($completed_tokens as $token): ?>
                                            <li class="list-group-item <?= isset($token['auto_removed']) && $token['auto_removed'] ? 'auto-removed' : '' ?>">
                                                <div class="d-flex w-100 justify-content-between">
                                                    <div>
                                                        <h6 class="mb-1"><?= htmlspecialchars($token['driver_name']) ?></h6>
                                                        <small><?= htmlspecialchars($token['vehicle_type']) ?></small>
                                                    </div>
                                                    <span class="badge bg-secondary"><?= htmlspecialchars($token['token_number']) ?></span>
                                                </div>
                                                <small class="text-muted">
                                                    <?= date('g:i A', strtotime($token['completed_at'])) ?>
                                                    <?php if (isset($token['auto_removed']) && $token['auto_removed']): ?>
                                                        <span class="badge bg-warning text-dark">Auto-removed</span>
                                                    <?php elseif (isset($token['manually_removed']) && $token['manually_removed']): ?>
                                                        <span class="badge bg-info text-dark">Manually removed</span>
                                                    <?php else: ?>
                                                        <span class="badge bg-success">Completed</span>
                                                    <?php endif; ?>
                                                </small>
                                            </li>
                                        <?php endforeach; ?>
                                    </ul>
                                <?php else: ?>
                                    <div class="alert alert-info">
                                        <i class="bi bi-info-circle"></i> No recent activity to display.
                                    </div>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>
                </div>
                <!-- Report Generation Form -->
                <div class="card mt-4">
                    <div class="card-header bg-primary text-white">
                        <h5 class="mb-0"><i class="bi bi-file-earmark-pdf"></i> Generate Report</h5>
                    </div>
                    <div class="card-body">
                        <form method="POST">
                            <div class="mb-3">
                                <label for="report_type" class="form-label">Report Type</label>
                                <select class="form-select" id="report_type" name="report_type" required>
                                    <option value="daily_stats">Token Generation Statistics</option>
                                </select>
                            </div>
                            <div class="mb-3">
                                <label for="date_range" class="form-label">Date Range</label>
                                <select class="form-select" id="date_range" name="date_range">
                                    <option value="today">Today</option>
                                    <option value="week">Last 7 Days</option>
                                    <option value="month">Last 30 Days</option>
                                </select>
                            </div>
                            <div class="d-grid">
                                <button type="submit" name="generate_report" class="btn btn-primary">
                                    <i class="bi bi-download"></i> Download PDF Report
                                </button>
                            </div>
                        </form>
                    </div>
                </div>
                <!-- NEW: Driver Performance Search Section -->
                <div class="card mt-4">
                    <div class="card-header bg-info text-white">
                        <h5 class="mb-0"><i class="bi bi-search"></i> Search Driver Performance</h5>
                    </div>
                    <div class="card-body">
                        <form method="POST">
                            <div class="mb-3">
                                <label for="registration_number" class="form-label">Vehicle Registration Number</label>
                                <input type="text" class="form-control" id="registration_number" 
                                       name="registration_number" placeholder="Enter registration number" required>
                            </div>
                            <div class="d-grid">
                                <button type="submit" name="search_driver" class="btn btn-info">
                                    <i class="bi bi-search"></i> Search Driver Performance
                                </button>
                            </div>
                        </form>

                        <?php if (isset($search_results)): ?>
                            <div class="performance-card mt-4">
                                <div class="performance-header">
                                    <h4 class="mb-0">
                                        <i class="bi bi-person-badge"></i> 
                                        <?= htmlspecialchars($search_results['driver']['full_name']) ?>
                                    </h4>
                                </div>
                                
                                <div class="stats-grid">
                                    <div class="stat-card">
                                        <div class="stat-value"><?= $search_results['driver']['total_tokens'] ?></div>
                                        <div class="stat-label">Total Tokens</div>
                                    </div>
                                    <div class="stat-card">
                                        <div class="stat-value">
                                            <?= $search_results['driver']['license_number'] ?>
                                        </div>
                                        <div class="stat-label">License Number</div>
                                    </div>
                                    <div class="stat-card">
                                        <div class="stat-value">
                                            <?= $search_results['driver']['registration_number'] ?>
                                        </div>
                                        <div class="stat-label">Registration Number</div>
                                    </div>
                                    <div class="stat-card">
                                        <div class="stat-value">
                                            <?= $search_results['driver']['last_token_date'] 
                                                ? date('M j, Y', strtotime($search_results['driver']['last_token_date'])) 
                                                : 'N/A' ?>
                                        </div>
                                        <div class="stat-label">Last Token Date</div>
                                    </div>
                                </div>

                                <h5 class="mt-4 mb-3">Daily Token Generation</h5>
                                <?php if (!empty($search_results['daily_counts'])): ?>
                                    <div class="table-responsive">
                                        <table class="table table-striped">
                                            <thead>
                                                <tr>
                                                    <th>Date</th>
                                                    <th>Tokens Generated</th>
                                                </tr>
                                            </thead>
                                            <tbody>
                                                <?php foreach ($search_results['daily_counts'] as $count): ?>
                                                    <tr>
                                                        <td><?= date('M j, Y', strtotime($count['token_date'])) ?></td>
                                                        <td><?= $count['token_count'] ?></td>
                                                    </tr>
                                                <?php endforeach; ?>
                                            </tbody>
                                        </table>
                                    </div>
                                <?php else: ?>
                                    <div class="alert alert-info">
                                        <i class="bi bi-info-circle"></i> No token generation records found for this driver
                                    </div>
                                <?php endif; ?>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>
                <!-- NEW: Clear Recent Activities Button -->
                <!-- <div class="d-flex justify-content-end mb-2">
                    <form method="POST" onsubmit="return confirm('Are you sure you want to clear all recent activities?');">
                        <button type="submit" name="clear_recent_activity" class="btn btn-outline-danger btn-sm">
                            <i class="bi bi-trash"></i> Clear Recent Activities
                        </button>
                    </form>
                </div> -->
            </div>
        </div>
    </div>
    <!-- Bootstrap JS Bundle with Popper -->
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <!-- Auto-refresh script -->
    <script>
        // Refresh the page every 5 minutes (300000 milliseconds)
        setTimeout(function(){
            location.reload();
        }, 300000);
    </script>
</body>
</html>