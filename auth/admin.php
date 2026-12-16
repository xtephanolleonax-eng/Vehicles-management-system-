<?php
// auth/admin.php - include on pages only the admin may open
require_once __DIR__ . '/check.php';
if (($_SESSION['role'] ?? '') !== 'admin') {
    http_response_code(403);
    die('Admins only. <a href="/parking/dashboard.php">Back to dashboard</a>');
}
