<?php
require_once 'config/db.php';
require_once 'config/squad.php';

$tx = $_GET['tx'] ?? null;

if (!$tx) {
    exit("Invalid access");
}

/*
|--------------------------------------------------------------------------
| FETCH TRANSACTION
|--------------------------------------------------------------------------
*/
$stmt = $pdo->prepare("SELECT * FROM transactions WHERE transaction_id = ?");
$stmt->execute([$tx]);

$data = $stmt->fetch();

if (!$data) {
    exit("Transaction not found");
}

$status = $data['status'];
$link = $data['link'];
$amount = $data['amount'];
$ref = $data['transaction_id'];

/*
|--------------------------------------------------------------------------
| VERIFY IF STILL PENDING (FALLBACK)
|--------------------------------------------------------------------------
*/
if ($status === 'pending') {

    $verify = squadVerifyPayment($ref);

    if ($verify && isset($verify['data'])) {

        $apiStatus = strtolower($verify['data']['transaction_status']); 
        // e.g. "Success"

        if ($apiStatus === 'success') {

            $stmt = $pdo->prepare("
                UPDATE transactions 
                SET status = 'success', payment_reference = ?
                WHERE transaction_id = ?
            ");

            $stmt->execute([$ref, $ref]);

            $status = 'success'; // update local variable

        } elseif ($apiStatus === 'failed') {

            $stmt = $pdo->prepare("
                UPDATE transactions 
                SET status = 'failed'
                WHERE transaction_id = ?
            ");

            $stmt->execute([$ref]);

            $status = 'failed';
        }
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1.0" />
  <title>Payment Status</title>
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
      --success: #22c55e;
      --success-bg: #f0fdf4;
      --success-border: #bbf7d0;
      --error: #ef4444;
      --error-bg: #fef2f2;
      --error-border: #fecaca;
      --warning: #f59e0b;
      --warning-bg: #fffbeb;
      --warning-border: #fde68a;
      --bg: #0f172a;
      --card-bg: #ffffff;
      --text-primary: #0f172a;
      --text-secondary: #64748b;
      --text-muted: #94a3b8;
      --border: #e2e8f0;
      --radius: 12px;
      --radius-sm: 8px;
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
      align-items: center;
      line-height: 1.5;
      -webkit-font-smoothing: antialiased;
      -moz-osx-font-smoothing: grayscale;
    }

    .container {
      width: 100%;
      max-width: 420px;
      padding: 24px;
    }

    .status-card {
      background: var(--card-bg);
      border-radius: var(--radius);
      box-shadow: var(--shadow-lg);
      padding: 40px 24px 32px;
      text-align: center;
      display: flex;
      flex-direction: column;
      align-items: center;
      gap: 16px;
      animation: slideUp 0.5s ease both;
    }

    /* Icon Circle */
    .status-icon {
      width: 72px;
      height: 72px;
      border-radius: 50%;
      display: flex;
      align-items: center;
      justify-content: center;
      margin-bottom: 4px;
      position: relative;
    }

    .status-icon.success {
      background: var(--success-bg);
      border: 2px solid var(--success-border);
    }

    .status-icon.failed {
      background: var(--error-bg);
      border: 2px solid var(--error-border);
    }

    .status-icon.pending {
      background: var(--warning-bg);
      border: 2px solid var(--warning-border);
    }

    .status-icon svg {
      width: 36px;
      height: 36px;
    }

    .status-icon.success svg {
      stroke: var(--success);
    }

    .status-icon.failed svg {
      stroke: var(--error);
    }

    .status-icon.pending svg {
      stroke: var(--warning);
    }

    /* Checkmark animation */
    .checkmark-circle {
      stroke-dasharray: 166;
      stroke-dashoffset: 166;
      animation: stroke 0.6s cubic-bezier(0.65, 0, 0.45, 1) 0.2s forwards;
    }

    .checkmark-check {
      stroke-dasharray: 48;
      stroke-dashoffset: 48;
      animation: stroke 0.3s cubic-bezier(0.65, 0, 0.45, 1) 0.6s forwards;
    }

    @keyframes stroke {
      100% { stroke-dashoffset: 0; }
    }

    /* Text */
    .status-title {
      font-size: 22px;
      font-weight: 700;
      color: var(--text-primary);
      line-height: 1.2;
    }

    .status-subtitle {
      font-size: 14px;
      color: var(--text-secondary);
      max-width: 280px;
      line-height: 1.5;
    }

    /* Details */
    .status-details {
      width: 100%;
      background: var(--bg);
      border: 1px solid var(--border);
      border-radius: var(--radius-sm);
      padding: 16px;
      margin-top: 4px;
    }

    .detail-row {
      display: flex;
      justify-content: space-between;
      align-items: center;
      padding: 6px 0;
    }

    .detail-row + .detail-row {
      border-top: 1px solid var(--border);
      margin-top: 6px;
      padding-top: 12px;
    }

    .detail-label {
      font-size: 13px;
      font-weight: 700;
      color: #ffffff;
    }

    .detail-value {
      font-size: 13px;
      font-weight: 700;
      color: #ffffff;
    }

    /* Buttons */
    .cta-button {
      width: 100%;
      padding: 14px;
      font-size: 15px;
      font-weight: 600;
      font-family: inherit;
      border: none;
      border-radius: var(--radius-sm);
      cursor: pointer;
      transition: background-color 0.2s ease, transform 0.1s ease, box-shadow 0.2s ease;
      display: flex;
      align-items: center;
      justify-content: center;
      gap: 8px;
      margin-top: 8px;
    }

    .cta-button:active {
      transform: scale(0.985);
    }

    .cta-button.primary {
      background: var(--primary);
      color: #ffffff;
    }

    .cta-button.primary:hover {
      background: var(--primary-hover);
      box-shadow: 0 4px 12px rgba(139, 92, 246, 0.3);
    }

    .cta-button.success {
      background: var(--success);
      color: #ffffff;
    }

    .cta-button.success:hover {
      background: #16a34a;
      box-shadow: 0 4px 12px rgba(34, 197, 94, 0.3);
    }

    .cta-button.outline {
      background: transparent;
      color: var(--text-secondary);
      border: 1.5px solid var(--border);
    }

    .cta-button.outline:hover {
      background: var(--bg);
      border-color: var(--text-muted);
    }

    .cta-button svg {
      width: 18px;
      height: 18px;
    }
    
    .cta-button:disabled {
      opacity: 0.5;
      cursor: not-allowed;
      pointer-events: none;
    }

    /* State toggle controls (for demo) */
    .demo-controls {
      margin-top: 24px;
      padding: 16px;
      background: var(--card-bg);
      border-radius: var(--radius-sm);
      border: 1px dashed var(--border);
      animation: slideUp 0.5s ease 0.15s both;
    }

    .demo-label {
      font-size: 11px;
      font-weight: 600;
      text-transform: uppercase;
      letter-spacing: 0.5px;
      color: var(--text-muted);
      margin-bottom: 10px;
      display: block;
    }

    .demo-buttons {
      display: flex;
      gap: 8px;
    }

    .demo-btn {
      flex: 1;
      padding: 8px 12px;
      font-size: 12px;
      font-weight: 500;
      font-family: inherit;
      border: 1.5px solid var(--border);
      border-radius: 6px;
      background: var(--card-bg);
      color: var(--text-secondary);
      cursor: pointer;
      transition: all 0.15s ease;
    }

    .demo-btn:hover {
      border-color: var(--primary);
      color: var(--primary);
      background: rgba(139, 92, 246, 0.05);
    }

    .demo-btn.active {
      background: var(--primary);
      border-color: var(--primary);
      color: #ffffff;
    }

    /* Animations */
    @keyframes slideUp {
      from {
        opacity: 0;
        transform: translateY(16px);
      }
      to {
        opacity: 1;
        transform: translateY(0);
      }
    }

    @keyframes fadeIn {
      from { opacity: 0; }
      to { opacity: 1; }
    }

    .fade-in {
      animation: fadeIn 0.3s ease both;
    }

    /* Responsive */
    @media (min-width: 421px) {
      body {
        padding: 40px 24px;
      }
    }
  </style>
</head>
<body>
  <div class="container">
    <!-- Status Card -->
    <div class="status-card" id="statusCard">
      <!-- Icon -->
      <div class="status-icon success" id="statusIcon">
        <!-- Success checkmark (animated) -->
        <svg id="successIcon" class="checkmark-svg" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 52 52">
          <circle class="checkmark-circle" cx="26" cy="26" r="25" fill="none" stroke-width="2" stroke="currentColor"/>
          <path class="checkmark-check" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round" stroke-linejoin="round" d="M14.1 27.2l7.1 7.2 16.7-16.8"/>
        </svg>
        <!-- Failed icon (hidden by default) -->
        <svg id="failedIcon" style="display:none" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
          <circle cx="12" cy="12" r="10"/>
          <line x1="15" y1="9" x2="9" y2="15"/>
          <line x1="9" y1="9" x2="15" y2="15"/>
        </svg>
        <!-- Pending icon (hidden by default) -->
        <svg id="pendingIcon" style="display:none" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
          <circle cx="12" cy="12" r="10"/>
          <polyline points="12 6 12 12 16 14"/>
        </svg>
      </div>

      <!-- Text -->
      <h1 class="status-title" id="statusTitle">Payment Successful</h1>
      <p class="status-subtitle" id="statusSubtitle">Your access has been granted</p>

      <!-- Details -->
      <div class="status-details" id="statusDetails">

<div class="detail-row" style="display:flex;justify-content:space-between;align-items:flex-start;gap:10px;">

  <span class="detail-label" style="font-weight:500;">Reference</span>

  <div style="display:flex;flex-direction:column;align-items:flex-end;max-width:70%;">

    <span 
      class="detail-value" 
      id="refValue"
      style="
        word-break:break-all;
        font-size:13px;
        text-align:right;
        line-height:1.4;
      "
    >
      <?php echo htmlspecialchars($ref); ?>
    </span>

    <button 
      onclick="copyRef()" 
      style="
        margin-top:4px;
        font-size:12px;
        background:none;
        border:none;
        color:#8b5cf6;
        cursor:pointer;
      "
    >
      Copy
    </button>

  </div>
</div>
<script>
function copyRef() {
  const text = document.getElementById('refValue').innerText;

  navigator.clipboard.writeText(text).then(() => {
    alert("Reference copied");
  });
}
</script>

        <div class="detail-row">
          <span class="detail-label">Amount</span>
          <span class="detail-value" id="amountValue">
              ₦<?php echo number_format($amount); ?>
          </span>
        </div>
        <div class="detail-row">
          <span class="detail-label">Status</span>
          <span class="detail-value" id="statusBadge" style="color: var(--success);">Confirmed</span>
        </div>
      </div>

      <!-- CTA Buttons -->
      <div id="successActions" style="width:100%; display:flex; flex-direction:column; gap:10px;">
          
        <?php
        $btnText = $status === 'success' ? "Submit Proof & Activate" : "Waiting for Payment...";
        ?>
        
        <button class="cta-button primary"
          <?php if ($status !== 'success' || empty($link)): ?>disabled<?php endif; ?>
          onclick="window.open('<?php echo htmlspecialchars($link, ENT_QUOTES); ?>','_blank')">
        
          <?php echo $btnText; ?>
        </button>  
        
        <button class="cta-button outline" onclick="window.location.href='pay'">
          Make Another Payment
        </button>
      </div>

      <div id="failedActions" style="width:100%; display:none; flex-direction:column; gap:10px;">
        <button class="cta-button primary" onclick="window.location.href='pay.html'">
          <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" xmlns="http://www.w3.org/2000/svg">
            <polyline points="23 4 23 10 17 10"/>
            <path d="M20.49 15a9 9 0 1 1-2.12-9.36L23 10"/>
          </svg>
          Retry Payment
        </button>
      </div>

      <div id="pendingActions" style="width:100%; display:none; flex-direction:column; gap:10px;">
        <button class="cta-button outline" onclick="location.reload()">
          Check Status Again
        </button>
      </div>
    </div>

    <!-- Demo Controls -->
  </div>

  <script>
    const realStatus = "<?php echo $status; ?>";
    
    function setStatus(status) {
      const statusIcon = document.getElementById('statusIcon');
      const successIcon = document.getElementById('successIcon');
      const failedIcon = document.getElementById('failedIcon');
      const pendingIcon = document.getElementById('pendingIcon');
      const statusTitle = document.getElementById('statusTitle');
      const statusSubtitle = document.getElementById('statusSubtitle');
      const statusBadge = document.getElementById('statusBadge');
      const successActions = document.getElementById('successActions');
      const failedActions = document.getElementById('failedActions');
      const pendingActions = document.getElementById('pendingActions');
    
      successIcon.style.display = 'none';
      failedIcon.style.display = 'none';
      pendingIcon.style.display = 'none';
    
      successActions.style.display = 'none';
      failedActions.style.display = 'none';
      pendingActions.style.display = 'none';
    
      statusIcon.className = 'status-icon';
    
      if (status === 'success') {
        statusIcon.classList.add('success');
        successIcon.style.display = 'block';
    
        statusTitle.textContent = 'Payment Successful';
        statusSubtitle.textContent = 'Payment successful. To complete your activation, click the “Submit Proof & Activate” button below.';
        statusBadge.textContent = 'Confirmed';
        statusBadge.style.color = 'var(--success)';
    
        successActions.style.display = 'flex';
    
      } else if (status === 'failed') {
        statusIcon.classList.add('failed');
        failedIcon.style.display = 'block';
    
        statusTitle.textContent = 'Payment Failed';
        statusSubtitle.textContent = 'Transaction failed. Try again.';
        statusBadge.textContent = 'Failed';
        statusBadge.style.color = 'var(--error)';
    
        failedActions.style.display = 'flex';
    
      } else {
        statusIcon.classList.add('pending');
        pendingIcon.style.display = 'block';
    
        statusTitle.textContent = 'Payment Pending';
        statusSubtitle.textContent = 'We are verifying your payment...';
        statusBadge.textContent = 'Pending';
        statusBadge.style.color = 'var(--warning)';
    
        pendingActions.style.display = 'flex';
      }
    }
    
    setStatus(realStatus);
  </script>
  
  
<script>
let delay = 200000;

function reloadWithBackoff() {
  if ("<?php echo $status; ?>" !== "pending") return;

  setTimeout(() => {
    location.reload();
    delay += 5000; // increase delay each time
  }, delay);
}

reloadWithBackoff();
</script>


</body>
</html>
