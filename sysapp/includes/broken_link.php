<?php

/**
 * Shared broken / invalid payment-link page.
 */
function renderBrokenLinkPage(?string $brand = null): void
{
    $brand = $brand ?: 'Payfa';
    http_response_code(400);
    ?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1.0" />
  <title><?php echo htmlspecialchars($brand); ?> — Broken link</title>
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
        <div class="eyebrow">Link unavailable</div>
      </header>
      <div class="status-panel">
        <div class="status-icon failed">
          <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><path d="m15 9-6 6M9 9l6 6"/></svg>
        </div>
        <h1 class="status-title">Broken payment link</h1>
        <p class="status-subtitle">
          This link is missing, expired, or invalid. Go back to the page where you got it, then retry or contact support from there.
        </p>
        <div class="stack">
          <button class="btn btn-primary" type="button" onclick="if (history.length > 1) { history.back(); } else { window.close(); }">
            Go back &amp; retry
          </button>
          <p class="secure-note">Contact support from the page that shared this payment link.</p>
        </div>
      </div>
    </section>
  </main>
</body>
</html>
    <?php
    exit;
}
