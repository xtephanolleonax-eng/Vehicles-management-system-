<?php
// auth/create_admin.php - run ONCE in the browser, then DELETE this file.
require_once __DIR__ . '/../config/db.php';

$count = (int)$pdo->query('SELECT COUNT(*) FROM users')->fetchColumn();
if ($count > 0) {
    die('A user already exists. Delete this file.');
}

$msg = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $name = trim($_POST['name'] ?? '');
    $username = trim($_POST['username'] ?? '');
    $password = $_POST['password'] ?? '';

    if ($name === '' || $username === '' || strlen($password) < 8) {
        $msg = 'Fill all fields. Password needs at least 8 characters.';
    } else {
        $stmt = $pdo->prepare("INSERT INTO users (name, username, password_hash, role) VALUES (?, ?, ?, 'admin')");
        $stmt->execute([$name, $username, password_hash($password, PASSWORD_DEFAULT)]);
        die('Admin created. Now DELETE auth/create_admin.php and open <a href="login.php">the login page</a>.');
    }
}
?>
<?php
$pageTitle = 'Create admin'; $mainClass = 'tiny'; $showNav = false;
require_once __DIR__ . '/../includes/header.php';
?>
<h1>Create first admin</h1>
<form class="panel" method="post" autocomplete="off">
  <label for="name">Full name</label><input id="name" name="name" required>
  <label for="username">Username</label><input id="username" name="username" required>
  <label for="password">Password (8+ characters)</label><input id="password" name="password" type="password" required>
  <button type="submit" class="btn dark block">Create admin</button>
  <?php if ($msg): ?><p class="msg error" role="alert"><?= e($msg) ?></p><?php endif; ?>
</form>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>
