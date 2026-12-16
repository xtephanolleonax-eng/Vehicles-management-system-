<?php
// faq.php - public: answers to common questions
require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/includes/functions.php';

$pageTitle = 'Frequently asked questions';
$active    = 'faq';
$pageDesc  = 'Answers to common questions about reserving and paying for parking.';

// Edit the questions and answers below to match your own rules.
$faq = [
    ['How do I reserve a slot?',
     'Open "Reserve a slot", choose a parking area and your vehicle type, then tap a free slot on the map. Enter your name, phone number and plate number. You will get a 6-character booking code.'],
    ['Do I have to pay when I reserve?',
     'No. Reserving is free. You pay at the gate when you leave, in cash or mobile money.'],
    ['How much does parking cost?',
     'The price is per hour and depends on your vehicle type. Every started hour is charged, and the minimum is one hour. Current prices are shown on the home page and on the reserve page.'],
    ['How long is my slot kept for me?',
     'Your slot is held until 30 minutes after the arrival time you chose. After that it is released so other customers can use it.'],
    ['What do I show at the gate?',
     'Show your booking code or tell the attendant your plate number. The attendant registers your vehicle in your reserved slot and prints your ticket.'],
    ['Can I park without a reservation?',
     'Yes. Drive in and the attendant will give you a free slot of your vehicle type. Reserving just guarantees the exact slot you want.'],
    ['Which vehicles can I park?',
     'Cars, motorbikes and trucks. Each type has its own slots and its own price per hour.'],
    ['How do I cancel or change a reservation?',
     'Call or message us with your booking code and we will cancel it or help you change it. Contact details are at the bottom of this page.'],
    ['What if the slot I want is taken?',
     'Taken slots are shown in red and reserved slots in amber. Choose a green slot, or pick another parking area or vehicle type.'],
    ['Where are your parking areas, and when are they open?',
     'See the "Parking areas" page. Each area shows its address, opening hours and a Google Maps link.'],
    ['I lost my ticket. What should I do?',
     'Speak to the attendant at the gate with your plate number and we will find your record.'],
    ['How can I contact you?',
     'Call ' . get_settings($pdo)['phone'] . ', message us on WhatsApp, or send an email. See the Contact page for all details.'],
];

require_once __DIR__ . '/includes/public_header.php';
?>
<section class="page-head">
  <div class="wrap">
    <h1>Frequently asked questions</h1>
    <p>Quick answers before you park with us.</p>
  </div>
</section>

<section class="section">
  <div class="wrap faq" style="max-width:760px">
    <?php foreach ($faq as $i => [$q, $a]): ?>
      <details<?= $i === 0 ? ' open' : '' ?>>
        <summary><?= e($q) ?></summary>
        <div class="answer"><?= e($a) ?></div>
      </details>
    <?php endforeach; ?>

    <div class="panel" style="margin-top:24px">
      <strong>Still have a question?</strong>
      <p style="margin:6px 0 12px; color:var(--muted)">We are happy to help before you come.</p>
      <div class="row-actions">
        <a class="btn primary" href="<?= e(phone_link($co['phone'])) ?>">Call <?= e($co['phone']) ?></a>
        <a class="btn light" href="contact.php">All contact details</a>
      </div>
    </div>
  </div>
</section>
<?php require_once __DIR__ . '/includes/public_footer.php'; ?>
