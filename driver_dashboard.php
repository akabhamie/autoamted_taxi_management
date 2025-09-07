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

// Get driver details
$stmt = $mysqli->prepare("
    SELECT d.*, v.vehicle_type, v.registration_number, 
           c.full_name AS chairman_name, s.stage_name, s.park_id,
           p.park_name, p.location AS park_location, 
           p.boundary_lat, p.boundary_lng, p.boundary_radius
    FROM drivers d
    LEFT JOIN vehicles v ON d.driver_id = v.driver_id
    LEFT JOIN stage_chairmen c ON d.chairman_id = c.chairman_id
    LEFT JOIN stages s ON c.stage_location = s.stage_id
    LEFT JOIN parks p ON s.park_id = p.park_id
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

// Get current token if exists
$current_token = null;
$stmt = $mysqli->prepare("
    SELECT * FROM queue_tokens 
    WHERE driver_id = ? AND status = 'active'
    ORDER BY created_at DESC LIMIT 1
");
$stmt->bind_param("i", $driver_id);
$stmt->execute();
$current_token = $stmt->get_result()->fetch_assoc();
$stmt->close();

// Get current queue position
$queue_position = 0;
if ($current_token) {
    $stmt = $mysqli->prepare("
        SELECT COUNT(*) AS position 
        FROM queue_tokens 
        WHERE stage_id = ? AND status = 'active' AND created_at < ?
    ");
    $stmt->bind_param("is", $driver['chairman_id'], $current_token['created_at']);
    $stmt->execute();
    $queue_position = $stmt->get_result()->fetch_assoc()['position'] + 1;
    $stmt->close();
}

// Process form submissions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (isset($_POST['generate_token'])) {
        try {
            // Check if driver already has an active token
            if ($current_token) {
                throw new Exception('You already have an active token');
            }
            
            // Check if driver is assigned to a chairman with a stage
            if (!$driver['chairman_id'] || !$driver['stage_name']) {
                throw new Exception('You must be assigned to a stage to generate a token');
            }
            
            // Check if within park boundary
            if (isset($_POST['current_lat']) && isset($_POST['current_lng'])) {
                $distance = haversineDistance(
                    (float)$_POST['current_lat'],
                    (float)$_POST['current_lng'],
                    (float)$driver['boundary_lat'],
                    (float)$driver['boundary_lng']
                );
                if ($distance > $driver['boundary_radius']) {
                    throw new Exception('You must be within the park boundary to generate a token');
                }
            }
            
            // Generate token
            $token_number = 'TKN-' . strtoupper(substr(uniqid(), -6));
            
            // Insert token
            $stmt = $mysqli->prepare("
                INSERT INTO queue_tokens 
                (token_number, driver_id, stage_id, vehicle_type, registration_number)
                VALUES (?, ?, ?, ?, ?)
            ");
            $stmt->bind_param(
                "siiss", 
                $token_number,
                $driver_id,
                $driver['chairman_id'],
                $driver['vehicle_type'],
                $driver['registration_number']
            );

            if (!$stmt->execute()) {
                throw new Exception('Failed to generate token: ' . $stmt->error);
            }

            $stmt->close();
            
            // Log activity
            $log_stmt = $mysqli->prepare("
                INSERT INTO system_logs 
                (user_type, user_id, action, description)
                VALUES ('driver', ?, ?, ?)
            ");
            $log_action = "Generated queue token";
            $log_desc = "Token: $token_number";
            $log_stmt->bind_param("iss", $driver_id, $log_action, $log_desc);
            $log_stmt->execute();
            $log_stmt->close();
            
            // Refresh token data
            $stmt = $mysqli->prepare("
                SELECT * FROM queue_tokens 
                WHERE driver_id = ? AND status = 'active'
                ORDER BY created_at DESC LIMIT 1
            ");
            $stmt->bind_param("i", $driver_id);
            $stmt->execute();
            $current_token = $stmt->get_result()->fetch_assoc();
            $stmt->close();
            
            // Refresh queue position
            $stmt = $mysqli->prepare("
                SELECT COUNT(*) AS position 
                FROM queue_tokens 
                WHERE stage_id = ? AND status = 'active' AND created_at < ?
            ");
            $stmt->bind_param("is", $driver['chairman_id'], $current_token['created_at']);
            $stmt->execute();
            $queue_position = $stmt->get_result()->fetch_assoc()['position'] + 1;
            $stmt->close();
            
            $success = "Token generated successfully!";
            
        } catch (Exception $e) {
            $error = $e->getMessage();
        }
    }
    elseif (isset($_POST['leave_queue'])) {
        try {
            if (!$current_token) {
                throw new Exception('You don\'t have an active token');
            }
            
            // Update token status
            $stmt = $mysqli->prepare("
                UPDATE queue_tokens 
                SET status = 'completed', completed_at = NOW()
                WHERE token_id = ?
            ");
            $stmt->bind_param("i", $current_token['token_id']);
            
            if (!$stmt->execute()) {
                throw new Exception('Failed to leave queue: ' . $stmt->error);
            }
            
            $stmt->close();
            
            // Log activity
            $log_stmt = $mysqli->prepare("
                INSERT INTO system_logs 
                (user_type, user_id, action, description)
                VALUES ('driver', ?, ?, ?)
            ");
            $log_action = "Left queue";
            $log_desc = "Token: {$current_token['token_number']}";
            $log_stmt->bind_param("iss", $driver_id, $log_action, $log_desc);
            $log_stmt->execute();
            $log_stmt->close();
            
            $current_token = null;
            $queue_position = 0;
            $success = "You have left the queue successfully!";
            
        } catch (Exception $e) {
            $error = $e->getMessage();
        }
    }
}

// Get current queue for the stage
$queue = [];
if ($driver['chairman_id']) {
    $stmt = $mysqli->prepare("
        SELECT t.*, d.full_name AS driver_name
        FROM queue_tokens t
        JOIN drivers d ON t.driver_id = d.driver_id
        WHERE t.stage_id = ? AND t.status = 'active'
        ORDER BY t.created_at ASC
        LIMIT 10
    ");
    $stmt->bind_param("i", $driver['chairman_id']);
    $stmt->execute();
    $queue = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();
}

$mysqli->close();

// Initialize error and success variables to avoid undefined variable notices
$error = $error ?? '';
$success = $success ?? '';

function haversineDistance($lat1, $lon1, $lat2, $lon2) {
    $earthRadius = 6371000; // meters
    $latDelta = deg2rad($lat2 - $lat1);
    $lonDelta = deg2rad($lon2 - $lon1);
    $a = sin($latDelta / 2) * sin($latDelta / 2) +
         cos(deg2rad($lat1)) * cos(deg2rad($lat2)) *
         sin($lonDelta / 2) * sin($lonDelta / 2);
    $c = 2 * atan2(sqrt($a), sqrt(1 - $a));
    return $earthRadius * $c;
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Simple Driver Dashboard</title>
    <style>
    :root {
        --primary: #2563eb;
        --primary-dark: #1d4ed8;
        --success: #10b981;
        --success-dark: #059669;
        --danger: #ef4444;
        --danger-dark: #dc2626;
        --gray: #f8f9fa;
        --gray-dark: #374151;
        --shadow: 0 4px 24px rgba(37, 99, 235, 0.10);
    }
    * {
        margin: 0;
        padding: 0;
        box-sizing: border-box;
    }
    body {
        font-family: 'Poppins', 'Segoe UI', Arial, sans-serif;
        background: var(--gray);
        color: var(--gray-dark);
        font-size: 18px;
        min-height: 100vh;
    }
    .container {
        max-width: 600px;
        margin: 0 auto;
        padding: 20px 10px 40px 10px;
    }
    .header {
        background: linear-gradient(135deg, var(--primary), var(--primary-dark));
        color: white;
        padding: 32px 15px 24px 15px;
        text-align: center;
        margin-bottom: 28px;
        border-radius: 0 0 32px 32px;
        box-shadow: var(--shadow);
        position: relative;
    }
    .header h1 {
        font-size: 2rem;
        font-weight: 700;
        margin-bottom: 6px;
        letter-spacing: 1px;
    }
    .header p {
        font-size: 1.1rem;
        opacity: 0.92;
        margin-bottom: 0;
    }
    .logout-btn {
        position: absolute;
        top: 18px;
        right: 18px;
        background: rgba(255,255,255,0.18);
        color: white;
        border: none;
        padding: 10px 18px;
        border-radius: 12px;
        font-size: 15px;
        text-decoration: none;
        transition: background 0.2s;
        font-weight: 600;
        z-index: 2;
    }
    .logout-btn:hover {
        background: rgba(255,255,255,0.32);
        color: #fff;
    }
    .nav-tabs {
        display: flex;
        background: #fff;
        border-radius: 16px;
        padding: 6px;
        margin-bottom: 28px;
        box-shadow: 0 2px 12px rgba(0,0,0,0.07);
        overflow-x: auto;
        gap: 8px;
    }
    .nav-tab {
        flex: 1;
        padding: 14px 0;
        text-align: center;
        background: none;
        border: none;
        border-radius: 10px;
        font-size: 1.08rem;
        font-weight: 600;
        color: #6b7280;
        cursor: pointer;
        transition: all 0.2s;
        min-width: 90px;
        letter-spacing: 0.5px;
    }
    .nav-tab.active {
        background: linear-gradient(135deg, var(--primary), var(--primary-dark));
        color: #fff;
        box-shadow: 0 2px 8px rgba(37,99,235,0.13);
        transform: scale(1.04);
    }
    .card {
        background: #fff;
        border-radius: 22px;
        padding: 28px 22px;
        margin-bottom: 24px;
        box-shadow: var(--shadow);
        border: none;
        transition: box-shadow 0.2s;
    }
    .card:hover {
        box-shadow: 0 8px 32px rgba(37,99,235,0.13);
    }
    .token-status {
        text-align: center;
    }
    .status-icon {
        width: 84px;
        height: 84px;
        border-radius: 50%;
        margin: 0 auto 18px;
        display: flex;
        align-items: center;
        justify-content: center;
        font-size: 2.5rem;
        box-shadow: 0 2px 12px rgba(16,185,129,0.08);
    }
    .status-icon.success {
        background: linear-gradient(135deg, var(--success), var(--success-dark));
        color: white;
    }
    .status-icon.waiting {
        background: linear-gradient(135deg, var(--primary), var(--primary-dark));
        color: white;
    }
    .queue-position {
        background: linear-gradient(135deg, var(--primary), var(--primary-dark));
        color: white;
        font-size: 2.1rem;
        font-weight: 800;
        padding: 18px 0;
        border-radius: 15px;
        margin: 18px 0 10px 0;
        display: inline-block;
        min-width: 120px;
        letter-spacing: 2px;
        box-shadow: 0 2px 10px rgba(37,99,235,0.09);
    }
    .token-number {
        font-size: 1.1rem;
        font-weight: 700;
        color: var(--gray-dark);
        margin: 10px 0 0 0;
    }
    .btn {
        display: block;
        width: 100%;
        padding: 18px;
        font-size: 1.15rem;
        font-weight: 700;
        border: none;
        border-radius: 14px;
        cursor: pointer;
        transition: all 0.2s;
        text-decoration: none;
        text-align: center;
        margin: 14px 0;
        box-shadow: 0 4px 15px rgba(0,0,0,0.09);
    }
    .btn-primary {
        background: linear-gradient(135deg, var(--success), var(--success-dark));
        color: white;
    }
    .btn-primary:hover:not(:disabled) {
        transform: translateY(-2px) scale(1.02);
        box-shadow: 0 6px 20px rgba(16,185,129,0.18);
    }
    .btn-danger {
        background: linear-gradient(135deg, var(--danger), var(--danger-dark));
        color: white;
    }
    .btn-danger:hover {
        transform: translateY(-2px) scale(1.02);
        box-shadow: 0 6px 20px rgba(239,68,68,0.18);
    }
    .btn:disabled {
        background: #d1d5db;
        color: #9ca3af;
        cursor: not-allowed;
        transform: none;
        box-shadow: none;
    }
    .location-status {
        padding: 13px;
        border-radius: 10px;
        margin: 13px 0;
        font-weight: 600;
        text-align: center;
        font-size: 1rem;
    }
    .location-status.success {
        background: #dcfce7;
        color: #166534;
        border: 2px solid #bbf7d0;
    }
    .location-status.warning {
        background: #fef3c7;
        color: #92400e;
        border: 2px solid #fde68a;
    }
    .location-status.error {
        background: #fee2e2;
        color: #991b1b;
        border: 2px solid #fecaca;
    }
    .queue-item {
        display: flex;
        align-items: center;
        padding: 13px 10px;
        margin: 10px 0;
        background: #f8fafc;
        border-radius: 13px;
        border-left: 4px solid #e2e8f0;
        box-shadow: 0 1px 6px rgba(0,0,0,0.03);
        transition: background 0.2s;
    }
    .queue-item.current {
        background: linear-gradient(135deg, #dbeafe, #bfdbfe);
        border-left-color: var(--primary);
        box-shadow: 0 2px 10px rgba(37,99,235,0.13);
    }
    .queue-number {
        background: var(--primary);
        color: white;
        width: 40px;
        height: 40px;
        border-radius: 50%;
        display: flex;
        align-items: center;
        justify-content: center;
        font-weight: 700;
        margin-right: 15px;
        font-size: 1.1rem;
    }
    .queue-info h4 {
        font-size: 1.1rem;
        font-weight: 600;
        margin-bottom: 3px;
    }
    .queue-info p {
        color: #6b7280;
        font-size: 0.98rem;
        margin-bottom: 0;
    }
    .current-badge {
        background: var(--primary);
        color: white;
        padding: 6px 14px;
        border-radius: 20px;
        font-size: 0.95rem;
        font-weight: 600;
        margin-left: auto;
        box-shadow: 0 1px 6px rgba(37,99,235,0.10);
    }
    .info-item {
        margin-bottom: 18px;
        padding-bottom: 13px;
        border-bottom: 1px solid #f1f5f9;
    }
    .info-item:last-child {
        border-bottom: none;
        margin-bottom: 0;
    }
    .info-label {
        font-size: 0.98rem;
        color: #6b7280;
        font-weight: 600;
        margin-bottom: 3px;
    }
    .info-value {
        font-size: 1.13rem;
        font-weight: 600;
        color: var(--gray-dark);
    }
    .alert {
        padding: 15px 20px;
        border-radius: 12px;
        margin: 15px 0;
        font-weight: 600;
        text-align: center;
        font-size: 1.05rem;
    }
    .alert-success {
        background: #dcfce7;
        color: #166534;
        border: 2px solid #bbf7d0;
    }
    .alert-danger {
        background: #fee2e2;
        color: #991b1b;
        border: 2px solid #fecaca;
    }
    .section {
        display: none;
        animation: fadeIn 0.4s;
    }
    .section.active {
        display: block;
        animation: fadeIn 0.4s;
    }
    @keyframes fadeIn {
        from { opacity: 0; transform: translateY(10px);}
        to { opacity: 1; transform: translateY(0);}
    }
    .date-display {
        background: #fff;
        padding: 15px;
        border-radius: 12px;
        text-align: center;
        margin-top: 22px;
        color: #6b7280;
        font-weight: 600;
        box-shadow: 0 2px 10px rgba(0,0,0,0.04);
        font-size: 1.08rem;
    }
    @media (max-width: 600px) {
        .container {
            padding: 8px;
        }
        .header {
            padding: 16px 6px 14px 6px;
        }
        .header h1 {
            font-size: 1.2rem;
        }
        .card {
            padding: 14px 8px;
        }
        .btn {
            padding: 13px;
            font-size: 1rem;
        }
        .queue-position {
            font-size: 1.3rem;
            padding: 10px 0;
        }
    }
    </style>
</head>
<body>
    <div class="header">
        <a href="login.php" class="logout-btn">Logout</a>
        <h1><?= htmlspecialchars($driver['full_name']) ?></h1>
        <p>Taxi Driver</p>
    </div>

    <div class="container">
        <?php if ($error): ?>
            <div class="alert alert-danger"><?= htmlspecialchars($error) ?></div>
        <?php endif; ?>
        
        <?php if ($success): ?>
            <div class="alert alert-success"><?= htmlspecialchars($success) ?></div>
        <?php endif; ?>

        <!-- Payment Restriction Card -->
        <div id="paySection" class="card" style="display:none;">
            <h2 style="color: #374151; margin-bottom: 12px;">🔒 Access Restricted</h2>
            <p style="margin-bottom: 18px;">Please pay the daily UGX 1,000 to access the system.</p>
            <button class="btn btn-primary" onclick="simulatePayment('MTN')">Pay with MTN</button>
            <button class="btn btn-primary" onclick="simulatePayment('Airtel')">Pay with Airtel</button>
        </div>

        <!-- Payment Timer -->
        <div id="paymentTimer" class="card" style="display:none; background: #fef3c7; color: #92400e; text-align:center;">
            <h3 style="margin-bottom:10px;">✅ Payment Active</h3>
            <div>Expires in <span id="timerCountdown"></span></div>
        </div>

        <!-- Restricted Features Wrapper -->
        <div id="restrictedFeatures">
            <!-- Navigation -->
            <div class="nav-tabs">
                <button class="nav-tab active" onclick="showSection('home')">Home</button>
                <button class="nav-tab" onclick="showSection('queue')">Queue</button>
                <button class="nav-tab" onclick="showSection('profile')">Profile</button>
                <a href="driver_queue.php" class="nav-tab">Stage</a>
            </div>

            <!-- Home Section -->
            <div id="home" class="section active">
                <!-- Token Status -->
                <div class="card">
                    <?php if ($current_token): ?>
                        <div class="token-status">
                            <div class="status-icon success">✓</div>
                            <h2 style="font-size: 24px; margin-bottom: 15px; color: #374151;">You're in Queue!</h2>
                            
                            <div class="queue-position">#<?= $queue_position ?></div>
                            
                            <div class="token-number">Token: <?= htmlspecialchars($current_token['token_number']) ?></div>
                            <p style="color: #6b7280; margin-bottom: 25px;">
                                Generated at <?= date('M j, g:i A', strtotime($current_token['created_at'])) ?>
                            </p>
                            
                            <form method="POST" style="margin-top: 25px;">
                                <button type="submit" name="leave_queue" class="btn btn-danger">
                                    Leave Queue
                                </button>
                            </form>
                        </div>
                    <?php else: ?>
                        <div class="token-status">
                            <div class="status-icon waiting">⏱</div>
                            <h2 style="font-size: 24px; margin-bottom: 20px; color: #374151;">Join the Queue</h2>
                            
                            <?php if ($driver['chairman_id'] && $driver['stage_name'] && $driver['boundary_lat'] && $driver['boundary_lng'] && $driver['boundary_radius']): ?>
                                <div id="geoStatus" class="location-status warning">Checking your location...</div>
                                
                                <form method="POST" id="tokenForm">
                                    <input type="hidden" name="current_lat" id="currentLat">
                                    <input type="hidden" name="current_lng" id="currentLng">
                                    <button type="submit" name="generate_token" id="generateTokenBtn" class="btn btn-primary" disabled>
                                        Get My Token
                                    </button>
                                </form>
                            <?php else: ?>
                                <div class="alert alert-danger">
                                    You must be assigned to a stage to generate a token.
                            </div>
                            <?php endif; ?>
                        </div>
                    <?php endif; ?>
                </div>

                <!-- Stage Info -->
                <div class="card">
                    <h3 style="font-size: 20px; margin-bottom: 20px; color: #374151;">📍 My Stage</h3>
                    
                    <div class="info-item">
                        <div class="info-label">Stage</div>
                        <div class="info-value"><?= htmlspecialchars($driver['stage_name'] ?? 'Not assigned') ?></div>
                    </div>
                    
                    <div class="info-item">
                        <div class="info-label">Park</div>
                        <div class="info-value"><?= htmlspecialchars($driver['park_name'] ?? 'Not assigned') ?></div>
                    </div>
                    
                    <div class="info-item">
                        <div class="info-label">Chairman</div>
                        <div class="info-value"><?= htmlspecialchars($driver['chairman_name'] ?? 'Not assigned') ?></div>
                    </div>
                </div>
            </div>

            <!-- Queue Section -->
            <div id="queue" class="section">
                <div class="card">
                    <h2 style="font-size: 22px; margin-bottom: 25px; color: #374151;">🕐 Current Queue</h2>
                    
                    <?php if (!empty($queue)): ?>
                        <?php foreach ($queue as $index => $q): ?>
                            <div class="queue-item <?= $q['driver_id'] == $driver_id ? 'current' : '' ?>">
                                <div class="queue-number"><?= $index + 1 ?></div>
                                <div class="queue-info">
                                    <h4><?= htmlspecialchars($q['driver_name']) ?></h4>
                                    <p><?= htmlspecialchars($q['vehicle_type']) ?> (<?= htmlspecialchars($q['registration_number']) ?>)</p>
                                </div>
                                <?php if ($q['driver_id'] == $driver_id): ?>
                                    <span class="current-badge">You</span>
                                <?php endif; ?>
                            </div>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <p style="text-align: center; color: #6b7280; font-size: 18px; padding: 30px 0;">
                            No vehicles currently in queue.
                        </p>
                    <?php endif; ?>
                </div>
            </div>

            <!-- Profile Section -->
            <div id="profile" class="section">
                <div class="card">
                    <h2 style="font-size: 22px; margin-bottom: 25px; color: #374151;">👤 My Information</h2>
                    
                    <div class="info-item">
                        <div class="info-label">Full Name</div>
                        <div class="info-value"><?= htmlspecialchars($driver['full_name']) ?></div>
                    </div>
                    
                    <div class="info-item">
                        <div class="info-label">License Number</div>
                        <div class="info-value"><?= htmlspecialchars($driver['license_number']) ?></div>
                    </div>
                    
                    <div class="info-item">
                        <div class="info-label">Vehicle</div>
                        <div class="info-value">
                            <?php if ($driver['vehicle_type']): ?>
                                <?= htmlspecialchars($driver['vehicle_type']) ?> (<?= htmlspecialchars($driver['registration_number']) ?>)
                            <?php else: ?>
                                <span style="color: #9ca3af;">No vehicle assigned</span>
                            <?php endif; ?>
                        </div>
                    </div>
                    
                    <div class="info-item">
                        <div class="info-label">Phone Number</div>
                        <div class="info-value">📞 <?= htmlspecialchars($driver['phone']) ?></div>
                    </div>
                </div>
            </div>
        </div>
        <!-- Date Display -->
        <div class="date-display">
            Today: <?= date('l, F j, Y') ?>
        </div>
    </div>

    <div id="paymentModal" style="display:none; position:fixed; top:0; left:0; width:100vw; height:100vh; background:rgba(0,0,0,0.35); z-index:9999; align-items:center; justify-content:center;">
        <div style="background:#fff; border-radius:16px; padding:32px 24px; max-width:350px; width:90%; margin:auto; box-shadow:0 8px 32px rgba(37,99,235,0.13); text-align:center; position:relative;">
            <h2 id="modalTitle" style="margin-bottom:18px; color:#374151;">Enter Phone Number</h2>
            <input type="text" id="modalPhone" placeholder="e.g. 0771234567" style="width:100%; padding:12px; font-size:1.1rem; border-radius:8px; border:1px solid #e5e7eb; margin-bottom:18px;">
            <div id="modalError" style="color:#dc2626; font-size:0.98rem; margin-bottom:10px; display:none;"></div>
            <button id="modalPayBtn" class="btn btn-primary" style="margin-bottom:10px;">Pay</button>
            <button onclick="closePaymentModal()" class="btn" style="background:#e5e7eb; color:#374151;">Cancel</button>
        </div>
    </div>

    <script>
const driverId = <?= json_encode($driver_id) ?>;
const paymentDurationMs = 24 * 60 * 60 * 1000; // 24 hours

function getPaymentInfo() {
    const info = localStorage.getItem('driverPayment_' + driverId);
    return info ? JSON.parse(info) : null;
}

function setPaymentInfo() {
    const expiresAt = Date.now() + paymentDurationMs;
    localStorage.setItem('driverPayment_' + driverId, JSON.stringify({ paid: true, expiresAt }));
}

function clearPaymentInfo() {
    localStorage.removeItem('driverPayment_' + driverId);
}

let selectedNetwork = null;

function simulatePayment(network) {
    selectedNetwork = network;
    document.getElementById('modalTitle').textContent = `Pay with ${network}`;
    document.getElementById('modalPhone').value = '';
    document.getElementById('modalError').style.display = 'none';
    document.getElementById('paymentModal').style.display = 'flex';
    document.getElementById('modalPhone').focus();
}

function closePaymentModal() {
    document.getElementById('paymentModal').style.display = 'none';
}

document.getElementById('modalPayBtn').onclick = function() {
    const phone = document.getElementById('modalPhone').value.trim();
    const errorDiv = document.getElementById('modalError');
    if (!/^\d{10,13}$/.test(phone)) {
        errorDiv.textContent = "Please enter a valid phone number (10-13 digits).";
        errorDiv.style.display = 'block';
        return;
    }
    errorDiv.style.display = 'none';
    closePaymentModal();
    setTimeout(function() {
        alert(`${selectedNetwork} payment successful for ${phone}!`);
        setPaymentInfo();
        enableFeatures();
        showPaymentTimer();
    }, 400);
};

function enableFeatures() {
    const restricted = document.getElementById('restrictedFeatures');
    if (restricted) {
        restricted.style.opacity = '1';
        restricted.style.pointerEvents = 'auto';
    }
    document.getElementById('paySection').style.display = 'none';
    showPaymentTimer();
    document.querySelectorAll('button[disabled]').forEach(btn => btn.disabled = false);
}

function disableFeatures() {
    const restricted = document.getElementById('restrictedFeatures');
    if (restricted) {
        restricted.style.opacity = '0.4';
        restricted.style.pointerEvents = 'none';
    }
    document.getElementById('paySection').style.display = '';
    document.getElementById('paymentTimer').style.display = 'none';
    document.querySelectorAll('button[name="generate_token"]').forEach(btn => btn.disabled = true);
}

function showPaymentTimer() {
    const info = getPaymentInfo();
    const timerDiv = document.getElementById('paymentTimer');
    if (info && info.paid && info.expiresAt > Date.now()) {
        timerDiv.style.display = '';
        updateTimerCountdown();
    } else {
        timerDiv.style.display = 'none';
    }
}

function updateTimerCountdown() {
    const info = getPaymentInfo();
    if (!info || !info.paid) return;
    const timerSpan = document.getElementById('timerCountdown');
    function update() {
        const msLeft = info.expiresAt - Date.now();
        if (msLeft <= 0) {
            clearPaymentInfo();
            disableFeatures();
            return;
        }
        const hours = Math.floor(msLeft / (1000 * 60 * 60));
        const mins = Math.floor((msLeft % (1000 * 60 * 60)) / (1000 * 60));
        const secs = Math.floor((msLeft % (1000 * 60)) / 1000);
        timerSpan.textContent = `${hours}h ${mins}m ${secs}s`;
    }
    update();
    window.paymentTimerInterval && clearInterval(window.paymentTimerInterval);
    window.paymentTimerInterval = setInterval(update, 1000);
}

window.addEventListener('DOMContentLoaded', () => {
    const info = getPaymentInfo();
    if (info && info.paid && info.expiresAt > Date.now()) {
        enableFeatures();
        showPaymentTimer();
    } else {
        disableFeatures();
    }
});

        // Navigation
        function showSection(sectionId) {
            // Hide all sections
            const sections = document.querySelectorAll('.section');
            sections.forEach(section => section.classList.remove('active'));
            
            // Remove active class from all tabs
            const tabs = document.querySelectorAll('.nav-tab');
            tabs.forEach(tab => tab.classList.remove('active'));
            
            // Show selected section
            document.getElementById(sectionId).classList.add('active');
            
            // Add active class to clicked tab
            event.target.classList.add('active');
        }

        // Location checking
        const parkLat = <?= $driver['boundary_lat'] ?? 'null' ?>;
        const parkLng = <?= $driver['boundary_lng'] ?? 'null' ?>;
        const parkRadius = <?= $driver['boundary_radius'] ?? 300 ?>;
        let boundaryViolationCount = 0;
        const maxViolationsBeforeRemoval = 2; // 2 consecutive violations (1 minute)

        function getDistanceFromLatLonInMeters(lat1, lon1, lat2, lon2) {
            const R = 6371000;
            const dLat = (lat2 - lat1) * Math.PI / 180;
            const dLon = (lon2 - lon1) * Math.PI / 180;
            const a =
                Math.sin(dLat / 2) * Math.sin(dLat / 2) +
                Math.cos(lat1 * Math.PI / 180) * Math.cos(lat2 * Math.PI / 180) *
                Math.sin(dLon / 2) * Math.sin(dLon / 2);
            const c = 2 * Math.atan2(Math.sqrt(a), Math.sqrt(1 - a));
            return R * c;
        }

        function checkLocation() {
            const btn = document.getElementById("generateTokenBtn");
            const geoStatus = document.getElementById("geoStatus");
            const hasActiveToken = <?= $current_token ? 'true' : 'false' ?>;
            const tokenId = "<?= $current_token['token_id'] ?? '' ?>";

            if ((!btn && !hasActiveToken) || parkLat === null || parkLng === null) return;

            if (navigator.geolocation) {
                navigator.geolocation.getCurrentPosition(
                    function(position) {
                        const userLat = position.coords.latitude;
                        const userLng = position.coords.longitude;

                        if (document.getElementById('currentLat')) {
                            document.getElementById('currentLat').value = userLat;
                            document.getElementById('currentLng').value = userLng;
                        }

                        const distance = getDistanceFromLatLonInMeters(userLat, userLng, parkLat, parkLng);

                        if (distance <= parkRadius) {
                            boundaryViolationCount = 0;
                            if (btn) {
                                btn.disabled = false;
                                geoStatus.textContent = "You are within the park boundary.";
                                geoStatus.className = "text-success small mt-2";
                            }
                        } else {
                            boundaryViolationCount++;
                            if (btn) {
                                btn.disabled = true;
                                geoStatus.textContent = "You are outside the park boundary (" + Math.round(distance) + "m away).";
                                geoStatus.className = "text-danger small mt-2";
                            }
                            // If has active token and outside boundary for consecutive checks
                            if (hasActiveToken && boundaryViolationCount >= maxViolationsBeforeRemoval && tokenId) {
                                fetch('auto_leave_queue.php', {
                                    method: 'POST',
                                    headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                                    body: 'token_id=' + encodeURIComponent(tokenId)
                                })
                                .then(response => response.json())
                                .then(data => {
                                    if (data.success) {
                                        location.reload();
                                    }
                                });
                            }
                        }
                    },
                    function(error) {
                        if (btn) {
                            btn.disabled = true;
                            geoStatus.textContent = "Geolocation error: " + error.message;
                            geoStatus.className = "text-danger small mt-2";
                        }
                    },
                    { enableHighAccuracy: true, timeout: 10000, maximumAge: 0 }
                );
            } else {
                if (btn) {
                    btn.disabled = true;
                    geoStatus.textContent = "Geolocation is not supported by your browser.";
                    geoStatus.className = "text-danger small mt-2";
                }
            }
        }

        checkLocation();
        const locationCheckInterval = setInterval(checkLocation, 30000);
        window.addEventListener('beforeunload', function() {
            clearInterval(locationCheckInterval);
        });
    </script>
</body>
</html>


