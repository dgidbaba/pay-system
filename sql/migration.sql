-- Pay-system safe migration (additive only)
-- Prefer running from Admin → Settings → Run migration.
-- This file is the SQL equivalent for manual/ops use.
-- It does NOT drop tables, columns, or overwrite existing setting values.

CREATE TABLE IF NOT EXISTS settings (
  setting_key VARCHAR(100) PRIMARY KEY,
  setting_value TEXT NULL,
  updated_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Seed defaults only when keys are missing (no overwrite)
INSERT INTO settings (setting_key, setting_value) VALUES
  ('active_gateway', 'squad'),
  ('admin_email', 'paypoint@payfa.app'),
  ('brand_name', 'Payfa'),
  ('base_url', 'https://paynow.payfa.app'),
  ('pay_notice', 'Pay only through the official checkout. Do not send money to personal accounts.'),
  ('pay_instructions', '1. Enter your full name and phone number.\n2. Tap Pay Now and complete the transfer on the checkout page.\n3. Return here and submit proof to activate.'),
  ('check_notice', ''),
  ('checkout_open_mode', 'preload_tab')
ON DUPLICATE KEY UPDATE setting_key = setting_key;

-- Create transactions only on fresh installs.
-- If the table already exists from the old system, leave it and add missing columns below.
CREATE TABLE IF NOT EXISTS transactions (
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
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- For existing legacy tables, add only what is missing.
-- MySQL before 8.0.12 cannot do IF NOT EXISTS on columns — use Admin → Run migration instead,
-- or run each ALTER after checking SHOW COLUMNS FROM transactions;
-- ALTER TABLE transactions ADD COLUMN gateway VARCHAR(32) NULL;
-- ALTER TABLE transactions ADD COLUMN checkout_mode VARCHAR(32) NULL;
-- ALTER TABLE transactions ADD COLUMN gateway_reference VARCHAR(191) NULL;
-- ALTER TABLE transactions ADD COLUMN payment_payload LONGTEXT NULL;
-- ALTER TABLE transactions ADD COLUMN payment_reference VARCHAR(191) NULL;
-- ALTER TABLE transactions ADD COLUMN created_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP;
-- ALTER TABLE transactions ADD COLUMN updated_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP;
