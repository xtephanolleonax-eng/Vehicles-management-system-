<?php
// areas/manage.php - admin: parking places shown on the public website
require_once __DIR__ . '/../auth/admin.php';
require_once __DIR__ . '/../config/db.php';

if (empty($_SESSION['csrf'])) {
    $_SESSION['csrf'] = bin2hex(random_bytes(16));
}

$error = '';

// Read and check the fields shared by "add" and "edit"
function read_area_fields(): array {
    $f = [
        'name'        => trim($_POST['name'] ?? ''),
        'address'     => trim($_POST['address'] ?? ''),
        'description' => trim($_POST['description'] ?? ''),
        'hours'       => trim($_POST['hours'] ?? ''),
        'map_url'     => trim($_POST['map_url'] ?? ''),
    ];
    if ($f['name'] === '' || strlen($f['name']) > 100)       return [$f, 'Enter the area name (up to 100 characters).'];
    if ($f['address'] === '' || strlen($f['address']) > 200) return [$f, 'Enter the address or landmark (up to 200 characters).'];
    if (strlen($f['description']) > 500)                      return [$f, 'Description is too long (500 characters at most).'];
    if (strlen($f['hours']) > 100)                            return [$f, 'Opening hours are too long (100 characters at most).'];
    if ($f['map_url'] !== '' && (!preg_match('#^https://#i', $f['map_url']) || strlen($f['map_url']) > 500)) {
        return [$f, 'The map link must start with https:// (copy it from Google Maps, Share).'];
    }
    return [$f, ''];
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    if (!hash_equals($_SESSION['csrf'], $_POST['csrf'] ?? '')) {
        $error = 'Session expired. Reload the page and try again.';

    } elseif ($action === 'add' || $action === 'edit') {
        [$f, $error] = read_area_fields();
        if (!$error) {
            try {
                if ($action === 'add') {
                    $pdo->prepare('INSERT INTO areas (name, address, description, hours, map_url) VALUES (?, ?, ?, ?, ?)')
                        ->execute([$f['name'], $f['address'], $f['description'] ?: null, $f['hours'] ?: null, $f['map_url'] ?: null]);
                    $_SESSION['flash'] = 'Added area ' . $f['name'] . '. Now add slots to it on the Slots page.';
                } else {
                    $pdo->prepare('UPDATE areas SET name = ?, address = ?, description = ?, hours = ?, map_url = ? WHERE id = ?')
                        ->execute([$f['name'], $f['address'], $f['description'] ?: null, $f['hours'] ?: null, $f['map_url'] ?: null, (int)($_POST['id'] ?? 0)]);
                    $_SESSION['flash'] = 'Saved ' . $f['name'] . '.';
                }
                header('Location: manage.php');
                exit;
            } catch (PDOException $ex) {
                $error = ($ex->getCode() === '23000') ? 'Another area already uses that name.' : 'Could not save. Try again.';
            }
        }

    } elseif ($action === 'toggle') {
        $pdo->prepare('UPDATE areas SET active = 1 - active WHERE id = ?')->execute([(int)($_POST['id'] ?? 0)]);
        $_SESSION['flash'] = 'Area visibility changed.';
        header('Location: manage.php');
        exit;

    } elseif ($action === 'delete') {
        $id = (int)($_POST['id'] ?? 0);
        $n = $pdo->prepare('SELECT COUNT(*) FROM slots WHERE area_id = ?');
        $n->execute([$id]);
        if ((int)$n->fetchColumn() > 0) {
            $error = 'This area still has slots. Delete its slots first, or hide the area instead.';
        } else {
            $pdo->prepare('DELETE FROM areas WHERE id = ?')->execute([$id]);
            $_SESSION['flash'] = 'Area deleted.';
            header('Location: manage.php');
            exit;
        }
    }
}

$flash = $_SESSION['flash'] ?? '';
unset($_SESSION['flash']);

$areas = $pdo->query('SELECT a.*, COUNT(s.id) AS slot_count FROM areas a LEFT JOIN slots s ON s.area_id = a.id GROUP BY a.id ORDER BY a.name')->fetchAll();

$pageTitle = 'Manage areas'; $mainClass = 'medium';
require_once __DIR__ . '/../includes/header.php';

// One form used for both adding and editing an area
function area_form(array $a, string $action, string $button): void { ?>
  <input type="hidden" name="csrf" value="<?= e($_SESSION['csrf']) ?>">
  <input type="hidden" name="action" value="<?= e($action) ?>">
  <?php if (isset($a['id'])): ?><input type="hidden" name="id" value="<?= (int)$a['id'] ?>"><?php endif; ?>
  <label>Area name</label>
  <input name="name" maxlength="100" required value="<?= e($a['name'] ?? '') ?>" placeholder="Main Market Parking">
  <label>Address or landmark</label>
  <input name="address" maxlength="200" required value="<?= e($a['address'] ?? '') ?>" placeholder="Next to the central market">
  <label>Short description (optional)</label>
  <input name="description" maxlength="500" value="<?= e($a['description'] ?? '') ?>">
  <label>Opening hours (optional)</label>
  <input name="hours" maxlength="100" value="<?= e($a['hours'] ?? '') ?>" placeholder="Open daily, 06:00 to 22:00">
  <label>Google Maps link (optional)</label>
  <input name="map_url" type="url" maxlength="500" value="<?= e($a['map_url'] ?? '') ?>" placeholder="https://maps.app.goo.gl/...">
  <button class="btn dark block" type="submit"><?= e($button) ?></button>
<?php }
?>
<h1>Manage parking areas</h1>
<p class="hint">These are the places customers see on the website. Each area has its own slots.</p>

<?php if ($error): ?><div class="msg error" role="alert"><?= e($error) ?></div><?php endif; ?>
<?php if ($flash): ?><div class="msg ok" role="status"><?= e($flash) ?></div><?php endif; ?>

<h2>Add an area</h2>
<form class="panel" method="post" autocomplete="off">
  <?php area_form($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'add' && $error ? $_POST : [], 'add', 'Add area'); ?>
</form>

<h2>Your areas (<?= count($areas) ?>)</h2>
<?php foreach ($areas as $a): ?>
  <div class="panel">
    <div class="top">
      <div>
        <strong><?= e($a['name']) ?></strong><br>
        <span class="uname"><?= e($a['address']) ?> &middot; <?= (int)$a['slot_count'] ?> slots</span>
      </div>
      <span class="role <?= $a['active'] ? 'admin' : '' ?>"><?= $a['active'] ? 'Shown on website' : 'Hidden' ?></span>
    </div>

    <details style="margin-top:12px">
      <summary style="cursor:pointer; font-weight:600">Edit details</summary>
      <form method="post" autocomplete="off" style="margin-top:10px">
        <?php area_form($a, 'edit', 'Save changes'); ?>
      </form>
    </details>

    <div class="tools">
      <form method="post" class="small">
        <input type="hidden" name="csrf" value="<?= e($_SESSION['csrf']) ?>">
        <input type="hidden" name="action" value="toggle">
        <input type="hidden" name="id" value="<?= (int)$a['id'] ?>">
        <button class="btn light" type="submit"><?= $a['active'] ? 'Hide from website' : 'Show on website' ?></button>
      </form>
      <?php if ((int)$a['slot_count'] === 0): ?>
        <form method="post" class="small" onsubmit="return confirm('Delete this area?');">
          <input type="hidden" name="csrf" value="<?= e($_SESSION['csrf']) ?>">
          <input type="hidden" name="action" value="delete">
          <input type="hidden" name="id" value="<?= (int)$a['id'] ?>">
          <button class="btn danger" type="submit">Delete</button>
        </form>
      <?php endif; ?>
    </div>
  </div>
<?php endforeach; ?>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>
