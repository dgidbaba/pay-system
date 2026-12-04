<?php

/**
 * Normalize transaction refs coming from gateways / broken redirects.
 * Gateways sometimes append "?reference=..." onto a URL that already has "?tx=...",
 * which makes PHP see tx as "abc?reference=abc".
 */
function normalizeTransactionRef($value): ?string
{
    if ($value === null) {
        return null;
    }

    $value = trim((string) $value);
    if ($value === '') {
        return null;
    }

    // Strip accidental nested query fragments
    if (strpos($value, '?') !== false) {
        $value = explode('?', $value, 2)[0];
    }
    if (strpos($value, '&') !== false) {
        $value = explode('&', $value, 2)[0];
    }
    if (strpos($value, '#') !== false) {
        $value = explode('#', $value, 2)[0];
    }

    $value = trim($value);
    if ($value === '') {
        return null;
    }

    // Keep hex / common gateway refs only (defensive)
    if (!preg_match('/^[A-Za-z0-9_-]{8,128}$/', $value)) {
        return null;
    }

    return $value;
}

/**
 * Resolve a transaction id from request query/path.
 */
function resolveRequestTransactionRef(): ?string
{
    $candidates = [
        $_GET['tx'] ?? null,
        $_GET['reference'] ?? null,
        $_GET['merchantReference'] ?? null,
        $_GET['merchant_reference'] ?? null,
    ];

    // Path style: /check/{tx} or /transfer/{tx}
    $path = parse_url($_SERVER['REQUEST_URI'] ?? '', PHP_URL_PATH) ?: '';
    if (preg_match('#/(?:check|transfer)/([A-Za-z0-9_-]+)/?$#', $path, $m)) {
        array_unshift($candidates, $m[1]);
    }

    foreach ($candidates as $candidate) {
        $normalized = normalizeTransactionRef($candidate);
        if ($normalized) {
            return $normalized;
        }
    }

    return null;
}

function findTransactionByRef(PDO $pdo, string $ref): ?array
{
    $stmt = $pdo->prepare(
        'SELECT * FROM transactions
         WHERE transaction_id = ?
            OR payment_reference = ?
            OR gateway_reference = ?
         LIMIT 1'
    );
    $stmt->execute([$ref, $ref, $ref]);
    $row = $stmt->fetch();
    return $row ?: null;
}

function checkStatusUrl(string $baseUrl, string $transactionId): string
{
    return rtrim($baseUrl, '/') . '/check/' . rawurlencode($transactionId);
}
