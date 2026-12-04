<?php
/**
 * Account-details checkout page.
 * Used when a gateway returns bank/account transfer instructions
 * instead of (or before) a hosted payment URL.
 */
require_once __DIR__ . '/includes/bootstrap.php';
require_once __DIR__ . '/includes/broken_link.php';
require_once __DIR__ . '/includes/transaction_ref.php';

$brand = getBrandName($pdo);
$tx = resolveRequestTransactionRef();

if (!$tx) {
    renderBrokenLinkPage($brand);
}

$data = findTransactionByRef($pdo, $tx);
if (!$data) {
    renderBrokenLinkPage($brand);
}
$tx = $data['transaction_id'];

$details = [];
$payloadRaw = $data['payment_payload'] ?? null;
if ($payloadRaw) {
    $decoded = json_decode($payloadRaw, true);
    if (is_array($decoded)) {
        $details = $decoded['details'] ?? $decoded;
    }
}

if (!is_array($details)) {
    $details = [];
}

$amount = (int) ($data['amount'] ?? 0);
$status = $data['status'] ?? 'pending';
$project = $data['project_name'] ?? '';
$notice = getPageContent($pdo, 'pay_notice');

$labels = [
    'bank_name' => 'Bank',
    'bank' => 'Bank',
    'account_number' => 'Account number',
    'account_name' => 'Account name',
    'amount' => 'Amount',
    'reference' => 'Reference',
    'narration' => 'Narration',
    'expiry' => 'Expires',
    'instructions' => 'Instructions',
];
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1.0" />
  <title><?php echo htmlspecialchars($brand); ?> — Transfer details</title>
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
        <div class="eyebrow">Bank transfer</div>
        <?php if ($project !== ''): ?>
          <div class="project-chip"><?php echo htmlspecialchars($project); ?></div>
        <?php endif; ?>
      </header>

      <div class="amount-block">
        <div class="amount-label">Amount to pay</div>
        <div class="amount-value"><small>₦</small><?php echo number_format($amount); ?></div>
      </div>

      <p class="support">Transfer exactly this amount using the account details below, then continue to confirm.</p>

      <?php if ($notice !== ''): ?>
        <div class="notice"><?php echo nl2br(htmlspecialchars($notice)); ?></div>
      <?php endif; ?>

      <div class="status-panel" style="padding-top:12px">
        <?php if (!$details): ?>
          <p class="status-subtitle">Account details are not available yet. Check status or contact support from the page that shared this link.</p>
        <?php else: ?>
          <div class="details">
            <?php foreach ($details as $key => $value): ?>
              <?php
              if (is_array($value)) {
                  $value = json_encode($value);
              }
              $label = $labels[$key] ?? ucwords(str_replace('_', ' ', (string) $key));
              ?>
              <div class="detail-row">
                <span class="detail-label"><?php echo htmlspecialchars($label); ?></span>
                <div>
                  <div class="detail-value"><?php echo htmlspecialchars((string) $value); ?></div>
                  <?php if (in_array($key, ['account_number', 'reference'], true)): ?>
                    <button class="copy-btn" type="button" onclick="navigator.clipboard.writeText(<?php echo htmlspecialchars(json_encode((string) $value), ENT_QUOTES); ?>).then(()=>alert('Copied'))">Copy</button>
                  <?php endif; ?>
                </div>
              </div>
            <?php endforeach; ?>
            <div class="detail-row">
              <span class="detail-label">Status</span>
              <span class="detail-value"><?php echo htmlspecialchars(ucfirst((string) $status)); ?></span>
            </div>
          </div>
        <?php endif; ?>

        <div class="stack">
          <button class="btn btn-primary" type="button" onclick="location.href='check/<?php echo rawurlencode($tx); ?>'">
            I've paid — check status
          </button>
          <button class="btn btn-ghost" type="button" onclick="location.reload()">Refresh details</button>
        </div>
      </div>
    </section>
  </main>
</body>
</html>
