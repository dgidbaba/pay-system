<?php

function appConfig(): array
{
    static $config;
    if ($config === null) {
        $config = require __DIR__ . '/../config/app.php';
    }
    return $config;
}

function &settingsCache(): array
{
    static $cache = [];
    return $cache;
}

function getSetting(PDO $pdo, string $key, $default = null)
{
    $cache = &settingsCache();
    if (array_key_exists($key, $cache)) {
        return $cache[$key];
    }

    try {
        $stmt = $pdo->prepare('SELECT setting_value FROM settings WHERE setting_key = ? LIMIT 1');
        $stmt->execute([$key]);
        $row = $stmt->fetch();
        if ($row !== false) {
            $cache[$key] = $row['setting_value'];
            return $cache[$key];
        }
    } catch (Throwable $e) {
        // fall through to defaults
    }

    $config = appConfig();
    if ($default !== null) {
        $cache[$key] = $default;
        return $default;
    }

    if (isset($config[$key])) {
        $cache[$key] = $config[$key];
        return $config[$key];
    }

    if (isset($config['defaults'][$key])) {
        $cache[$key] = $config['defaults'][$key];
        return $config['defaults'][$key];
    }

    $cache[$key] = null;
    return null;
}

function setSetting(PDO $pdo, string $key, $value): void
{
    $stmt = $pdo->prepare(
        'INSERT INTO settings (setting_key, setting_value) VALUES (?, ?)
         ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)'
    );
    $stmt->execute([$key, $value]);
    $cache = &settingsCache();
    $cache[$key] = $value;
}

function getAdminEmail(PDO $pdo): string
{
    $email = trim((string) getSetting($pdo, 'admin_email', appConfig()['admin_email']));
    return $email !== '' ? $email : appConfig()['admin_email'];
}

function getActiveGatewayName(PDO $pdo): string
{
    $name = strtolower(trim((string) getSetting($pdo, 'active_gateway', appConfig()['active_gateway'])));
    return in_array($name, ['squad', 'fincra'], true) ? $name : 'squad';
}

function getBrandName(PDO $pdo): string
{
    $brand = trim((string) getSetting($pdo, 'brand_name', appConfig()['brand_name']));
    return $brand !== '' ? $brand : 'Payfa';
}

function getBaseUrl(PDO $pdo): string
{
    $url = rtrim((string) getSetting($pdo, 'base_url', appConfig()['base_url']), '/');
    return $url !== '' ? $url : appConfig()['base_url'];
}

function getCheckoutOpenMode(PDO $pdo): string
{
    $mode = strtolower(trim((string) getSetting(
        $pdo,
        'checkout_open_mode',
        appConfig()['checkout_open_mode'] ?? 'preload_tab'
    )));
    $allowed = ['preload_tab', 'same_page', 'new_tab_after'];
    return in_array($mode, $allowed, true) ? $mode : 'preload_tab';
}

/**
 * Page content fields are nullable — empty string means "show nothing".
 * Prefer DB value (including blank) over config defaults when a row exists.
 */
function getPageContent(PDO $pdo, string $key): string
{
    $cache = &settingsCache();
    if (array_key_exists($key, $cache)) {
        return trim((string) $cache[$key]);
    }

    try {
        $stmt = $pdo->prepare('SELECT setting_value FROM settings WHERE setting_key = ? LIMIT 1');
        $stmt->execute([$key]);
        $row = $stmt->fetch();
        if ($row !== false) {
            $cache[$key] = $row['setting_value'];
            return trim((string) $row['setting_value']);
        }
    } catch (Throwable $e) {
        // fall through
    }

    $defaults = appConfig()['defaults'] ?? [];
    return trim((string) ($defaults[$key] ?? ''));
}

function gatewayConfig(string $name): array
{
    $config = appConfig();
    $gw = $config['gateways'][$name] ?? [];

    // Allow settings table overrides for secrets
    return $gw;
}

function getGatewayRuntimeConfig(PDO $pdo, string $name): array
{
    $base = gatewayConfig($name);
    $prefix = $name . '_';

    foreach (array_keys($base) as $field) {
        $override = getSetting($pdo, $prefix . $field, null);
        if ($override !== null && $override !== '') {
            $base[$field] = $override;
        }
    }

    // JSON fields
    if (isset($base['payment_channels']) && is_string($base['payment_channels'])) {
        $decoded = json_decode($base['payment_channels'], true);
        if (is_array($decoded)) {
            $base['payment_channels'] = $decoded;
        }
    }
    if (isset($base['payment_methods']) && is_string($base['payment_methods'])) {
        $decoded = json_decode($base['payment_methods'], true);
        if (is_array($decoded)) {
            $base['payment_methods'] = $decoded;
        }
    }

    return $base;
}
