<?php
// contact.php - public: company contact details and parking locations
require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/includes/functions.php';

$pageTitle = 'Contact us';
$active    = 'contact';
$pageDesc  = 'Phone, WhatsApp, email and address for booking or asking about parking.';

$areas = $pdo->query('SELECT * FROM areas WHERE active = 1 ORDER BY name')->fetchAll();

require_once __DIR__ . '/includes/public_header.php';
?>
<section class="page-head">
  <div class="wrap">
    <h1>Contact us</h1>
    <p>Want to park with us, change a booking, or ask a question? Reach us any of these ways.</p>
  </div>
</section>

<section class="section">
  <div class="wrap">
    <div class="contact-grid">
      <div class="info-card">
        <div class="icon" aria-hidden="true">&#128222;</div>
        <h3>Phone</h3>
        <a href="<?= e(phone_link($co['phone'])) ?>"><?= e($co['phone']) ?></a>
        <p>Tap to call from your phone.</p>
      </div>
      <div class="info-card">
        <div class="icon" aria-hidden="true">&#128172;</div>
        <h3>WhatsApp</h3>
        <a href="https://wa.me/<?= e(preg_replace('/\D/', '', $co['whatsapp'])) ?>" target="_blank" rel="noopener">Chat on WhatsApp</a>
        <p>Send your booking code or plate number.</p>
      </div>
      <div class="info-card">
        <div class="icon" aria-hidden="true">&#9993;</div>
        <h3>Email</h3>
        <a href="mailto:<?= e($co['email']) ?>"><?= e($co['email']) ?></a>
        <p>We reply as soon as we can.</p>
      </div>
      <div class="info-card">
        <div class="icon" aria-hidden="true">&#128205;</div>
        <h3>Office</h3>
        <strong><?= e($co['address']) ?></strong>
        <p><?= e($co['hours']) ?></p>
      </div>
    </div>

    <h2 style="margin:36px 0 12px; font-size:22px">Our parking locations</h2>
    <?php if (!$areas): ?><p class="lead">Locations will appear here soon.</p><?php endif; ?>
    <div class="cards">
      <?php foreach ($areas as $a): ?>
        <div class="area-card">
          <h3><?= e($a['name']) ?></h3>
          <div class="addr"><?= e($a['address']) ?></div>
          <?php if ($a['hours']): ?><div class="addr"><?= e($a['hours']) ?></div><?php endif; ?>
          <a class="btn light" href="<?= e(map_link($a)) ?>" target="_blank" rel="noopener">Open in Google Maps</a>
        </div>
      <?php endforeach; ?>
    </div>
  </div>
</section>
<?php require_once __DIR__ . '/includes/public_footer.php'; ?>
