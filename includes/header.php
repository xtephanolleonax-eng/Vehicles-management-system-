<?php
// includes/header.php - top of every page: <head>, navigation bar, opening <main>
//
// Set these BEFORE including it:
//   $pageTitle  (string)  title shown in the browser tab
//   $showNav    (bool)    false for login pages (default true)
//   $mainClass  (string)  '', 'narrow', 'medium' or 'tiny' controls page width
//   $bodyClass  (string)  optional, e.g. 'print-ticket'
require_once __DIR__ . '/functions.php';

$pageTitle = $pageTitle ?? 'Parking system';
$showNav   = $showNav   ?? true;
$mainClass = $mainClass ?? '';
$bodyClass = $bodyClass ?? '';

$role    = $_SESSION['role'] ?? '';
$current = basename(dirname($_SERVER['SCRIPT_NAME'])) . '/' . basename($_SERVER['SCRIPT_NAME']);

// [label, link, admin only?]
$links = [
    ['Dashboard',    '/parking/dashboard.php',            false],
    ['Entry',        '/parking/vehicles/entry.php',       false],
    ['Exit',         '/parking/vehicles/exit.php',        false],
    ['Reservations', '/parking/reservations/manage.php',  false],
    ['Slots',        '/parking/slots/manage.php',         true],
    ['Areas',        '/parking/areas/manage.php',         true],
    ['Rates',        '/parking/rates/manage.php',         true],
    ['Reports',      '/parking/reports/index.php',        true],
    ['Users',        '/parking/users/manage.php',         true],
    ['Company',      '/parking/settings/company.php',     true],
    ['Website',      '/parking/index.php',                false],
];
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= e($pageTitle) ?> | Parking system</title>
<link rel="stylesheet" href="/parking/assets/css/style.css">
</head>
<body class="<?= e($bodyClass) ?>">
<?php if ($showNav && !empty($_SESSION['user_id'])): ?>
<header class="topbar">
  <div class="brand">Parking system<small><?= e($_SESSION['name'] ?? '') ?> (<?= e($role) ?>)</small></div>
  <nav aria-label="Main">
    <?php foreach ($links as [$label, $href, $adminOnly]):
        if ($adminOnly && $role !== 'admin') continue;
        $isHere = substr($href, -strlen($current)) === $current; ?>
      <a href="<?= e($href) ?>"<?= $isHere ? ' aria-current="page"' : '' ?>><?= e($label) ?></a>
    <?php endforeach; ?>
    <a href="/parking/auth/logout.php">Sign out</a>
  </nav>
</header>
<?php endif; ?>
<main class="<?= e($mainClass) ?>">
