<?php
// config/database.php
// Central database connection using PDO

$host = 'localhost';
$dbname = 'pickletime';
$username = 'root';
$password = ''; // Change if your MySQL has a password

try {
    $pdo = new PDO("mysql:host=$host;dbname=$dbname;charset=utf8mb4", $username, $password);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
    // Make MySQL use Philippine time too, so NOW() and saved timestamps match the PHP dates
    $pdo->exec("SET time_zone = '+08:00'");
} catch (PDOException $e) {
    // Log error and show friendly message
    error_log("Database connection failed: " . $e->getMessage(), 3, __DIR__ . '/../logs/error.log');
    die("Sorry, we are experiencing technical difficulties. Please try again later.");
}
?>
