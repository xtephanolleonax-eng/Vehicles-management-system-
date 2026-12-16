<?php
// rates/manage.php - admin: set the price per hour for each vehicle type
require_once __DIR__ . '/../auth/admin.php';
require_once __DIR__ . '/../config/db.php';

if (empty($_SESSION['csrf'])) {
    $_SESSION['csrf'] = bin2hex(random_bytes(16));
}


$types = ['car', 'bike', 'truck'];
$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!hash_equals($_SESSION['csrf'], $_POST['csrf'] ?? '')) {
        $error = 'Session expired. Reload the page and try again.';
    } else {
        $new = [];
        foreach ($types as $t) {
            $raw = trim($_POST['rate'][$t] ?? '');
            if ($raw === '' || !ctype_digit($raw) || (int)$raw < 100 || (int)$raw > 1000000) {
                $error = 'Each rate must be a whole number between 100 and 1,000,000 TSh.';
                break;
            }
            $new[$t] = (int)$raw;
        }

        if (!$error) {
            $stmt = $pdo->prepare(
                'INSERT INTO rates (vehicle_type, price_per_hour) VALUES (?, ?)
                 ON DUPLICATE KEY UPDATE price_per_hour = VALUES(price_per_hour)'
            );
            foreach ($new as $t => $price) {
                $stmt->execute([$t, $price]);
            }
            $_SESSION['flash'] = 'Rates saved. They apply from the next fee calculation.';
            header('Location: manage.php');
            exit;
        }
    }
}

$flash = $_SESSION['flash'] ?? '';
unset($_SESSION['flash']);

$rates = array_fill_keys($types, '');
foreach ($pdo->query('SELECT vehicle_type, price_per_hour FROM rates') as $r) {
    $rates[$r['vehicle_type']] = (int)$r['price_per_hour'];
}
// After a failed save, keep what the admin typed
if ($error) {
    foreach ($types as $t) { $rates[$t] = $_POST['rate'][$t] ?? $rates[$t]; }
}
?>
<?php
$pageTitle = 'Manage rates'; $mainClass = 'narrow';
require_once __DIR__ . '/../includes/header.php';
?>
<h1>Manage rates</h1>
  <?php if ($error): ?><div class="msg error" role="alert"><?= e($error) ?></div><?php endif; ?>
  <?php if ($flash): ?><div class="msg ok" role="status"><?= e($flash) ?></div><?php endif; ?>

  <p class="hint">Price per hour. Every started hour is charged, minimum 1 hour. Vehicles already parked are charged the new rate when they exit.</p>

  <form class="panel" method="post" autocomplete="off">
    <input type="hidden" name="csrf" value="<?= e($_SESSION['csrf']) ?>">
    <?php foreach ($types as $t): ?>
      <label for="rate_<?= e($t) ?>"><?= e(ucfirst($t)) ?></label>
      <div class="field">
        <span>TSh</span>
        <input id="rate_<?= e($t) ?>" name="rate[<?= e($t) ?>]" type="number" inputmode="numeric" min="100" max="1000000" step="1"
               value="<?= e($rates[$t]) ?>" required>
        <span>per hour</span>
      </div>
    <?php endforeach; ?>
    <button type="submit" class="btn primary block">Save rates</button>
  </form>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>
