-- Pay-system modular gateways + admin settings
-- Safe to run multiple times where supported.

CREATE TABLE IF NOT EXISTS settings (
  setting_key VARCHAR(100) PRIMARY KEY,
  setting_value TEXT NULL,
  updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Optional seed defaults
INSERT INTO settings (setting_key, setting_value) VALUES
  ('active_gateway', 'squad'),
  ('admin_email', 'paypoint@payfa.app'),
  ('brand_name', 'Payfa'),
  ('base_url', 'https://paynow.payfa.app'),
  ('pay_notice', 'Pay only through the official checkout. Do not send money to personal accounts.'),
  ('pay_instructions', '1. Enter your full name and phone number.\n2. Tap Pay Now and complete the transfer on the checkout page.\n3. Return here and submit proof to activate.'),
  ('check_notice', 'Keep this page open until payment is confirmed, then submit proof to activate.')
ON DUPLICATE KEY UPDATE setting_key = setting_key;

-- transactions extras (run one at a time if your MySQL version lacks IF NOT EXISTS on columns)
-- ALTER TABLE transactions ADD COLUMN gateway VARCHAR(32) NULL;
-- ALTER TABLE transactions ADD COLUMN gateway_reference VARCHAR(191) NULL;
-- ALTER TABLE transactions ADD COLUMN created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP;
-- ALTER TABLE transactions ADD COLUMN updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP;
