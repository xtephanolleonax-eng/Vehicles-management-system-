<?php
// index.php - public home page for customers
require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/includes/functions.php';

$pageTitle = 'Home';
$active    = 'home';

// Parking areas with live free-slot counts
$areas = $pdo->query(
    "SELECT a.id, a.name, a.address, a.hours,
            COUNT(s.id) AS total,
            COALESCE(SUM(" . SLOT_FREE_SQL . "), 0) AS free_n
     FROM areas a
     LEFT JOIN slots s ON s.area_id = a.id
     WHERE a.active = 1
     GROUP BY a.id, a.name, a.address, a.hours
     ORDER BY a.name"
)->fetchAll();

// Vehicle types with price and live free-slot counts
$types = $pdo->query(
    "SELECT r.vehicle_type, r.price_per_hour,
            COUNT(s.id) AS total,
            COALESCE(SUM(" . SLOT_FREE_SQL . "), 0) AS free_n
     FROM rates r
     LEFT JOIN (slots s JOIN areas a ON a.id = s.area_id AND a.active = 1) ON s.type = r.vehicle_type
     GROUP BY r.vehicle_type, r.price_per_hour
     ORDER BY FIELD(r.vehicle_type, 'car', 'bike', 'truck')"
)->fetchAll();

$totalFree = 0; $totalSlots = 0;
foreach ($areas as $a) { $totalFree += (int)$a['free_n']; $totalSlots += (int)$a['total']; }

require_once __DIR__ . '/includes/public_header.php';
?>
<section class="hero">
  <div class="wrap">
    <h1>Find your parking spot before you arrive</h1>
    <p><?= e($co['tagline']) ?></p>
    <div class="cta">
      <a class="btn primary" href="reserve.php">Reserve a slot</a>
      <a class="btn outline" href="areas.php">See parking areas</a>
      <a class="btn outline" href="<?= e(phone_link($co['phone'])) ?>">Call <?= e($co['phone']) ?></a>
    </div>
    <div class="hero-stats">
      <div><strong><?= $totalFree ?></strong><span>slots free right now</span></div>
      <div><strong><?= count($areas) ?></strong><span>parking areas</span></div>
      <div><strong><?= $totalSlots ?></strong><span>slots in total</span></div>
    </div>
  </div>
</section>

<section class="section" id="explore">
  <div class="wrap">
    <h2>Explore our parking</h2>
    <p class="lead">Choose the place that is closest to where you are going. Free slots are updated live.</p>

    <h3>Parking areas</h3>
    <?php if ($areas): ?>
      <div class="cards" style="margin-bottom:30px">
        <?php foreach ($areas as $a): ?>
          <div class="area-card">
            <h3><?= e($a['name']) ?></h3>
            <div class="addr"><?= e($a['address']) ?></div>
            <div class="free"><strong class="<?= (int)$a['free_n'] === 0 ? 'zero' : '' ?>"><?= (int)$a['free_n'] ?></strong> free of <?= (int)$a['total'] ?> slots</div>
            <a class="btn dark" href="reserve.php?area=<?= (int)$a['id'] ?>">Choose a slot here</a>
          </div>
        <?php endforeach; ?>
      </div>
    <?php else: ?>
      <p class="lead">Parking areas will appear here soon.</p>
    <?php endif; ?>

    <h3>Vehicle types</h3>
    <div class="cards" style="margin-bottom:30px">
      <?php foreach ($types as $t): $info = VEHICLE_INFO[$t['vehicle_type']]; ?>
        <div class="type-card">
          <div class="icon" aria-hidden="true"><?= $info['icon'] ?></div>
          <h3><?= e($info['label']) ?></h3>
          <p><?= e($info['text']) ?></p>
          <div class="price"><?= e(tsh($t['price_per_hour'])) ?> per hour</div>
          <p><?= (int)$t['free_n'] ?> free of <?= (int)$t['total'] ?> slots</p>
          <a href="reserve.php?type=<?= e($t['vehicle_type']) ?>">Reserve a <?= e(strtolower(rtrim($info['label'], 's'))) ?> slot</a>
        </div>
      <?php endforeach; ?>
    </div>

    <h3>Why park with us</h3>
    <ul class="feature-list">
      <li>See free slots live and pick the exact slot you want</li>
      <li>Several parking areas in town, each with address and map link</li>
      <li>Pay when you leave, in cash or mobile money</li>
      <li>Printed ticket and receipt at the gate</li>
      <li>Clear price per hour, every started hour is charged</li>
      <li>Friendly attendants you can call any time</li>
    </ul>
  </div>
</section>

<section class="section alt">
  <div class="wrap">
    <h2>How it works</h2>
    <p class="lead">Four simple steps from phone to parking bay.</p>
    <ol class="steps">
      <li><strong>Choose an area</strong><span>Pick the parking place near your destination.</span></li>
      <li><strong>Pick your slot</strong><span>Select your vehicle type and tap a free slot.</span></li>
      <li><strong>Get your code</strong><span>Enter your details and receive a booking code.</span></li>
      <li><strong>Park and pay</strong><span>Show the code at the gate. Pay when you leave.</span></li>
    </ol>
  </div>
</section>

<section class="cta-band">
  <div class="wrap">
    <div>
      <h2>Questions before you come?</h2>
      <p>Read the answers to common questions, or talk to us directly.</p>
    </div>
    <div class="row-actions">
      <a class="btn primary" href="faq.php">Read the FAQ</a>
      <a class="btn outline" href="contact.php">Contact us</a>
    </div>
  </div>
</section>
<?php require_once __DIR__ . '/includes/public_footer.php'; ?>
