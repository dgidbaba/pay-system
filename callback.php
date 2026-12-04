<?php
require_once __DIR__ . '/includes/bootstrap.php';

/*
|--------------------------------------------------------------------------
| Dedicated gateway path: /callback/squad or /callback/fincra
| Also supports ?gateway=squad
|--------------------------------------------------------------------------
*/
$pathGateway = null;
$path = parse_url($_SERVER['REQUEST_URI'] ?? '', PHP_URL_PATH) ?: '';
if (preg_match('#/callback/([a-z0-9_-]+)/?$#i', $path, $m)) {
    $pathGateway = strtolower($m[1]);
}
$queryGateway = isset($_GET['gateway']) ? strtolower(trim((string) $_GET['gateway'])) : null;
$forcedGateway = $pathGateway ?: $queryGateway;
if ($forcedGateway && !isset(GatewayManager::available()[$forcedGateway])) {
    $forcedGateway = null;
}

/*
|--------------------------------------------------------------------------
| HANDLE REDIRECT (GET)
|--------------------------------------------------------------------------
*/
if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    require_once __DIR__ . '/includes/transaction_ref.php';
    $ref = resolveRequestTransactionRef();
    if ($ref) {
        // Prefer path-based check URL (safe if providers append more query params later)
        header('Location: /check/' . rawurlencode($ref));
        exit;
    }
    http_response_code(400);
    exit('Missing reference');
}

/*
|--------------------------------------------------------------------------
| HANDLE WEBHOOK (POST)
|--------------------------------------------------------------------------
*/
$raw = file_get_contents('php://input');
@file_put_contents(
    __DIR__ . '/callback_log.txt',
    date('c') . ' gateway=' . ($forcedGateway ?: 'auto') . ' ' . $raw . "\n",
    FILE_APPEND
);

$headers = function_exists('getallheaders') ? getallheaders() : [];

$candidates = [];
if ($forcedGateway) {
    $candidates[] = $forcedGateway;
} else {
    $active = getActiveGatewayName($pdo);
    $candidates[] = $active;
    foreach (array_keys(GatewayManager::available()) as $name) {
        if ($name !== $active) {
            $candidates[] = $name;
        }
    }
}

$parsed = null;
$usedGateway = null;

foreach ($candidates as $name) {
    $gateway = GatewayManager::make($pdo, $name);
    $result = $gateway->handleWebhook($raw, $headers);
    if (!empty($result['ok']) && !empty($result['transaction_id'])) {
        $parsed = $result;
        $usedGateway = $name;
        break;
    }
}

if (!$parsed) {
    http_response_code(400);
    exit('Invalid payload');
}

$transactionId = $parsed['transaction_id'];
$status = $parsed['status'] ?? 'pending';
$gatewayRef = $parsed['gateway_reference'] ?? $transactionId;

if ($status === 'success') {
    $stmt = $pdo->prepare(
        "UPDATE transactions
         SET status = 'success', payment_reference = ?, gateway_reference = COALESCE(gateway_reference, ?), gateway = COALESCE(gateway, ?)
         WHERE transaction_id = ?"
    );
    $stmt->execute([$gatewayRef, $gatewayRef, $usedGateway, $transactionId]);
} elseif ($status === 'failed') {
    $stmt = $pdo->prepare(
        "UPDATE transactions SET status = 'failed' WHERE transaction_id = ?"
    );
    $stmt->execute([$transactionId]);
}

http_response_code(200);
echo 'OK';
