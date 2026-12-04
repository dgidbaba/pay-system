<?php

class FincraGateway implements GatewayInterface
{
    private array $config;

    public function __construct(array $config)
    {
        $this->config = $config;
    }

    public function name(): string
    {
        return 'fincra';
    }

    public function initiate(array $data): array
    {
        $apiKey = $this->config['api_key'] ?? '';
        $pubKey = $this->config['public_key'] ?? '';
        $base = rtrim($this->config['base_url'] ?? 'https://api.fincra.com', '/');
        $methods = $this->config['payment_methods'] ?? ['bank_transfer'];
        $feeBearer = $this->config['fee_bearer'] ?? 'business';

        if ($apiKey === '' || $pubKey === '') {
            return [
                'ok' => false,
                'message' => 'Fincra credentials are not configured',
            ];
        }

        $payload = [
            'amount' => (int) $data['amount'],
            'currency' => 'NGN',
            'customer' => [
                'name' => $data['name'] ?: 'Customer',
                'email' => $data['email'],
            ],
            'paymentMethods' => $methods,
            'feeBearer' => $feeBearer,
            'reference' => $data['transaction_id'],
            'redirectUrl' => $data['redirect_url'] ?? $data['callback_url'],
        ];

        if (!empty($data['phone'])) {
            $payload['customer']['phoneNumber'] = $data['phone'];
        }

        $headers = [
            'accept: application/json',
            'Content-Type: application/json',
            'api-key: ' . $apiKey,
            'x-pub-key: ' . $pubKey,
        ];

        if (!empty($this->config['business_id'])) {
            $headers[] = 'x-business-id: ' . $this->config['business_id'];
        }

        $response = $this->request('POST', $base . '/checkout/payments', $payload, $headers);

        if (!$response['ok']) {
            return [
                'ok' => false,
                'message' => $response['error'] ?? 'Fincra request failed',
                'raw' => $response['body'] ?? null,
            ];
        }

        $body = $response['body'];
        $link = $body['data']['link'] ?? null;
        $payCode = $body['data']['payCode'] ?? ($body['data']['reference'] ?? null);

        if ($link) {
            return [
                'ok' => true,
                'mode' => 'redirect',
                'payment_url' => $link,
                'gateway_reference' => $payCode ?: $data['transaction_id'],
                'raw' => $body,
            ];
        }

        return [
            'ok' => false,
            'message' => $body['message'] ?? 'Payment init failed',
            'raw' => $body,
        ];
    }

    public function verify(string $transactionId): array
    {
        $apiKey = $this->config['api_key'] ?? '';
        $businessId = $this->config['business_id'] ?? '';
        $base = rtrim($this->config['base_url'] ?? 'https://api.fincra.com', '/');

        if ($apiKey === '' || $businessId === '') {
            return [
                'ok' => false,
                'status' => 'unknown',
                'message' => 'Fincra credentials are not configured',
            ];
        }

        $headers = [
            'accept: application/json',
            'api-key: ' . $apiKey,
            'x-business-id: ' . $businessId,
        ];

        $response = $this->request(
            'GET',
            $base . '/checkout/payments/merchant-reference/' . rawurlencode($transactionId),
            null,
            $headers
        );

        if (!$response['ok'] || !isset($response['body']['data'])) {
            return [
                'ok' => false,
                'status' => 'unknown',
                'message' => $response['error'] ?? ($response['body']['message'] ?? 'Verify failed'),
                'raw' => $response['body'] ?? null,
            ];
        }

        $data = $response['body']['data'];
        $apiStatus = strtolower((string) ($data['status'] ?? ''));
        $mapped = 'pending';

        if (in_array($apiStatus, ['success', 'successful', 'paid'], true)) {
            $mapped = 'success';
        } elseif (in_array($apiStatus, ['failed', 'failure', 'cancelled', 'canceled'], true)) {
            $mapped = 'failed';
        }

        return [
            'ok' => true,
            'status' => $mapped,
            'gateway_reference' => $data['reference'] ?? ($data['payCode'] ?? $transactionId),
            'raw' => $response['body'],
        ];
    }

    public function handleWebhook(string $rawBody, array $headers = []): array
    {
        $secret = $this->config['webhook_secret'] ?? '';
        if ($secret !== '') {
            $signature = $headers['signature'] ?? ($headers['Signature'] ?? '');
            if (is_array($signature)) {
                $signature = $signature[0] ?? '';
            }
            $expected = hash_hmac('sha512', $rawBody, $secret);
            if (!$signature || !hash_equals($expected, $signature)) {
                return ['ok' => false, 'message' => 'Invalid Fincra signature'];
            }
        }

        $data = json_decode($rawBody, true);
        if (!$data) {
            return ['ok' => false, 'message' => 'Invalid Fincra payload'];
        }

        $event = strtolower((string) ($data['event'] ?? ''));
        $payload = $data['data'] ?? [];
        $ref = $payload['merchantReference']
            ?? ($payload['merchant_reference'] ?? ($payload['reference'] ?? null));

        if (!$ref) {
            return ['ok' => false, 'message' => 'No transaction ref'];
        }

        $mapped = 'pending';
        if ($event === 'charge.successful' || in_array(strtolower((string) ($payload['status'] ?? '')), ['success', 'successful', 'paid'], true)) {
            $mapped = 'success';
        } elseif (in_array($event, ['charge.failed', 'charge.cancelled'], true)) {
            $mapped = 'failed';
        }

        return [
            'ok' => true,
            'transaction_id' => $ref,
            'status' => $mapped,
            'gateway_reference' => $payload['reference'] ?? ($payload['payCode'] ?? $ref),
        ];
    }

    public function callbackEndpoints(string $baseUrl): array
    {
        $base = rtrim($baseUrl, '/');
        return [
            [
                'label' => 'Fincra webhook (dedicated)',
                'url' => $base . '/callback/fincra',
                'method' => 'POST',
                'notes' => 'Use this in the Fincra dashboard. Signature is validated with the webhook secret when set.',
            ],
            [
                'label' => 'Fincra redirect / shared callback',
                'url' => $base . '/callback',
                'method' => 'GET/POST',
                'notes' => 'Checkout redirectUrl can point at /check?tx=...; shared /callback still accepts webhooks.',
            ],
        ];
    }

    private function request(string $method, string $url, $payload, array $headers): array
    {
        $ch = curl_init();
        curl_setopt($ch, CURLOPT_URL, $url);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_TIMEOUT, 30);
        curl_setopt($ch, CURLOPT_CUSTOMREQUEST, $method);
        curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);

        if ($payload !== null) {
            curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($payload));
        }

        $raw = curl_exec($ch);
        if (curl_errno($ch)) {
            $err = curl_error($ch);
            curl_close($ch);
            return ['ok' => false, 'error' => $err];
        }
        curl_close($ch);

        $body = json_decode($raw, true);
        return ['ok' => true, 'body' => $body, 'raw' => $raw];
    }
}
