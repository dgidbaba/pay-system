<?php

class SquadGateway implements GatewayInterface
{
    private array $config;

    public function __construct(array $config)
    {
        $this->config = $config;
    }

    public function name(): string
    {
        return 'squad';
    }

    public function initiate(array $data): array
    {
        $secret = $this->config['secret_key'] ?? '';
        $base = rtrim($this->config['base_url'] ?? 'https://api-d.squadco.com', '/');
        $channels = $this->config['payment_channels'] ?? ['transfer'];

        $payload = [
            'amount' => ((int) $data['amount']) * 100,
            'email' => $data['email'],
            'currency' => 'NGN',
            'initiate_type' => 'inline',
            'transaction_ref' => $data['transaction_id'],
            'callback_url' => $data['callback_url'],
            'payment_channels' => $channels,
        ];

        $response = $this->request('POST', $base . '/transaction/initiate', $payload, [
            'Authorization: Bearer ' . $secret,
            'Content-Type: application/json',
        ]);

        if (!$response['ok']) {
            return [
                'ok' => false,
                'message' => $response['error'] ?? 'Squad request failed',
                'raw' => $response['body'] ?? null,
            ];
        }

        $body = $response['body'];
        $checkout = $body['data']['checkout_url'] ?? null;

        if ($checkout) {
            return [
                'ok' => true,
                'mode' => 'redirect',
                'payment_url' => $checkout,
                'gateway_reference' => $data['transaction_id'],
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
        $secret = $this->config['secret_key'] ?? '';
        $base = rtrim($this->config['base_url'] ?? 'https://api-d.squadco.com', '/');

        $response = $this->request('GET', $base . '/transaction/verify/' . rawurlencode($transactionId), null, [
            'Authorization: Bearer ' . $secret,
        ]);

        if (!$response['ok'] || !isset($response['body']['data'])) {
            return [
                'ok' => false,
                'status' => 'unknown',
                'message' => $response['error'] ?? 'Verify failed',
                'raw' => $response['body'] ?? null,
            ];
        }

        $apiStatus = strtolower((string) ($response['body']['data']['transaction_status'] ?? ''));
        $mapped = 'pending';
        if ($apiStatus === 'success') {
            $mapped = 'success';
        } elseif ($apiStatus === 'failed' || $apiStatus === 'failure') {
            $mapped = 'failed';
        }

        return [
            'ok' => true,
            'status' => $mapped,
            'gateway_reference' => $transactionId,
            'raw' => $response['body'],
        ];
    }

    public function handleWebhook(string $rawBody, array $headers = []): array
    {
        $data = json_decode($rawBody, true);
        if (!$data || !isset($data['Body'])) {
            return ['ok' => false, 'message' => 'Invalid Squad payload'];
        }

        $body = $data['Body'];
        $ref = $body['transaction_ref'] ?? null;
        $status = strtolower((string) ($body['transaction_status'] ?? ''));

        if (!$ref) {
            return ['ok' => false, 'message' => 'No transaction ref'];
        }

        $mapped = 'pending';
        if ($status === 'success') {
            $mapped = 'success';
        } elseif ($status === 'failed' || $status === 'failure') {
            $mapped = 'failed';
        }

        return [
            'ok' => true,
            'transaction_id' => $ref,
            'status' => $mapped,
            'gateway_reference' => $ref,
        ];
    }

    public function callbackEndpoints(string $baseUrl): array
    {
        $base = rtrim($baseUrl, '/');
        return [
            [
                'label' => 'Squad webhook (dedicated)',
                'url' => $base . '/callback/squad',
                'method' => 'POST',
                'notes' => 'Point Squad webhook URL here. Signature validation depends on Squad dashboard config.',
            ],
            [
                'label' => 'Squad redirect / shared callback',
                'url' => $base . '/callback',
                'method' => 'GET/POST',
                'notes' => 'GET redirects the payer to the status page. POST also accepts Squad webhooks.',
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
