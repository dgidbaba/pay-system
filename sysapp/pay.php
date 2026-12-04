<?php
require_once __DIR__ . '/includes/bootstrap.php';
require_once __DIR__ . '/includes/broken_link.php';

$config = appConfig();
$SECRET_KEY = $config['link_secret'];
$SECRET_KEYPASS = $config['link_secret'];
$brand = getBrandName($pdo);

$project = null;
$amount = null;
$telegram = null;

if (isset($_GET['data'])) {
    $data = decryptPaymentData($_GET['data'], $SECRET_KEY);
    if (!$data) {
        renderBrokenLinkPage($brand);
    }
    $project = $data['project'] ?? null;
    $amount = $data['amount'] ?? null;
    $telegram = $data['telegram'] ?? null;
} elseif (isset($_GET['project']) || isset($_GET['amount']) || isset($_GET['keypass'])) {
    $project = $_GET['project'] ?? null;
    $amount = $_GET['amount'] ?? null;
    $keypass = $_GET['keypass'] ?? null;

    if (!$project || !$amount || $keypass !== $SECRET_KEYPASS) {
        renderBrokenLinkPage($brand);
    }
} else {
    renderBrokenLinkPage($brand);
}

if (!$project || !$amount) {
    renderBrokenLinkPage($brand);
}

$notice = getPageContent($pdo, 'pay_notice');
$instructions = getPageContent($pdo, 'pay_instructions');
$openMode = getCheckoutOpenMode($pdo);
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
        <div class="secure-note">Fast, encrypted checkout · bank-grade security</div>
      </div>
    </section>
  </main>

  <script>
    const openMode = <?php echo json_encode($openMode); ?>;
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

    function continueAfterInit(data, preloadedTab) {
      const checkoutMode = data.checkout_mode || 'redirect';

      if (checkoutMode === 'account_details') {
        if (preloadedTab) preloadedTab.close();
        window.location.href = data.details_url || ('transfer?tx=' + encodeURIComponent(data.tx));
        return;
      }

      const paymentUrl = data.payment_url;
      const statusUrl = 'check?tx=' + encodeURIComponent(data.tx);

      if (openMode === 'same_page') {
        if (preloadedTab) preloadedTab.close();
        window.location.href = paymentUrl;
        return;
      }

      if (openMode === 'new_tab_after') {
        if (preloadedTab) preloadedTab.close();
        window.open(paymentUrl, '_blank');
        window.location.href = statusUrl;
        return;
      }

      // preload_tab (default)
      if (preloadedTab) {
        preloadedTab.location.href = paymentUrl;
      } else {
        window.open(paymentUrl, '_blank');
      }
      window.location.href = statusUrl;
    }

    payButton.addEventListener('click', async () => {
      if (!validate()) return;

      let preloadedTab = null;
      if (openMode === 'preload_tab') {
        preloadedTab = window.open('', '_blank');
      }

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
          continueAfterInit(data, preloadedTab);
          return;
        }

        if (preloadedTab) preloadedTab.close();
        alert(data.message || 'Payment failed');
      } catch (err) {
        if (preloadedTab) preloadedTab.close();
        alert('Network error');
      }

      payButton.classList.remove('loading');
      payButton.disabled = false;
    });
  </script>
</body>
</html>
