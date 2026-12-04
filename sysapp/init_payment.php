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
    // Fallback for DBs that have not been migrated yet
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

$gateway = GatewayManager::make($pdo, $gatewayName);

$result = $gateway->initiate([
    'amount' => $amount,
    'transaction_id' => $transaction_id,
    'name' => $name,
    'phone' => $phone,
    'email' => $adminEmail,
    'callback_url' => $baseUrl . '/callback',
    'redirect_url' => $baseUrl . '/check?tx=' . urlencode($transaction_id),
]);

if (!empty($result['ok']) && !empty($result['payment_url'])) {
    if (!empty($result['gateway_reference'])) {
        $upd = $pdo->prepare('UPDATE transactions SET gateway_reference = ? WHERE transaction_id = ?');
        $upd->execute([$result['gateway_reference'], $transaction_id]);
    }

    echo json_encode([
        'status' => 'success',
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
