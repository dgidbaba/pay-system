<?php

/**
 * Backward-compatible wrappers. Prefer GatewayManager in new code.
 */
require_once __DIR__ . '/../includes/bootstrap.php';

function squadInitiatePayment($data)
{
    global $pdo;
    $gateway = GatewayManager::make($pdo, 'squad');
    $result = $gateway->initiate([
        'amount' => $data['amount'],
        'transaction_id' => $data['transaction_id'],
        'name' => $data['name'] ?? 'Customer',
        'email' => $data['email'],
        'callback_url' => $data['callback_url'],
        'redirect_url' => $data['callback_url'],
    ]);

    if (!empty($result['ok'])) {
        return [
            'data' => [
                'checkout_url' => $result['payment_url'],
            ],
        ];
    }

    return [
        'message' => $result['message'] ?? 'Payment init failed',
        'debug' => $result['raw'] ?? null,
    ];
}

function squadVerifyPayment($transaction_ref)
{
    global $pdo;
    $gateway = GatewayManager::make($pdo, 'squad');
    $result = $gateway->verify($transaction_ref);

    if (empty($result['ok'])) {
        return null;
    }

    $statusMap = [
        'success' => 'Success',
        'failed' => 'Failed',
        'pending' => 'Pending',
    ];

    return [
        'data' => [
            'transaction_status' => $statusMap[$result['status']] ?? 'Pending',
        ],
        'raw' => $result['raw'] ?? null,
    ];
}
