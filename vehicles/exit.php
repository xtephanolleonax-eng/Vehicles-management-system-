<?php
// vehicles/exit.php - find a parked vehicle, calculate the fee, take payment, free the slot
session_start();
require_once __DIR__ . '/../config/db.php';

require_once __DIR__ . '/../auth/check.php';

if (empty($_SESSION['csrf'])) {
    $_SESSION['csrf'] = bin2hex(random_bytes(16));
}


// Fee rule: every started hour is charged, minimum 1 hour
function calc_fee(int $minutes, float $rate): array {
    $hours = max(1, (int)ceil($minutes / 60));
    return [$hours, $hours * $rate];
}

// Find a parked record by ticket number (digits) or plate number
function find_parked(PDO $pdo, string $query, bool $lock = false) {
    $sql = "SELECT pr.id, pr.time_in, v.plate_no, v.type, s.id AS slot_id, s.slot_number,
                   r.price_per_hour,
                   TIMESTAMPDIFF(MINUTE, pr.time_in, NOW()) AS minutes
            FROM parking_records pr
            JOIN vehicles v ON v.id = pr.vehicle_id
            JOIN slots s    ON s.id = pr.slot_id
            JOIN rates r    ON r.vehicle_type = v.type
            WHERE pr.status = 'parked' AND " .
           (ctype_digit($query) ? 'pr.id = ?' : 'v.plate_no = ?') .
           ($lock ? ' FOR UPDATE' : '');
    $stmt = $pdo->prepare($sql);
    $stmt->execute([ctype_digit($query) ? (int)$query : normalize_plate($query)]);
    return $stmt->fetch();
}

$error   = '';
$found   = null;   // record waiting for payment
$receipt = null;   // finished payment

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    $query  = trim($_POST['query'] ?? '');

    if (!hash_equals($_SESSION['csrf'], $_POST['csrf'] ?? '')) {
        $error = 'Session expired. Reload the page and try again.';
    } elseif ($query === '') {
        $error = 'Enter a ticket number or plate number.';
    } elseif ($action === 'lookup') {
        $found = find_parked($pdo, $query);
        if (!$found) {
            $error = 'No parked vehicle found for that ticket or plate.';
        } else {
            [$found['hours'], $found['fee']] = calc_fee((int)$found['minutes'], (float)$found['price_per_hour']);
        }
    } elseif ($action === 'pay') {
        $method = $_POST['method'] ?? '';
        if (!in_array($method, ['cash', 'mobile_money'], true)) {
            $error = 'Choose a payment method.';
        } else {
            try {
                $pdo->beginTransaction();

                // Lock the record and recompute the fee on the server (never trust the browser)
                $rec = find_parked($pdo, $query, true);
                if (!$rec) {
                    throw new RuntimeException('This vehicle has already exited.');
                }
                [$hours, $fee] = calc_fee((int)$rec['minutes'], (float)$rec['price_per_hour']);

                $pdo->prepare("UPDATE parking_records
                               SET time_out = NOW(), fee = ?, status = 'exited'
                               WHERE id = ?")->execute([$fee, $rec['id']]);

                $pdo->prepare("INSERT INTO payments (record_id, amount, method, paid_at)
                               VALUES (?, ?, ?, NOW())")->execute([$rec['id'], $fee, $method]);

                $pdo->prepare("UPDATE slots SET status = 'free' WHERE id = ?")->execute([$rec['slot_id']]);

                $pdo->commit();

                $receipt = [
                    'no'     => str_pad($rec['id'], 5, '0', STR_PAD_LEFT),
                    'plate'  => $rec['plate_no'],
                    'slot'   => $rec['slot_number'],
                    'in'     => date('d M Y, H:i', strtotime($rec['time_in'])),
                    'out'    => date('d M Y, H:i'),
                    'hours'  => $hours,
                    'fee'    => $fee,
                    'method' => $method === 'cash' ? 'Cash' : 'Mobile money',
                ];
            } catch (RuntimeException $ex) {
                $pdo->rollBack();
                $error = $ex->getMessage();
            } catch (Exception $ex) {
                $pdo->rollBack();
                $error = 'Something went wrong. Try again.';
            }
        }
    }
}
?>
<?php
$pageTitle = 'Vehicle exit'; $mainClass = 'narrow'; $bodyClass = 'print-ticket';
require_once __DIR__ . '/../includes/header.php';
?>
  <h1>Vehicle exit</h1>

  <?php if ($error): ?>
    <div class="msg error" role="alert"><?= e($error) ?></div>
  <?php endif; ?>

  <?php if ($receipt): ?>
    <section class="panel ticket">
      <h2>Payment received. Open the gate.</h2>
      <dl>
        <dt>Ticket no.</dt><dd><?= e($receipt['no']) ?></dd>
        <dt>Plate</dt><dd><?= e($receipt['plate']) ?></dd>
        <dt>Slot</dt><dd><?= e($receipt['slot']) ?></dd>
        <dt>Time in</dt><dd><?= e($receipt['in']) ?></dd>
        <dt>Time out</dt><dd><?= e($receipt['out']) ?></dd>
        <dt>Hours charged</dt><dd><?= e($receipt['hours']) ?></dd>
        <dt>Paid by</dt><dd><?= e($receipt['method']) ?></dd>
      </dl>
      <div class="total"><span>Total paid</span><strong><?= e(tsh($receipt['fee'])) ?></strong></div>
      <button type="button" class="btn light block noprint" onclick="window.print()">Print receipt</button>
    </section>
  <?php endif; ?>

  <?php if ($found): ?>
    <section class="panel">
      <dl>
        <dt>Ticket no.</dt><dd><?= e(str_pad($found['id'], 5, '0', STR_PAD_LEFT)) ?></dd>
        <dt>Plate</dt><dd><?= e($found['plate_no']) ?></dd>
        <dt>Type</dt><dd><?= e(ucfirst($found['type'])) ?></dd>
        <dt>Slot</dt><dd><?= e($found['slot_number']) ?></dd>
        <dt>Time in</dt><dd><?= e(date('d M Y, H:i', strtotime($found['time_in']))) ?></dd>
        <dt>Rate</dt><dd><?= e(tsh($found['price_per_hour'])) ?> per hour</dd>
        <dt>Hours charged</dt><dd><?= e($found['hours']) ?></dd>
      </dl>
      <div class="total"><span>Amount due</span><strong><?= e(tsh($found['fee'])) ?></strong></div>

      <form method="post" style="border:0; padding:0; margin:0;">
        <input type="hidden" name="csrf" value="<?= e($_SESSION['csrf']) ?>">
        <input type="hidden" name="action" value="pay">
        <input type="hidden" name="query" value="<?= e($found['id']) ?>">
        <label for="method">Payment method</label>
        <select id="method" name="method" required>
          <option value="">Choose method</option>
          <option value="cash">Cash</option>
          <option value="mobile_money">Mobile money (M-Pesa, Tigo Pesa, Airtel Money)</option>
        </select>
        <button type="submit" class="btn primary block">Confirm payment</button>
        <p class="note">The final amount is recalculated when you confirm, so it can rise if an hour passes.</p>
      </form>
    </section>
  <?php endif; ?>

  <?php if (!$found): ?>
    <form class="panel" method="post" autocomplete="off">
      <input type="hidden" name="csrf" value="<?= e($_SESSION['csrf']) ?>">
      <input type="hidden" name="action" value="lookup">
      <label for="query">Ticket number or plate number</label>
      <input id="query" name="query" type="text" maxlength="15" placeholder="00001 or T 123 ABC" required autofocus>
      <button type="submit" class="btn dark block">Find vehicle</button>
    </form>
  <?php endif; ?>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>
