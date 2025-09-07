<?php
require 'db_config.php';

// Create a MySQLi connection
$mysqli = new mysqli('localhost', 'root', '', 'ATMS');

// Check connection
if ($mysqli->connect_error) {
    die("Connection failed: " . $mysqli->connect_error);
}
// Example data (you can replace these with $_POST values from a form)
$username       = '@hamza';
$password       = 'hamuza'; // Use a secure password in production
$full_name      = 'WAKAABU HAMUZA';
$email          = 'akabhamie@gmail.com';
$phone          = '0703209966';
$badge_number   = 'B54321';
$date_appointed = '2025-09-07';
$is_active      = true;

// Hash the password
$hashed_password = password_hash($password, PASSWORD_DEFAULT);

// Prepare statement
$stmt = $mysqli->prepare("INSERT INTO park_officials (username, password, full_name, email, phone, badge_number, date_appointed, is_active) VALUES (?, ?, ?, ?, ?, ?, ?, ?)");
$stmt->bind_param("sssssssi", $username, $hashed_password, $full_name, $email, $phone, $badge_number, $date_appointed, $is_active);

// Execute and check for success
if ($stmt->execute()) {
    echo "Park official added successfully.";
} else {
    echo "Error: " . $stmt->error;
}

// Close statement and connection
$stmt->close();
$mysqli->close();
?>
