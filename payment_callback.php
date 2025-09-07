<?php
session_start();
require_once 'db_config.php';

$tx_ref = $_GET['transaction_id'] ?? '';

if ($tx_ref && isset($_SESSION['user_id'])) {
    $mysqli = new mysqli('localhost', 'root', '', 'ATMS');
    $stmt = $mysqli->prepare("UPDATE drivers SET payment_status = 'paid' WHERE driver_id = ?");
    $stmt->bind_param("i", $_SESSION['user_id']);
    $stmt->execute();
    $stmt->close();
    $mysqli->close();
}

header('Location: driver_dashboard.php');
exit();
<?php $mysqli->close(); ?>