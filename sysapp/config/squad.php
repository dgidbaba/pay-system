<?php

function squadInitiatePayment($data)
{
    $secret = "sk_5a41c8fcc8f21c4a08f0ea34208e03404ecda0b4";

    $payload = [
        "amount" => $data['amount'] * 100,
        "email" => $data['email'],
        "currency" => "NGN",
        "initiate_type" => "inline",
        "transaction_ref" => $data['transaction_id'],
        "callback_url" => $data['callback_url'],
        "payment_channels" =>  ['transfer']
    ];

    $ch = curl_init();
    curl_setopt($ch, CURLOPT_URL, "https://api-d.squadco.com/transaction/initiate"); // production endpoint
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_TIMEOUT, 30);
    curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($payload));
    curl_setopt($ch, CURLOPT_HTTPHEADER, [
        "Authorization: Bearer $secret",
        "Content-Type: application/json"
    ]);

    $response = curl_exec($ch);

    if (curl_errno($ch)) {
        return [
            "error" => true,
            "message" => curl_error($ch)
        ];
    }

    curl_close($ch);

    return json_decode($response, true);
}

/*
|--------------------------------------------------------------------------
| VERIFY PAYMENT
|--------------------------------------------------------------------------
*/
function squadVerifyPayment($transaction_ref)
{
    $secret = "sk_5a41c8fcc8f21c4a08f0ea34208e03404ecda0b4";

    $ch = curl_init();
    curl_setopt($ch, CURLOPT_URL, "https://api-d.squadco.com/transaction/verify/" . $transaction_ref);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_TIMEOUT, 30);
    curl_setopt($ch, CURLOPT_HTTPHEADER, [
        "Authorization: Bearer $secret"
    ]);

    $response = curl_exec($ch);

    if (curl_errno($ch)) {
        return null;
    }

    curl_close($ch);

    return json_decode($response, true);
}