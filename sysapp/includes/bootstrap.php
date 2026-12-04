<?php

require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/settings.php';
require_once __DIR__ . '/crypto.php';
require_once __DIR__ . '/migrator.php';
require_once __DIR__ . '/../gateways/GatewayInterface.php';
require_once __DIR__ . '/../gateways/GatewayManager.php';
require_once __DIR__ . '/../gateways/squad/SquadGateway.php';
require_once __DIR__ . '/../gateways/fincra/FincraGateway.php';

// Best-effort additive schema ensure (never drops or rewrites existing data)
ensureSchema($pdo);
