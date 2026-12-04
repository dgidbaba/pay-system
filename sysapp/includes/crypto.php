<?php

function encryptPaymentData(array $data, string $key): string
{
    $iv = openssl_random_pseudo_bytes(16);

    $encrypted = openssl_encrypt(
        json_encode($data),
        'AES-256-CBC',
        $key,
        0,
        $iv
    );

    $payload = base64_encode($iv . $encrypted);
    $signature = hash_hmac('sha256', $payload, $key);

    return $payload . '.' . $signature;
}

function decryptPaymentData(string $token, string $key): ?array
{
    $parts = explode('.', $token);
    if (count($parts) !== 2) {
        return null;
    }

    list($payload, $signature) = $parts;
    $expected = hash_hmac('sha256', $payload, $key);

    if (!hash_equals($expected, $signature)) {
        return null;
    }

    $decoded = base64_decode($payload);
    if ($decoded === false || strlen($decoded) < 17) {
        return null;
    }

    $iv = substr($decoded, 0, 16);
    $encrypted = substr($decoded, 16);

    $json = openssl_decrypt(
        $encrypted,
        'AES-256-CBC',
        $key,
        0,
        $iv
    );

    if ($json === false) {
        return null;
    }

    $data = json_decode($json, true);
    return is_array($data) ? $data : null;
}
