<?php
// Database Configuration
define('DB_HOST', 'sql206.infinityfree.com');
define('DB_USERNAME', 'if0_40132900');
define('DB_PASSWORD', 'oiABMg9Wph');
define('DB_NAME', 'if0_40132900_rentcar');

// Establish database connection
try {
    $pdo = new PDO("mysql:host=" . DB_HOST . ";dbname=" . DB_NAME, DB_USERNAME, DB_PASSWORD);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
} catch (PDOException $e) {
    die("ERROR: Could not connect. " . $e->getMessage());
}

// Start session
if (session_status() == PHP_SESSION_NONE) {
    session_start();
}

// Base URL
define('BASE_URL', 'http://' . $_SERVER['HTTP_HOST']); // Adjust '/crms' to your project's root folder
?>