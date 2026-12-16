<?php
// config/db.php - PDO connection (XAMPP defaults)
$host = 'localhost';
$db   = 'parking_db';
$user = 'root';
$pass = '';

try {
    $pdo = new PDO(
        "mysql:host=$host;dbname=$db;charset=utf8mb4",
        $user,
        $pass,
        [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        ]
    );
} catch (PDOException $e) {
    die('Database connection failed.');
}
require_once __DIR__ . '/../includes/functions.php';   // shared helpers and SQL fragments
