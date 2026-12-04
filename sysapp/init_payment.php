<?php
require_once 'config/db.php';
require_once 'config/squad.php';

header('Content-Type: application/json');

$input = json_decode(file_get_contents("php://input"), true);

$name = trim($input['name'] ?? '');
$phone = trim($input['phone'] ?? '');
$project = $input['project'] ?? '';
$amount = intval($input['amount'] ?? 0);
$telegram = $input['telegram'] ?? null; // 👈 NEW

if (!$name || !$phone || !$project || !$amount) {
    echo json_encode(['status' => 'error', 'message' => 'Invalid input']);
    exit;
}

// safer transaction id
$transaction_id = bin2hex(random_bytes(16));

/*
|--------------------------------------------------------------------------
| SAVE TO DB (WITH TELEGRAM LINK)
|--------------------------------------------------------------------------
*/
$stmt = $pdo->prepare("INSERT INTO transactions 
(transaction_id, project_name, amount, name, phone, status, link) 
VALUES (?, ?, ?, ?, ?, 'pending', ?)");

$stmt->execute([
    $transaction_id,
    $project,
    $amount,
    $name,
    $phone,
    $telegram
]);

/*
|--------------------------------------------------------------------------
| CALL SQUAD
|--------------------------------------------------------------------------
*/
$res = squadInitiatePayment([
    'amount' => $amount,
    'transaction_id' => $transaction_id,
    'name' => $name,
    'email' => "paypoint@payfa.app",
    'callback_url' => "https://paynow.payfa.app/callback"
]);

/*
|--------------------------------------------------------------------------
| HANDLE RESPONSE
|--------------------------------------------------------------------------
*/
if (!$res) {
    echo json_encode([
        'status' => 'error',
        'message' => 'No response from Squad'
    ]);
    exit;
}

if (isset($res['data']['checkout_url'])) {
    echo json_encode([
        'status' => 'success',
        'payment_url' => $res['data']['checkout_url'],
        'tx' => $transaction_id
    ]);
} else {
    echo json_encode([
        'status' => 'error',
        'message' => $res['message'] ?? 'Payment init failed',
        'debug' => $res
    ]);
}