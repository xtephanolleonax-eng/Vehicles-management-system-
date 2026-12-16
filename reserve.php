<?php
// reserve.php - public: customer picks an area, a vehicle type and one particular slot, then reserves it
session_start();
require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/includes/functions.php';

if (empty($_SESSION['csrf'])) {
    $_SESSION['csrf'] = bin2hex(random_bytes(16));
}

$types       = ['car', 'bike', 'truck'];
$arrivals    = [30 => 'In 30 minutes', 60 => 'In 1 hour', 120 => 'In 2 hours', 180 => 'In 3 hours'];
$graceMin    = 30;   // slot is held this long after the arrival time
$maxPerPhone = 2;    // active reservations allowed per phone number

$areas    = $pdo->query('SELECT * FROM areas WHERE active = 1 ORDER BY name')->fetchAll();
$areaById = array_column($areas, null, 'id');

$src    = $_SERVER['REQUEST_METHOD'] === 'POST' ? $_POST : $_GET;
$areaId = (int)($src['area'] ?? 0);
if (!isset($areaById[$areaId])) { $areaId = $areas ? (int)$areas[0]['id'] : 0; }
$type = $src['type'] ?? 'car';
if (!in_array($type, $types, true)) { $type = 'car'; }
$area = $areaById[$areaId] ?? null;

$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $slotId  = (int)($_POST['slot_id'] ?? 0);
    $name    = trim($_POST['customer_name'] ?? '');
    $phone   = preg_replace('/\s+/', '', trim($_POST['phone'] ?? ''));
    $plate   = normalize_plate($_POST['plate_no'] ?? '');
    $minutes = (int)($_POST['arrival'] ?? 0);

    if (trim($_POST['website'] ?? '') !== '') {
        $error = 'Could not complete the reservation.';                       // hidden field filled by a bot
    } elseif (!hash_equals($_SESSION['csrf'], $_POST['csrf'] ?? '')) {
        $error = 'Session expired. Reload the page and try again.';
    } elseif (!$area) {
        $error = 'There are no parking areas open yet.';
    } elseif ($slotId < 1) {
        $error = 'Tap a free slot on the map first.';
    } elseif (strlen($name) < 2 || strlen($name) > 100) {
        $error = 'Enter your name.';
    } elseif (!preg_match('/^\+?[0-9]{9,15}$/', $phone)) {
        $error = 'Enter a phone number with 9 to 15 digits, for example 0712345678.';
    } elseif (!preg_match('/^[A-Z0-9 \-]{3,15}$/', $plate)) {
        $error = 'Plate number can only use letters, numbers, spaces and dashes (3 to 15 characters).';
    } elseif (!isset($arrivals[$minutes])) {
        $error = 'Choose when you will arrive.';
    } else {
        try {
            $pdo->beginTransaction();

            // Lock the slot so two customers cannot take it at the same time
            $stmt = $pdo->prepare('SELECT id, slot_number, type, status, area_id FROM slots WHERE id = ? FOR UPDATE');
            $stmt->execute([$slotId]);
            $slot = $stmt->fetch();
            if (!$slot || (int)$slot['area_id'] !== $areaId || $slot['type'] !== $type) {
                throw new RuntimeException('That slot is not available. Please choose another one.');
            }
            if ($slot['status'] !== 'free') {
                throw new RuntimeException('Slot ' . $slot['slot_number'] . ' was just taken. Please choose another one.');
            }

            $stmt = $pdo->prepare("SELECT COUNT(*) FROM reservations WHERE slot_id = ? AND status = 'active' AND expires_at > NOW()");
            $stmt->execute([$slotId]);
            if ((int)$stmt->fetchColumn() > 0) {
                throw new RuntimeException('Slot ' . $slot['slot_number'] . ' was just reserved by someone else. Please choose another one.');
            }

            $stmt = $pdo->prepare("SELECT COUNT(*) FROM reservations WHERE phone = ? AND status = 'active' AND expires_at > NOW()");
            $stmt->execute([$phone]);
            if ((int)$stmt->fetchColumn() >= $maxPerPhone) {
                throw new RuntimeException("This phone number already has $maxPerPhone active reservations. Please call us if you need more.");
            }

            $stmt = $pdo->prepare("SELECT COUNT(*) FROM reservations WHERE plate_no = ? AND status = 'active' AND expires_at > NOW()");
            $stmt->execute([$plate]);
            if ((int)$stmt->fetchColumn() > 0) {
                throw new RuntimeException("Vehicle $plate already has an active reservation.");
            }

            $stmt = $pdo->prepare("SELECT COUNT(*) FROM parking_records pr JOIN vehicles v ON v.id = pr.vehicle_id
                                   WHERE v.plate_no = ? AND pr.status = 'parked'");
            $stmt->execute([$plate]);
            if ((int)$stmt->fetchColumn() > 0) {
                throw new RuntimeException("Vehicle $plate is already parked with us.");
            }

            // Booking code the customer shows at the gate (no look-alike characters)
            $alphabet = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';
            for ($try = 0; $try < 5; $try++) {
                $code = '';
                for ($i = 0; $i < 6; $i++) { $code .= $alphabet[random_int(0, strlen($alphabet) - 1)]; }
                $chk = $pdo->prepare('SELECT 1 FROM reservations WHERE code = ?');
                $chk->execute([$code]);
                if (!$chk->fetch()) break;
            }

            $pdo->prepare(
                "INSERT INTO reservations (code, slot_id, customer_name, phone, plate_no, arrival_time, expires_at)
                 VALUES (?, ?, ?, ?, ?, DATE_ADD(NOW(), INTERVAL ? MINUTE), DATE_ADD(NOW(), INTERVAL ? MINUTE))"
            )->execute([$code, $slotId, $name, $phone, $plate, $minutes, $minutes + $graceMin]);
            $resId = (int)$pdo->lastInsertId();

            $pdo->commit();

            $_SESSION['last_res'] = $resId;
            header('Location: reserve.php?done=1');
            exit;
        } catch (RuntimeException $ex) {
            $pdo->rollBack();
            $error = $ex->getMessage();
        } catch (Exception $ex) {
            $pdo->rollBack();
            $error = 'Something went wrong. Please try again or call us.';
        }
    }
}

// ---- Confirmation (shown after a successful reservation) ----
$done = null;
if (isset($_GET['done']) && !empty($_SESSION['last_res'])) {
    $stmt = $pdo->prepare(
        "SELECT r.code, r.customer_name, r.plate_no, r.arrival_time, r.expires_at, s.slot_number, s.type, a.name AS area_name, a.address, a.map_url
         FROM reservations r JOIN slots s ON s.id = r.slot_id JOIN areas a ON a.id = s.area_id
         WHERE r.id = ?"
    );
    $stmt->execute([(int)$_SESSION['last_res']]);
    $done = $stmt->fetch() ?: null;
}

// ---- Slot picker data ----
$slots = [];
$typeCounts = array_fill_keys($types, 0);
$rate = null;
if ($area && !$done) {
    $stmt = $pdo->prepare(
        "SELECT s.id, s.slot_number, s.status, " . SLOT_HELD_SQL . " AS held
         FROM slots s WHERE s.area_id = ? AND s.type = ?
         ORDER BY LENGTH(s.slot_number), s.slot_number"
    );
    $stmt->execute([$areaId, $type]);
    $slots = $stmt->fetchAll();

    $stmt = $pdo->prepare("SELECT s.type, COUNT(*) AS n FROM slots s WHERE s.area_id = ? AND " . SLOT_FREE_SQL . " GROUP BY s.type");
    $stmt->execute([$areaId]);
    foreach ($stmt as $r) { $typeCounts[$r['type']] = (int)$r['n']; }

    $stmt = $pdo->prepare('SELECT price_per_hour FROM rates WHERE vehicle_type = ?');
    $stmt->execute([$type]);
    $rate = $stmt->fetchColumn();
}
$freeHere = 0;
foreach ($slots as $s) { if ($s['status'] === 'free' && !(int)$s['held']) $freeHere++; }

$pageTitle = 'Reserve a slot';
$active    = 'reserve';
$pageDesc  = 'Choose a parking area, pick a particular free slot and reserve it before you arrive.';
require_once __DIR__ . '/includes/public_header.php';
?>
<section class="page-head">
  <div class="wrap">
    <h1>Reserve a parking slot</h1>
    <p>Choose where, pick the exact slot you want, and we will keep it for you.</p>
  </div>
</section>

<section class="section">
  <div class="wrap" style="max-width:760px">

<?php if ($done): ?>
    <div class="panel confirm" role="status">
      <strong>Your slot is reserved</strong>
      <div class="code"><?= e($done['code']) ?></div>
      <p style="margin:0">Show this code to the attendant at the gate. Please take a screenshot or write it down.</p>
      <dl>
        <dt>Parking area</dt><dd><?= e($done['area_name']) ?></dd>
        <dt>Address</dt><dd><?= e($done['address']) ?></dd>
        <dt>Your slot</dt><dd><?= e($done['slot_number']) ?> (<?= e(VEHICLE_INFO[$done['type']]['label']) ?>)</dd>
        <dt>Vehicle</dt><dd><?= e($done['plate_no']) ?></dd>
        <dt>Arrive around</dt><dd><?= e(date('d M, H:i', strtotime($done['arrival_time']))) ?></dd>
        <dt>Held until</dt><dd><?= e(date('d M, H:i', strtotime($done['expires_at']))) ?></dd>
      </dl>
      <div class="row-actions" style="margin-top:16px">
        <a class="btn primary" href="<?= e(map_link($done)) ?>" target="_blank" rel="noopener">Open in Google Maps</a>
        <a class="btn light" href="<?= e(phone_link($co['phone'])) ?>">Call <?= e($co['phone']) ?></a>
        <a class="btn light" href="reserve.php">Reserve another</a>
      </div>
      <p class="note">If you arrive after the held-until time, the slot is released. You pay at the gate when you leave.</p>
    </div>

<?php elseif (!$areas): ?>
    <div class="panel">No parking areas are open for reservations yet. Please <a href="contact.php">contact us</a>.</div>

<?php else: ?>
    <?php if ($error): ?><div class="msg error" role="alert"><?= e($error) ?></div><?php endif; ?>

    <!-- Step 1: area -->
    <h2 class="step-title"><span>1</span> Choose a parking area</h2>
    <form method="get" class="panel">
      <input type="hidden" name="type" value="<?= e($type) ?>">
      <label for="area">Parking area</label>
      <select id="area" name="area" onchange="this.form.submit()">
        <?php foreach ($areas as $a): ?>
          <option value="<?= (int)$a['id'] ?>" <?= (int)$a['id'] === $areaId ? 'selected' : '' ?>><?= e($a['name']) ?></option>
        <?php endforeach; ?>
      </select>
      <noscript><button class="btn dark block" type="submit">Show this area</button></noscript>
    </form>
    <div class="panel area-info">
      <h3><?= e($area['name']) ?></h3>
      <?php if ($area['description']): ?><p><?= e($area['description']) ?></p><?php endif; ?>
      <p><strong>Where:</strong> <?= e($area['address']) ?></p>
      <?php if ($area['hours']): ?><p><strong>Hours:</strong> <?= e($area['hours']) ?></p><?php endif; ?>
      <p style="margin-top:10px"><a class="btn light" href="<?= e(map_link($area)) ?>" target="_blank" rel="noopener">Open in Google Maps</a></p>
    </div>

    <!-- Step 2: vehicle type -->
    <h2 class="step-title"><span>2</span> What are you parking?</h2>
    <div class="pills">
      <?php foreach ($types as $t): ?>
        <a class="pill" href="?area=<?= $areaId ?>&type=<?= e($t) ?>" aria-current="<?= $t === $type ? 'true' : 'false' ?>">
          <?= e(VEHICLE_INFO[$t]['icon']) ?> <?= e(rtrim(VEHICLE_INFO[$t]['label'], 's')) ?>
          <small><?= $typeCounts[$t] ?> free</small>
        </a>
      <?php endforeach; ?>
    </div>

    <form method="post" autocomplete="off">
      <input type="hidden" name="csrf" value="<?= e($_SESSION['csrf']) ?>">
      <input type="hidden" name="area" value="<?= $areaId ?>">
      <input type="hidden" name="type" value="<?= e($type) ?>">

      <!-- Step 3: the particular slot -->
      <h2 class="step-title"><span>3</span> Tap your slot <?php if ($rate !== false && $rate !== null): ?><small style="font-weight:400; color:var(--muted)">(<?= e(tsh($rate)) ?> per hour)</small><?php endif; ?></h2>
      <div class="panel">
        <?php if (!$slots): ?>
          <p class="none" style="margin:0">There are no <?= e(strtolower(rtrim(VEHICLE_INFO[$type]['label'], 's'))) ?> slots in this area. Try another vehicle type or area.</p>
        <?php else: ?>
          <div class="slot-legend" aria-hidden="true">
            <span><span class="dot" style="background:#8fd0b0"></span>Free (<?= $freeHere ?>)</span>
            <span><span class="dot" style="background:var(--go)"></span>Your choice</span>
            <span><span class="dot" style="background:#e6c27a"></span>Reserved</span>
            <span><span class="dot" style="background:#eba39b"></span>Taken</span>
          </div>
          <div class="slot-grid" role="radiogroup" aria-label="Parking slots">
            <?php foreach ($slots as $s):
                $state = $s['status'] !== 'free' ? 'taken' : ((int)$s['held'] ? 'reserved' : 'free'); ?>
              <label class="slot <?= $state ?>">
                <input type="radio" name="slot_id" value="<?= (int)$s['id'] ?>"
                       data-name="<?= e($s['slot_number']) ?>"
                       <?= $state !== 'free' ? 'disabled' : '' ?>
                       <?= ($state === 'free' && (int)($_POST['slot_id'] ?? 0) === (int)$s['id']) ? 'checked' : '' ?>>
                <span><?= e($s['slot_number']) ?><?php if ($state !== 'free'): ?><small><?= $state === 'taken' ? 'Taken' : 'Reserved' ?></small><?php endif; ?></span>
              </label>
            <?php endforeach; ?>
          </div>
          <div class="chosen" id="chosen" aria-live="polite"></div>
        <?php endif; ?>
      </div>

      <!-- Step 4: your details -->
      <h2 class="step-title"><span>4</span> Your details</h2>
      <div class="panel">
        <label for="customer_name">Your name</label>
        <input id="customer_name" name="customer_name" maxlength="100" required autocomplete="name" value="<?= e($_POST['customer_name'] ?? '') ?>">

        <label for="phone">Phone number</label>
        <input id="phone" name="phone" type="tel" inputmode="tel" maxlength="20" placeholder="0712 345 678" required autocomplete="tel" value="<?= e($_POST['phone'] ?? '') ?>">

        <label for="plate_no">Vehicle plate number</label>
        <input id="plate_no" name="plate_no" maxlength="15" placeholder="T 123 ABC" required value="<?= e($_POST['plate_no'] ?? '') ?>">

        <label for="arrival">When will you arrive?</label>
        <select id="arrival" name="arrival" required>
          <?php foreach ($arrivals as $m => $label): ?>
            <option value="<?= $m ?>" <?= (int)($_POST['arrival'] ?? 60) === $m ? 'selected' : '' ?>><?= e($label) ?></option>
          <?php endforeach; ?>
        </select>

        <div class="hp" aria-hidden="true"><label for="website">Leave this empty</label><input id="website" name="website" tabindex="-1" autocomplete="off"></div>

        <button class="btn primary block" type="submit" <?= $slots ? '' : 'disabled' ?>>Reserve this slot</button>
        <p class="note">Your slot is held until <?= $graceMin ?> minutes after your arrival time. You pay at the gate when you leave. No payment is needed now.</p>
      </div>
    </form>

    <script>
      // Show which slot is selected
      (function () {
        var out = document.getElementById('chosen');
        if (!out) return;
        function show() {
          var r = document.querySelector('input[name=slot_id]:checked');
          out.textContent = r ? 'You chose slot ' + r.dataset.name : '';
        }
        document.querySelectorAll('input[name=slot_id]').forEach(function (i) { i.addEventListener('change', show); });
        show();
      })();
    </script>
<?php endif; ?>

  </div>
</section>
<?php require_once __DIR__ . '/includes/public_footer.php'; ?>
