<?php
// areas.php - public: every parking area, where it is, and what is free right now
require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/includes/functions.php';

$pageTitle = 'Parking areas';
$active    = 'areas';
$pageDesc  = 'Our parking areas, their locations, opening hours and live free slots.';

$areas = $pdo->query('SELECT * FROM areas WHERE active = 1 ORDER BY name')->fetchAll();

// Free and total slots per area and vehicle type
$counts = [];
$rows = $pdo->query(
    "SELECT s.area_id, s.type, COUNT(*) AS total, SUM(" . SLOT_FREE_SQL . ") AS free_n
     FROM slots s GROUP BY s.area_id, s.type"
)->fetchAll();
foreach ($rows as $r) {
    $counts[$r['area_id']][$r['type']] = ['free' => (int)$r['free_n'], 'total' => (int)$r['total']];
}

require_once __DIR__ . '/includes/public_header.php';
?>
<section class="page-head">
  <div class="wrap">
    <h1>Our parking areas</h1>
    <p>Find the parking place closest to where you are going, see what is free right now, and open it on the map.</p>
  </div>
</section>

<section class="section">
  <div class="wrap">
    <?php if (!$areas): ?>
      <p class="lead">No parking areas are open yet. Please check again soon or <a href="contact.php">contact us</a>.</p>
    <?php endif; ?>

    <?php foreach ($areas as $a): $c = $counts[$a['id']] ?? []; ?>
      <div class="area-row">
        <div class="panel" style="margin:0">
          <h2 style="margin:0 0 4px; font-size:22px"><?= e($a['name']) ?></h2>
          <?php if ($a['description']): ?><p style="margin:0; color:var(--muted)"><?= e($a['description']) ?></p><?php endif; ?>
          <div class="meta">
            <span><strong>Where:</strong> <?= e($a['address']) ?></span>
            <?php if ($a['hours']): ?><span><strong>Hours:</strong> <?= e($a['hours']) ?></span><?php endif; ?>
          </div>
          <div class="row-actions">
            <a class="btn primary" href="reserve.php?area=<?= (int)$a['id'] ?>">Choose a slot here</a>
            <a class="btn light" href="<?= e(map_link($a)) ?>" target="_blank" rel="noopener">Open in Google Maps</a>
          </div>
        </div>
        <div class="panel" style="margin:0">
          <strong>Free slots now</strong>
          <div class="avail" style="margin-top:10px">
            <?php foreach (['car', 'bike', 'truck'] as $t): $f = $c[$t]['free'] ?? 0; $tot = $c[$t]['total'] ?? 0; ?>
              <div>
                <strong class="<?= $f === 0 ? 'zero' : '' ?>"><?= $f ?></strong>
                <span><?= e(VEHICLE_INFO[$t]['label']) ?><?= $tot ? " (of $tot)" : '' ?></span>
              </div>
            <?php endforeach; ?>
          </div>
        </div>
      </div>
    <?php endforeach; ?>
  </div>
</section>
<?php require_once __DIR__ . '/includes/public_footer.php'; ?>
