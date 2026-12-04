<?php

require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/helpers.php';

$page = $_GET['page'] ?? 'overview';
$flash = null;
$error = null;

if ($page === 'logout') {
    logoutAdmin();
    header('Location: /admin/?page=login');
    exit;
}

if ($page === 'login') {
    if (!empty($_SESSION['admin_ok'])) {
        header('Location: /admin/');
        exit;
    }

    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $password = (string) ($_POST['password'] ?? '');
        if (attemptLogin($pdo, $password)) {
            header('Location: /admin/');
            exit;
        }
        $error = 'Invalid password';
    }

    $brand = getBrandName($pdo);
    ?>
    <!DOCTYPE html>
    <html lang="en">
    <head>
      <meta charset="UTF-8" />
      <meta name="viewport" content="width=device-width, initial-scale=1.0" />
      <title><?php echo h($brand); ?> Admin</title>
      <link rel="preconnect" href="https://fonts.googleapis.com" />
      <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin />
      <link href="https://fonts.googleapis.com/css2?family=Bricolage+Grotesque:opsz,wght@12..96,600;12..96,700&family=Figtree:wght@400;500;600;700&display=swap" rel="stylesheet" />
      <link rel="stylesheet" href="/assets/admin.css?v=2" />
    </head>
    <body>
      <div class="login-wrap">
        <form class="login-card" method="POST">
          <div class="brand"><?php echo h($brand); ?><span>.</span></div>
          <p class="muted">Sales dashboard login</p>
          <p class="muted" style="margin-top:8px;font-size:0.8rem">Built by ByteBloom Tech LTD</p>
          <?php if ($error): ?><div class="alert err"><?php echo h($error); ?></div><?php endif; ?>
          <label for="password">Password</label>
          <input type="password" id="password" name="password" required autofocus />
          <div style="margin-top:16px">
            <button type="submit" style="width:100%">Sign in</button>
          </div>
        </form>
      </div>
    </body>
    </html>
    <?php
    exit;
}

requireAdmin();

$config = appConfig();
$brand = getBrandName($pdo);
$baseUrl = getBaseUrl($pdo);

// Handle exports before HTML
if ($page === 'sales' && isset($_GET['export']) && $_GET['export'] === 'csv') {
    $q = trim($_GET['q'] ?? '');
    $status = trim($_GET['status'] ?? '');
    $sql = 'SELECT * FROM transactions WHERE 1=1';
    $params = [];
    if ($q !== '') {
        $sql .= ' AND (name LIKE ? OR phone LIKE ? OR project_name LIKE ? OR transaction_id LIKE ?)';
        $like = '%' . $q . '%';
        $params = array_merge($params, [$like, $like, $like, $like]);
    }
    if ($status !== '' && in_array($status, ['success', 'pending', 'failed'], true)) {
        $sql .= ' AND status = ?';
        $params[] = $status;
    }
    $sql .= ' ORDER BY COALESCE(created_at, transaction_id) DESC LIMIT 5000';
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);

    header('Content-Type: text/csv');
    header('Content-Disposition: attachment; filename="sales-export.csv"');
    $out = fopen('php://output', 'w');
    fputcsv($out, ['transaction_id', 'project', 'name', 'phone', 'amount', 'status', 'gateway', 'link', 'created_at']);
    while ($row = $stmt->fetch()) {
        fputcsv($out, [
            $row['transaction_id'] ?? '',
            $row['project_name'] ?? '',
            $row['name'] ?? '',
            $row['phone'] ?? '',
            $row['amount'] ?? '',
            $row['status'] ?? '',
            $row['gateway'] ?? '',
            $row['link'] ?? '',
            $row['created_at'] ?? '',
        ]);
    }
    fclose($out);
    exit;
}

// Mutations
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    if ($action === 'generate_link') {
        $project = trim($_POST['project'] ?? '');
        $amount = intval($_POST['amount'] ?? 0);
        $telegram = trim($_POST['telegram'] ?? '');
        if ($project && $amount && $telegram) {
            $token = encryptPaymentData([
                'project' => $project,
                'amount' => $amount,
                'telegram' => $telegram,
            ], $config['link_secret']);
            $_SESSION['generated_link'] = $baseUrl . '/pay?data=' . urlencode($token);
            $flash = 'Payment link generated';
        } else {
            $error = 'Project, amount, and contact link are required';
        }
        $page = 'linker';
    }

    if ($action === 'save_content') {
        // Empty strings are intentional — fields are nullable / optional
        setSetting($pdo, 'pay_notice', trim($_POST['pay_notice'] ?? ''));
        setSetting($pdo, 'pay_instructions', trim($_POST['pay_instructions'] ?? ''));
        setSetting($pdo, 'check_notice', trim($_POST['check_notice'] ?? ''));
        $flash = 'Payment page content saved';
        $page = 'content';
    }

    if ($action === 'save_gateway') {
        $active = strtolower(trim($_POST['active_gateway'] ?? 'squad'));
        if (!isset(GatewayManager::available()[$active])) {
            $active = 'squad';
        }
        setSetting($pdo, 'active_gateway', $active);

        setSetting($pdo, 'squad_secret_key', trim($_POST['squad_secret_key'] ?? ''));
        setSetting($pdo, 'squad_base_url', trim($_POST['squad_base_url'] ?? ''));

        setSetting($pdo, 'fincra_api_key', trim($_POST['fincra_api_key'] ?? ''));
        setSetting($pdo, 'fincra_public_key', trim($_POST['fincra_public_key'] ?? ''));
        setSetting($pdo, 'fincra_business_id', trim($_POST['fincra_business_id'] ?? ''));
        setSetting($pdo, 'fincra_webhook_secret', trim($_POST['fincra_webhook_secret'] ?? ''));
        setSetting($pdo, 'fincra_base_url', trim($_POST['fincra_base_url'] ?? ''));

        $methods = trim($_POST['fincra_payment_methods'] ?? 'bank_transfer');
        $parts = array_values(array_filter(array_map('trim', explode(',', $methods))));
        setSetting($pdo, 'fincra_payment_methods', json_encode($parts ?: ['bank_transfer']));

        $flash = 'Gateway settings saved. Active: ' . ucfirst($active);
        $page = 'gateways';
    }

    if ($action === 'save_settings') {
        setSetting($pdo, 'brand_name', trim($_POST['brand_name'] ?? 'Payfa'));
        setSetting($pdo, 'base_url', rtrim(trim($_POST['base_url'] ?? ''), '/'));
        setSetting($pdo, 'admin_email', trim($_POST['admin_email'] ?? ''));
        $openMode = strtolower(trim($_POST['checkout_open_mode'] ?? 'preload_tab'));
        if (!in_array($openMode, ['preload_tab', 'same_page', 'new_tab_after'], true)) {
            $openMode = 'preload_tab';
        }
        setSetting($pdo, 'checkout_open_mode', $openMode);
        $newPass = trim($_POST['admin_password'] ?? '');
        if ($newPass !== '') {
            setSetting($pdo, 'admin_password', $newPass);
        }
        $flash = 'Settings saved';
        $page = 'settings';
        $brand = getBrandName($pdo);
        $baseUrl = getBaseUrl($pdo);
    }

    if ($action === 'run_migration') {
        $_SESSION['migration_result'] = runSafeMigration($pdo);
        header('Location: /admin/?page=settings');
        exit;
    }
}

$migrationResult = null;
if (!empty($_SESSION['migration_result']) && is_array($_SESSION['migration_result'])) {
    $migrationResult = $_SESSION['migration_result'];
    unset($_SESSION['migration_result']);
    if (!empty($migrationResult['ok'])) {
        $flash = $migrationResult['summary'];
    } else {
        $error = $migrationResult['summary'];
    }
    $page = 'settings';
}
$schemaInspect = migratorInspectSchema($pdo);

$nav = [
    'overview' => 'Overview',
    'sales' => 'Sales',
    'projects' => 'Projects',
    'linker' => 'Link generator',
    'content' => 'Page content',
    'gateways' => 'Gateways',
    'callbacks' => 'Callbacks',
    'settings' => 'Settings',
];

$techBrand = appConfig()['tech_brand'] ?? 'ByteBloom Tech LTD';
$techIg = appConfig()['tech_instagram'] ?? 'https://instagram.com/bytebloomtechltd';

if (!isset($nav[$page])) {
    $page = 'overview';
}

$metrics = fetchMetrics($pdo);
$projects = ($page === 'overview' || $page === 'projects') ? fetchProjectStats($pdo) : [];
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1.0" />
  <title><?php echo h($brand); ?> Admin — <?php echo h($nav[$page]); ?></title>
  <link rel="preconnect" href="https://fonts.googleapis.com" />
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin />
  <link href="https://fonts.googleapis.com/css2?family=Bricolage+Grotesque:opsz,wght@12..96,600;12..96,700&family=Figtree:wght@400;500;600;700&display=swap" rel="stylesheet" />
  <link rel="stylesheet" href="/assets/admin.css?v=2" />
</head>
<body>
  <div class="layout" id="adminLayout">
    <button class="sidebar-backdrop" id="sidebarBackdrop" type="button" aria-label="Close menu" hidden></button>

    <aside class="sidebar" id="adminSidebar" aria-label="Admin menu">
      <div class="sidebar-top">
        <div>
          <div class="brand"><?php echo h($brand); ?><span>.</span></div>
          <p class="muted" style="color:#9fb7ad;margin:0">Sales & payments</p>
        </div>
        <button class="sidebar-close" id="sidebarClose" type="button" aria-label="Close menu">
          <span></span><span></span>
        </button>
      </div>
      <nav>
        <?php foreach ($nav as $key => $label): ?>
          <a class="<?php echo $page === $key ? 'active' : ''; ?>" href="?page=<?php echo h($key); ?>"><?php echo h($label); ?></a>
        <?php endforeach; ?>
        <a href="?page=logout">Logout</a>
      </nav>
      <div class="sidebar-branding">
        <div class="sidebar-branding-label">Built by</div>
        <strong><?php echo h($techBrand); ?></strong>
        <a href="<?php echo h($techIg); ?>" target="_blank" rel="noopener">@bytebloomtechltd</a>
      </div>
    </aside>

    <main class="content">
      <div class="mobile-bar">
        <button class="menu-toggle" id="menuToggle" type="button" aria-label="Open menu" aria-controls="adminSidebar" aria-expanded="false">
          <span></span><span></span><span></span>
        </button>
        <div class="mobile-bar-title"><?php echo h($nav[$page]); ?></div>
      </div>

      <div class="topbar">
        <div>
          <h1><?php echo h($nav[$page]); ?></h1>
          <p class="muted" style="margin:4px 0 0">Active gateway: <strong><?php echo h(ucfirst(getActiveGatewayName($pdo))); ?></strong></p>
        </div>
      </div>

      <?php if ($flash): ?><div class="alert ok"><?php echo h($flash); ?></div><?php endif; ?>
      <?php if ($error): ?><div class="alert err"><?php echo h($error); ?></div><?php endif; ?>

      <?php if ($page === 'overview'): ?>
        <div class="grid metrics">
          <div class="panel metric">
            <div class="label">Revenue (all)</div>
            <div class="value"><?php echo h(moneyNaira($metrics['revenue_all'])); ?></div>
          </div>
          <div class="panel metric">
            <div class="label">Today</div>
            <div class="value"><?php echo h(moneyNaira($metrics['revenue_today'])); ?></div>
          </div>
          <div class="panel metric">
            <div class="label">Successful</div>
            <div class="value"><?php echo h($metrics['success_all']); ?></div>
          </div>
          <div class="panel metric">
            <div class="label">Conversion</div>
            <div class="value"><?php echo h($metrics['conversion']); ?>%</div>
          </div>
        </div>

        <div class="grid two-col" style="margin-top:16px">
          <div class="panel">
            <h2>Pipeline</h2>
            <div class="grid metrics" style="grid-template-columns:repeat(3,1fr)">
              <div>
                <div class="label">Pending</div>
                <div class="value" style="font-size:1.35rem"><?php echo h($metrics['pending_all']); ?></div>
              </div>
              <div>
                <div class="label">Failed</div>
                <div class="value" style="font-size:1.35rem"><?php echo h($metrics['failed_all']); ?></div>
              </div>
              <div>
                <div class="label">Total txs</div>
                <div class="value" style="font-size:1.35rem"><?php echo h($metrics['total_all']); ?></div>
              </div>
            </div>
          </div>
          <div class="panel">
            <h2>Top projects</h2>
            <?php if (!$projects): ?>
              <p class="muted">No transactions yet.</p>
            <?php else: ?>
              <div class="table-wrap">
                <table>
                  <thead><tr><th>Project</th><th>Success</th><th>Revenue</th></tr></thead>
                  <tbody>
                  <?php foreach (array_slice($projects, 0, 6) as $p): ?>
                    <tr>
                      <td><?php echo h($p['project_name']); ?></td>
                      <td><?php echo h($p['success_count']); ?>/<?php echo h($p['total_count']); ?></td>
                      <td><?php echo h(moneyNaira($p['revenue'])); ?></td>
                    </tr>
                  <?php endforeach; ?>
                  </tbody>
                </table>
              </div>
            <?php endif; ?>
          </div>
        </div>
      <?php endif; ?>

      <?php if ($page === 'sales'): ?>
        <?php
        $q = trim($_GET['q'] ?? '');
        $status = trim($_GET['status'] ?? '');
        $sql = 'SELECT * FROM transactions WHERE 1=1';
        $params = [];
        if ($q !== '') {
            $sql .= ' AND (name LIKE ? OR phone LIKE ? OR project_name LIKE ? OR transaction_id LIKE ?)';
            $like = '%' . $q . '%';
            $params = array_merge($params, [$like, $like, $like, $like]);
        }
        if ($status !== '' && in_array($status, ['success', 'pending', 'failed'], true)) {
            $sql .= ' AND status = ?';
            $params[] = $status;
        }
        $sql .= ' ORDER BY COALESCE(created_at, transaction_id) DESC LIMIT 200';
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        $rows = $stmt->fetchAll();
        ?>
        <div class="panel">
          <form class="filters" method="GET">
            <input type="hidden" name="page" value="sales" />
            <input type="search" name="q" placeholder="Search name, phone, project, ref" value="<?php echo h($q); ?>" />
            <select name="status">
              <option value="">All statuses</option>
              <?php foreach (['success', 'pending', 'failed'] as $s): ?>
                <option value="<?php echo $s; ?>" <?php echo $status === $s ? 'selected' : ''; ?>><?php echo ucfirst($s); ?></option>
              <?php endforeach; ?>
            </select>
            <button type="submit">Filter</button>
            <a class="btn btn-ghost" href="?page=sales&export=csv&q=<?php echo urlencode($q); ?>&status=<?php echo urlencode($status); ?>">Export CSV</a>
          </form>
          <div class="table-wrap">
            <table>
              <thead>
                <tr>
                  <th>Date</th>
                  <th>Project</th>
                  <th>Customer</th>
                  <th>Amount</th>
                  <th>Status</th>
                  <th>Gateway</th>
                  <th>Ref</th>
                </tr>
              </thead>
              <tbody>
              <?php if (!$rows): ?>
                <tr><td colspan="7" class="muted">No sales found.</td></tr>
              <?php endif; ?>
              <?php foreach ($rows as $row): ?>
                <tr>
                  <td><?php echo h($row['created_at'] ?? '—'); ?></td>
                  <td><?php echo h($row['project_name'] ?? ''); ?></td>
                  <td>
                    <div><?php echo h($row['name'] ?? ''); ?></div>
                    <div class="muted"><?php echo h($row['phone'] ?? ''); ?></div>
                  </td>
                  <td><?php echo h(moneyNaira($row['amount'] ?? 0)); ?></td>
                  <td><?php echo statusBadge($row['status'] ?? 'pending'); ?></td>
                  <td><?php echo h(ucfirst((string) ($row['gateway'] ?? '—'))); ?></td>
                  <td title="<?php echo h($row['transaction_id'] ?? ''); ?>"><?php echo h(substr((string) ($row['transaction_id'] ?? ''), 0, 10)); ?>…</td>
                </tr>
              <?php endforeach; ?>
              </tbody>
            </table>
          </div>
        </div>
      <?php endif; ?>

      <?php if ($page === 'projects'): ?>
        <div class="panel">
          <div class="table-wrap">
            <table>
              <thead>
                <tr><th>Project</th><th>Transactions</th><th>Successful</th><th>Revenue</th><th>Success rate</th></tr>
              </thead>
              <tbody>
              <?php if (!$projects): ?>
                <tr><td colspan="5" class="muted">No projects yet.</td></tr>
              <?php endif; ?>
              <?php foreach ($projects as $p): ?>
                <?php $rate = ((int)$p['total_count'] > 0) ? round(((int)$p['success_count'] / (int)$p['total_count']) * 100, 1) : 0; ?>
                <tr>
                  <td><?php echo h($p['project_name']); ?></td>
                  <td><?php echo h($p['total_count']); ?></td>
                  <td><?php echo h($p['success_count']); ?></td>
                  <td><?php echo h(moneyNaira($p['revenue'])); ?></td>
                  <td><?php echo h($rate); ?>%</td>
                </tr>
              <?php endforeach; ?>
              </tbody>
            </table>
          </div>
        </div>
      <?php endif; ?>

      <?php if ($page === 'linker'): ?>
        <div class="panel">
          <h2>Generate payment link</h2>
          <p class="muted">Same encrypted link flow as the old app-linker.</p>
          <form method="POST" class="stack-form">
            <input type="hidden" name="action" value="generate_link" />
            <label>Project name</label>
            <input name="project" required placeholder="Project Name" />
            <label>Amount (NGN)</label>
            <input name="amount" type="number" min="1" required placeholder="Amount" />
            <label>Contact / Telegram link</label>
            <input name="telegram" required placeholder="https://t.me/..." />
            <div style="margin-top:12px"><button type="submit">Generate link</button></div>
          </form>
          <?php if (!empty($_SESSION['generated_link'])): ?>
            <div class="output" id="linkBox"><?php echo h($_SESSION['generated_link']); ?></div>
            <button class="btn btn-ghost" type="button" style="margin-top:10px" onclick="navigator.clipboard.writeText(document.getElementById('linkBox').innerText)">Copy link</button>
          <?php endif; ?>
        </div>
      <?php endif; ?>

      <?php if ($page === 'content'): ?>
        <div class="panel">
          <h2>Notices & instructions</h2>
          <p class="muted">Optional. Leave any field blank to hide it on the public pages.</p>
          <form method="POST" class="stack-form">
            <input type="hidden" name="action" value="save_content" />
            <label>Pay page notice <span class="muted">(optional)</span></label>
            <textarea name="pay_notice" placeholder="Leave blank to hide"><?php echo h(getPageContent($pdo, 'pay_notice')); ?></textarea>
            <label>Pay page instructions <span class="muted">(optional)</span></label>
            <textarea name="pay_instructions" placeholder="Leave blank to hide"><?php echo h(getPageContent($pdo, 'pay_instructions')); ?></textarea>
            <label>Status page notice <span class="muted">(optional)</span></label>
            <textarea name="check_notice" placeholder="Leave blank to hide"><?php echo h(getPageContent($pdo, 'check_notice')); ?></textarea>
            <div style="margin-top:12px"><button type="submit">Save content</button></div>
          </form>
        </div>
      <?php endif; ?>

      <?php if ($page === 'callbacks'): ?>
        <?php $callbackRows = GatewayManager::allCallbackEndpoints($pdo); ?>
        <div class="panel">
          <h2>Gateway callbacks</h2>
          <p class="muted">
            Every gateway has a dedicated callback URL. Configure these in each provider dashboard.
            Shared <code>/callback</code> still auto-detects when the gateway is not in the path.
          </p>
          <div class="table-wrap">
            <table>
              <thead>
                <tr>
                  <th>Gateway</th>
                  <th>Label</th>
                  <th>Method</th>
                  <th>URL</th>
                  <th>Notes</th>
                </tr>
              </thead>
              <tbody>
              <?php foreach ($callbackRows as $row): ?>
                <tr>
                  <td><?php echo h($row['gateway_label']); ?></td>
                  <td><?php echo h($row['label']); ?></td>
                  <td><?php echo h($row['method']); ?></td>
                  <td>
                    <div class="output" style="margin:0;padding:8px 10px" id="cb-<?php echo h(md5($row['url'] . $row['label'])); ?>"><?php echo h($row['url']); ?></div>
                    <button class="btn btn-ghost" type="button" style="margin-top:6px;padding:8px 10px"
                      onclick="navigator.clipboard.writeText(document.getElementById('cb-<?php echo h(md5($row['url'] . $row['label'])); ?>').innerText)">Copy</button>
                  </td>
                  <td class="muted"><?php echo h($row['notes'] ?? ''); ?></td>
                </tr>
              <?php endforeach; ?>
              </tbody>
            </table>
          </div>
        </div>
      <?php endif; ?>

      <?php if ($page === 'gateways'): ?>
        <?php
        $active = getActiveGatewayName($pdo);
        $squad = getGatewayRuntimeConfig($pdo, 'squad');
        $fincra = getGatewayRuntimeConfig($pdo, 'fincra');
        $fincraMethods = is_array($fincra['payment_methods'] ?? null)
            ? implode(',', $fincra['payment_methods'])
            : 'bank_transfer';
        ?>
        <div class="panel">
          <h2>Gateway control</h2>
          <p class="muted">Only one gateway can be active. Switching does not change already-created transactions.</p>
          <form method="POST" class="stack-form" style="max-width:720px">
            <input type="hidden" name="action" value="save_gateway" />
            <label>Active gateway</label>
            <select name="active_gateway">
              <?php foreach (GatewayManager::available() as $key => $label): ?>
                <option value="<?php echo h($key); ?>" <?php echo $active === $key ? 'selected' : ''; ?>><?php echo h($label); ?></option>
              <?php endforeach; ?>
            </select>

            <h2 style="margin-top:22px">Squad</h2>
            <label>Secret key</label>
            <input name="squad_secret_key" value="<?php echo h($squad['secret_key'] ?? ''); ?>" />
            <label>Base URL</label>
            <input name="squad_base_url" value="<?php echo h($squad['base_url'] ?? ''); ?>" />

            <h2 style="margin-top:22px">Fincra</h2>
            <label>API key</label>
            <input name="fincra_api_key" value="<?php echo h($fincra['api_key'] ?? ''); ?>" placeholder="Set before activating Fincra" />
            <label>Public key</label>
            <input name="fincra_public_key" value="<?php echo h($fincra['public_key'] ?? ''); ?>" />
            <label>Business ID</label>
            <input name="fincra_business_id" value="<?php echo h($fincra['business_id'] ?? ''); ?>" />
            <label>Webhook secret</label>
            <input name="fincra_webhook_secret" value="<?php echo h($fincra['webhook_secret'] ?? ''); ?>" />
            <label>Base URL</label>
            <input name="fincra_base_url" value="<?php echo h($fincra['base_url'] ?? 'https://api.fincra.com'); ?>" />
            <label>Payment methods (comma-separated)</label>
            <input name="fincra_payment_methods" value="<?php echo h($fincraMethods); ?>" placeholder="bank_transfer" />

            <div style="margin-top:12px"><button type="submit">Save gateway settings</button></div>
          </form>
        </div>
      <?php endif; ?>

      <?php if ($page === 'settings'): ?>
        <div class="panel" style="margin-bottom:16px">
          <h2>Database migration</h2>
          <p class="muted">
            Safe and additive only: creates missing tables/columns and seeds missing settings.
            Existing tables, columns, rows, and setting values are never dropped or overwritten.
          </p>

          <div class="alert <?php echo !empty($schemaInspect['ready']) ? 'ok' : 'err'; ?>">
            <?php if (!empty($schemaInspect['ready'])): ?>
              Schema ready — required tables and columns are present.
            <?php else: ?>
              Schema incomplete — run migration to add anything missing.
            <?php endif; ?>
          </div>

          <div class="table-wrap" style="margin-bottom:14px">
            <table>
              <thead><tr><th>Check</th><th>Status</th></tr></thead>
              <tbody>
                <tr>
                  <td>settings table</td>
                  <td><?php echo !empty($schemaInspect['settings_table']) ? statusBadge('success') : statusBadge('failed'); ?></td>
                </tr>
                <tr>
                  <td>transactions table</td>
                  <td><?php echo !empty($schemaInspect['transactions_table']) ? statusBadge('success') : statusBadge('failed'); ?></td>
                </tr>
                <tr>
                  <td>Missing transaction columns</td>
                  <td>
                    <?php
                    $missingCols = $schemaInspect['transaction_columns_missing'] ?? [];
                    echo $missingCols ? h(implode(', ', $missingCols)) : 'None';
                    ?>
                  </td>
                </tr>
                <tr>
                  <td>Missing default settings</td>
                  <td>
                    <?php
                    $missingSettings = $schemaInspect['settings_keys_missing'] ?? [];
                    echo $missingSettings ? h(implode(', ', $missingSettings)) : 'None';
                    ?>
                  </td>
                </tr>
                <?php if (!empty($schemaInspect['extra_transaction_columns'])): ?>
                <tr>
                  <td>Extra legacy columns (kept)</td>
                  <td><?php echo h(implode(', ', $schemaInspect['extra_transaction_columns'])); ?></td>
                </tr>
                <?php endif; ?>
              </tbody>
            </table>
          </div>

          <form method="POST" onsubmit="return confirm('Run safe migration? This only adds missing structure and will not delete existing data.');">
            <input type="hidden" name="action" value="run_migration" />
            <button type="submit">Run migration</button>
          </form>

          <?php if (is_array($migrationResult)): ?>
            <div class="alert <?php echo !empty($migrationResult['ok']) ? 'ok' : 'err'; ?>" style="margin-top:14px">
              <?php echo h($migrationResult['summary'] ?? ''); ?>
            </div>
            <div class="table-wrap">
              <table>
                <thead><tr><th>Result</th><th>Detail</th></tr></thead>
                <tbody>
                <?php foreach (($migrationResult['steps'] ?? []) as $step): ?>
                  <tr>
                    <td><?php echo statusBadge(!empty($step['ok']) ? 'success' : 'failed'); ?> <?php echo h($step['action'] ?? ''); ?></td>
                    <td><?php echo h($step['detail'] ?? ''); ?></td>
                  </tr>
                <?php endforeach; ?>
                </tbody>
              </table>
            </div>
          <?php endif; ?>
        </div>

        <div class="panel">
          <h2>General settings</h2>
          <form method="POST" class="stack-form">
            <input type="hidden" name="action" value="save_settings" />
            <label>Brand name</label>
            <input name="brand_name" value="<?php echo h(getBrandName($pdo)); ?>" />
            <label>Base URL</label>
            <input name="base_url" value="<?php echo h(getBaseUrl($pdo)); ?>" />
            <label>Admin email (used for all gateway payment creates)</label>
            <input name="admin_email" type="email" value="<?php echo h(getAdminEmail($pdo)); ?>" />
            <label>Checkout open behaviour</label>
            <?php $openMode = getCheckoutOpenMode($pdo); ?>
            <select name="checkout_open_mode">
              <option value="preload_tab" <?php echo $openMode === 'preload_tab' ? 'selected' : ''; ?>>Preload empty tab, then load payment URL (best for iOS)</option>
              <option value="same_page" <?php echo $openMode === 'same_page' ? 'selected' : ''; ?>>Same page — navigate current tab to payment URL</option>
              <option value="new_tab_after" <?php echo $openMode === 'new_tab_after' ? 'selected' : ''; ?>>Fetch link first, then open payment URL in a new tab</option>
            </select>
            <p class="muted" style="margin:8px 0 0">Account-details checkouts always open the transfer page in the current tab.</p>
            <label>Change admin password (leave blank to keep)</label>
            <input name="admin_password" type="password" placeholder="New password" />
            <div style="margin-top:12px"><button type="submit">Save settings</button></div>
          </form>
        </div>
      <?php endif; ?>

      <footer class="admin-footer">
        Built by <strong><?php echo h($techBrand); ?></strong>
        · <a href="<?php echo h($techIg); ?>" target="_blank" rel="noopener">@bytebloomtechltd</a>
      </footer>
    </main>
  </div>

  <script>
    (function () {
      const layout = document.getElementById('adminLayout');
      const toggle = document.getElementById('menuToggle');
      const closeBtn = document.getElementById('sidebarClose');
      const backdrop = document.getElementById('sidebarBackdrop');
      if (!layout || !toggle || !backdrop) return;

      function setOpen(open) {
        layout.classList.toggle('sidebar-open', !!open);
        if (open) {
          backdrop.removeAttribute('hidden');
        } else {
          backdrop.setAttribute('hidden', '');
        }
        toggle.setAttribute('aria-expanded', open ? 'true' : 'false');
        document.body.classList.toggle('no-scroll', !!open);
      }

      toggle.addEventListener('click', function (e) {
        e.preventDefault();
        setOpen(!layout.classList.contains('sidebar-open'));
      });
      if (closeBtn) {
        closeBtn.addEventListener('click', function (e) {
          e.preventDefault();
          setOpen(false);
        });
      }
      backdrop.addEventListener('click', function () {
        setOpen(false);
      });
      window.addEventListener('keydown', function (e) {
        if (e.key === 'Escape') setOpen(false);
      });
      window.addEventListener('resize', function () {
        if (window.innerWidth > 980) setOpen(false);
      });
    })();
  </script>
</body>
</html>
