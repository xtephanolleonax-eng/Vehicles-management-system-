<?php
// auth/check.php - include at the top of every protected page
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
if (empty($_SESSION['user_id'])) {
    header('Location: /parking/auth/login.php');
    exit;
}
