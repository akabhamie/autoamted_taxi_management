<?php
// secretary_report.php
session_start();
require_once 'db_config.php';

// Verify secretary is logged in
if (!isset($_SESSION['user_id']) || !isset($_SESSION['role']) || $_SESSION['role'] !== 'secretary') {
    header('Location: login.php');
    exit();
}

// Create database connection
$mysqli = new mysqli('localhost', 'root', '', 'ATMS');
if ($mysqli->connect_error) {
    die("Connection failed: " . $mysqli->connect_error);
}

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

// Default report parameters
$report_type = $_POST['report_type'] ?? 'daily';
$date_range = $_POST['date_range'] ?? 'week';
$park_id = $_POST['park_id'] ?? 0; // 0 means all parks

// Calculate date range based on selection
$date_condition = "";
$date_label = "";
switch ($date_range) {
    case 'today':
        $date_condition = "AND DATE(t.created_at) = CURDATE()";
        $date_label = "Today";
        break;
    case 'week':
        $date_condition = "AND t.created_at >= DATE_SUB(CURDATE(), INTERVAL 7 DAY)";
        $date_label = "Last 7 Days";
        break;
    case 'month':
        $date_condition = "AND t.created_at >= DATE_SUB(CURDATE(), INTERVAL 30 DAY)";
        $date_label = "Last 30 Days";
        break;
    case 'quarter':
        $date_condition = "AND t.created_at >= DATE_SUB(CURDATE(), INTERVAL 90 DAY)";
        $date_label = "Last Quarter";
        break;
}

// Get parks for selection dropdown
$parks = [];
$park_stmt = $mysqli->prepare("SELECT park_id, park_name FROM parks");
$park_stmt->execute();
$park_result = $park_stmt->get_result();
while ($row = $park_result->fetch_assoc()) {
    $parks[] = $row;
}
$park_stmt->close();

// Get token generation statistics
$stats = [];
$park_condition = $park_id ? "AND p.park_id = ?" : "";

if ($report_type === 'daily') {
    // Daily statistics
    $stmt = $mysqli->prepare("
        SELECT p.park_name, s.stage_name, 
               DATE(t.created_at) AS stat_date,
               COUNT(t.token_id) AS token_count
        FROM queue_tokens t
        JOIN stages s ON t.stage_id = s.stage_id
        JOIN parks p ON s.park_id = p.park_id
        WHERE 1 $date_condition $park_condition
        GROUP BY p.park_id, s.stage_id, stat_date
        ORDER BY p.park_name, s.stage_name, stat_date DESC
    ");
    
    if ($park_id) {
        $stmt->bind_param("i", $park_id);
    }
} else {
    // Stage summary
    $stmt = $mysqli->prepare("
        SELECT p.park_name, s.stage_name, 
               COUNT(t.token_id) AS token_count,
               AVG(TIMESTAMPDIFF(MINUTE, t.created_at, t.completed_at)) AS avg_wait_time
        FROM queue_tokens t
        JOIN stages s ON t.stage_id = s.stage_id
        JOIN parks p ON s.park_id = p.park_id
        WHERE 1 $date_condition $park_condition
        GROUP BY p.park_id, s.stage_id
        ORDER BY token_count DESC
    ");
    
    if ($park_id) {
        $stmt->bind_param("i", $park_id);
    }
}

$stmt->execute();
$stats = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
$stmt->close();

// Prepare data for charts
$chart_data = [];
$stage_chart_data = [];

if ($report_type === 'daily') {
    // Organize daily data for charting
    $daily_data = [];
    foreach ($stats as $row) {
        $key = $row['park_name'] . ' - ' . $row['stage_name'];
        if (!isset($daily_data[$key])) {
            $daily_data[$key] = [
                'label' => $key,
                'data' => []
            ];
        }
        $daily_data[$key]['data'][$row['stat_date']] = $row['token_count'];
    }
    
    // Get unique dates and sort them
    $all_dates = [];
    foreach ($stats as $row) {
        $all_dates[$row['stat_date']] = $row['stat_date'];
    }
    ksort($all_dates);
    
    // Prepare chart data format
    $chart_labels = array_values($all_dates);
    $chart_datasets = [];
    
    foreach ($daily_data as $stage => $data) {
        $dataset = [
            'label' => $stage,
            'data' => [],
            'borderColor' => sprintf('rgb(%d, %d, %d)', rand(50, 200), rand(50, 200), rand(50, 200)),
            'backgroundColor' => 'rgba(0, 0, 0, 0.1)',
            'tension' => 0.1,
            'fill' => false
        ];
        
        foreach ($chart_labels as $date) {
            $dataset['data'][] = $data['data'][$date] ?? 0;
        }
        
        $chart_datasets[] = $dataset;
    }
    
    $chart_data = [
        'labels' => $chart_labels,
        'datasets' => $chart_datasets
    ];
} else {
    // Prepare stage summary data for bar chart
    $stage_labels = [];
    $token_data = [];
    $wait_time_data = [];
    
    foreach ($stats as $row) {
        $stage_labels[] = $row['stage_name'] . "\n(" . $row['park_name'] . ")";
        $token_data[] = $row['token_count'];
        $wait_time_data[] = $row['avg_wait_time'] ? round($row['avg_wait_time'], 1) : 0;
    }
    
    $stage_chart_data = [
        'labels' => $stage_labels,
        'datasets' => [
            [
                'label' => 'Tokens Generated',
                'data' => $token_data,
                'backgroundColor' => 'rgba(54, 162, 235, 0.5)',
                'borderColor' => 'rgba(54, 162, 235, 1)',
                'borderWidth' => 1
            ],
            [
                'label' => 'Avg Wait Time (min)',
                'data' => $wait_time_data,
                'backgroundColor' => 'rgba(255, 99, 132, 0.5)',
                'borderColor' => 'rgba(255, 99, 132, 1)',
                'borderWidth' => 1,
                'type' => 'line',
                'yAxisID' => 'y1'
            ]
        ]
    ];
}

$mysqli->close();
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Stage Performance Report | Park Secretary</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.0/font/bootstrap-icons.css">
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
    <style>
        :root {
            --primary-color: #1a535c;
            --secondary-color: #4ecdc4;
            --accent-color: #ff6b6b;
            --highlight-color: #ffe66d;
            --sidebar-gradient: linear-gradient(180deg, #1a535c 0%, #0d2b33 100%);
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
            box-shadow: 4px 0 18px rgba(26,83,92,0.15);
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
            box-shadow: 0 2px 8px rgba(26,83,92,0.15);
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
            background: var(--secondary-color);
            color: #1a535c;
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
            background: rgba(78, 205, 196, 0.2);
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
        
        .chart-container {
            background: white;
            border-radius: 10px;
            padding: 20px;
            box-shadow: 0 4px 12px rgba(0,0,0,0.05);
            margin-bottom: 20px;
        }
        
        .report-title {
            color: var(--primary-color);
            border-bottom: 2px solid var(--secondary-color);
            padding-bottom: 10px;
            margin-bottom: 20px;
        }
        
        .performance-table th {
            background: var(--primary-color);
            color: white;
        }
        
        .highlight-row {
            background-color: rgba(78, 205, 196, 0.1) !important;
            font-weight: 600;
        }
        
        .btn-primary {
            background-color: var(--primary-color);
            border-color: var(--primary-color);
        }
        
        .btn-primary:hover {
            background-color: #0d2b33;
            border-color: #0d2b33;
        }
        
        .btn-info {
            background-color: var(--secondary-color);
            border-color: var(--secondary-color);
            color: #1a535c;
        }
        
        .btn-info:hover {
            background-color: #3ab4ac;
            border-color: #3ab4ac;
            color: #0d2b33;
        }
        
        .filter-card {
            background: white;
            border-radius: 10px;
            padding: 20px;
            box-shadow: 0 4px 12px rgba(0,0,0,0.05);
            margin-bottom: 20px;
        }
        
        .info-badge {
            background: var(--secondary-color);
            color: var(--primary-color);
        }
    </style>
</head>
<body>
    <div class="d-flex">
        <!-- Sidebar -->
        <div class="sidebar d-flex flex-column flex-shrink-0 p-3">
            <div class="user-profile">
                <?php if ($secretary['photo']): ?>
                    <img src="<?= htmlspecialchars($secretary['photo']) ?>" alt="Profile">
                <?php else: ?>
                    <img src="https://ui-avatars.com/api/?name=<?= urlencode($secretary['full_name']) ?>&background=1a535c&color=fff" alt="Profile">
                <?php endif; ?>
                <h5><?= htmlspecialchars($secretary['full_name']) ?></h5>
                <p>Park Secretary</p>
                <span class="badge badge-role">ID: <?= htmlspecialchars($secretary['badge_number']) ?></span>
            </div>
            <ul class="nav nav-pills flex-column mb-auto mt-3">
                <li class="nav-item">
                    <a href="park_secretary.php" class="nav-link">
                        <i class="bi bi-speedometer2"></i>
                        Dashboard
                    </a>
                </li>
                <li class="nav-item">
                    <a href="secretary_report.php" class="nav-link active">
                        <i class="bi bi-bar-chart-line"></i>
                        Performance Reports
                    </a>
                </li>
            </ul>
            <hr>
        </div>
        
        <!-- Main Content -->
        <div class="flex-grow-1 p-4">
            <div class="d-flex justify-content-between align-items-center mb-4">
                <h2 class="report-title">
                    <i class="bi bi-bar-chart-line"></i> Stage Performance Report
                </h2>
                <span class="info-badge p-2 rounded">
                    <i class="bi bi-info-circle"></i> <?= $date_label ?>
                </span>
            </div>
            
            <!-- Report Filter -->
            <div class="filter-card">
                <form method="POST" class="row g-3">
                    <div class="col-md-3">
                        <label class="form-label">Report Type</label>
                        <select class="form-select" name="report_type">
                            <option value="daily" <?= $report_type === 'daily' ? 'selected' : '' ?>>Daily Statistics</option>
                            <option value="stage" <?= $report_type === 'stage' ? 'selected' : '' ?>>Stage Summary</option>
                        </select>
                    </div>
                    <div class="col-md-3">
                        <label class="form-label">Date Range</label>
                        <select class="form-select" name="date_range">
                            <option value="today" <?= $date_range === 'today' ? 'selected' : '' ?>>Today</option>
                            <option value="week" <?= $date_range === 'week' ? 'selected' : '' ?>>Last 7 Days</option>
                            <option value="month" <?= $date_range === 'month' ? 'selected' : '' ?>>Last 30 Days</option>
                            <option value="quarter" <?= $date_range === 'quarter' ? 'selected' : '' ?>>Last Quarter</option>
                        </select>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label">Select Park</label>
                        <select class="form-select" name="park_id">
                            <option value="0" <?= $park_id == 0 ? 'selected' : '' ?>>All Parks</option>
                            <?php foreach ($parks as $park): ?>
                                <option value="<?= $park['park_id'] ?>" <?= $park_id == $park['park_id'] ? 'selected' : '' ?>>
                                    <?= htmlspecialchars($park['park_name']) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-md-2 d-flex align-items-end">
                        <button type="submit" class="btn btn-primary w-100">
                            <i class="bi bi-filter"></i> Apply Filters
                        </button>
                    </div>
                </form>
            </div>
            
            <?php if ($report_type === 'daily'): ?>
                <!-- Daily Statistics Report -->
                <div class="row mb-4">
                    <div class="col-md-12">
                        <div class="chart-container">
                            <h4 class="mb-4">Token Generation Trend</h4>
                            <canvas id="dailyChart" height="300"></canvas>
                        </div>
                    </div>
                </div>
                
                <div class="card">
                    <div class="card-header">
                        <h5 class="mb-0">Daily Token Statistics</h5>
                    </div>
                    <div class="card-body">
                        <div class="table-responsive">
                            <table class="table table-hover performance-table">
                                <thead>
                                    <tr>
                                        <th>Park</th>
                                        <th>Stage</th>
                                        <th>Date</th>
                                        <th class="text-end">Tokens Generated</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php if (!empty($stats)): ?>
                                        <?php foreach ($stats as $row): ?>
                                            <tr>
                                                <td><?= htmlspecialchars($row['park_name']) ?></td>
                                                <td><?= htmlspecialchars($row['stage_name']) ?></td>
                                                <td><?= date('M j, Y', strtotime($row['stat_date'])) ?></td>
                                                <td class="text-end"><?= $row['token_count'] ?></td>
                                            </tr>
                                        <?php endforeach; ?>
                                    <?php else: ?>
                                        <tr>
                                            <td colspan="4" class="text-center">No data available for the selected filters</td>
                                        </tr>
                                    <?php endif; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
                
                <script>
                    // Initialize daily chart
                    document.addEventListener('DOMContentLoaded', function() {
                        const ctx = document.getElementById('dailyChart').getContext('2d');
                        const chartData = <?= json_encode($chart_data) ?>;
                        
                        new Chart(ctx, {
                            type: 'line',
                            data: chartData,
                            options: {
                                responsive: true,
                                plugins: {
                                    legend: {
                                        position: 'top',
                                    },
                                    title: {
                                        display: true,
                                        text: 'Token Generation by Stage'
                                    }
                                },
                                scales: {
                                    y: {
                                        beginAtZero: true,
                                        title: {
                                            display: true,
                                            text: 'Tokens Generated'
                                        }
                                    }
                                }
                            }
                        });
                    });
                </script>
                
            <?php else: ?>
                <!-- Stage Summary Report -->
                <div class="row mb-4">
                    <div class="col-md-8">
                        <div class="chart-container">
                            <h4 class="mb-4">Stage Performance Overview</h4>
                            <canvas id="stageChart" height="350"></canvas>
                        </div>
                    </div>
                    <div class="col-md-4">
                        <div class="row">
                            <?php 
                            // Calculate summary statistics
                            $total_tokens = 0;
                            $total_stages = count($stats);
                            $max_tokens = 0;
                            $min_tokens = PHP_INT_MAX;
                            
                            foreach ($stats as $row) {
                                $total_tokens += $row['token_count'];
                                if ($row['token_count'] > $max_tokens) $max_tokens = $row['token_count'];
                                if ($row['token_count'] < $min_tokens) $min_tokens = $row['token_count'];
                            }
                            $avg_tokens = $total_stages > 0 ? round($total_tokens / $total_stages) : 0;
                            ?>
                            
                            <div class="col-md-6 mb-3">
                                <div class="stats-card card h-100">
                                    <div class="card-body text-center">
                                        <div class="stat-value"><?= $total_tokens ?></div>
                                        <div class="stat-label">Total Tokens</div>
                                        <i class="bi bi-ticket-perforated fs-1 mt-2 text-primary"></i>
                                    </div>
                                </div>
                            </div>
                            <div class="col-md-6 mb-3">
                                <div class="stats-card card h-100">
                                    <div class="card-body text-center">
                                        <div class="stat-value"><?= $total_stages ?></div>
                                        <div class="stat-label">Stages Analyzed</div>
                                        <i class="bi bi-geo-alt fs-1 mt-2 text-primary"></i>
                                    </div>
                                </div>
                            </div>
                            <div class="col-md-6 mb-3">
                                <div class="stats-card card h-100">
                                    <div class="card-body text-center">
                                        <div class="stat-value"><?= $avg_tokens ?></div>
                                        <div class="stat-label">Avg Tokens/Stage</div>
                                        <i class="bi bi-graph-up fs-1 mt-2 text-primary"></i>
                                    </div>
                                </div>
                            </div>
                            <div class="col-md-6 mb-3">
                                <div class="stats-card card h-100">
                                    <div class="card-body text-center">
                                        <div class="stat-value"><?= $min_tokens == PHP_INT_MAX ? 0 : $min_tokens ?>-<?= $max_tokens ?></div>
                                        <div class="stat-label">Token Range</div>
                                        <i class="bi bi-arrow-left-right fs-1 mt-2 text-primary"></i>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
                
                <div class="card">
                    <div class="card-header">
                        <h5 class="mb-0">Stage Performance Details</h5>
                    </div>
                    <div class="card-body">
                        <div class="table-responsive">
                            <table class="table table-hover performance-table">
                                <thead>
                                    <tr>
                                        <th>Park</th>
                                        <th>Stage</th>
                                        <th class="text-end">Tokens Generated</th>
                                        <th class="text-end">Avg Wait Time (min)</th>
                                        <th class="text-center">Performance</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php if (!empty($stats)): ?>
                                        <?php 
                                        // Calculate average for highlighting
                                        $token_sum = 0;
                                        $wait_sum = 0;
                                        foreach ($stats as $row) {
                                            $token_sum += $row['token_count'];
                                            $wait_sum += $row['avg_wait_time'];
                                        }
                                        $token_avg = count($stats) ? $token_sum / count($stats) : 0;
                                        $wait_avg = count($stats) ? $wait_sum / count($stats) : 0;
                                        ?>
                                        
                                        <?php foreach ($stats as $row): ?>
                                            <?php 
                                            $is_high_token = $row['token_count'] > $token_avg;
                                            $is_low_wait = $row['avg_wait_time'] < $wait_avg;
                                            $highlight = $is_high_token && $is_low_wait;
                                            ?>
                                            
                                            <tr class="<?= $highlight ? 'highlight-row' : '' ?>">
                                                <td><?= htmlspecialchars($row['park_name']) ?></td>
                                                <td><?= htmlspecialchars($row['stage_name']) ?></td>
                                                <td class="text-end"><?= $row['token_count'] ?></td>
                                                <td class="text-end"><?= round($row['avg_wait_time'], 1) ?></td>
                                                <td class="text-center">
                                                    <?php if ($is_high_token && $is_low_wait): ?>
                                                        <span class="badge bg-success">Excellent</span>
                                                    <?php elseif ($is_high_token): ?>
                                                        <span class="badge bg-primary">High Volume</span>
                                                    <?php elseif ($is_low_wait): ?>
                                                        <span class="badge bg-info">Efficient</span>
                                                    <?php else: ?>
                                                        <span class="badge bg-secondary">Average</span>
                                                    <?php endif; ?>
                                                </td>
                                            </tr>
                                        <?php endforeach; ?>
                                    <?php else: ?>
                                        <tr>
                                            <td colspan="5" class="text-center">No data available for the selected filters</td>
                                        </tr>
                                    <?php endif; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
                
                <script>
                    // Initialize stage chart
                    document.addEventListener('DOMContentLoaded', function() {
                        const ctx = document.getElementById('stageChart').getContext('2d');
                        const chartData = <?= json_encode($stage_chart_data) ?>;
                        
                        new Chart(ctx, {
                            type: 'bar',
                            data: chartData,
                            options: {
                                responsive: true,
                                plugins: {
                                    legend: {
                                        position: 'top',
                                    },
                                    title: {
                                        display: true,
                                        text: 'Stage Performance Comparison'
                                    }
                                },
                                scales: {
                                    y: {
                                        beginAtZero: true,
                                        title: {
                                            display: true,
                                            text: 'Tokens Generated'
                                        }
                                    },
                                    y1: {
                                        position: 'right',
                                        beginAtZero: true,
                                        title: {
                                            display: true,
                                            text: 'Avg Wait Time (min)'
                                        },
                                        grid: {
                                            drawOnChartArea: false,
                                        },
                                    }
                                }
                            }
                        });
                    });
                </script>
                
            <?php endif; ?>
            
            <div class="mt-4 text-center">
                <button class="btn btn-info me-2" onclick="exportToExcel()">
                    <i class="bi bi-download"></i> Export to Excel
                </button>
                <button class="btn btn-primary">
                    <i class="bi bi-printer"></i> Print Report
                </button>
            </div>
        </div>
    </div>
    
    <!-- Bootstrap JS Bundle with Popper -->
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <!-- Add this CDN for SheetJS before closing </body> -->
    <script src="https://cdn.jsdelivr.net/npm/xlsx@0.18.5/dist/xlsx.full.min.js"></script>
    <script>
    function exportToExcel() {
        // Find the main report table
        var table = document.querySelector('.performance-table');
        if (!table) {
            alert('No report table found!');
            return;
        }
        // Convert table to worksheet
        var wb = XLSX.utils.book_new();
        var ws = XLSX.utils.table_to_sheet(table);
        XLSX.utils.book_append_sheet(wb, ws, "Report");
        // Download file
        XLSX.writeFile(wb, "secretary_report_<?= date('Ymd') ?>.xlsx");
    }
    </script>
</body>
</html>