</main>
<footer class="pub-footer">
  <div class="wrap">
    <div class="cols">
      <div>
        <h3><?= e($co['company_name']) ?></h3>
        <p><?= e($co['tagline']) ?></p>
      </div>
      <div>
        <h3>Contact us</h3>
        <ul>
          <li>Phone: <a href="<?= e(phone_link($co['phone'])) ?>"><?= e($co['phone']) ?></a></li>
          <li>WhatsApp: <a href="https://wa.me/<?= e(preg_replace('/\D/', '', $co['whatsapp'])) ?>" rel="noopener">Chat with us</a></li>
          <li>Email: <a href="mailto:<?= e($co['email']) ?>"><?= e($co['email']) ?></a></li>
          <li><?= e($co['address']) ?></li>
          <li><?= e($co['hours']) ?></li>
        </ul>
      </div>
      <div>
        <h3>Quick links</h3>
        <ul>
          <?php foreach ($nav as [$label, $href]): ?>
            <li><a href="<?= e($href) ?>"><?= e($label) ?></a></li>
          <?php endforeach; ?>
        </ul>
      </div>
    </div>
    <p class="copy">&copy; <?= date('Y') ?> <?= e($co['company_name']) ?>. All rights reserved.</p>
  </div>
</footer>
</body>
</html>
