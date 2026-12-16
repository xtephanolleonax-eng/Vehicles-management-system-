<?php
// dashboard.php - overview for admin and attendants
require_once __DIR__ . '/auth/check.php';
require_once __DIR__ . '/config/db.php';


$isAdmin = ($_SESSION['role'] ?? '') === 'admin';

// Slots per type
$slots = [];
foreach ($pdo->query(
    "SELECT s.type,
            SUM(" . SLOT_FREE_SQL . ") AS free_n,
            SUM(s.status = 'free' AND " . SLOT_HELD_SQL . ") AS reserved_n,
            COUNT(*) AS total
     FROM slots s GROUP BY s.type") as $r) {
    $slots[$r['type']] = ['free' => (int)$r['free_n'], 'reserved' => (int)$r['reserved_n'], 'total' => (int)$r['total']];
}

// Vehicles currently inside
$inside = $pdo->query(
    "SELECT pr.id, v.plate_no, v.type, s.slot_number, pr.time_in,
            TIMESTAMPDIFF(MINUTE, pr.time_in, NOW()) AS minutes
     FROM parking_records pr
     JOIN vehicles v ON v.id = pr.vehicle_id
     JOIN slots s    ON s.id = pr.slot_id
     WHERE pr.status = 'parked'
     ORDER BY pr.time_in DESC
     LIMIT 50"
)->fetchAll();

// Today's numbers
$pdo->exec("UPDATE reservations SET status = 'expired' WHERE status = 'active' AND expires_at <= NOW()");
$upcoming = (int)$pdo->query("SELECT COUNT(*) FROM reservations WHERE status = 'active'")->fetchColumn();
$today_vehicles = (int)$pdo->query("SELECT COUNT(*) FROM parking_records WHERE DATE(time_in) = CURDATE()")->fetchColumn();
$today_income   = $isAdmin
    ? (float)$pdo->query("SELECT COALESCE(SUM(amount), 0) FROM payments WHERE DATE(paid_at) = CURDATE()")->fetchColumn()
    : null;

// Last 5 exits
$exits = $pdo->query(
    "SELECT pr.id, v.plate_no, pr.time_out, pr.fee
     FROM parking_records pr
     JOIN vehicles v ON v.id = pr.vehicle_id
     WHERE pr.status = 'exited'
     ORDER BY pr.time_out DESC
     LIMIT 5"
)->fetchAll();
?>
<?php
$pageTitle = 'Dashboard'; $mainClass = '';
require_once __DIR__ . '/includes/header.php';
?>
<h1>Dashboard</h1>
  <h2>Slots right now</h2>
  <div class="grid">
    <?php foreach (['car', 'bike', 'truck'] as $t):
        $free  = $slots[$t]['free']  ?? 0;
        $res   = $slots[$t]['reserved'] ?? 0;
        $total = $slots[$t]['total'] ?? 0;
        $used  = $total - $free;
        $pct   = $total > 0 ? round($used / $total * 100) : 0;
        $cls   = $pct >= 90 ? 'full' : ($pct >= 60 ? 'mid' : '');
    ?>
      <div class="card">
        <div class="big"><?= $free ?> <span class="label">free of <?= $total ?></span></div>
        <div class="label"><?= e(ucfirst($t)) ?> slots<?= $res ? " &middot; $res reserved online" : '' ?></div>
        <div class="meter" role="img" aria-label="<?= $pct ?> percent full"><span class="<?= $cls ?>" style="width: <?= $pct ?>%"></span></div>
      </div>
    <?php endforeach; ?>
  </div>

  <h2>Today</h2>
  <div class="grid">
    <div class="card"><div class="big"><?= count($inside) ?></div><div class="label">Vehicles inside now</div></div>
    <div class="card"><div class="big"><?= $today_vehicles ?></div><div class="label">Vehicles in today</div></div>
    <div class="card"><a href="reservations/manage.php" style="color:inherit; text-decoration:none"><div class="big"><?= $upcoming ?></div><div class="label">Online reservations waiting</div></a></div>
    <?php if ($isAdmin): ?>
      <div class="card"><div class="big"><?= e(tsh($today_income)) ?></div><div class="label">Income today</div></div>
    <?php endif; ?>
  </div>

  <h2>Vehicles inside</h2>
  <div class="tablewrap">
    <?php if ($inside): ?>
      <table>
        <thead><tr><th>Ticket</th><th>Plate</th><th>Type</th><th>Slot</th><th>Time in</th><th>Parked for</th></tr></thead>
        <tbody>
        <?php foreach ($inside as $r): ?>
          <tr>
            <td><?= e(str_pad($r['id'], 5, '0', STR_PAD_LEFT)) ?></td>
            <td><?= e($r['plate_no']) ?></td>
            <td><?= e(ucfirst($r['type'])) ?></td>
            <td><?= e($r['slot_number']) ?></td>
            <td><?= e(date('d M, H:i', strtotime($r['time_in']))) ?></td>
            <td><?= e(duration((int)$r['minutes'])) ?></td>
          </tr>
        <?php endforeach; ?>
        </tbody>
      </table>
    <?php else: ?>
      <div class="empty">No vehicles inside. Register one on the entry page.</div>
    <?php endif; ?>
  </div>

  <h2>Last exits</h2>
  <div class="tablewrap">
    <?php if ($exits): ?>
      <table>
        <thead><tr><th>Ticket</th><th>Plate</th><th>Time out</th><?php if ($isAdmin): ?><th>Paid</th><?php endif; ?></tr></thead>
        <tbody>
        <?php foreach ($exits as $r): ?>
          <tr>
            <td><?= e(str_pad($r['id'], 5, '0', STR_PAD_LEFT)) ?></td>
            <td><?= e($r['plate_no']) ?></td>
            <td><?= e(date('d M, H:i', strtotime($r['time_out']))) ?></td>
            <?php if ($isAdmin): ?><td><?= e(tsh($r['fee'])) ?></td><?php endif; ?>
          </tr>
        <?php endforeach; ?>
        </tbody>
      </table>
    <?php else: ?>
      <div class="empty">No exits yet.</div>
    <?php endif; ?>
  </div>
<?php require_once __DIR__ . '/includes/footer.php'; ?>
