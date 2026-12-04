<?php

class GatewayManager
{
    public static function make(PDO $pdo, ?string $name = null): GatewayInterface
    {
        $name = $name ? strtolower($name) : getActiveGatewayName($pdo);
        $config = getGatewayRuntimeConfig($pdo, $name);

        switch ($name) {
            case 'fincra':
                return new FincraGateway($config);
            case 'squad':
            default:
                return new SquadGateway($config);
        }
    }

    public static function available(): array
    {
        return [
            'squad' => 'Squad',
            'fincra' => 'Fincra',
        ];
    }
}
