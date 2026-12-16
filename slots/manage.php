<?php
// slots/manage.php - admin: see all slots by area, add new ones, delete unused ones
require_once __DIR__ . '/../auth/admin.php';
require_once __DIR__ . '/../config/db.php';

if (empty($_SESSION['csrf'])) {
    $_SESSION['csrf'] = bin2hex(random_bytes(16));
}

$types = ['car', 'bike', 'truck'];
$error = '';

$areas    = $pdo->query('SELECT id, name, active FROM areas ORDER BY name')->fetchAll();
$areaById = array_column($areas, null, 'id');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    if (!hash_equals($_SESSION['csrf'], $_POST['csrf'] ?? '')) {
        $error = 'Session expired. Reload the page and try again.';

    } elseif ($action === 'add') {
        $areaId = (int)($_POST['area_id'] ?? 0);
        $prefix = strtoupper(trim($_POST['prefix'] ?? ''));
        $type   = $_POST['type'] ?? '';
        $count  = (int)($_POST['count'] ?? 0);

        if (!isset($areaById[$areaId])) {
            $error = 'Choose a parking area. Add one on the Areas page first if the list is empty.';
        } elseif (!preg_match('/^[A-Z]{1,3}$/', $prefix)) {
            $error = 'Prefix must be 1 to 3 letters, for example C or VIP.';
        } elseif (!in_array($type, $types, true)) {
            $error = 'Choose a slot type.';
        } elseif ($count < 1 || $count > 50) {
            $error = 'Add between 1 and 50 slots at a time.';
        } else {
            // Continue numbering after the highest existing slot with this prefix IN THIS AREA
            $stmt = $pdo->prepare('SELECT slot_number FROM slots WHERE area_id = ? AND slot_number REGEXP ?');
            $stmt->execute([$areaId, '^' . $prefix . '[0-9]+$']);
            $max = 0;
            foreach ($stmt->fetchAll(PDO::FETCH_COLUMN) as $num) {
                $max = max($max, (int)substr($num, strlen($prefix)));
            }
            $ins = $pdo->prepare('INSERT INTO slots (area_id, slot_number, type) VALUES (?, ?, ?)');
            for ($i = 1; $i <= $count; $i++) {
                $ins->execute([$areaId, $prefix . ($max + $i), $type]);
            }
            $_SESSION['flash'] = "Added $count $type slot(s) to {$areaById[$areaId]['name']}: {$prefix}" . ($max + 1) . ($count > 1 ? " to {$prefix}" . ($max + $count) : '');
            header('Location: manage.php');
            exit;
        }

    } elseif ($action === 'delete') {
        $id = (int)($_POST['id'] ?? 0);
        $stmt = $pdo->prepare('SELECT slot_number, status FROM slots WHERE id = ?');
        $stmt->execute([$id]);
        $slot = $stmt->fetch();

        if (!$slot) {
            $error = 'Slot not found.';
        } elseif ($slot['status'] !== 'free') {
            $error = "Slot {$slot['slot_number']} is occupied. It cannot be deleted now.";
        } else {
            $used = $pdo->prepare('SELECT (SELECT COUNT(*) FROM parking_records WHERE slot_id = ?) + (SELECT COUNT(*) FROM reservations WHERE slot_id = ?)');
            $used->execute([$id, $id]);
            if ((int)$used->fetchColumn() > 0) {
                $error = "Slot {$slot['slot_number']} has parking or reservation history, so it is kept for your reports.";
            } else {
                $pdo->prepare('DELETE FROM slots WHERE id = ?')->execute([$id]);
                $_SESSION['flash'] = "Deleted slot {$slot['slot_number']}.";
                header('Location: manage.php');
                exit;
            }
        }
    }
}

$flash = $_SESSION['flash'] ?? '';
unset($_SESSION['flash']);

$rows = $pdo->query(
    'SELECT s.id, s.area_id, s.slot_number, s.type, s.status, ' . SLOT_HELD_SQL . ' AS held
     FROM slots s ORDER BY s.area_id, s.type, LENGTH(s.slot_number), s.slot_number'
)->fetchAll();
$byArea = [];
foreach ($rows as $s) { $byArea[$s['area_id']][$s['type']][] = $s; }

$pageTitle = 'Manage slots';
require_once __DIR__ . '/../includes/header.php';
?>
<h1>Manage slots</h1>

<?php if ($error): ?><div class="msg error" role="alert"><?= e($error) ?></div><?php endif; ?>
<?php if ($flash): ?><div class="msg ok" role="status"><?= e($flash) ?></div><?php endif; ?>

<h2>Add slots</h2>
<?php if (!$areas): ?>
  <div class="panel">You need a parking area first. <a href="/parking/areas/manage.php">Add an area</a>.</div>
<?php else: ?>
<form class="panel" method="post" autocomplete="off">
  <input type="hidden" name="csrf" value="<?= e($_SESSION['csrf']) ?>">
  <input type="hidden" name="action" value="add">
  <label for="area_id">Parking area</label>
  <select id="area_id" name="area_id" required>
    <?php foreach ($areas as $a): ?><option value="<?= (int)$a['id'] ?>"><?= e($a['name']) ?></option><?php endforeach; ?>
  </select>
  <div class="row" style="margin-top:14px">
    <div>
      <label for="prefix">Prefix</label>
      <input id="prefix" name="prefix" maxlength="3" placeholder="C" required>
    </div>
    <div>
      <label for="type">Type</label>
      <select id="type" name="type" required>
        <option value="">Choose type</option>
        <?php foreach ($types as $t): ?><option value="<?= e($t) ?>"><?= e(ucfirst($t)) ?></option><?php endforeach; ?>
      </select>
    </div>
    <div>
      <label for="count">How many</label>
      <input id="count" name="count" type="number" min="1" max="50" value="5" required>
    </div>
  </div>
  <button class="btn dark block" type="submit">Add slots</button>
</form>
<?php endif; ?>

<h2>All slots (<?= count($rows) ?>)</h2>
<div class="legend">
  <span><span class="dot" style="background:#8fd0b0"></span>Free (tap &times; to delete)</span>
  <span><span class="dot" style="background:#e6c27a"></span>Reserved online</span>
  <span><span class="dot" style="background:#eba39b"></span>Occupied</span>
</div>

<?php foreach ($areas as $a): ?>
  <div class="panel">
    <strong><?= e($a['name']) ?></strong><?= $a['active'] ? '' : ' <span class="uname">(hidden from website)</span>' ?>
    <?php if (empty($byArea[$a['id']])): ?>
      <div class="chips"><span class="none">No slots yet. Add some above.</span></div>
    <?php endif; ?>
    <?php foreach ($types as $t): if (empty($byArea[$a['id']][$t])) continue; ?>
      <div style="margin-top:14px"><span class="uname"><?= e(ucfirst($t)) ?> slots (<?= count($byArea[$a['id']][$t]) ?>)</span></div>
      <div class="chips">
        <?php foreach ($byArea[$a['id']][$t] as $s):
            $state = $s['status'] === 'occupied' ? 'occupied' : ((int)$s['held'] ? 'reserved' : 'free'); ?>
          <div class="chip <?= e($state) ?>">
            <?= e($s['slot_number']) ?>
            <?php if ($state === 'free'): ?>
              <form method="post" onsubmit="return confirm('Delete slot <?= e($s['slot_number']) ?>?');">
                <input type="hidden" name="csrf" value="<?= e($_SESSION['csrf']) ?>">
                <input type="hidden" name="action" value="delete">
                <input type="hidden" name="id" value="<?= (int)$s['id'] ?>">
                <button type="submit" aria-label="Delete slot <?= e($s['slot_number']) ?>">&times;</button>
              </form>
            <?php endif; ?>
          </div>
        <?php endforeach; ?>
      </div>
    <?php endforeach; ?>
  </div>
<?php endforeach; ?>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>
