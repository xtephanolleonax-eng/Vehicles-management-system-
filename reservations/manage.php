<?php
// reservations/manage.php - staff: customer reservations made on the website
require_once __DIR__ . '/../auth/check.php';
require_once __DIR__ . '/../config/db.php';

if (empty($_SESSION['csrf'])) {
    $_SESSION['csrf'] = bin2hex(random_bytes(16));
}

$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!hash_equals($_SESSION['csrf'], $_POST['csrf'] ?? '')) {
        $error = 'Session expired. Reload the page and try again.';
    } elseif (($_POST['action'] ?? '') === 'cancel') {
        $stmt = $pdo->prepare("UPDATE reservations SET status = 'cancelled' WHERE id = ? AND status = 'active'");
        $stmt->execute([(int)($_POST['id'] ?? 0)]);
        $_SESSION['flash'] = $stmt->rowCount() ? 'Reservation cancelled. The slot is free again.' : 'That reservation is no longer active.';
        header('Location: manage.php');
        exit;
    }
}

$flash = $_SESSION['flash'] ?? '';
unset($_SESSION['flash']);

// Reservations that ran out of time become "expired"
$pdo->exec("UPDATE reservations SET status = 'expired' WHERE status = 'active' AND expires_at <= NOW()");

$base = "SELECT r.id, r.code, r.customer_name, r.phone, r.plate_no, r.arrival_time, r.expires_at, r.status,
                s.slot_number, s.type, a.name AS area_name,
                TIMESTAMPDIFF(MINUTE, NOW(), r.expires_at) AS mins_left
         FROM reservations r
         JOIN slots s ON s.id = r.slot_id
         JOIN areas a ON a.id = s.area_id ";
$active  = $pdo->query($base . "WHERE r.status = 'active' ORDER BY r.arrival_time")->fetchAll();
$history = $pdo->query($base . "WHERE r.status <> 'active' ORDER BY r.created_at DESC LIMIT 20")->fetchAll();

$pageTitle = 'Reservations';
require_once __DIR__ . '/../includes/header.php';
?>
<h1>Customer reservations</h1>
<p class="hint">When a customer arrives, register them on the Entry page with the same plate number. They are placed in their reserved slot automatically.</p>

<?php if ($error): ?><div class="msg error" role="alert"><?= e($error) ?></div><?php endif; ?>
<?php if ($flash): ?><div class="msg ok" role="status"><?= e($flash) ?></div><?php endif; ?>

<h2>Waiting for arrival (<?= count($active) ?>)</h2>
<div class="tablewrap">
  <?php if ($active): ?>
    <table>
      <thead><tr><th>Code</th><th>Customer</th><th>Phone</th><th>Plate</th><th>Area and slot</th><th>Arrives</th><th>Held for</th><th></th></tr></thead>
      <tbody>
      <?php foreach ($active as $r): ?>
        <tr>
          <td><strong><?= e($r['code']) ?></strong></td>
          <td><?= e($r['customer_name']) ?></td>
          <td><a href="<?= e(phone_link($r['phone'])) ?>"><?= e($r['phone']) ?></a></td>
          <td><?= e($r['plate_no']) ?></td>
          <td><?= e($r['area_name']) ?>, <?= e($r['slot_number']) ?></td>
          <td><?= e(date('d M, H:i', strtotime($r['arrival_time']))) ?></td>
          <td><?= e(duration(max(0, (int)$r['mins_left']))) ?> more</td>
          <td>
            <form method="post" onsubmit="return confirm('Cancel reservation <?= e($r['code']) ?>?');" style="margin:0">
              <input type="hidden" name="csrf" value="<?= e($_SESSION['csrf']) ?>">
              <input type="hidden" name="action" value="cancel">
              <input type="hidden" name="id" value="<?= (int)$r['id'] ?>">
              <button class="btn danger" type="submit">Cancel</button>
            </form>
          </td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  <?php else: ?>
    <div class="empty">No active reservations.</div>
  <?php endif; ?>
</div>

<h2>Recent history</h2>
<div class="tablewrap">
  <?php if ($history): ?>
    <table>
      <thead><tr><th>Code</th><th>Customer</th><th>Plate</th><th>Area and slot</th><th>Arrival</th><th>Result</th></tr></thead>
      <tbody>
      <?php foreach ($history as $r): ?>
        <tr>
          <td><?= e($r['code']) ?></td>
          <td><?= e($r['customer_name']) ?></td>
          <td><?= e($r['plate_no']) ?></td>
          <td><?= e($r['area_name']) ?>, <?= e($r['slot_number']) ?></td>
          <td><?= e(date('d M, H:i', strtotime($r['arrival_time']))) ?></td>
          <td><?= e(['used' => 'Arrived and parked', 'cancelled' => 'Cancelled', 'expired' => 'Did not arrive'][$r['status']] ?? $r['status']) ?></td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  <?php else: ?>
    <div class="empty">Nothing here yet.</div>
  <?php endif; ?>
</div>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>
