<?php

require_once __DIR__ . '/../includes/bootstrap.php';

if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}

function adminPassword(PDO $pdo): string
{
    $fromDb = getSetting($pdo, 'admin_password', null);
    if ($fromDb !== null && $fromDb !== '') {
        return (string) $fromDb;
    }
    return (string) appConfig()['admin_password'];
}

function requireAdmin(): void
{
    if (empty($_SESSION['admin_ok'])) {
        header('Location: /admin/?page=login');
        exit;
    }
}

function attemptLogin(PDO $pdo, string $password): bool
{
    $expected = adminPassword($pdo);
    if (hash_equals($expected, $password)) {
        $_SESSION['admin_ok'] = true;
        return true;
    }
    return false;
}

function logoutAdmin(): void
{
    $_SESSION = [];
    if (ini_get('session.use_cookies')) {
        $params = session_get_cookie_params();
        setcookie(session_name(), '', time() - 42000, $params['path'], $params['domain'], $params['secure'], $params['httponly']);
    }
    session_destroy();
}
