<?php
// Database configuration
$host = 'localhost';
$db   = 'ATMS';
$user = 'root';
$pass = '';

// Create MySQLi connection
$mysqli = new mysqli($host, $user, $pass, $db);

// Check connection
if ($mysqli->connect_error) {
    die("Database connection failed: " . $mysqli->connect_error);
}
?>
