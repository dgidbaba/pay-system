<?php

/**
 * Application defaults. Runtime overrides live in the `settings` table.
 */
return [
    'brand_name' => 'Payfa',
    'base_url' => 'https://paynow.payfa.app',
    'admin_email' => 'paypoint@payfa.app',
    'active_gateway' => 'squad', // squad | fincra
    'currency' => 'NGN',
    'callback_path' => '/callback',
    'check_path' => '/check',

    // Shared secret used to sign encrypted payment links
    'link_secret' => '797d1cd56c22a62b9b0ac22ac194deab8e30a2de69329e16e979969568742dab',

    // Admin login (change in settings after first login if desired)
    'admin_password' => 'PayfaAdmin2026!',

    'gateways' => [
        'squad' => [
            'secret_key' => 'sk_5a41c8fcc8f21c4a08f0ea34208e03404ecda0b4',
            'base_url' => 'https://api-d.squadco.com',
            'payment_channels' => ['transfer'],
        ],
        'fincra' => [
            'api_key' => '',          // placeholder — set in admin settings
            'public_key' => '',
            'business_id' => '',
            'webhook_secret' => '',
            'base_url' => 'https://api.fincra.com',
            'payment_methods' => ['bank_transfer'],
            'fee_bearer' => 'business',
        ],
    ],

    'defaults' => [
        'pay_notice' => 'Pay only through the official checkout. Do not send money to personal accounts.',
        'pay_instructions' => "1. Enter your full name and phone number.\n2. Tap Pay Now and complete the transfer on the checkout page.\n3. Return here and submit proof to activate.",
        'check_notice' => 'Keep this page open until payment is confirmed, then submit proof to activate.',
    ],
];
