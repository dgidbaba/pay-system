<?php
require_once __DIR__ . '/includes/bootstrap.php';

$config = appConfig();
$SECRET_KEY = $config['link_secret'];
$SECRET_KEYPASS = $config['link_secret'];

$project = null;
$amount = null;
$telegram = null;

if (isset($_GET['data'])) {
    $data = decryptPaymentData($_GET['data'], $SECRET_KEY);
    if (!$data) {
        http_response_code(403);
        exit('Invalid or tampered link');
    }
    $project = $data['project'] ?? null;
    $amount = $data['amount'] ?? null;
    $telegram = $data['telegram'] ?? null;
} else {
    $project = $_GET['project'] ?? null;
    $amount = $_GET['amount'] ?? null;
    $keypass = $_GET['keypass'] ?? null;

    if (!$project || !$amount || $keypass !== $SECRET_KEYPASS) {
        http_response_code(403);
        exit('Invalid Access');
    }
}

if (!$project || !$amount) {
    http_response_code(400);
    exit('Invalid data');
}

$brand = getBrandName($pdo);
$notice = trim((string) getSetting($pdo, 'pay_notice', $config['defaults']['pay_notice']));
$instructions = trim((string) getSetting($pdo, 'pay_instructions', $config['defaults']['pay_instructions']));
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1.0" />
  <title><?php echo htmlspecialchars($brand); ?> — Pay Now</title>
  <link rel="preconnect" href="https://fonts.googleapis.com" />
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin />
  <link href="https://fonts.googleapis.com/css2?family=Bricolage+Grotesque:opsz,wght@12..96,600;12..96,700&family=Figtree:wght@400;500;600;700&display=swap" rel="stylesheet" />
  <link rel="stylesheet" href="assets/pay.css" />
</head>
<body>
  <main class="shell">
    <section class="pay-plane">
      <header class="brand-bar">
        <div class="brand"><?php echo htmlspecialchars($brand); ?><span>.</span></div>
        <div class="eyebrow">Secure checkout</div>
        <div class="project-chip"><?php echo htmlspecialchars($project); ?></div>
      </header>

      <div class="amount-block">
        <div class="amount-label">Amount to pay</div>
        <div class="amount-value"><small>₦</small><?php echo number_format((int) $amount); ?></div>
      </div>

      <p class="support">Enter your details to continue. Activation unlocks after payment confirmation.</p>

      <?php if ($notice !== ''): ?>
        <div class="notice"><?php echo nl2br(htmlspecialchars($notice)); ?></div>
      <?php endif; ?>

      <?php if ($instructions !== ''): ?>
        <div class="instructions"><?php echo htmlspecialchars($instructions); ?></div>
      <?php endif; ?>

      <div class="form-area">
        <div class="field">
          <label for="fullName">Full name</label>
          <input type="text" id="fullName" placeholder="Your full name" autocomplete="name" />
          <span class="error-text" id="nameError">Please enter your full name</span>
        </div>
        <div class="field">
          <label for="phoneNumber">Phone number</label>
          <input type="tel" id="phoneNumber" placeholder="e.g. 08012345678" autocomplete="tel" />
          <span class="error-text" id="phoneError">Please enter a valid phone number</span>
        </div>
        <input type="hidden" id="projectField" value="<?php echo htmlspecialchars($project); ?>" />
        <input type="hidden" id="telegramField" value="<?php echo htmlspecialchars((string) $telegram); ?>" />
        <input type="hidden" id="amountField" value="<?php echo (int) $amount; ?>" />
      </div>

      <div class="actions">
        <button class="btn btn-primary" id="payButton" type="button">
          <span class="button-text">Pay Now</span>
          <span class="loading-text">Processing...</span>
        </button>
        <div class="secure-note">Secured checkout · one gateway active</div>
      </div>
    </section>
  </main>

  <script>
    const fullNameInput = document.getElementById('fullName');
    const phoneInput = document.getElementById('phoneNumber');
    const payButton = document.getElementById('payButton');
    const nameError = document.getElementById('nameError');
    const phoneError = document.getElementById('phoneError');

    function clearErrors() {
      fullNameInput.classList.remove('error');
      phoneInput.classList.remove('error');
      nameError.classList.remove('visible');
      phoneError.classList.remove('visible');
    }

    function validate() {
      clearErrors();
      let valid = true;
      if (!fullNameInput.value.trim()) {
        fullNameInput.classList.add('error');
        nameError.classList.add('visible');
        valid = false;
      }
      if (!phoneInput.value.trim() || phoneInput.value.trim().length < 7) {
        phoneInput.classList.add('error');
        phoneError.classList.add('visible');
        valid = false;
      }
      return valid;
    }

    fullNameInput.addEventListener('input', () => {
      fullNameInput.classList.remove('error');
      nameError.classList.remove('visible');
    });

    phoneInput.addEventListener('input', () => {
      phoneInput.classList.remove('error');
      phoneError.classList.remove('visible');
    });

    payButton.addEventListener('click', async () => {
      if (!validate()) return;

      const newTab = window.open('', '_blank');
      payButton.classList.add('loading');
      payButton.disabled = true;

      try {
        const res = await fetch('init_payment', {
          method: 'POST',
          headers: { 'Content-Type': 'application/json' },
          body: JSON.stringify({
            name: fullNameInput.value.trim(),
            phone: phoneInput.value.trim(),
            project: document.getElementById('projectField').value,
            amount: document.getElementById('amountField').value,
            telegram: document.getElementById('telegramField').value
          })
        });

        const data = await res.json();

        if (data.status === 'success') {
          if (newTab) newTab.location.href = data.payment_url;
          window.location.href = 'check?tx=' + encodeURIComponent(data.tx);
          return;
        }

        if (newTab) newTab.close();
        alert(data.message || 'Payment failed');
      } catch (err) {
        if (newTab) newTab.close();
        alert('Network error');
      }

      payButton.classList.remove('loading');
      payButton.disabled = false;
    });
  </script>
</body>
</html>
