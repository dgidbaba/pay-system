<?php
require_once 'config/db.php';

/*
|--------------------------------------------------------------------------
| HANDLE REDIRECT (GET)
|--------------------------------------------------------------------------
*/
if ($_SERVER['REQUEST_METHOD'] === 'GET' && isset($_GET['reference'])) {

    $ref = $_GET['reference'];

    // redirect user to check page
    header("Location: /check?tx=" . urlencode($ref));
    exit;
}

/*
|--------------------------------------------------------------------------
| HANDLE WEBHOOK (POST JSON)
|--------------------------------------------------------------------------
*/
$input = file_get_contents("php://input");
$data = json_decode($input, true);

// log for debugging
file_put_contents("callback_log.txt", $input . "\n", FILE_APPEND);

if (!$data || !isset($data['Body'])) {
    http_response_code(400);
    exit("Invalid payload");
}

/*
|--------------------------------------------------------------------------
| EXTRACT DATA
|--------------------------------------------------------------------------
*/
$body = $data['Body'];

$transaction_ref = $body['transaction_ref'] ?? null;
$status = strtolower($body['transaction_status'] ?? '');

/*
|--------------------------------------------------------------------------
| VALIDATE
|--------------------------------------------------------------------------
*/
if (!$transaction_ref) {
    http_response_code(400);
    exit("No transaction ref");
}

/*
|--------------------------------------------------------------------------
| UPDATE DATABASE
|--------------------------------------------------------------------------
*/
if ($status === 'success') {

    $stmt = $pdo->prepare("
        UPDATE transactions 
        SET status = 'success', payment_reference = ?
        WHERE transaction_id = ?
    ");

    $stmt->execute([$transaction_ref, $transaction_ref]);

} elseif ($status === 'failed') {

    $stmt = $pdo->prepare("
        UPDATE transactions 
        SET status = 'failed'
        WHERE transaction_id = ?
    ");

    $stmt->execute([$transaction_ref]);
}

/*
|--------------------------------------------------------------------------
| RESPONSE BACK TO SQUAD
|--------------------------------------------------------------------------
*/
http_response_code(200);
echo "OK";