<?php
// includes/public_header.php - top of every customer page
// Include config/db.php first, then set $pageTitle and $active ('home','areas','reserve','faq','contact').
require_once __DIR__ . '/functions.php';
if (session_status() === PHP_SESSION_NONE) { session_start(); }

$co        = get_settings($pdo);
$pageTitle = $pageTitle ?? 'Welcome';
$active    = $active ?? '';
$pageDesc  = $pageDesc ?? $co['tagline'];

$nav = [
    'home'    => ['Home',          '/parking/index.php'],
    'areas'   => ['Parking areas', '/parking/areas.php'],
    'reserve' => ['Reserve a slot','/parking/reserve.php'],
    'faq'     => ['FAQ',           '/parking/faq.php'],
    'contact' => ['Contact',       '/parking/contact.php'],
];
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= e($pageTitle) ?> | <?= e($co['company_name']) ?></title>
<meta name="description" content="<?= e($pageDesc) ?>">
<link rel="stylesheet" href="/parking/assets/css/style.css">
<link rel="stylesheet" href="/parking/assets/css/public.css">
</head>
<body class="public">
<header class="pub-top">
  <div class="wrap">
    <a class="logo" href="/parking/index.php"><span class="logo-mark" aria-hidden="true">P</span><?= e($co['company_name']) ?></a>
    <nav aria-label="Main">
      <?php foreach ($nav as $key => [$label, $href]): ?>
        <a href="<?= e($href) ?>"<?= $key === $active ? ' aria-current="page"' : '' ?>><?= e($label) ?></a>
      <?php endforeach; ?>
      <a class="staff" href="/parking/auth/login.php">Staff login</a>
    </nav>
  </div>
</header>
<main class="full">
