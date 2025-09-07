<?php
// reports.php
session_start();
require_once 'db_config.php';

// Check if user is logged in as park official
if (!isset($_SESSION['user_id']) || !isset($_SESSION['role']) || $_SESSION['role'] !== 'official') {
    header('Location: login.php');
    exit();
}

$official_id = $_SESSION['user_id'];

// Get report filters
$report_type = $_GET['report_type'] ?? 'summary';
$start_date = $_GET['start_date'] ?? date('Y-m-01');
$end_date = $_GET['end_date'] ?? date('Y-m-d');
$park_id = $_GET['park_id'] ?? null;

// Get parks managed by this official
$parks = [];
$stmt = $mysqli->prepare("SELECT park_id, park_name FROM parks WHERE official_id = ?");
$stmt->bind_param("i", $official_id);
$stmt->execute();
$result = $stmt->get_result();
while ($row = $result->fetch_assoc()) {
    $parks[] = $row;
}
$stmt->close();

// Initialize report data
$report_data = [];
$report_title = '';

// Fetch data based on report type
switch ($report_type) {
    case 'drivers':
        $report_title = 'Drivers Report';
        $stmt = $mysqli->prepare("
            SELECT d.*, p.park_name, sc.full_name AS chairman_name, 
                   COUNT(qt.token_id) AS total_trips
            FROM drivers d
            LEFT JOIN parks p ON d.park_id = p.park_id
            LEFT JOIN stage_chairmen sc ON d.chairman_id = sc.chairman_id
            LEFT JOIN queue_tokens qt ON d.driver_id = qt.driver_id
            WHERE p.official_id = ? 
            AND (d.created_at BETWEEN ? AND ?)
            GROUP BY d.driver_id
            ORDER BY d.created_at DESC
        ");
        $stmt->bind_param("iss", $official_id, $start_date, $end_date);
        $stmt->execute();
        $report_data = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $stmt->close();
        break;

    case 'secretaries':
        $report_title = 'Secretaries Report';
        $stmt = $mysqli->prepare("
            SELECT ps.*, COUNT(sc.chairman_id) AS total_chairmen
            FROM park_secretaries ps
            LEFT JOIN stage_chairmen sc ON ps.secretary_id = sc.secretary_id
            WHERE ps.official_id = ?
            AND (ps.created_at BETWEEN ? AND ?)
            GROUP BY ps.secretary_id
            ORDER BY ps.created_at DESC
        ");
        $stmt->bind_param("iss", $official_id, $start_date, $end_date);
        $stmt->execute();
        $report_data = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $stmt->close();
        break;

    case 'chairmen':
        $report_title = 'Stage Chairmen Report';
        $stmt = $mysqli->prepare("
            SELECT sc.*, ps.full_name AS secretary_name, 
                   s.stage_name, p.park_name,
                   COUNT(d.driver_id) AS total_drivers
            FROM stage_chairmen sc
            JOIN park_secretaries ps ON sc.secretary_id = ps.secretary_id
            LEFT JOIN stages s ON sc.stage_id = s.stage_id
            LEFT JOIN parks p ON s.park_id = p.park_id
            LEFT JOIN drivers d ON sc.chairman_id = d.chairman_id
            WHERE ps.official_id = ?
            AND (sc.created_at BETWEEN ? AND ?)
            GROUP BY sc.chairman_id
            ORDER BY sc.created_at DESC
        ");
        $stmt->bind_param("iss", $official_id, $start_date, $end_date);
        $stmt->execute();
        $report_data = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $stmt->close();
        break;

    case 'queue':
        $report_title = 'Queue Activity Report';
        $stmt = $mysqli->prepare("
            SELECT qt.*, d.full_name AS driver_name, 
                   s.stage_name, p.park_name,
                   v.vehicle_type, v.registration_number
            FROM queue_tokens qt
            JOIN drivers d ON qt.driver_id = d.driver_id
            JOIN stages s ON qt.stage_id = s.stage_id
            JOIN parks p ON s.park_id = p.park_id
            LEFT JOIN vehicles v ON (d.driver_id = v.driver_id AND qt.registration_number = v.registration_number)
            WHERE p.official_id = ?
            AND (qt.created_at BETWEEN ? AND ?)
            ORDER BY qt.created_at DESC
        ");
        $stmt->bind_param("iss", $official_id, $start_date, $end_date);
        $stmt->execute();
        $report_data = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $stmt->close();
        break;

    case 'summary':
    default:
        $report_title = 'Park Management Summary Report';
        
        // Get summary statistics
        $summary = [];
        
        // Total parks
        $stmt = $mysqli->prepare("SELECT COUNT(*) FROM parks WHERE official_id = ?");
        $stmt->bind_param("i", $official_id);
        $stmt->execute();
        $stmt->bind_result($summary['total_parks']);
        $stmt->fetch();
        $stmt->close();
        
        // Total secretaries
        $stmt = $mysqli->prepare("SELECT COUNT(*) FROM park_secretaries WHERE official_id = ?");
        $stmt->bind_param("i", $official_id);
        $stmt->execute();
        $stmt->bind_result($summary['total_secretaries']);
        $stmt->fetch();
        $stmt->close();
        
        // Total chairmen
        $stmt = $mysqli->prepare("
            SELECT COUNT(*) FROM stage_chairmen sc
            JOIN park_secretaries ps ON sc.secretary_id = ps.secretary_id
            WHERE ps.official_id = ?
        ");
        $stmt->bind_param("i", $official_id);
        $stmt->execute();
        $stmt->bind_result($summary['total_chairmen']);
        $stmt->fetch();
        $stmt->close();
        
        // Total drivers
        $stmt = $mysqli->prepare("
            SELECT COUNT(*) FROM drivers d
            JOIN parks p ON d.park_id = p.park_id
            WHERE p.official_id = ?
        ");
        $stmt->bind_param("i", $official_id);
        $stmt->execute();
        $stmt->bind_result($summary['total_drivers']);
        $stmt->fetch();
        $stmt->close();
        
        // Total queue tokens
        $stmt = $mysqli->prepare("
            SELECT COUNT(*) FROM queue_tokens qt
            JOIN stages s ON qt.stage_id = s.stage_id
            JOIN parks p ON s.park_id = p.park_id
            WHERE p.official_id = ?
            AND (qt.created_at BETWEEN ? AND ?)
        ");
        $stmt->bind_param("iss", $official_id, $start_date, $end_date);
        $stmt->execute();
        $stmt->bind_result($summary['total_tokens']);
        $stmt->fetch();
        $stmt->close();
        
        // Payment status
        $stmt = $mysqli->prepare("
            SELECT payment_status, COUNT(*) 
            FROM drivers d
            JOIN parks p ON d.park_id = p.park_id
            WHERE p.official_id = ?
            GROUP BY payment_status
        ");
        $stmt->bind_param("i", $official_id);
        $stmt->execute();
        $result = $stmt->get_result();
        $summary['payment_status'] = $result->fetch_all(MYSQLI_ASSOC);
        $stmt->close();
        
        $report_data = $summary;
        break;
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Park Management Reports</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.0/font/bootstrap-icons.css">
    <link href="https://cdn.datatables.net/1.13.6/css/dataTables.bootstrap5.min.css" rel="stylesheet">
    <style>
        :root {
            --primary-color: #2c3e50;
            --secondary-color: #3498db;
            --accent-color: #e74c3c;
            --success-color: #2ecc71;
            --warning-color: #f39c12;
            --light-color: #f8f9fa;
            --dark-color: #212529;
        }
        
        body {
            background-color: #f5f7fa;
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
        }
        
        .report-header {
            background-color: white;
            border-radius: 10px;
            box-shadow: 0 4px 12px rgba(0, 0, 0, 0.05);
            padding: 25px;
            margin-bottom: 30px;
        }
        
        .report-title {
            color: var(--primary-color);
            font-weight: 700;
            margin-bottom: 20px;
        }
        
        .report-card {
            background-color: white;
            border-radius: 10px;
            box-shadow: 0 4px 12px rgba(0, 0, 0, 0.05);
            padding: 25px;
            margin-bottom: 30px;
            transition: all 0.3s ease;
        }
        
        .report-card:hover {
            transform: translateY(-5px);
            box-shadow: 0 8px 24px rgba(0, 0, 0, 0.1);
        }
        
        .stat-card {
            text-align: center;
            padding: 20px;
            border-radius: 10px;
            color: white;
            margin-bottom: 20px;
        }
        
        .stat-card.primary {
            background: linear-gradient(135deg, var(--primary-color), #1a2a3a);
        }
        
        .stat-card.secondary {
            background: linear-gradient(135deg, var(--secondary-color), #2980b9);
        }
        
        .stat-card.success {
            background: linear-gradient(135deg, var(--success-color), #27ae60);
        }
        
        .stat-card.warning {
            background: linear-gradient(135deg, var(--warning-color), #e67e22);
        }
        
        .stat-card.danger {
            background: linear-gradient(135deg, var(--accent-color), #c0392b);
        }
        
        .stat-number {
            font-size: 2.5rem;
            font-weight: 700;
            margin-bottom: 5px;
        }
        
        .stat-label {
            font-size: 1rem;
            opacity: 0.9;
        }
        
        .table-responsive {
            border-radius: 10px;
            overflow: hidden;
            box-shadow: 0 4px 12px rgba(0, 0, 0, 0.05);
        }
        
        .table thead {
            background-color: var(--primary-color);
            color: white;
        }
        
        .badge-paid {
            background-color: var(--success-color);
        }
        
        .badge-unpaid {
            background-color: var(--accent-color);
        }
        
        .chart-container {
            height: 300px;
            position: relative;
        }
        
        .filter-section {
            background-color: white;
            border-radius: 10px;
            padding: 20px;
            margin-bottom: 30px;
            box-shadow: 0 4px 12px rgba(0, 0, 0, 0.05);
        }
        
        .export-btn {
            border-radius: 50px;
            padding: 8px 20px;
            font-weight: 500;
        }
    </style>
</head>
<body>
    <div class="container-fluid py-4">
        <div class="report-header">
            <div class="d-flex justify-content-between align-items-center">
                <h1 class="report-title">
                    <i class="bi bi-file-earmark-bar-graph"></i> <?= $report_title ?>
                </h1>
                <div>
                    <a href="official_dashboard.php" class="btn btn-outline-secondary export-btn me-2">
                        <i class="bi bi-arrow-left"></i> Back to Dashboard
                    </a>
                    <button class="btn btn-primary export-btn" onclick="exportToPDF()">
                        <i class="bi bi-file-earmark-pdf"></i> Export PDF
                    </button>
                    <button class="btn btn-success export-btn ms-2" onclick="exportToExcel()">
                        <i class="bi bi-file-earmark-excel"></i> Export Excel
                    </button>
                </div>
            </div>
            
            <div class="filter-section">
                <form method="get" class="row g-3">
                    <input type="hidden" name="report_type" value="<?= $report_type ?>">
                    
                    <div class="col-md-3">
                        <label for="start_date" class="form-label">From Date</label>
                        <input type="date" class="form-control" id="start_date" name="start_date" 
                               value="<?= $start_date ?>" max="<?= date('Y-m-d') ?>">
                    </div>
                    
                    <div class="col-md-3">
                        <label for="end_date" class="form-label">To Date</label>
                        <input type="date" class="form-control" id="end_date" name="end_date" 
                               value="<?= $end_date ?>" max="<?= date('Y-m-d') ?>">
                    </div>
                    
                    <?php if ($parks && $report_type != 'summary'): ?>
                    <div class="col-md-3">
                        <label for="park_id" class="form-label">Park</label>
                        <select class="form-select" id="park_id" name="park_id">
                            <option value="">All Parks</option>
                            <?php foreach ($parks as $park): ?>
                            <option value="<?= $park['park_id'] ?>" <?= $park_id == $park['park_id'] ? 'selected' : '' ?>>
                                <?= htmlspecialchars($park['park_name']) ?>
                            </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <?php endif; ?>
                    
                    <div class="col-md-3 d-flex align-items-end">
                        <button type="submit" class="btn btn-primary w-100">
                            <i class="bi bi-filter"></i> Apply Filters
                        </button>
                    </div>
                </form>
            </div>
        </div>
        
        <?php if ($report_type == 'summary'): ?>
        <div class="row">
            <div class="col-md-4">
                <div class="stat-card primary">
                    <div class="stat-number"><?= $report_data['total_parks'] ?></div>
                    <div class="stat-label">Total Parks</div>
                    <i class="bi bi-geo-alt mt-2" style="font-size: 2rem;"></i>
                </div>
            </div>
            
            <div class="col-md-4">
                <div class="stat-card secondary">
                    <div class="stat-number"><?= $report_data['total_secretaries'] ?></div>
                    <div class="stat-label">Park Secretaries</div>
                    <i class="bi bi-people mt-2" style="font-size: 2rem;"></i>
                </div>
            </div>
            
            <div class="col-md-4">
                <div class="stat-card success">
                    <div class="stat-number"><?= $report_data['total_chairmen'] ?></div>
                    <div class="stat-label">Stage Chairmen</div>
                    <i class="bi bi-person-badge mt-2" style="font-size: 2rem;"></i>
                </div>
            </div>
        </div>
        
        <div class="row mt-4">
            <div class="col-md-6">
                <div class="stat-card warning">
                    <div class="stat-number"><?= $report_data['total_drivers'] ?></div>
                    <div class="stat-label">Registered Drivers</div>
                    <i class="bi bi-car-front mt-2" style="font-size: 2rem;"></i>
                </div>
            </div>
            
            <div class="col-md-6">
                <div class="stat-card danger">
                    <div class="stat-number"><?= $report_data['total_tokens'] ?></div>
                    <div class="stat-label">Queue Tokens (<?= date('M Y', strtotime($start_date)) ?>)</div>
                    <i class="bi bi-ticket-perforated mt-2" style="font-size: 2rem;"></i>
                </div>
            </div>
        </div>
        
        <div class="row mt-4">
            <div class="col-md-6">
                <div class="report-card">
                    <h5 class="mb-4"><i class="bi bi-credit-card"></i> Payment Status</h5>
                    <div class="chart-container">
                        <canvas id="paymentChart"></canvas>
                    </div>
                </div>
            </div>
            
            <div class="col-md-6">
                <div class="report-card">
                    <h5 class="mb-4"><i class="bi bi-calendar-event"></i> Recent Activity</h5>
                    <div class="table-responsive">
                        <table class="table table-hover">
                            <thead>
                                <tr>
                                    <th>Date</th>
                                    <th>Activity</th>
                                    <th>Details</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php 
                                $stmt = $mysqli->prepare("
                                    SELECT * FROM system_logs 
                                    WHERE user_type = 'official' AND user_id = ?
                                    ORDER BY log_date DESC LIMIT 5
                                ");
                                $stmt->bind_param("i", $official_id);
                                $stmt->execute();
                                $activities = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
                                $stmt->close();
                                
                                foreach ($activities as $activity): 
                                ?>
                                <tr>
                                    <td><?= date('M j, Y', strtotime($activity['log_date'])) ?></td>
                                    <td><?= htmlspecialchars($activity['action']) ?></td>
                                    <td><?= htmlspecialchars($activity['description']) ?></td>
                                </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>
        
        <?php else: ?>
        <div class="report-card">
            <div class="table-responsive">
                <table class="table table-striped table-hover" id="reportTable">
                    <thead>
                        <tr>
                            <?php if ($report_type == 'drivers'): ?>
                                <th>Driver ID</th>
                                <th>Full Name</th>
                                <th>License Number</th>
                                <th>Vehicle Reg.</th>
                                <th>Park</th>
                                <th>Chairman</th>
                                <th>Trips</th>
                                <th>Payment</th>
                                <th>Status</th>
                            <?php elseif ($report_type == 'secretaries'): ?>
                                <th>Secretary ID</th>
                                <th>Full Name</th>
                                <th>Email</th>
                                <th>Phone</th>
                                <th>Badge Number</th>
                                <th>Chairmen</th>
                                <th>Status</th>
                            <?php elseif ($report_type == 'chairmen'): ?>
                                <th>Chairman ID</th>
                                <th>Full Name</th>
                                <th>Secretary</th>
                                <th>Stage</th>
                                <th>Park</th>
                                <th>Drivers</th>
                                <th>Badge Number</th>
                                <th>Status</th>
                            <?php elseif ($report_type == 'queue'): ?>
                                <th>Token #</th>
                                <th>Driver</th>
                                <th>Stage</th>
                                <th>Park</th>
                                <th>Vehicle</th>
                                <th>Status</th>
                                <th>Date</th>
                            <?php endif; ?>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($report_data as $row): ?>
                        <tr>
                            <?php if ($report_type == 'drivers'): ?>
                                <td><?= $row['driver_id'] ?></td>
                                <td><?= htmlspecialchars($row['full_name']) ?></td>
                                <td><?= htmlspecialchars($row['license_number']) ?></td>
                                <td><?= htmlspecialchars($row['vehicle_registration']) ?></td>
                                <td><?= htmlspecialchars($row['park_name']) ?></td>
                                <td><?= htmlspecialchars($row['chairman_name']) ?></td>
                                <td><?= $row['total_trips'] ?></td>
                                <td>
                                    <span class="badge rounded-pill badge-<?= $row['payment_status'] ?>">
                                        <?= ucfirst($row['payment_status']) ?>
                                    </span>
                                </td>
                                <td>
                                    <span class="badge rounded-pill <?= $row['is_active'] ? 'bg-success' : 'bg-secondary' ?>">
                                        <?= $row['is_active'] ? 'Active' : 'Inactive' ?>
                                    </span>
                                </td>
                            <?php elseif ($report_type == 'secretaries'): ?>
                                <td><?= $row['secretary_id'] ?></td>
                                <td><?= htmlspecialchars($row['full_name']) ?></td>
                                <td><?= htmlspecialchars($row['email']) ?></td>
                                <td><?= htmlspecialchars($row['phone']) ?></td>
                                <td><?= htmlspecialchars($row['badge_number']) ?></td>
                                <td><?= $row['total_chairmen'] ?></td>
                                <td>
                                    <span class="badge rounded-pill <?= $row['is_active'] ? 'bg-success' : 'bg-secondary' ?>">
                                        <?= $row['is_active'] ? 'Active' : 'Inactive' ?>
                                    </span>
                                </td>
                            <?php elseif ($report_type == 'chairmen'): ?>
                                <td><?= $row['chairman_id'] ?></td>
                                <td><?= htmlspecialchars($row['full_name']) ?></td>
                                <td><?= htmlspecialchars($row['secretary_name']) ?></td>
                                <td><?= htmlspecialchars($row['stage_name']) ?></td>
                                <td><?= htmlspecialchars($row['park_name']) ?></td>
                                <td><?= $row['total_drivers'] ?></td>
                                <td><?= htmlspecialchars($row['badge_number']) ?></td>
                                <td>
                                    <span class="badge rounded-pill <?= $row['is_active'] ? 'bg-success' : 'bg-secondary' ?>">
                                        <?= $row['is_active'] ? 'Active' : 'Inactive' ?>
                                    </span>
                                </td>
                            <?php elseif ($report_type == 'queue'): ?>
                                <td><?= htmlspecialchars($row['token_number']) ?></td>
                                <td><?= htmlspecialchars($row['driver_name']) ?></td>
                                <td><?= htmlspecialchars($row['stage_name']) ?></td>
                                <td><?= htmlspecialchars($row['park_name']) ?></td>
                                <td>
                                    <?= htmlspecialchars($row['vehicle_type']) ?> 
                                    (<?= htmlspecialchars($row['registration_number']) ?>)
                                </td>
                                <td>
                                    <span class="badge rounded-pill 
                                        <?= $row['status'] == 'active' ? 'bg-primary' : 
                                           ($row['status'] == 'completed' ? 'bg-success' : 'bg-secondary') ?>">
                                        <?= ucfirst($row['status']) ?>
                                    </span>
                                </td>
                                <td><?= date('M j, Y H:i', strtotime($row['created_at'])) ?></td>
                            <?php endif; ?>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
        <?php endif; ?>
    </div>

    <!-- JavaScript Libraries -->
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
    <script src="https://cdn.datatables.net/1.13.6/js/jquery.dataTables.min.js"></script>
    <script src="https://cdn.datatables.net/1.13.6/js/dataTables.bootstrap5.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
    <script src="https://cdnjs.cloudflare.com/ajax/libs/jspdf/2.5.1/jspdf.umd.min.js"></script>
    <script src="https://cdnjs.cloudflare.com/ajax/libs/jspdf-autotable/3.5.28/jspdf.plugin.autotable.min.js"></script>
    <script src="https://cdn.sheetjs.com/xlsx-0.19.3/package/dist/xlsx.full.min.js"></script>
    
    <script>
        // Initialize DataTable
        $(document).ready(function() {
            $('#reportTable').DataTable({
                responsive: true,
                dom: '<"top"fB>rt<"bottom"lip><"clear">',
                buttons: [
                    'copy', 'csv', 'excel', 'print'
                ],
                language: {
                    search: "_INPUT_",
                    searchPlaceholder: "Search...",
                }
            });
            
            // Initialize chart for summary report
            <?php if ($report_type == 'summary'): ?>
            const paymentCtx = document.getElementById('paymentChart').getContext('2d');
            const paymentData = {
                labels: ['Paid', 'Unpaid'],
                datasets: [{
                    data: [
                        <?= $report_data['payment_status'][0]['COUNT(*)'] ?? 0 ?>,
                        <?= $report_data['payment_status'][1]['COUNT(*)'] ?? 0 ?>
                    ],
                    backgroundColor: [
                        'rgba(46, 204, 113, 0.7)',
                        'rgba(231, 76, 60, 0.7)'
                    ],
                    borderColor: [
                        'rgba(46, 204, 113, 1)',
                        'rgba(231, 76, 60, 1)'
                    ],
                    borderWidth: 1
                }]
            };
            
            new Chart(paymentCtx, {
                type: 'doughnut',
                data: paymentData,
                options: {
                    responsive: true,
                    maintainAspectRatio: false,
                    plugins: {
                        legend: {
                            position: 'bottom',
                        },
                        title: {
                            display: true,
                            text: 'Driver Payment Status',
                            font: {
                                size: 16
                            }
                        }
                    }
                }
            });
            <?php endif; ?>
        });
        
        // Export functions
        function exportToPDF() {
            const { jsPDF } = window.jspdf;
            const doc = new jsPDF();
            
            doc.text('<?= $report_title ?>', 14, 15);
            doc.text('Generated on: <?= date("F j, Y") ?>', 14, 25);
            doc.text('Date Range: <?= date("F j, Y", strtotime($start_date)) ?> to <?= date("F j, Y", strtotime($end_date)) ?>', 14, 35);
            
            // Add table if not summary report
            <?php if ($report_type != 'summary'): ?>
            doc.autoTable({
                html: '#reportTable',
                startY: 45,
                theme: 'grid',
                headStyles: {
                    fillColor: [44, 62, 80],
                    textColor: 255
                },
                alternateRowStyles: {
                    fillColor: [248, 249, 250]
                }
            });
            <?php endif; ?>
            
            doc.save('<?= strtolower(str_replace(' ', '_', $report_title)) ?>_<?= date('Ymd') ?>.pdf');
        }
        
        function exportToExcel() {
            const wb = XLSX.utils.book_new();
            
            // Create worksheet
            <?php if ($report_type == 'summary'): ?>
                const wsData = [
                    ['Report', '<?= $report_title ?>'],
                    ['Generated on', '<?= date("F j, Y") ?>'],
                    ['Date Range', '<?= date("F j, Y", strtotime($start_date)) ?> to <?= date("F j, Y", strtotime($end_date)) ?>'],
                    [],
                    ['Metric', 'Value'],
                    ['Total Parks', <?= $report_data['total_parks'] ?>],
                    ['Park Secretaries', <?= $report_data['total_secretaries'] ?>],
                    ['Stage Chairmen', <?= $report_data['total_chairmen'] ?>],
                    ['Registered Drivers', <?= $report_data['total_drivers'] ?>],
                    ['Queue Tokens', <?= $report_data['total_tokens'] ?>],
                    [],
                    ['Payment Status', 'Count'],
                    ['Paid', <?= $report_data['payment_status'][0]['COUNT(*)'] ?? 0 ?>],
                    ['Unpaid', <?= $report_data['payment_status'][1]['COUNT(*)'] ?? 0 ?>]
                ];
                const ws = XLSX.utils.aoa_to_sheet(wsData);
            <?php else: ?>
                const table = document.getElementById('reportTable');
                const ws = XLSX.utils.table_to_sheet(table);
            <?php endif; ?>
            
            XLSX.utils.book_append_sheet(wb, ws, 'Report');
            XLSX.writeFile(wb, '<?= strtolower(str_replace(' ', '_', $report_title)) ?>_<?= date('Ymd') ?>.xlsx');
        }
    </script>
</body>
</html>