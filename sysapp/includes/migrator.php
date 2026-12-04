<?php

/**
 * Safe, additive-only schema migrator.
 * Never drops tables/columns, never rewrites existing setting values,
 * never deletes transaction rows.
 */

function migratorExpectedSettingsDefaults(): array
{
    $config = appConfig();
    return [
        'active_gateway' => $config['active_gateway'] ?? 'squad',
        'admin_email' => $config['admin_email'] ?? 'paypoint@payfa.app',
        'brand_name' => $config['brand_name'] ?? 'Payfa',
        'base_url' => $config['base_url'] ?? 'https://paynow.payfa.app',
        'pay_notice' => $config['defaults']['pay_notice'] ?? '',
        'pay_instructions' => $config['defaults']['pay_instructions'] ?? '',
        'check_notice' => $config['defaults']['check_notice'] ?? '',
        'checkout_open_mode' => $config['checkout_open_mode'] ?? 'preload_tab',
    ];
}

/**
 * Columns required on transactions for the current app.
 * definition = SQL fragment used only when adding a missing column.
 */
function migratorExpectedTransactionColumns(): array
{
    return [
        'transaction_id' => [
            'definition' => "VARCHAR(64) NOT NULL",
            'required' => true,
            'create_only' => true, // do not ALTER-add if somehow missing on legacy weird schemas without rebuilding
        ],
        'project_name' => [
            'definition' => "VARCHAR(191) NULL",
            'required' => true,
        ],
        'amount' => [
            'definition' => "INT NULL",
            'required' => true,
        ],
        'name' => [
            'definition' => "VARCHAR(191) NULL",
            'required' => true,
        ],
        'phone' => [
            'definition' => "VARCHAR(64) NULL",
            'required' => true,
        ],
        'status' => [
            'definition' => "VARCHAR(32) NULL DEFAULT 'pending'",
            'required' => true,
        ],
        'link' => [
            'definition' => "TEXT NULL",
            'required' => true,
        ],
        'payment_reference' => [
            'definition' => "VARCHAR(191) NULL",
            'required' => true,
            'after' => null,
        ],
        'gateway' => [
            'definition' => "VARCHAR(32) NULL",
            'required' => true,
            'after' => 'status',
        ],
        'gateway_reference' => [
            'definition' => "VARCHAR(191) NULL",
            'required' => true,
            'after' => 'gateway',
        ],
        'created_at' => [
            'definition' => "TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP",
            'required' => true,
        ],
        'updated_at' => [
            'definition' => "TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP",
            'required' => true,
        ],
        'payment_payload' => [
            'definition' => "LONGTEXT NULL",
            'required' => true,
            'after' => 'gateway_reference',
        ],
        'checkout_mode' => [
            'definition' => "VARCHAR(32) NULL",
            'required' => true,
            'after' => 'gateway',
        ],
    ];
}

function migratorTableExists(PDO $pdo, string $table): bool
{
    $stmt = $pdo->prepare(
        'SELECT COUNT(*) FROM information_schema.tables
         WHERE table_schema = DATABASE() AND table_name = ?'
    );
    $stmt->execute([$table]);
    return (int) $stmt->fetchColumn() > 0;
}

function migratorColumnMap(PDO $pdo, string $table): array
{
    if (!migratorTableExists($pdo, $table)) {
        return [];
    }
    $cols = $pdo->query('SHOW COLUMNS FROM `' . str_replace('`', '``', $table) . '`')->fetchAll(PDO::FETCH_ASSOC);
    $map = [];
    foreach ($cols as $col) {
        $map[$col['Field']] = $col;
    }
    return $map;
}

function migratorInspectSchema(PDO $pdo): array
{
    $settingsExists = migratorTableExists($pdo, 'settings');
    $txExists = migratorTableExists($pdo, 'transactions');
    $txCols = $txExists ? migratorColumnMap($pdo, 'transactions') : [];
    $expectedCols = migratorExpectedTransactionColumns();

    $missingCols = [];
    $presentCols = [];
    foreach ($expectedCols as $name => $meta) {
        if (isset($txCols[$name])) {
            $presentCols[] = $name;
        } else {
            $missingCols[] = $name;
        }
    }

    $settingKeys = [];
    $missingSettings = [];
    if ($settingsExists) {
        try {
            $rows = $pdo->query('SELECT setting_key FROM settings')->fetchAll(PDO::FETCH_COLUMN);
            $settingKeys = array_map('strval', $rows ?: []);
        } catch (Throwable $e) {
            $settingKeys = [];
        }
        foreach (array_keys(migratorExpectedSettingsDefaults()) as $key) {
            if (!in_array($key, $settingKeys, true)) {
                $missingSettings[] = $key;
            }
        }
    } else {
        $missingSettings = array_keys(migratorExpectedSettingsDefaults());
    }

    $ready = $settingsExists && $txExists && count($missingCols) === 0;

    return [
        'ready' => $ready,
        'settings_table' => $settingsExists,
        'transactions_table' => $txExists,
        'transaction_columns_present' => $presentCols,
        'transaction_columns_missing' => $missingCols,
        'settings_keys_present' => $settingKeys,
        'settings_keys_missing' => $missingSettings,
        'extra_transaction_columns' => array_values(array_diff(array_keys($txCols), array_keys($expectedCols))),
    ];
}

function migratorAddColumn(PDO $pdo, string $table, string $column, array $meta): array
{
    $definition = $meta['definition'];
    $after = $meta['after'] ?? null;
    $tableSql = '`' . str_replace('`', '``', $table) . '`';
    $columnSql = '`' . str_replace('`', '``', $column) . '`';

    $sql = "ALTER TABLE {$tableSql} ADD COLUMN {$columnSql} {$definition}";
    if ($after) {
        $cols = migratorColumnMap($pdo, $table);
        if (isset($cols[$after])) {
            $sql .= ' AFTER `' . str_replace('`', '``', $after) . '`';
        }
    }

    try {
        $pdo->exec($sql);
        return ['ok' => true, 'action' => 'added', 'detail' => "Added column {$table}.{$column}"];
    } catch (Throwable $e) {
        // Retry without AFTER placement if that was the issue
        if ($after) {
            try {
                $pdo->exec("ALTER TABLE {$tableSql} ADD COLUMN {$columnSql} {$definition}");
                return ['ok' => true, 'action' => 'added', 'detail' => "Added column {$table}.{$column} (no AFTER)"];
            } catch (Throwable $e2) {
                return ['ok' => false, 'action' => 'failed', 'detail' => "Failed adding {$table}.{$column}: " . $e2->getMessage()];
            }
        }
        return ['ok' => false, 'action' => 'failed', 'detail' => "Failed adding {$table}.{$column}: " . $e->getMessage()];
    }
}

/**
 * @return array{ok:bool,ready:bool,steps:array<int,array>,inspect:array,summary:string}
 */
function runSafeMigration(PDO $pdo): array
{
    $steps = [];
    $failed = 0;

    // 1) settings table
    try {
        if (!migratorTableExists($pdo, 'settings')) {
            $pdo->exec(
                "CREATE TABLE settings (
                    setting_key VARCHAR(100) PRIMARY KEY,
                    setting_value TEXT NULL,
                    updated_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4"
            );
            $steps[] = ['ok' => true, 'action' => 'created', 'detail' => 'Created table settings'];
        } else {
            $steps[] = ['ok' => true, 'action' => 'skipped', 'detail' => 'Table settings already exists (left untouched)'];
        }
    } catch (Throwable $e) {
        $failed++;
        $steps[] = ['ok' => false, 'action' => 'failed', 'detail' => 'Could not ensure settings table: ' . $e->getMessage()];
    }

    // 2) seed missing settings only (never overwrite existing values)
    if (migratorTableExists($pdo, 'settings')) {
        $defaults = migratorExpectedSettingsDefaults();
        $existing = [];
        try {
            $existing = $pdo->query('SELECT setting_key FROM settings')->fetchAll(PDO::FETCH_COLUMN) ?: [];
            $existing = array_map('strval', $existing);
        } catch (Throwable $e) {
            $existing = [];
        }

        $insert = $pdo->prepare(
            'INSERT INTO settings (setting_key, setting_value) VALUES (?, ?)
             ON DUPLICATE KEY UPDATE setting_key = setting_key'
        );

        foreach ($defaults as $key => $value) {
            if (in_array($key, $existing, true)) {
                $steps[] = ['ok' => true, 'action' => 'skipped', 'detail' => "Setting `{$key}` already set (not overwritten)"];
                continue;
            }
            try {
                $insert->execute([$key, $value]);
                $steps[] = ['ok' => true, 'action' => 'seeded', 'detail' => "Seeded setting `{$key}`"];
            } catch (Throwable $e) {
                $failed++;
                $steps[] = ['ok' => false, 'action' => 'failed', 'detail' => "Failed seeding `{$key}`: " . $e->getMessage()];
            }
        }
    }

    // 3) transactions table — create only if missing; otherwise add missing columns only
    try {
        if (!migratorTableExists($pdo, 'transactions')) {
            $pdo->exec(
                "CREATE TABLE transactions (
                    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
                    transaction_id VARCHAR(64) NOT NULL,
                    project_name VARCHAR(191) NULL,
                    amount INT NULL,
                    name VARCHAR(191) NULL,
                    phone VARCHAR(64) NULL,
                    status VARCHAR(32) NULL DEFAULT 'pending',
                    gateway VARCHAR(32) NULL,
                    checkout_mode VARCHAR(32) NULL,
                    gateway_reference VARCHAR(191) NULL,
                    payment_payload LONGTEXT NULL,
                    payment_reference VARCHAR(191) NULL,
                    link TEXT NULL,
                    created_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
                    updated_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                    UNIQUE KEY uniq_transaction_id (transaction_id)
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4"
            );
            $steps[] = ['ok' => true, 'action' => 'created', 'detail' => 'Created table transactions (new install)'];
        } else {
            $steps[] = ['ok' => true, 'action' => 'skipped', 'detail' => 'Table transactions already exists (data preserved)'];

            $cols = migratorColumnMap($pdo, 'transactions');
            foreach (migratorExpectedTransactionColumns() as $column => $meta) {
                if (isset($cols[$column])) {
                    $steps[] = ['ok' => true, 'action' => 'skipped', 'detail' => "Column transactions.{$column} already present"];
                    continue;
                }

                // Do not invent a new primary business key on a live legacy table
                if (!empty($meta['create_only'])) {
                    $failed++;
                    $steps[] = [
                        'ok' => false,
                        'action' => 'failed',
                        'detail' => "Required column transactions.{$column} is missing and cannot be auto-added safely. Add it manually.",
                    ];
                    continue;
                }

                $result = migratorAddColumn($pdo, 'transactions', $column, $meta);
                $steps[] = $result;
                if (!$result['ok']) {
                    $failed++;
                }
            }
        }
    } catch (Throwable $e) {
        $failed++;
        $steps[] = ['ok' => false, 'action' => 'failed', 'detail' => 'Could not ensure transactions table: ' . $e->getMessage()];
    }

    $inspect = migratorInspectSchema($pdo);
    $ok = $failed === 0 && !empty($inspect['ready']);

    if ($ok) {
        $summary = 'Migration complete. Schema is ready. Existing data was not modified.';
    } elseif ($failed === 0 && empty($inspect['ready'])) {
        $summary = 'Migration ran without SQL errors, but some required pieces are still missing. Review the steps below.';
    } else {
        $summary = "Migration finished with {$failed} failure(s). Existing tables/rows were not dropped. Fix DB permissions or missing required columns, then run again.";
    }

    return [
        'ok' => $ok,
        'ready' => !empty($inspect['ready']),
        'steps' => $steps,
        'inspect' => $inspect,
        'summary' => $summary,
    ];
}

/**
 * Quiet best-effort ensure used on every request.
 */
function ensureSchema(PDO $pdo): void
{
    static $done = false;
    if ($done) {
        return;
    }
    $done = true;

    try {
        runSafeMigration($pdo);
    } catch (Throwable $e) {
        error_log('ensureSchema: ' . $e->getMessage());
    }
}
