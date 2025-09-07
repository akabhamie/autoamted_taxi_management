<?php
session_start();
require_once 'db_config.php';

// Verify park official is logged in
if (!isset($_SESSION['user_id']) || !isset($_SESSION['role']) || $_SESSION['role'] !== 'official') {
    header('Location: login.php');
    exit();
}

// Create database connection
$mysqli = new mysqli('localhost', 'root', '', 'ATMS');
if ($mysqli->connect_error) {
    die("Connection failed: " . $mysqli->connect_error);
}

$official_id = $_SESSION['user_id'];

// Get official details
$stmt = $mysqli->prepare("SELECT * FROM park_officials WHERE official_id = ?");
$stmt->bind_param("i", $official_id);
$stmt->execute();
$official = $stmt->get_result()->fetch_assoc();
$stmt->close();

// Get all parks this official manages
$parks = [];
$stmt = $mysqli->prepare("
    SELECT p.* FROM parks p
    JOIN official_parks op ON p.park_id = op.park_id
    WHERE op.official_id = ?
");
$stmt->bind_param("i", $official_id);
$stmt->execute();
$parks = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
$stmt->close();

// Process message submission
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['send_message'])) {
    try {
        $message_type = $_POST['message_type'];
        $subject = trim($_POST['subject']);
        $message_content = trim($_POST['message']);
        $recipient_type = $_POST['recipient_type'];
        $specific_recipients = $_POST['specific_recipients'] ?? [];
        $send_to_all = isset($_POST['send_to_all']);
        
        // Validate inputs
        if (empty($subject) || empty($message_content)) {
            throw new Exception('Subject and message content are required');
        }
        
        // Determine recipients
        $recipients = [];
        
        if ($send_to_all && $recipient_type !== 'custom') {
            // Send to all of selected type
            $recipients = $recipient_groups[$recipient_type];
        } elseif ($recipient_type === 'custom' && !empty($specific_recipients)) {
            // Send to custom selection
            foreach ($specific_recipients as $recipient_id) {
                list($type, $id) = explode('_', $recipient_id);
                foreach ($recipient_groups[$type] as $user) {
                    $id_field = $type === 'drivers' ? 'driver_id' : 
                               ($type === 'chairmen' ? 'chairman_id' : 
                               ($type === 'secretaries' ? 'secretary_id' : 'official_id'));
                    if ($user[$id_field] == $id) {
                        $recipients[] = $user;
                        break;
                    }
                }
            }
        } else {
            throw new Exception('No recipients selected');
        }
        
        if (empty($recipients)) {
            throw new Exception('No valid recipients found');
        }
        
        // Send messages (in real implementation, this would use email/SMS APIs)
        $success_count = 0;
        $failed_count = 0;
        $message_logs = [];
        
        foreach ($recipients as $recipient) {
            $recipient_type = isset($recipient['driver_id']) ? 'driver' : 
                             (isset($recipient['chairman_id']) ? 'chairman' : 
                             (isset($recipient['secretary_id']) ? 'secretary' : 'official'));
            $recipient_id = $recipient[$recipient_type.'_id'];
            $recipient_name = $recipient['full_name'];
            $recipient_email = $recipient['email'] ?? null;
            $recipient_phone = $recipient['phone'] ?? null;
            
            // In a real system, you would:
            // 1. Send email if email exists
            // 2. Send SMS if phone exists
            // 3. Store in internal messaging system
            
            // For this example, we'll just log to database
            $stmt = $mysqli->prepare("
                INSERT INTO messages 
                (sender_id, sender_type, recipient_id, recipient_type, 
                 message_type, subject, content, sent_at)
                VALUES (?, ?, ?, ?, ?, ?, ?, NOW())
            ");
            $sender_type = 'official';
            $stmt->bind_param(
                "isissss", 
                $official_id,
                $sender_type,
                $recipient_id,
                $recipient_type,
                $message_type,
                $subject,
                $message_content
            );
            
            if ($stmt->execute()) {
                $success_count++;
                $message_logs[] = [
                    'recipient' => $recipient_name,
                    'status' => 'success',
                    'method' => $recipient_email ? 'email' : ($recipient_phone ? 'sms' : 'none')
                ];
            } else {
                $failed_count++;
                $message_logs[] = [
                    'recipient' => $recipient_name,
                    'status' => 'failed',
                    'error' => $stmt->error
                ];
            }
            $stmt->close();
        }
        
        // Log the bulk message activity
        $log_stmt = $mysqli->prepare("
            INSERT INTO system_logs 
            (user_type, user_id, action, description)
            VALUES (?, ?, ?, ?)
        ");
        $log_action = "Sent bulk messages";
        $log_desc = "Type: $message_type, Recipients: $recipient_type, ".
                   "Success: $success_count, Failed: $failed_count";
        $user_type = 'official';
        $log_stmt->bind_param("siss", $user_type, $official_id, $log_action, $log_desc);
        $log_stmt->execute();
        $log_stmt->close();
        
        $success = "Message sent successfully to $success_count recipients. ".
                  ($failed_count > 0 ? "$failed_count failed." : "");
        
    } catch (Exception $e) {
        $error = $e->getMessage();
    }
}

// Get recipient options
$recipient_groups = [
    'drivers' => [],
    'chairmen' => [],
    'secretaries' => [],
    'officials' => []
];

// Get park IDs for the current official
$park_ids = array_column($parks, 'park_id');

// Get all drivers in managed parks
if (!empty($park_ids)) {
    $placeholders = implode(',', array_fill(0, count($park_ids), '?'));
    $types = str_repeat('i', count($park_ids));
    
    $stmt = $mysqli->prepare("
        SELECT d.driver_id, d.full_name, d.phone, d.email, 
               p.park_name, s.stage_name
        FROM drivers d
        JOIN stage_chairmen c ON d.chairman_id = c.chairman_id
        JOIN stages s ON c.stage_location = s.stage_id
        JOIN parks p ON s.park_id = p.park_id
        WHERE s.park_id IN ($placeholders)
        ORDER BY p.park_name, s.stage_name, d.full_name
    ");
    $stmt->bind_param($types, ...$park_ids);
    $stmt->execute();
    $recipient_groups['drivers'] = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();
}

// Get all chairmen in managed parks
if (!empty($park_ids)) {
    $placeholders = implode(',', array_fill(0, count($park_ids), '?'));
    $types = str_repeat('i', count($park_ids));
    
    $stmt = $mysqli->prepare("
        SELECT c.chairman_id, c.full_name, c.phone, c.email, 
               p.park_name, s.stage_name
        FROM stage_chairmen c
        JOIN stages s ON c.stage_location = s.stage_id
        JOIN parks p ON s.park_id = p.park_id
        WHERE s.park_id IN ($placeholders)
        ORDER BY p.park_name, s.stage_name, c.full_name
    ");
    $stmt->bind_param($types, ...$park_ids);
    $stmt->execute();
    $recipient_groups['chairmen'] = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();
}

// Get all secretaries in managed parks
if (!empty($park_ids)) {
    $placeholders = implode(',', array_fill(0, count($park_ids), '?'));
    $types = str_repeat('i', count($park_ids));
    
    $stmt = $mysqli->prepare("
        SELECT s.secretary_id, s.full_name, s.phone, s.email, 
               p.park_name, s.badge_number
        FROM park_secretaries s
        JOIN parks p ON s.secretary_id = p.secretary_id
        WHERE p.park_id IN ($placeholders)
        ORDER BY p.park_name, s.full_name
    ");
    $stmt->bind_param($types, ...$park_ids);
    $stmt->execute();
    $recipient_groups['secretaries'] = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();
}

// Get all officials (including self)
$stmt = $mysqli->prepare("
    SELECT official_id, full_name, phone, email
    FROM park_officials 
    ORDER BY full_name
");
$stmt->execute();
$recipient_groups['officials'] = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
$stmt->close();

$mysqli->close();

// Place these lines before any HTML output
$error = $error ?? null;
$success = $success ?? null;
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Park Official Messaging System</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.0/font/bootstrap-icons.css">
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;600&display=swap" rel="stylesheet">
    <style>
        :root {
            --primary-color: #2c3e50;
            --secondary-color: #34495e;
            --accent-color: #e74c3c;
            --highlight-color: #3498db;
            --sidebar-bg: #232b36;
        }
        body {
            background: linear-gradient(135deg, #f5f7fa 0%, #e4e7eb 100%);
            font-family: 'Poppins', sans-serif;
            min-height: 100vh;
        }
        .sidebar {
            background: var(--sidebar-bg) !important;
            min-height: 100vh;
            box-shadow: 4px 0 18px rgba(44,62,80,0.10);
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
        .sidebar .text-center h4 {
            font-weight: 700;
            letter-spacing: 1px;
        }
        .message-card {
            border-left: 5px solid var(--highlight-color);
            border-radius: 16px;
            margin-bottom: 24px;
            box-shadow: 0 4px 18px rgba(44,62,80,0.07);
            transition: box-shadow 0.3s, transform 0.3s;
        }
        .message-card:hover {
            box-shadow: 0 8px 32px rgba(44,62,80,0.13);
            transform: translateY(-3px) scale(1.01);
        }
        .card-header.bg-primary, .card-header.bg-secondary {
            border-radius: 16px 16px 0 0;
            font-weight: 600;
            font-size: 1.15rem;
            letter-spacing: 0.5px;
        }
        .recipient-card {
            max-height: 300px;
            overflow-y: auto;
            border-radius: 10px;
            border: 1px solid #e3e6ea;
            background: #f8fafd;
        }
        .recipient-item {
            padding: 8px 12px;
            border-bottom: 1px solid #eee;
            border-radius: 6px;
            transition: background 0.2s;
        }
        .recipient-item:hover {
            background-color: #eaf3fa;
        }
        .tab-content {
            padding: 15px;
            border-left: 1px solid #ddd;
            border-right: 1px solid #ddd;
            border-bottom: 1px solid #ddd;
            border-radius: 0 0 10px 10px;
            background: #fff;
        }
        .nav-tabs .nav-link.active {
            font-weight: 600;
            color: var(--highlight-color) !important;
            border-bottom: 2px solid var(--highlight-color);
        }
        .user-badge {
            font-size: 0.8rem;
            margin-left: 5px;
            border-radius: 12px;
            padding: 2px 10px;
        }
        .form-label, .card-header {
            color: var(--primary-color);
        }
        .btn-primary {
            background: var(--highlight-color);
            border: none;
            font-weight: 600;
            letter-spacing: 0.5px;
        }
        .btn-primary:hover {
            background: #217dbb;
        }
        .alert {
            border-radius: 10px;
            font-size: 1rem;
        }
        .table thead th {
            background: #f3f6fa;
            color: var(--primary-color);
            font-weight: 600;
        }
        .table-striped > tbody > tr:nth-of-type(odd) {
            background-color: #f8fafd;
        }
        .card {
            border-radius: 16px;
            box-shadow: 0 2px 8px rgba(44,62,80,0.07);
            border: none;
        }
        .card-header {
            border-bottom: 1px solid #e3e6ea;
        }
        .btn-outline-primary {
            border-radius: 20px;
            font-weight: 500;
        }
        .filter-card {
            background: #fff;
            border-radius: 12px;
            padding: 20px;
            margin-bottom: 20px;
            box-shadow: 0 2px 8px rgba(0,0,0,0.08);
        }
        .recipient-count-badge {
            position: absolute;
            top: -8px;
            right: -8px;
            background: var(--accent-color);
            color: white;
            border-radius: 50%;
            width: 24px;
            height: 24px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 0.75rem;
        }
        @media (max-width: 991px) {
            .sidebar {
                min-height: auto;
                border-radius: 0;
            }
        }
    </style>
</head>
<body>
    <div class="container-fluid">
        <div class="row">
            <!-- Sidebar -->
            <div class="col-md-3 col-lg-2 d-md-block bg-dark sidebar collapse">
                <div class="position-sticky pt-3">
                    <div class="text-center mb-4">
                        <h4 class="text-white">Park Official</h4>
                        <hr class="bg-light">
                    </div>
                    <ul class="nav flex-column">
                        <li class="nav-item">
                            <a class="nav-link" href="official_dashboard.php">
                                <i class="bi bi-speedometer2"></i> Dashboard
                            </a>
                        </li>
                        <li class="nav-item">
                            <a class="nav-link active" href="#">
                                <i class="bi bi-envelope"></i> Messaging
                            </a>
                        </li>
                        <li class="nav-item">
                            <a class="nav-link" href="official_parks.php">
                                <i class="bi bi-pin-map"></i> Park Management
                            </a>
                        </li>
                        <li class="nav-item">
                            <a class="nav-link" href="official_reports.php">
                                <i class="bi bi-graph-up"></i> Reports
                            </a>
                        </li>
                        <li class="nav-item">
                            <a class="nav-link" href="profileofficial.php">
                                <i class="bi bi-person"></i> Profile
                            </a>
                        </li>
                        <li class="nav-item">
                            <a class="nav-link" href="login.php">
                                <i class="bi bi-box-arrow-right"></i> Logout
                            </a>
                        </li>
                    </ul>
                </div>
            </div>
            
            <!-- Main Content -->
            <main class="col-md-9 ms-sm-auto col-lg-10 px-md-4 py-4">
                <div class="d-flex justify-content-between flex-wrap flex-md-nowrap align-items-center pt-3 pb-2 mb-3 border-bottom">
                    <h1 class="h2">Messaging System</h1>
                    <div class="btn-toolbar mb-2 mb-md-0">
                        <div class="btn-group me-2">
                            <button type="button" class="btn btn-sm btn-outline-secondary" onclick="window.print()">
                                <i class="bi bi-printer"></i> Print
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
                
                <div class="filter-card">
                    <div class="row">
                        <div class="col-md-6">
                            <h5>Filter by Park</h5>
                            <select class="form-select" id="parkFilter">
                                <option value="all">All Parks</option>
                                <?php foreach ($parks as $park): ?>
                                    <option value="<?= $park['park_id'] ?>"><?= htmlspecialchars($park['park_name']) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-md-6">
                            <h5>Filter by Role</h5>
                            <select class="form-select" id="roleFilter">
                                <option value="all">All Roles</option>
                                <option value="drivers">Drivers</option>
                                <option value="chairmen">Chairmen</option>
                                <option value="secretaries">Secretaries</option>
                                <option value="officials">Officials</option>
                            </select>
                        </div>
                    </div>
                </div>
                
                <div class="row">
                    <div class="col-md-12">
                        <div class="card message-card">
                            <div class="card-header bg-primary text-white">
                                <h5 class="mb-0"><i class="bi bi-send"></i> Compose New Message</h5>
                            </div>
                            <div class="card-body">
                                <form method="POST">
                                    <div class="row mb-3">
                                        <div class="col-md-6">
                                            <label for="message_type" class="form-label">Message Type</label>
                                            <select class="form-select" id="message_type" name="message_type" required>
                                                <option value="announcement">Announcement</option>
                                                <option value="alert">Alert</option>
                                                <option value="reminder">Reminder</option>
                                                <option value="notification">Notification</option>
                                            </select>
                                        </div>
                                        <div class="col-md-6">
                                            <label for="subject" class="form-label">Subject</label>
                                            <input type="text" class="form-control" id="subject" name="subject" required>
                                        </div>
                                    </div>
                                    
                                    <div class="mb-3">
                                        <label for="message" class="form-label">Message Content</label>
                                        <textarea class="form-control" id="message" name="message" rows="5" required></textarea>
                                    </div>
                                    
                                    <div class="mb-4">
                                        <label class="form-label">Recipients</label>
                                        
                                        <ul class="nav nav-tabs" id="recipientTabs" role="tablist">
                                            <li class="nav-item" role="presentation">
                                                <button class="nav-link active" id="group-tab" data-bs-toggle="tab" data-bs-target="#group" type="button" role="tab">
                                                    Send to Group
                                                </button>
                                            </li>
                                            <li class="nav-item" role="presentation">
                                                <button class="nav-link" id="custom-tab" data-bs-toggle="tab" data-bs-target="#custom" type="button" role="tab">
                                                    Custom Selection
                                                </button>
                                            </li>
                                        </ul>
                                        
                                        <div class="tab-content" id="recipientTabsContent">
                                            <div class="tab-pane fade show active" id="group" role="tabpanel">
                                                <div class="mb-3">
                                                    <label for="recipient_type" class="form-label">Recipient Type</label>
                                                    <select class="form-select" id="recipient_type" name="recipient_type">
                                                        <option value="drivers">All Drivers</option>
                                                        <option value="chairmen">All Chairmen</option>
                                                        <option value="secretaries">All Secretaries</option>
                                                        <option value="officials">All Officials</option>
                                                    </select>
                                                </div>
                                                <div class="form-check">
                                                    <input class="form-check-input" type="checkbox" id="send_to_all" name="send_to_all" checked>
                                                    <label class="form-check-label" for="send_to_all">
                                                        Send to all in selected group
                                                    </label>
                                                </div>
                                            </div>
                                            
                                            <div class="tab-pane fade" id="custom" role="tabpanel">
                                                <div class="form-check mb-2">
                                                    <input class="form-check-input" type="radio" name="recipient_type" id="recipient_custom" value="custom" checked>
                                                    <label class="form-check-label" for="recipient_custom">
                                                        Select specific recipients
                                                    </label>
                                                </div>
                                                
                                                <div class="card recipient-card">
                                                    <div class="card-body">
                                                        <h6>
                                                            Drivers
                                                            <button type="button" class="btn btn-sm btn-link" onclick="toggleCategory('drivers', true)">Select All</button>
                                                            <button type="button" class="btn btn-sm btn-link text-danger" onclick="toggleCategory('drivers', false)">Clear</button>
                                                        </h6>
                                                        <?php foreach ($recipient_groups['drivers'] as $driver): ?>
                                                            <div class="recipient-item" data-park="<?= $driver['park_id'] ?? '' ?>" data-role="drivers">
                                                                <input type="checkbox" name="specific_recipients[]" 
                                                                       id="driver_<?= $driver['driver_id'] ?>" 
                                                                       value="drivers_<?= $driver['driver_id'] ?>">
                                                                <label for="driver_<?= $driver['driver_id'] ?>">
                                                                    <?= htmlspecialchars($driver['full_name']) ?>
                                                                    <span class="user-badge badge bg-info">
                                                                        <?= htmlspecialchars($driver['park_name']) ?> - <?= htmlspecialchars($driver['stage_name']) ?>
                                                                    </span>
                                                                </label>
                                                            </div>
                                                        <?php endforeach; ?>

                                                        <h6 class="mt-3">
                                                            Chairmen
                                                            <button type="button" class="btn btn-sm btn-link" onclick="toggleCategory('chairmen', true)">Select All</button>
                                                            <button type="button" class="btn btn-sm btn-link text-danger" onclick="toggleCategory('chairmen', false)">Clear</button>
                                                        </h6>
                                                        <?php foreach ($recipient_groups['chairmen'] as $chairman): ?>
                                                            <div class="recipient-item" data-park="<?= $chairman['park_id'] ?? '' ?>" data-role="chairmen">
                                                                <input type="checkbox" name="specific_recipients[]" 
                                                                       id="chairman_<?= $chairman['chairman_id'] ?>" 
                                                                       value="chairmen_<?= $chairman['chairman_id'] ?>">
                                                                <label for="chairman_<?= $chairman['chairman_id'] ?>">
                                                                    <?= htmlspecialchars($chairman['full_name']) ?>
                                                                    <span class="user-badge badge bg-secondary">
                                                                        <?= htmlspecialchars($chairman['park_name']) ?> - <?= htmlspecialchars($chairman['stage_name']) ?>
                                                                    </span>
                                                                </label>
                                                            </div>
                                                        <?php endforeach; ?>

                                                        <h6 class="mt-3">
                                                            Secretaries
                                                            <button type="button" class="btn btn-sm btn-link" onclick="toggleCategory('secretaries', true)">Select All</button>
                                                            <button type="button" class="btn btn-sm btn-link text-danger" onclick="toggleCategory('secretaries', false)">Clear</button>
                                                        </h6>
                                                        <?php foreach ($recipient_groups['secretaries'] as $secretary): ?>
                                                            <div class="recipient-item" data-park="<?= $secretary['park_id'] ?? '' ?>" data-role="secretaries">
                                                                <input type="checkbox" name="specific_recipients[]" 
                                                                       id="secretary_<?= $secretary['secretary_id'] ?>" 
                                                                       value="secretaries_<?= $secretary['secretary_id'] ?>">
                                                                <label for="secretary_<?= $secretary['secretary_id'] ?>">
                                                                    <?= htmlspecialchars($secretary['full_name']) ?>
                                                                    <span class="user-badge badge bg-warning text-dark">
                                                                        <?= htmlspecialchars($secretary['park_name']) ?>
                                                                    </span>
                                                                </label>
                                                            </div>
                                                        <?php endforeach; ?>

                                                        <h6 class="mt-3">
                                                            Officials
                                                            <button type="button" class="btn btn-sm btn-link" onclick="toggleCategory('officials', true)">Select All</button>
                                                            <button type="button" class="btn btn-sm btn-link text-danger" onclick="toggleCategory('officials', false)">Clear</button>
                                                        </h6>
                                                        <?php foreach ($recipient_groups['officials'] as $official): ?>
                                                            <div class="recipient-item" data-role="officials">
                                                                <input type="checkbox" name="specific_recipients[]" 
                                                                       id="official_<?= $official['official_id'] ?>" 
                                                                       value="officials_<?= $official['official_id'] ?>">
                                                                <label for="official_<?= $official['official_id'] ?>">
                                                                    <?= htmlspecialchars($official['full_name']) ?>
                                                                    <span class="user-badge badge bg-primary">
                                                                        Park Official
                                                                    </span>
                                                                </label>
                                                            </div>
                                                        <?php endforeach; ?>
                                                    </div>
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                    
                                    <div class="d-grid gap-2">
                                        <button type="submit" name="send_message" class="btn btn-primary btn-lg">
                                            <i class="bi bi-send"></i> Send Message
                                        </button>
                                    </div>
                                </form>
                            </div>
                        </div>
                    </div>
                </div>
                
                <!-- Recipient Summary -->
                <div class="row mt-4">
                    <div class="col-md-3">
                        <div class="card text-center position-relative">
                            <div class="card-body">
                                <h3><?= count($recipient_groups['drivers']) ?></h3>
                                <p class="text-muted">Drivers</p>
                            </div>
                            <div class="card-footer bg-transparent">
                                <i class="bi bi-people fs-1 text-info"></i>
                            </div>
                        </div>
                    </div>
                    <div class="col-md-3">
                        <div class="card text-center position-relative">
                            <div class="card-body">
                                <h3><?= count($recipient_groups['chairmen']) ?></h3>
                                <p class="text-muted">Chairmen</p>
                            </div>
                            <div class="card-footer bg-transparent">
                                <i class="bi bi-person-badge fs-1 text-secondary"></i>
                            </div>
                        </div>
                    </div>
                    <div class="col-md-3">
                        <div class="card text-center position-relative">
                            <div class="card-body">
                                <h3><?= count($recipient_groups['secretaries']) ?></h3>
                                <p class="text-muted">Secretaries</p>
                            </div>
                            <div class="card-footer bg-transparent">
                                <i class="bi bi-person-workspace fs-1 text-warning"></i>
                            </div>
                        </div>
                    </div>
                    <div class="col-md-3">
                        <div class="card text-center position-relative">
                            <div class="card-body">
                                <h3><?= count($recipient_groups['officials']) ?></h3>
                                <p class="text-muted">Officials</p>
                            </div>
                            <div class="card-footer bg-transparent">
                                <i class="bi bi-person-gear fs-1 text-primary"></i>
                            </div>
                        </div>
                    </div>
                </div>
                
                <!-- Sent Messages History -->
                <div class="row mt-4">
                    <div class="col-md-12">
                        <div class="card">
                            <div class="card-header bg-secondary text-white">
                                <h5 class="mb-0"><i class="bi bi-clock-history"></i> Sent Messages</h5>
                            </div>
                            <div class="card-body">
                                <div class="table-responsive">
                                    <table class="table table-striped">
                                        <thead>
                                            <tr>
                                                <th>Date</th>
                                                <th>Subject</th>
                                                <th>Type</th>
                                                <th>Recipients</th>
                                                <th>Status</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            <?php
                                            // Fetch sent messages history
                                            $mysqli = new mysqli('localhost', 'root', '', 'ATMS');
                                            $stmt = $mysqli->prepare("
                                                SELECT m.*, COUNT(r.message_id) as recipient_count
                                                FROM messages m
                                                LEFT JOIN message_recipients r ON m.message_id = r.message_id
                                                WHERE m.sender_id = ? AND m.sender_type = 'official'
                                                GROUP BY m.message_id
                                                ORDER BY m.sent_at DESC
                                                LIMIT 10
                                            ");
                                            $stmt->bind_param("i", $official_id);
                                            $stmt->execute();
                                            $sent_messages = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
                                            $stmt->close();
                                            $mysqli->close();
                                            
                                            foreach ($sent_messages as $message): ?>
                                                <tr>
                                                    <td><?= date('M j, g:i A', strtotime($message['sent_at'])) ?></td>
                                                    <td><?= htmlspecialchars($message['subject']) ?></td>
                                                    <td>
                                                        <span class="badge bg-<?= 
                                                            $message['message_type'] === 'alert' ? 'danger' : 
                                                            ($message['message_type'] === 'announcement' ? 'primary' : 
                                                            'secondary') ?>">
                                                            <?= ucfirst($message['message_type']) ?>
                                                        </span>
                                                    </td>
                                                    <td><?= $message['recipient_count'] ?> recipients</td>
                                                    <td>
                                                        <span class="badge bg-success">Sent</span>
                                                    </td>
                                                </tr>
                                            <?php endforeach; ?>
                                        </tbody>
                                    </table>
                                </div>
                                <div class="text-center mt-3">
                                    <a href="official_messages_history.php" class="btn btn-outline-primary">
                                        View Full Message History
                                    </a>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </main>
        </div>
    </div>

    <!-- Bootstrap JS Bundle with Popper -->
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    
    <script>
        // Initialize tab functionality
        const tabElms = document.querySelectorAll('button[data-bs-toggle="tab"]');
        tabElms.forEach(tabElm => {
            tabElm.addEventListener('shown.bs.tab', function (event) {
                if (event.target.id === 'custom-tab') {
                    document.getElementById('recipient_custom').checked = true;
                }
            });
        });
        
        // Select all/none functionality for custom recipients
        function selectAllRecipients(selectAll) {
            const checkboxes = document.querySelectorAll('input[name="specific_recipients[]"]');
            checkboxes.forEach(checkbox => {
                checkbox.checked = selectAll;
            });
        }

        // Toggle select/deselect all for a category
        function toggleCategory(category, selectAll) {
            const checkboxes = document.querySelectorAll(`input[name="specific_recipients[]"][id^="${category}_"]`);
            checkboxes.forEach(checkbox => {
                checkbox.checked = selectAll;
            });
        }
        
        // Filter functionality
        document.getElementById('parkFilter').addEventListener('change', filterRecipients);
        document.getElementById('roleFilter').addEventListener('change', filterRecipients);
        
        function filterRecipients() {
            const parkFilter = document.getElementById('parkFilter').value;
            const roleFilter = document.getElementById('roleFilter').value;
            
            document.querySelectorAll('.recipient-item').forEach(item => {
                const park = item.dataset.park || '';
                const role = item.dataset.role || '';
                
                const parkMatch = parkFilter === 'all' || park === parkFilter;
                const roleMatch = roleFilter === 'all' || role === roleFilter;
                
                if (parkMatch && roleMatch) {
                    item.style.display = 'block';
                } else {
                    item.style.display = 'none';
                }
            });
        }
        
        // Initialize filters
        filterRecipients();
    </script>
</body>
</html>