<?php

/**
 * Application defaults. Runtime overrides live in the `settings` table.
 */
return [
    'brand_name' => 'Payfa',
    'base_url' => 'https://paynow.payfa.app',
    'admin_email' => 'paypoint@payfa.app',
    'active_gateway' => 'squad', // squad | fincra
    // preload_tab | same_page | new_tab_after
    'checkout_open_mode' => 'preload_tab',
    'currency' => 'NGN',
    'callback_path' => '/callback',
    'check_path' => '/check',
    'tech_brand' => 'ByteBloom Tech LTD',
    'tech_instagram' => 'https://instagram.com/bytebloomtechltd',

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

    // Empty by default — admin can leave notices/instructions blank
    'defaults' => [
        'pay_notice' => '',
        'pay_instructions' => '',
        'check_notice' => '',
    ],
];
