<?php
// settings/company.php - admin: company details shown on the public website
require_once __DIR__ . '/../auth/admin.php';
require_once __DIR__ . '/../config/db.php';

if (empty($_SESSION['csrf'])) {
    $_SESSION['csrf'] = bin2hex(random_bytes(16));
}

$error = '';
$fields = [   // key => [label, max length, hint]
    'company_name' => ['Company name',       60,  ''],
    'tagline'      => ['Short tagline',      200, 'Shown on the home page and in the footer'],
    'phone'        => ['Phone number',       25,  'For example +255 712 345 678'],
    'whatsapp'     => ['WhatsApp number',    25,  'Digits only with country code, for example 255712345678'],
    'email'        => ['Email address',      100, ''],
    'address'      => ['Office address',     200, ''],
    'hours'        => ['Office hours',       100, 'For example Open every day, 24 hours'],
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $new = [];
    foreach ($fields as $key => [$label, $max]) {
        $new[$key] = trim($_POST[$key] ?? '');
    }

    if (!hash_equals($_SESSION['csrf'], $_POST['csrf'] ?? '')) {
        $error = 'Session expired. Reload the page and try again.';
    } else {
        foreach ($fields as $key => [$label, $max]) {
            if ($new[$key] === '' || strlen($new[$key]) > $max) { $error = "$label is required (up to $max characters)."; break; }
        }
        if (!$error && !preg_match('/^\+?[0-9 ]{9,20}$/', $new['phone']))      $error = 'Phone number can only have digits, spaces and a leading +.';
        if (!$error && !preg_match('/^[0-9]{9,15}$/', $new['whatsapp']))       $error = 'WhatsApp number must be digits only, 9 to 15 digits.';
        if (!$error && !filter_var($new['email'], FILTER_VALIDATE_EMAIL))      $error = 'Enter a valid email address.';
    }

    if (!$error) {
        $stmt = $pdo->prepare('INSERT INTO settings (name, value) VALUES (?, ?) ON DUPLICATE KEY UPDATE value = VALUES(value)');
        foreach ($new as $k => $v) { $stmt->execute([$k, $v]); }
        $_SESSION['flash'] = 'Company details saved. They are now live on the website.';
        header('Location: company.php');
        exit;
    }
}

$flash = $_SESSION['flash'] ?? '';
unset($_SESSION['flash']);

$values = get_settings($pdo);
if ($error) { foreach ($fields as $k => $_) { $values[$k] = $_POST[$k] ?? $values[$k]; } }

$pageTitle = 'Company details'; $mainClass = 'medium';
require_once __DIR__ . '/../includes/header.php';
?>
<h1>Company details</h1>
<p class="hint">Customers see these on the home page, Contact page, FAQ and in the footer of every public page.</p>

<?php if ($error): ?><div class="msg error" role="alert"><?= e($error) ?></div><?php endif; ?>
<?php if ($flash): ?><div class="msg ok" role="status"><?= e($flash) ?></div><?php endif; ?>

<form class="panel" method="post" autocomplete="off">
  <input type="hidden" name="csrf" value="<?= e($_SESSION['csrf']) ?>">
  <?php foreach ($fields as $key => [$label, $max, $hint]): ?>
    <label for="<?= e($key) ?>"><?= e($label) ?></label>
    <?php if ($key === 'tagline'): ?>
      <input id="<?= e($key) ?>" name="<?= e($key) ?>" maxlength="<?= $max ?>" required value="<?= e($values[$key]) ?>">
    <?php else: ?>
      <input id="<?= e($key) ?>" name="<?= e($key) ?>" maxlength="<?= $max ?>" required value="<?= e($values[$key]) ?>" <?= $key === 'email' ? 'type="email"' : '' ?>>
    <?php endif; ?>
    <?php if ($hint): ?><p class="note" style="margin:4px 0 0"><?= e($hint) ?></p><?php endif; ?>
  <?php endforeach; ?>
  <button class="btn primary block" type="submit">Save company details</button>
</form>
<p class="note"><a href="/parking/index.php" target="_blank" rel="noopener">Open the public website</a> to see the result.</p>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>
