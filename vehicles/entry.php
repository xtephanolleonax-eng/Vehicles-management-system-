<?php
// vehicles/entry.php - register a vehicle entering the parking
session_start();
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../auth/check.php';
require_once __DIR__ . '/../includes/functions.php';

if (empty($_SESSION['csrf'])) {
    $_SESSION['csrf'] = bin2hex(random_bytes(16));
}

$error  = '';
$ticket = null;
$types  = ['car', 'bike', 'truck'];

$areas    = $pdo->query('SELECT id, name FROM areas WHERE active = 1 ORDER BY name')->fetchAll();
$areaById = array_column($areas, null, 'id');
$areaId   = (int)($_POST['area_id'] ?? $_SESSION['entry_area'] ?? 0);
if (!isset($areaById[$areaId])) { $areaId = $areas ? (int)$areas[0]['id'] : 0; }

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $plate = normalize_plate($_POST['plate_no'] ?? '');
    $type  = $_POST['type'] ?? '';
    $owner = trim($_POST['owner_name'] ?? '');

    if (!hash_equals($_SESSION['csrf'], $_POST['csrf'] ?? '')) {
        $error = 'Session expired. Reload the page and try again.';
    } elseif ($plate === '' || !in_array($type, $types, true)) {
        $error = 'Enter a plate number and choose a vehicle type.';
    } elseif (!preg_match('/^[A-Z0-9 \-]{3,15}$/', $plate)) {
        $error = 'Plate number can only use letters, numbers, spaces and dashes (3 to 15 characters).';
    } else {
        try {
            $pdo->beginTransaction();

            // 0. Did this customer reserve a slot on the website?
            $stmt = $pdo->prepare(
                "SELECT r.id, r.slot_id, s.slot_number, s.type, a.name AS area
                 FROM reservations r
                 JOIN slots s ON s.id = r.slot_id
                 JOIN areas a ON a.id = s.area_id
                 WHERE r.plate_no = ? AND r.status = 'active' AND r.expires_at > NOW()
                 ORDER BY r.arrival_time LIMIT 1 FOR UPDATE"
            );
            $stmt->execute([$plate]);
            $reservation = $stmt->fetch();
            if ($reservation) {
                $type = $reservation['type'];   // the reserved slot decides the vehicle type
            } elseif (!$areas) {
                throw new RuntimeException('No parking area is set up yet. Ask the admin to add one.');
            }

            // 1. Find the vehicle, or create it
            $stmt = $pdo->prepare('SELECT id, type FROM vehicles WHERE plate_no = ?');
            $stmt->execute([$plate]);
            $vehicle = $stmt->fetch();

            if ($vehicle) {
                $vehicle_id = $vehicle['id'];
                if ($vehicle['type'] !== $type) {   // fee is based on the type, keep it current
                    $pdo->prepare('UPDATE vehicles SET type = ? WHERE id = ?')->execute([$type, $vehicle_id]);
                }
            } else {
                $stmt = $pdo->prepare('INSERT INTO vehicles (plate_no, type, owner_name) VALUES (?, ?, ?)');
                $stmt->execute([$plate, $type, $owner !== '' ? $owner : null]);
                $vehicle_id = $pdo->lastInsertId();
            }

            // 2. Is it already inside?
            $stmt = $pdo->prepare("SELECT id FROM parking_records WHERE vehicle_id = ? AND status = 'parked'");
            $stmt->execute([$vehicle_id]);
            if ($stmt->fetch()) {
                throw new RuntimeException("Vehicle $plate is already inside.");
            }

            // 3. Pick the slot
            if ($reservation) {
                $stmt = $pdo->prepare('SELECT status FROM slots WHERE id = ? FOR UPDATE');
                $stmt->execute([$reservation['slot_id']]);
                if ($stmt->fetchColumn() !== 'free') {
                    throw new RuntimeException("Reserved slot {$reservation['slot_number']} is still occupied. Check the slot, then try again.");
                }
                $slot = ['id' => $reservation['slot_id'], 'slot_number' => $reservation['slot_number'], 'area' => $reservation['area']];
            } else {
                if (!isset($areaById[$areaId])) {
                    throw new RuntimeException('Choose a parking area.');
                }
                // A free slot of this type in this area that nobody has reserved (locked against other attendants)
                $stmt = $pdo->prepare(
                    "SELECT s.id, s.slot_number FROM slots s
                     WHERE s.area_id = ? AND s.type = ? AND " . SLOT_FREE_SQL . "
                     ORDER BY LENGTH(s.slot_number), s.slot_number LIMIT 1 FOR UPDATE"
                );
                $stmt->execute([$areaId, $type]);
                $slot = $stmt->fetch();
                if (!$slot) {
                    throw new RuntimeException("No free $type slot in {$areaById[$areaId]['name']}. Try another area or ask the driver to wait.");
                }
                $slot['area'] = $areaById[$areaId]['name'];
            }

            // 4. Save the record, mark the slot occupied, close the reservation
            $stmt = $pdo->prepare(
                "INSERT INTO parking_records (vehicle_id, slot_id, time_in, status) VALUES (?, ?, NOW(), 'parked')"
            );
            $stmt->execute([$vehicle_id, $slot['id']]);
            $record_id = $pdo->lastInsertId();

            $pdo->prepare("UPDATE slots SET status = 'occupied' WHERE id = ?")->execute([$slot['id']]);
            if ($reservation) {
                $pdo->prepare("UPDATE reservations SET status = 'used' WHERE id = ?")->execute([$reservation['id']]);
            }

            $pdo->commit();
            $_SESSION['entry_area'] = $areaId;

            $ticket = [
                'no'       => str_pad($record_id, 5, '0', STR_PAD_LEFT),
                'plate'    => $plate,
                'area'     => $slot['area'],
                'slot'     => $slot['slot_number'],
                'time'     => date('d M Y, H:i'),
                'reserved' => (bool)$reservation,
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

// Free slots per type (reserved slots are not counted as free)
$free = array_fill_keys($types, 0);
foreach ($pdo->query(
    "SELECT s.type, COUNT(*) AS n FROM slots s
     JOIN areas a ON a.id = s.area_id AND a.active = 1
     WHERE " . SLOT_FREE_SQL . " GROUP BY s.type"
) as $row) {
    $free[$row['type']] = (int)$row['n'];
}

$pageTitle = 'Vehicle entry'; $mainClass = 'narrow'; $bodyClass = 'print-ticket';
require_once __DIR__ . '/../includes/header.php';
?>
<h1>Vehicle entry</h1>

<div class="strip" aria-label="Free slots in all areas">
  <?php foreach ($types as $t): ?>
    <div>
      <strong class="<?= $free[$t] === 0 ? 'zero' : '' ?>"><?= $free[$t] ?></strong>
      <span>free <?= e($t) ?> slots</span>
    </div>
  <?php endforeach; ?>
</div>

<?php if ($error): ?>
  <div class="msg error" role="alert"><?= e($error) ?></div>
<?php endif; ?>

<?php if ($ticket): ?>
  <section class="panel ticket">
    <h2>Vehicle registered</h2>
    <?php if ($ticket['reserved']): ?><p class="note" style="margin:0 0 8px">Online reservation found. Customer placed in the reserved slot.</p><?php endif; ?>
    <dl>
      <dt>Ticket no.</dt><dd><?= e($ticket['no']) ?></dd>
      <dt>Plate</dt><dd><?= e($ticket['plate']) ?></dd>
      <dt>Area</dt><dd><?= e($ticket['area']) ?></dd>
      <dt>Slot</dt><dd class="slot"><?= e($ticket['slot']) ?></dd>
      <dt>Time in</dt><dd><?= e($ticket['time']) ?></dd>
    </dl>
    <button type="button" class="btn primary block noprint" onclick="window.print()">Print ticket</button>
  </section>
<?php endif; ?>

<form class="panel" method="post" autocomplete="off">
  <input type="hidden" name="csrf" value="<?= e($_SESSION['csrf']) ?>">

  <label for="plate_no">Plate number</label>
  <input id="plate_no" name="plate_no" type="text" maxlength="15" placeholder="T 123 ABC" required
         value="<?= $error ? e($_POST['plate_no'] ?? '') : '' ?>">

  <label for="type">Vehicle type</label>
  <select id="type" name="type" required>
    <option value="">Choose type</option>
    <?php foreach ($types as $t): ?>
      <option value="<?= e($t) ?>" <?= ($error && ($_POST['type'] ?? '') === $t) ? 'selected' : '' ?>><?= e(ucfirst($t)) ?></option>
    <?php endforeach; ?>
  </select>

  <label for="area_id">Parking area</label>
  <select id="area_id" name="area_id">
    <?php foreach ($areas as $a): ?>
      <option value="<?= (int)$a['id'] ?>" <?= (int)$a['id'] === $areaId ? 'selected' : '' ?>><?= e($a['name']) ?></option>
    <?php endforeach; ?>
  </select>
  <p class="note" style="margin:4px 0 0">Customers with an online reservation are placed in their reserved slot automatically.</p>

  <label for="owner_name">Owner name or phone (optional)</label>
  <input id="owner_name" name="owner_name" type="text" maxlength="100"
         value="<?= $error ? e($_POST['owner_name'] ?? '') : '' ?>">

  <button class="btn dark block" type="submit">Register vehicle</button>
</form>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>
