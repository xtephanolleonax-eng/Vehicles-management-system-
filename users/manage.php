<?php
// users/manage.php - admin: add attendants/admins, reset passwords, delete users
require_once __DIR__ . '/../auth/admin.php';
require_once __DIR__ . '/../config/db.php';

if (empty($_SESSION['csrf'])) {
    $_SESSION['csrf'] = bin2hex(random_bytes(16));
}


$error = '';
$me = (int)$_SESSION['user_id'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    if (!hash_equals($_SESSION['csrf'], $_POST['csrf'] ?? '')) {
        $error = 'Session expired. Reload the page and try again.';

    } elseif ($action === 'add') {
        $name     = trim($_POST['name'] ?? '');
        $username = trim($_POST['username'] ?? '');
        $password = $_POST['password'] ?? '';
        $role     = $_POST['role'] ?? '';

        if ($name === '' || strlen($name) > 100) {
            $error = 'Enter the full name (up to 100 characters).';
        } elseif (!preg_match('/^[A-Za-z0-9_.\-]{3,30}$/', $username)) {
            $error = 'Username: 3 to 30 characters, letters, numbers, dot, dash or underscore.';
        } elseif (strlen($password) < 8) {
            $error = 'Password needs at least 8 characters.';
        } elseif (!in_array($role, ['admin', 'attendant'], true)) {
            $error = 'Choose a role.';
        } else {
            try {
                $pdo->prepare('INSERT INTO users (name, username, password_hash, role) VALUES (?, ?, ?, ?)')
                    ->execute([$name, $username, password_hash($password, PASSWORD_DEFAULT), $role]);
                $_SESSION['flash'] = "Added $role: $username.";
                header('Location: manage.php');
                exit;
            } catch (PDOException $ex) {
                $error = ($ex->getCode() === '23000') ? 'That username is already taken.' : 'Could not save the user. Try again.';
            }
        }

    } elseif ($action === 'reset') {
        $id = (int)($_POST['id'] ?? 0);
        $password = $_POST['password'] ?? '';
        if (strlen($password) < 8) {
            $error = 'New password needs at least 8 characters.';
        } else {
            $stmt = $pdo->prepare('UPDATE users SET password_hash = ? WHERE id = ?');
            $stmt->execute([password_hash($password, PASSWORD_DEFAULT), $id]);
            $_SESSION['flash'] = 'Password changed.';
            header('Location: manage.php');
            exit;
        }

    } elseif ($action === 'delete') {
        $id = (int)($_POST['id'] ?? 0);
        $stmt = $pdo->prepare('SELECT username, role FROM users WHERE id = ?');
        $stmt->execute([$id]);
        $u = $stmt->fetch();

        if (!$u) {
            $error = 'User not found.';
        } elseif ($id === $me) {
            $error = 'You cannot delete your own account while signed in.';
        } elseif ($u['role'] === 'admin' && (int)$pdo->query("SELECT COUNT(*) FROM users WHERE role = 'admin'")->fetchColumn() <= 1) {
            $error = 'This is the last admin. Add another admin first.';
        } else {
            $pdo->prepare('DELETE FROM users WHERE id = ?')->execute([$id]);
            $_SESSION['flash'] = "Deleted user {$u['username']}.";
            header('Location: manage.php');
            exit;
        }
    }
}

$flash = $_SESSION['flash'] ?? '';
unset($_SESSION['flash']);

$users = $pdo->query('SELECT id, name, username, role FROM users ORDER BY role, name')->fetchAll();
?>
<?php
$pageTitle = 'Manage users'; $mainClass = 'medium';
require_once __DIR__ . '/../includes/header.php';
?>
<h1>Manage users</h1>
  <?php if ($error): ?><div class="msg error" role="alert"><?= e($error) ?></div><?php endif; ?>
  <?php if ($flash): ?><div class="msg ok" role="status"><?= e($flash) ?></div><?php endif; ?>

  <h2>Add a user</h2>
  <form class="panel" method="post" autocomplete="off">
    <input type="hidden" name="csrf" value="<?= e($_SESSION['csrf']) ?>">
    <input type="hidden" name="action" value="add">
    <label for="name">Full name</label>
    <input id="name" name="name" maxlength="100" required value="<?= $error ? e($_POST['name'] ?? '') : '' ?>">
    <label for="username">Username</label>
    <input id="username" name="username" maxlength="30" required value="<?= $error ? e($_POST['username'] ?? '') : '' ?>">
    <label for="password">Password (8+ characters)</label>
    <input id="password" name="password" type="password" minlength="8" required>
    <label for="role">Role</label>
    <select id="role" name="role" required>
      <option value="attendant">Attendant (entries and exits only)</option>
      <option value="admin">Admin (everything)</option>
    </select>
    <button class="btn dark block" type="submit">Add user</button>
  </form>

  <h2>Users (<?= count($users) ?>)</h2>
  <?php foreach ($users as $u): ?>
    <div class="panel">
      <div class="top">
        <div>
          <strong><?= e($u['name']) ?></strong><?= (int)$u['id'] === $me ? ' (you)' : '' ?><br>
          <span class="uname"><?= e($u['username']) ?></span>
        </div>
        <span class="role <?= e($u['role']) ?>"><?= e(ucfirst($u['role'])) ?></span>
      </div>
      <div class="tools">
        <form method="post" autocomplete="off">
          <input type="hidden" name="csrf" value="<?= e($_SESSION['csrf']) ?>">
          <input type="hidden" name="action" value="reset">
          <input type="hidden" name="id" value="<?= (int)$u['id'] ?>">
          <input type="password" name="password" minlength="8" placeholder="New password" aria-label="New password for <?= e($u['username']) ?>" required>
          <button class="btn light" type="submit">Change</button>
        </form>
        <?php if ((int)$u['id'] !== $me): ?>
          <form method="post" onsubmit="return confirm('Delete user <?= e($u['username']) ?>?');" class="small">
            <input type="hidden" name="csrf" value="<?= e($_SESSION['csrf']) ?>">
            <input type="hidden" name="action" value="delete">
            <input type="hidden" name="id" value="<?= (int)$u['id'] ?>">
            <button class="btn danger" type="submit">Delete</button>
          </form>
        <?php endif; ?>
      </div>
    </div>
  <?php endforeach; ?>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>
