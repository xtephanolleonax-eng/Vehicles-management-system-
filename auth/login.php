<?php
// auth/login.php
session_start();
require_once __DIR__ . '/../config/db.php';

if (!empty($_SESSION['user_id'])) {
    header('Location: /parking/dashboard.php');
    exit;
}

if (empty($_SESSION['csrf'])) {
    $_SESSION['csrf'] = bin2hex(random_bytes(16));
}


$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $username = trim($_POST['username'] ?? '');
    $password = $_POST['password'] ?? '';

    if (!hash_equals($_SESSION['csrf'], $_POST['csrf'] ?? '')) {
        $error = 'Session expired. Reload the page and try again.';
    } else {
        $stmt = $pdo->prepare('SELECT id, name, password_hash, role FROM users WHERE username = ?');
        $stmt->execute([$username]);
        $user = $stmt->fetch();

        if ($user && password_verify($password, $user['password_hash'])) {
            session_regenerate_id(true);   // stops session fixation
            $_SESSION['user_id'] = $user['id'];
            $_SESSION['name']    = $user['name'];
            $_SESSION['role']    = $user['role'];
            $_SESSION['csrf']    = bin2hex(random_bytes(16));
            header('Location: /parking/dashboard.php');
            exit;
        }
        // Same message for wrong username or wrong password
        $error = 'Wrong username or password.';
    }
}
?>
<?php
$pageTitle = 'Sign in'; $mainClass = 'tiny'; $showNav = false; $bodyClass = 'bg-image';
require_once __DIR__ . '/../includes/header.php';
?>
  <h1>Parking system</h1>
  <p class="sub">Sign in to manage entries and exits.</p>

  <?php if ($error): ?>
    <div class="msg error" role="alert"><?= e($error) ?></div>
  <?php endif; ?>

  <form class="panel" method="post" autocomplete="off">
    <input type="hidden" name="csrf" value="<?= e($_SESSION['csrf']) ?>">
    <label for="username">Username</label>
    <input id="username" name="username" required autofocus value="<?= e($_POST['username'] ?? '') ?>">
    <label for="password">Password</label>
    <input id="password" name="password" type="password" required>
    <button type="submit" class="btn dark block">Sign in</button>
  </form>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>
