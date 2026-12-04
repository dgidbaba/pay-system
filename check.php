<?php
require_once __DIR__ . '/includes/bootstrap.php';
require_once __DIR__ . '/includes/broken_link.php';
require_once __DIR__ . '/includes/transaction_ref.php';

$brandEarly = getBrandName($pdo);
$tx = resolveRequestTransactionRef();
if (!$tx) {
    renderBrokenLinkPage($brandEarly);
}

$data = findTransactionByRef($pdo, $tx);
if (!$data) {
    renderBrokenLinkPage($brandEarly);
}

// Canonical id from DB (in case lookup matched gateway_reference)
$tx = $data['transaction_id'];

$status = $data['status'];
$link = $data['link'] ?? '';
$amount = $data['amount'];
$ref = $data['transaction_id'];
$gatewayName = $data['gateway'] ?: getActiveGatewayName($pdo);

if ($status === 'pending') {
    $gateway = GatewayManager::make($pdo, $gatewayName);
    $verify = $gateway->verify($ref);

    if (!empty($verify['ok'])) {
        if ($verify['status'] === 'success') {
            $gatewayRef = $verify['gateway_reference'] ?? $ref;
            $upd = $pdo->prepare(
                "UPDATE transactions
                 SET status = 'success', payment_reference = ?, gateway_reference = COALESCE(gateway_reference, ?)
                 WHERE transaction_id = ?"
            );
            $upd->execute([$gatewayRef, $gatewayRef, $ref]);
            $status = 'success';
        } elseif ($verify['status'] === 'failed') {
            $upd = $pdo->prepare("UPDATE transactions SET status = 'failed' WHERE transaction_id = ?");
            $upd->execute([$ref]);
            $status = 'failed';
        }
    }
}

$brand = $brandEarly;
$notice = getPageContent($pdo, 'check_notice');

$statusClass = $status === 'success' ? 'success' : ($status === 'failed' ? 'failed' : 'pending');
$titleMap = [
    'success' => 'Payment successful',
    'failed' => 'Payment failed',
    'pending' => 'Payment pending',
];
$subtitleMap = [
    'success' => 'Payment confirmed. Submit proof to finish activation.',
    'failed' => 'This transaction did not complete. You can try again.',
    'pending' => 'We are verifying your payment. This can take a moment.',
];
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1.0" />
  <title><?php echo htmlspecialchars($brand); ?> — Status</title>
  <link rel="preconnect" href="https://fonts.googleapis.com" />
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin />
  <link href="https://fonts.googleapis.com/css2?family=Bricolage+Grotesque:opsz,wght@12..96,600;12..96,700&family=Figtree:wght@400;500;600;700&display=swap" rel="stylesheet" />
  <link rel="stylesheet" href="/assets/pay.css" />
</head>
<body>
  <main class="shell">
    <section class="pay-plane">
      <header class="brand-bar">
        <div class="brand"><?php echo htmlspecialchars($brand); ?><span>.</span></div>
        <div class="eyebrow">Payment status</div>
      </header>

      <div class="status-panel">
        <div class="status-icon <?php echo htmlspecialchars($statusClass); ?>" id="statusIcon">
          <?php if ($status === 'success'): ?>
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"><path d="M20 6 9 17l-5-5"/></svg>
          <?php elseif ($status === 'failed'): ?>
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><path d="m15 9-6 6M9 9l6 6"/></svg>
          <?php else: ?>
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><path d="M12 6v6l4 2"/></svg>
          <?php endif; ?>
        </div>

        <h1 class="status-title" id="statusTitle"><?php echo htmlspecialchars($titleMap[$status] ?? 'Payment status'); ?></h1>
        <p class="status-subtitle" id="statusSubtitle"><?php echo htmlspecialchars($subtitleMap[$status] ?? ''); ?></p>

        <?php if ($notice !== ''): ?>
          <div class="notice" style="text-align:left;margin:0 0 18px;"><?php echo nl2br(htmlspecialchars($notice)); ?></div>
        <?php endif; ?>

        <div class="details">
          <div class="detail-row">
            <span class="detail-label">Reference</span>
            <div>
              <div class="detail-value" id="refValue"><?php echo htmlspecialchars($ref); ?></div>
              <button class="copy-btn" type="button" onclick="copyRef()">Copy</button>
            </div>
          </div>
          <div class="detail-row">
            <span class="detail-label">Amount</span>
            <span class="detail-value">₦<?php echo number_format((int) $amount); ?></span>
          </div>
          <div class="detail-row">
            <span class="detail-label">Status</span>
            <span class="detail-value" id="statusBadge"><?php echo htmlspecialchars(ucfirst($status)); ?></span>
          </div>
          <div class="detail-row">
            <span class="detail-label">Gateway</span>
            <span class="detail-value"><?php echo htmlspecialchars(ucfirst((string) $gatewayName)); ?></span>
          </div>
        </div>

        <div class="stack" id="successActions" style="<?php echo $status === 'failed' ? 'display:none' : ''; ?>">
          <button
            class="btn btn-primary"
            <?php if ($status !== 'success' || empty($link)): ?>disabled<?php endif; ?>
            onclick="window.open('<?php echo htmlspecialchars($link, ENT_QUOTES); ?>','_blank')"
          >
            <?php echo $status === 'success' ? 'Submit Proof & Activate' : 'Waiting for Payment...'; ?>
          </button>
          <?php if ($status === 'pending'): ?>
            <button class="btn btn-ghost" type="button" onclick="location.reload()">I've paid — check status now</button>
          <?php endif; ?>
        </div>

        <div class="stack" id="failedActions" style="<?php echo $status === 'failed' ? '' : 'display:none'; ?>">
          <button class="btn btn-primary" type="button" onclick="history.back()">Retry payment</button>
        </div>
      </div>
    </section>
  </main>

  <script>
    function copyRef() {
      const text = document.getElementById('refValue').innerText;
      navigator.clipboard.writeText(text).then(() => alert('Reference copied'));
    }

    <?php if ($status === 'pending'): ?>
    setTimeout(() => location.reload(), 12000);
    <?php endif; ?>
  </script>
</body>
</html>
