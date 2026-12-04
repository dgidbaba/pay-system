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

    /**
     * All callback/webhook endpoints across registered gateways.
     * @return array<int,array{gateway:string,gateway_label:string,label:string,url:string,method:string,notes?:string}>
     */
    public static function allCallbackEndpoints(PDO $pdo): array
    {
        $baseUrl = getBaseUrl($pdo);
        $rows = [];
        foreach (self::available() as $key => $label) {
            $gateway = self::make($pdo, $key);
            foreach ($gateway->callbackEndpoints($baseUrl) as $endpoint) {
                $rows[] = array_merge([
                    'gateway' => $key,
                    'gateway_label' => $label,
                ], $endpoint);
            }
        }
        return $rows;
    }
}
