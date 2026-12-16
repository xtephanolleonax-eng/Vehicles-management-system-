<?php
// reports/index.php - admin: income and parking history for a date range, with CSV export
require_once __DIR__ . '/../auth/admin.php';
require_once __DIR__ . '/../config/db.php';

function valid_date($d) {
    $dt = DateTime::createFromFormat('Y-m-d', (string)$d);
    return $dt && $dt->format('Y-m-d') === $d;
}
// Stops spreadsheet formulas (=, +, -, @) from running when a CSV is opened in Excel
function csv_safe($v) {
    $v = (string)$v;
    return ($v !== '' && strpos("=+-@\t\r", $v[0]) !== false) ? "'" . $v : $v;
}

// ---- Date range (default: this month so far) ----
$from = $_GET['from'] ?? date('Y-m-01');
$to   = $_GET['to']   ?? date('Y-m-d');
$error = '';
if (!valid_date($from) || !valid_date($to)) {
    $from = date('Y-m-01'); $to = date('Y-m-d');
    $error = 'Invalid date. Showing this month instead.';
} elseif ($from > $to) {
    [$from, $to] = [$to, $from];
}

$historySql = "SELECT pr.id, v.plate_no, v.type, v.owner_name, s.slot_number,
                      pr.time_in, pr.time_out, pr.status, pr.fee, p.method
               FROM parking_records pr
               JOIN vehicles v ON v.id = pr.vehicle_id
               JOIN slots s    ON s.id = pr.slot_id
               LEFT JOIN payments p ON p.record_id = pr.id
               WHERE DATE(pr.time_in) BETWEEN ? AND ?
               ORDER BY pr.time_in DESC";

// ---- CSV export ----
if (isset($_GET['export'])) {
    $stmt = $pdo->prepare($historySql);
    $stmt->execute([$from, $to]);

    header('Content-Type: text/csv; charset=utf-8');
    header("Content-Disposition: attachment; filename=\"parking_{$from}_to_{$to}.csv\"");
    $out = fopen('php://output', 'w');
    fwrite($out, "\xEF\xBB\xBF"); // so Excel reads UTF-8 correctly
    fputcsv($out, ['Ticket', 'Plate', 'Type', 'Owner', 'Slot', 'Time in', 'Time out', 'Status', 'Fee (TSh)', 'Paid by']);
    while ($r = $stmt->fetch()) {
        fputcsv($out, [
            str_pad($r['id'], 5, '0', STR_PAD_LEFT), csv_safe($r['plate_no']), $r['type'], csv_safe($r['owner_name']),
            $r['slot_number'], $r['time_in'], $r['time_out'], $r['status'], $r['fee'], $r['method'],
        ]);
    }
    fclose($out);
    exit;
}

// ---- Summary ----
$stmt = $pdo->prepare("SELECT COALESCE(SUM(amount),0) AS total, COUNT(*) AS n
                       FROM payments WHERE DATE(paid_at) BETWEEN ? AND ?");
$stmt->execute([$from, $to]);
$sum = $stmt->fetch();

$stmt = $pdo->prepare("SELECT method, SUM(amount) AS total FROM payments
                       WHERE DATE(paid_at) BETWEEN ? AND ? GROUP BY method");
$stmt->execute([$from, $to]);
$byMethod = ['cash' => 0, 'mobile_money' => 0];
foreach ($stmt as $r) { $byMethod[$r['method']] = (float)$r['total']; }

$stmt = $pdo->prepare("SELECT v.type, COUNT(*) AS n, SUM(p.amount) AS total
                       FROM payments p
                       JOIN parking_records pr ON pr.id = p.record_id
                       JOIN vehicles v ON v.id = pr.vehicle_id
                       WHERE DATE(p.paid_at) BETWEEN ? AND ? GROUP BY v.type");
$stmt->execute([$from, $to]);
$byType = $stmt->fetchAll();

$stmt = $pdo->prepare("SELECT DATE(paid_at) AS d, COUNT(*) AS n, SUM(amount) AS total
                       FROM payments WHERE DATE(paid_at) BETWEEN ? AND ?
                       GROUP BY DATE(paid_at) ORDER BY d");
$stmt->execute([$from, $to]);
$days = $stmt->fetchAll();
$maxDay = 0;
foreach ($days as $d) { $maxDay = max($maxDay, (float)$d['total']); }

// ---- History (first 200 rows on screen, all rows in CSV) ----
$stmt = $pdo->prepare($historySql . ' LIMIT 200');
$stmt->execute([$from, $to]);
$history = $stmt->fetchAll();
$stmt = $pdo->prepare('SELECT COUNT(*) FROM parking_records WHERE DATE(time_in) BETWEEN ? AND ?');
$stmt->execute([$from, $to]);
$historyTotal = (int)$stmt->fetchColumn();

$qs = http_build_query(['from' => $from, 'to' => $to]);
?>
<?php
$pageTitle = 'Reports'; $mainClass = '';
require_once __DIR__ . '/../includes/header.php';
?>
<h1>Reports</h1>
  <?php if ($error): ?><div class="msg error" role="alert"><?= e($error) ?></div><?php endif; ?>

  <div class="filter-wrap">
    <form class="panel" method="get">
      <div class="filter">
        <div><label for="from">From</label><input id="from" type="date" name="from" value="<?= e($from) ?>" required></div>
        <div><label for="to">To</label><input id="to" type="date" name="to" value="<?= e($to) ?>" required></div>
        <button class="btn dark" type="submit">Show report</button>
      </div>
      <div class="actions">
        <a class="btn light" href="?<?= e($qs) ?>&export=1">Download CSV</a>
        <button class="btn light" type="button" onclick="window.print()">Print</button>
      </div>
    </form>
  </div>

  <p class="printonly"><strong>Parking report: <?= e($from) ?> to <?= e($to) ?></strong></p>

  <h2>Summary</h2>
  <div class="grid">
    <div class="card"><div class="big go"><?= e(tsh($sum['total'])) ?></div><div class="label">Total income</div></div>
    <div class="card"><div class="big"><?= (int)$sum['n'] ?></div><div class="label">Payments</div></div>
    <div class="card"><div class="big"><?= e(tsh($byMethod['cash'])) ?></div><div class="label">Cash</div></div>
    <div class="card"><div class="big"><?= e(tsh($byMethod['mobile_money'])) ?></div><div class="label">Mobile money</div></div>
  </div>

  <h2>Income by day</h2>
  <div class="panel">
    <?php if ($days): ?>
      <div class="bars">
        <?php foreach ($days as $d): $w = $maxDay > 0 ? round($d['total'] / $maxDay * 100) : 0; ?>
          <div class="bar">
            <span><?= e(date('d M', strtotime($d['d']))) ?></span>
            <div class="track" role="img" aria-label="<?= e(tsh($d['total'])) ?>"><span style="width: <?= $w ?>%"></span></div>
            <span class="val"><?= e(tsh($d['total'])) ?></span>
          </div>
        <?php endforeach; ?>
      </div>
    <?php else: ?>
      <div class="empty">No payments in this period.</div>
    <?php endif; ?>
  </div>

  <h2>Income by vehicle type</h2>
  <div class="tablewrap">
    <?php if ($byType): ?>
      <table>
        <thead><tr><th>Type</th><th class="num">Vehicles</th><th class="num">Income</th></tr></thead>
        <tbody>
          <?php foreach ($byType as $r): ?>
            <tr><td><?= e(ucfirst($r['type'])) ?></td><td class="num"><?= (int)$r['n'] ?></td><td class="num"><?= e(tsh($r['total'])) ?></td></tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    <?php else: ?>
      <div class="empty">No payments in this period.</div>
    <?php endif; ?>
  </div>

  <h2>Vehicle history</h2>
  <div class="tablewrap">
    <?php if ($history): ?>
      <table>
        <thead><tr><th>Ticket</th><th>Plate</th><th>Type</th><th>Slot</th><th>Time in</th><th>Time out</th><th class="num">Fee</th><th>Paid by</th></tr></thead>
        <tbody>
          <?php foreach ($history as $r): ?>
            <tr>
              <td><?= e(str_pad($r['id'], 5, '0', STR_PAD_LEFT)) ?></td>
              <td><?= e($r['plate_no']) ?></td>
              <td><?= e(ucfirst($r['type'])) ?></td>
              <td><?= e($r['slot_number']) ?></td>
              <td><?= e(date('d M, H:i', strtotime($r['time_in']))) ?></td>
              <td><?= $r['time_out'] ? e(date('d M, H:i', strtotime($r['time_out']))) : 'Still inside' ?></td>
              <td class="num"><?= $r['fee'] !== null ? e(tsh($r['fee'])) : '-' ?></td>
              <td><?= $r['method'] ? e($r['method'] === 'cash' ? 'Cash' : 'Mobile money') : '-' ?></td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    <?php else: ?>
      <div class="empty">No vehicles registered in this period.</div>
    <?php endif; ?>
  </div>
  <?php if ($historyTotal > 200): ?>
    <p class="note">Showing the latest 200 of <?= $historyTotal ?> records. Download the CSV to get all of them.</p>
  <?php endif; ?>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>
