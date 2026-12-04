<?php

require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/settings.php';
require_once __DIR__ . '/crypto.php';
require_once __DIR__ . '/../gateways/GatewayInterface.php';
require_once __DIR__ . '/../gateways/GatewayManager.php';
require_once __DIR__ . '/../gateways/squad/SquadGateway.php';
require_once __DIR__ . '/../gateways/fincra/FincraGateway.php';

/**
 * Ensure schema extras exist (safe to run on every request).
 */
function ensureSchema(PDO $pdo): void
{
    static $done = false;
    if ($done) {
        return;
    }
    $done = true;

    try {
        $pdo->exec("CREATE TABLE IF NOT EXISTS settings (
            setting_key VARCHAR(100) PRIMARY KEY,
            setting_value TEXT NULL,
            updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

        // Best-effort column adds for older transactions tables
        $cols = $pdo->query("SHOW COLUMNS FROM transactions")->fetchAll(PDO::FETCH_COLUMN);
        $colSet = array_flip($cols);

        if (!isset($colSet['gateway'])) {
            $pdo->exec("ALTER TABLE transactions ADD COLUMN gateway VARCHAR(32) NULL AFTER status");
        }
        if (!isset($colSet['gateway_reference'])) {
            $pdo->exec("ALTER TABLE transactions ADD COLUMN gateway_reference VARCHAR(191) NULL AFTER gateway");
        }
        if (!isset($colSet['payment_reference'])) {
            $pdo->exec("ALTER TABLE transactions ADD COLUMN payment_reference VARCHAR(191) NULL");
        }
        if (!isset($colSet['created_at'])) {
            $pdo->exec("ALTER TABLE transactions ADD COLUMN created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP");
        }
        if (!isset($colSet['updated_at'])) {
            $pdo->exec("ALTER TABLE transactions ADD COLUMN updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP");
        }
    } catch (Throwable $e) {
        // Schema may already be correct or DB user lacks ALTER; app still runs with defaults
        error_log('ensureSchema: ' . $e->getMessage());
    }
}

ensureSchema($pdo);
