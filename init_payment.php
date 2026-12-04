<?php
require_once __DIR__ . '/includes/bootstrap.php';

header('Content-Type: application/json');

$input = json_decode(file_get_contents('php://input'), true);
if (!is_array($input)) {
    $input = [];
}

$name = trim($input['name'] ?? '');
$phone = trim($input['phone'] ?? '');
$project = trim($input['project'] ?? '');
$amount = intval($input['amount'] ?? 0);
$telegram = $input['telegram'] ?? null;

if (!$name || !$phone || !$project || !$amount) {
    echo json_encode(['status' => 'error', 'message' => 'Invalid input']);
    exit;
}

$transaction_id = bin2hex(random_bytes(16));
$gatewayName = getActiveGatewayName($pdo);
$adminEmail = getAdminEmail($pdo);
$baseUrl = getBaseUrl($pdo);

try {
    $stmt = $pdo->prepare(
        "INSERT INTO transactions
        (transaction_id, project_name, amount, name, phone, status, link, gateway)
        VALUES (?, ?, ?, ?, ?, 'pending', ?, ?)"
    );
    $stmt->execute([
        $transaction_id,
        $project,
        $amount,
        $name,
        $phone,
        $telegram,
        $gatewayName,
    ]);
} catch (Throwable $e) {
    $stmt = $pdo->prepare(
        "INSERT INTO transactions
        (transaction_id, project_name, amount, name, phone, status, link)
        VALUES (?, ?, ?, ?, ?, 'pending', ?)"
    );
    $stmt->execute([
        $transaction_id,
        $project,
        $amount,
        $name,
        $phone,
        $telegram,
    ]);
}

require_once __DIR__ . '/includes/transaction_ref.php';

$gateway = GatewayManager::make($pdo, $gatewayName);
$dedicatedCallback = $baseUrl . '/callback/' . rawurlencode($gatewayName);
// Path-based return URL so gateways can safely append ?reference=... without breaking tx
$redirectUrl = checkStatusUrl($baseUrl, $transaction_id);

$result = $gateway->initiate([
    'amount' => $amount,
    'transaction_id' => $transaction_id,
    'name' => $name,
    'phone' => $phone,
    'email' => $adminEmail,
    'callback_url' => $dedicatedCallback,
    'redirect_url' => $redirectUrl,
]);

if (empty($result['ok'])) {
    echo json_encode([
        'status' => 'error',
        'message' => $result['message'] ?? 'Payment init failed',
        'debug' => $result['raw'] ?? null,
    ]);
    exit;
}

$mode = $result['mode'] ?? (!empty($result['payment_url']) ? 'redirect' : (!empty($result['account_details']) ? 'account_details' : 'redirect'));
$gatewayRef = $result['gateway_reference'] ?? null;
$payloadJson = null;

if ($mode === 'account_details' && !empty($result['account_details']) && is_array($result['account_details'])) {
    $payloadJson = json_encode([
        'mode' => 'account_details',
        'details' => $result['account_details'],
    ]);
}

try {
    $upd = $pdo->prepare(
        'UPDATE transactions
         SET gateway_reference = COALESCE(?, gateway_reference),
             checkout_mode = ?,
             payment_payload = COALESCE(?, payment_payload)
         WHERE transaction_id = ?'
    );
    $upd->execute([$gatewayRef, $mode, $payloadJson, $transaction_id]);
} catch (Throwable $e) {
    if ($gatewayRef) {
        try {
            $upd = $pdo->prepare('UPDATE transactions SET gateway_reference = ? WHERE transaction_id = ?');
            $upd->execute([$gatewayRef, $transaction_id]);
        } catch (Throwable $e2) {
            // ignore
        }
    }
}

if ($mode === 'account_details') {
    echo json_encode([
        'status' => 'success',
        'checkout_mode' => 'account_details',
        'details_url' => 'transfer/' . rawurlencode($transaction_id),
        'account_details' => $result['account_details'] ?? [],
        'tx' => $transaction_id,
        'gateway' => $gatewayName,
    ]);
    exit;
}

if (!empty($result['payment_url'])) {
    echo json_encode([
        'status' => 'success',
        'checkout_mode' => 'redirect',
        'payment_url' => $result['payment_url'],
        'tx' => $transaction_id,
        'gateway' => $gatewayName,
    ]);
    exit;
}

echo json_encode([
    'status' => 'error',
    'message' => $result['message'] ?? 'Payment init failed',
    'debug' => $result['raw'] ?? null,
]);
