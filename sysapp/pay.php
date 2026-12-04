<?php
require_once 'config/db.php';

/*
|--------------------------------------------------------------------------
| CONFIG
|--------------------------------------------------------------------------
*/
$SECRET_KEYPASS = "797d1cd56c22a62b9b0ac22ac194deab8e30a2de69329e16e979969568742dab";
$SECRET_KEY = "797d1cd56c22a62b9b0ac22ac194deab8e30a2de69329e16e979969568742dab";

/*
|--------------------------------------------------------------------------
| DECRYPT FUNCTION
|--------------------------------------------------------------------------
*/
function decryptData($token, $key) {

    $parts = explode('.', $token);
    if (count($parts) !== 2) return null;

    list($payload, $signature) = $parts;

    $expected = hash_hmac('sha256', $payload, $key);

    if (!hash_equals($expected, $signature)) {
        return null;
    }

    $decoded = base64_decode($payload);

    $iv = substr($decoded, 0, 16);
    $encrypted = substr($decoded, 16);

    $json = openssl_decrypt(
        $encrypted,
        'AES-256-CBC',
        $key,
        0,
        $iv
    );

    return json_decode($json, true);
}

/*
|--------------------------------------------------------------------------
| GET DATA (NEW + OLD SUPPORT)
|--------------------------------------------------------------------------
*/
$project = null;
$amount = null;
$telegram = null;

if (isset($_GET['data'])) {

    $data = decryptData($_GET['data'], $SECRET_KEY);

    if (!$data) {
        http_response_code(403);
        exit("Invalid or tampered link");
    }

    // if (isset($data['exp']) && $data['exp'] < time()) {
    //     exit("Link expired");
    // }

    $project = $data['project'] ?? null;
    $amount = $data['amount'] ?? null;
    $telegram = $data['telegram'] ?? null;

} else {

    // fallback (legacy)
    $project = $_GET['project'] ?? null;
    $amount = $_GET['amount'] ?? null;
    $keypass = $_GET['keypass'] ?? null;

    if (!$project || !$amount || $keypass !== $SECRET_KEYPASS) {
        http_response_code(403);
        exit("Invalid Access");
    }
}

/*
|--------------------------------------------------------------------------
| FINAL VALIDATION
|--------------------------------------------------------------------------
*/
if (!$project || !$amount) {
    http_response_code(400);
    exit("Invalid data");
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1.0" />
  <title>Pay Now</title>
  <link rel="preconnect" href="https://fonts.googleapis.com" />
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin />
  <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet" />
  <style>
    *, *::before, *::after {
      box-sizing: border-box;
      margin: 0;
      padding: 0;
    }

    :root {
      --primary: #8b5cf6;
      --primary-hover: #7c3aed;
      --primary-light: #ede9fe;
      --bg: #0f172a;
      --card-bg: #ffffff;
      --text-primary: #0f172a;
      --text-secondary: #64748b;
      --text-muted: #94a3b8;
      --border: #e2e8f0;
      --error: #ef4444;
      --radius: 12px;
      --radius-sm: 8px;
      --shadow-sm: 0 1px 2px rgba(0,0,0,0.1);
      --shadow-md: 0 4px 12px rgba(0,0,0,0.15);
      --shadow-lg: 0 8px 32px rgba(0,0,0,0.25);
    }

    body {
      font-family: 'Inter', -apple-system, BlinkMacSystemFont, sans-serif;
      background: linear-gradient(135deg, #0f172a, #1e293b, #312e81);
      background-attachment: fixed;
      color: var(--text-primary);
      min-height: 100vh;
      display: flex;
      justify-content: center;
      line-height: 1.5;
      -webkit-font-smoothing: antialiased;
      -moz-osx-font-smoothing: grayscale;
    }

    .container {
      width: auto;
      max-width: 420px;
      height: auto;
      padding: 5px;
      display: flex;
      flex-direction: column;
      background: var(--card-bg);
      box-shadow: var(--shadow-lg);
      position: relative;
      margin: 24px 0;
      border-radius: 16px;
      overflow: hidden;
    }
    .container {
      align-self: center;
    }

    /* Header */
    .header {
      padding: 24px 24px 16px;
      display: flex;
      align-items: center;
      justify-content: space-between;
      border-bottom: 1px solid var(--border);
    }

    .header-left {
      display: flex;
      flex-direction: column;
      gap: 2px;
    }

    .project-name {
      font-size: 16px;
      font-weight: 600;
      color: var(--text-primary);
    }

    .header-subtitle {
      font-size: 12px;
      color: var(--text-muted);
      display: flex;
      align-items: center;
      gap: 4px;
    }

    .lock-icon {
      width: 12px;
      height: 12px;
      display: inline-flex;
    }

    .lock-icon svg {
      width: 12px;
      height: 12px;
      fill: var(--text-muted);
    }

    /* Amount Section */
    .amount-section {
      padding: 32px 24px 24px;
      text-align: center;
    }

    .amount-label {
      font-size: 13px;
      font-weight: 500;
      color: var(--text-muted);
      text-transform: uppercase;
      letter-spacing: 0.5px;
      margin-bottom: 8px;
    }

    .amount-value {
      font-size: 40px;
      font-weight: 700;
      color: var(--text-primary);
      letter-spacing: -1px;
      line-height: 1.1;
    }

    .amount-currency {
      font-size: 24px;
      font-weight: 600;
      color: var(--text-secondary);
      margin-right: 2px;
    }

    /* Form */
    .form-section {
      padding: 0 24px;
      
    }

    .form-card {
      background: var(--bg);
      border: 1px solid var(--border);
      border-radius: var(--radius);
      padding: 20px;
      display: flex;
      flex-direction: column;
      gap: 16px;
    }

    .form-group {
      display: flex;
      flex-direction: column;
      gap: 6px;
    }

    .form-label {
      font-size: 13px;
      font-weight: 500;
      color: var(--text-secondary);
    }

    .form-input {
      width: 100%;
      padding: 12px 14px;
      font-size: 15px;
      font-family: inherit;
      color: var(--text-primary);
      background: var(--card-bg);
      border: 1.5px solid var(--border);
      border-radius: var(--radius-sm);
      outline: none;
      transition: border-color 0.2s ease, box-shadow 0.2s ease;
    }

    .form-input::placeholder {
      color: var(--text-muted);
    }

    .form-input:focus {
      border-color: var(--primary);
      box-shadow: 0 0 0 3px rgba(139, 92, 246, 0.15);
    }

    .form-input.error {
      border-color: var(--error);
      box-shadow: 0 0 0 3px rgba(239, 68, 68, 0.1);
    }

    .error-message {
      font-size: 12px;
      color: var(--error);
      display: none;
      animation: fadeIn 0.2s ease;
    }

    .error-message.visible {
      display: block;
    }

    /* Pay Button */
    .button-section {
      padding: 20px 24px;
      position: sticky;
      bottom: 0;
      background: linear-gradient(to top, var(--card-bg) 80%, transparent);
    }

    .pay-button {
      width: 100%;
      padding: 16px;
      font-size: 16px;
      font-weight: 600;
      font-family: inherit;
      color: #ffffff;
      background: var(--primary);
      border: none;
      border-radius: var(--radius-sm);
      cursor: pointer;
      transition: background-color 0.2s ease, transform 0.1s ease;
      display: flex;
      align-items: center;
      justify-content: center;
      gap: 8px;
      position: relative;
      overflow: hidden;
    }

    .pay-button:hover {
      background: var(--primary-hover);
    }

    .pay-button:active {
      transform: scale(0.985);
    }

    .pay-button:disabled {
      opacity: 0.7;
      cursor: not-allowed;
      transform: none;
    }

    .pay-button .spinner {
      width: 20px;
      height: 20px;
      border: 2.5px solid rgba(255,255,255,0.3);
      border-top-color: #ffffff;
      border-radius: 50%;
      animation: spin 0.6s linear infinite;
      display: none;
    }

    .pay-button.loading .spinner {
      display: block;
    }

    .pay-button.loading .button-text {
      display: none;
    }

    .pay-button.loading .loading-text {
      display: block;
    }

    .loading-text {
      display: none;
    }

    /* Footer */
    .footer {
      padding: 12px 24px 20px;
      text-align: center;
    }

    .footer-text {
      font-size: 12px;
      color: var(--text-muted);
      display: flex;
      align-items: center;
      justify-content: center;
      gap: 4px;
    }

    .footer-shield svg {
      width: 12px;
      height: 12px;
      fill: var(--text-muted);
    }

    /* Animations */
    @keyframes fadeIn {
      from { opacity: 0; transform: translateY(-4px); }
      to { opacity: 1; transform: translateY(0); }
    }

    @keyframes spin {
      to { transform: rotate(360deg); }
    }

    .fade-in {
      animation: fadeIn 0.4s ease both;
    }

    .fade-in-delay-1 { animation-delay: 0.05s; }
    .fade-in-delay-2 { animation-delay: 0.1s; }
    .fade-in-delay-3 { animation-delay: 0.15s; }
    .fade-in-delay-4 { animation-delay: 0.2s; }

    /* Responsive */
    @media (min-width: 421px) {
      body {
        padding: 24px 0;
        align-items: flex-start;
      }

      .container {
        min-height: auto;
      }

      .button-section {
        position: static;
        background: transparent;
        padding-bottom: 24px;
      }
    }
    
    @media (min-width: 421px) {
      body {
        padding: 40px 24px;
      }
    }
    
  </style>
</head>
<body>
  <div class="container">
    <!-- Header -->
    <div class="header fade-in">
      <div class="header-left">
        <div class="project-name" id="projectName">
          <?php echo htmlspecialchars($project); ?>
        </div>
        <div class="header-subtitle">
          <span class="lock-icon">
            <svg viewBox="0 0 16 16" xmlns="http://www.w3.org/2000/svg">
              <path d="M8 1a4 4 0 0 0-4 4v2H3a1 1 0 0 0-1 1v6a1 1 0 0 0 1 1h10a1 1 0 0 0 1-1V8a1 1 0 0 0-1-1h-1V5a4 4 0 0 0-4-4zm2.5 6h-5V5a2.5 2.5 0 1 1 5 0v2z"/>
            </svg>
          </span>
          Secure Payment
        </div>
      </div>
    </div>

    <!-- Amount -->
    <div class="amount-section fade-in fade-in-delay-1">
      <div class="amount-label">Amount to pay</div>
      <div class="amount-value">
        <span class="amount-currency">&#8358;</span><?php echo number_format($amount); ?>
      </div>
    </div>

    <!-- Form -->
    <div class="form-section">
      <div class="form-card fade-in fade-in-delay-2">
        <div class="form-group">
          <label class="form-label" for="fullName">Full Name</label>
          <input
            class="form-input"
            type="text"
            id="fullName"
            placeholder="Enter your full name"
            autocomplete="name"
          />
          <span class="error-message" id="nameError">Please enter your full name</span>
        </div>

        <div class="form-group">
          <label class="form-label" for="phoneNumber">Phone Number</label>
          <input
            class="form-input"
            type="tel"
            id="phoneNumber"
            placeholder="e.g. 08012345678"
            autocomplete="tel"
          />
          <span class="error-message" id="phoneError">Please enter a valid phone number</span>
        </div>

        <!-- Hidden fields -->
        <input type="hidden" id="projectField" value="<?php echo htmlspecialchars($project); ?>" />
        <input type="hidden" id="telegramField" value="<?php echo htmlspecialchars($telegram); ?>" />
        <input type="hidden" id="amountField" value="<?php echo (int)$amount; ?>" />
      </div>
    </div>

    <!-- Pay Button -->
    <div class="button-section fade-in fade-in-delay-3">
      <button class="pay-button" id="payButton" type="button">
        <span class="spinner"></span>
        <span class="button-text">Pay Now</span>
        <span class="loading-text">Processing...</span>
      </button>
    </div>

    <!-- Footer -->
    <div class="footer fade-in fade-in-delay-4">
      <div class="footer-text">
        <span class="footer-shield">
          <svg viewBox="0 0 16 16" xmlns="http://www.w3.org/2000/svg">
            <path d="M8 1L2 4v4c0 3.5 2.6 6.8 6 7.5 3.4-.7 6-4 6-7.5V4L8 1zm0 1.1l5 2.5v3.9c0 2.9-2.1 5.7-5 6.4-2.9-.7-5-3.5-5-6.4V4.6l5-2.5z"/>
            <path d="M7 10.5L5.5 9l.7-.7 1.3 1.3 3-3 .7.7-3.7 3.7z" opacity="0.6"/>
          </svg>
        </span>
        Secured by payment gateway
      </div>
    </div>
  </div>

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
      if (fullNameInput.classList.contains('error')) {
        fullNameInput.classList.remove('error');
        nameError.classList.remove('visible');
      }
    });

    phoneInput.addEventListener('input', () => {
      if (phoneInput.classList.contains('error')) {
        phoneInput.classList.remove('error');
        phoneError.classList.remove('visible');
      }
    });

payButton.addEventListener('click', async () => {
  if (!validate()) return;

  // 👉 OPEN TAB IMMEDIATELY (important for iPhone)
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

      // 👉 Load Squad in new tab
      newTab.location.href = data.payment_url;

      // 👉 Redirect current page to check page
      window.location.href = "check?tx=" + data.tx;

    } else {
      newTab.close();
      alert(data.message || "Payment failed");
    }

  } catch (err) {
    newTab.close();
    alert("Network error");
  }

  payButton.classList.remove('loading');
  payButton.disabled = false;
});      
  
  </script>
</body>
</html>
