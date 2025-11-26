<?php
// Database connection parameters
$servername = "localhost";
$username = "root"; // Use your MySQL username
$password = ""; // Use your MySQL password
$dbname = "db_campuscare"; // Ensure this matches your schema file

// Create connection
$conn = new mysqli($servername, $username, $password, $dbname);

// Check connection
if ($conn->connect_error) {
    die("Connection failed: " . $conn->connect_error);
}

// Optional: Set charset for better UTF-8 support
$conn->set_charset("utf8mb4");

// NOTE: This file is included in every page and creates the $conn variable.
?>
