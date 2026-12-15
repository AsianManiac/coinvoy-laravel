<?php

/*
|--------------------------------------------------------------------------
| Coinvoy for Laravel
|--------------------------------------------------------------------------
| Only the connection lives here and in .env. Payout wallets, coins and checkout
| options are set in the dashboard (/coinvoy by default). Values set there override
| the defaults below.
*/

return [

    // The gateway API. Nothing to set: leave COINVOY_API_URL out of .env to use the default.
    // Change it only for your own gateway or a dedicated address. Keep "/v1" off.
    'api_url' => env('COINVOY_API_URL', 'https://api.coinvoy.example'),

    // Optional for EVM coins: without a key the gateway runs "keyless" (wallets sent with
    // every payment). Required for Bitcoin. A key also gives you your own fee terms and limits.
    'api_key' => env('COINVOY_API_KEY'),

    'timeout' => (int) env('COINVOY_TIMEOUT', 15),

    /*
    | Payout wallets used until you set them in the dashboard. One EVM address receives on
    | every EVM network (Ethereum, BNB Chain, Polygon, Base, Arbitrum, ...).
    | Split payouts: "0xAAA...:70,0xBBB...:30".
    */
    'wallets' => [
        'evm' => env('COINVOY_EVM_WALLET'),
    ],

    /*
    | Bitcoin is paid to your own wallet: give its extended PUBLIC key (zpub / ypub / xpub,
    | never a ...prv key) and each payment gets the next receive address of that wallet.
    | Needs an API key and the PHP GMP extension. Also settable in the dashboard.
    | address_type only matters for plain xpub keys: p2wpkh, p2tr, p2sh-p2wpkh or p2pkh.
    */
    'bitcoin' => [
        'xpub' => env('COINVOY_BTC_XPUB'),
        'address_type' => env('COINVOY_BTC_ADDRESS_TYPE', 'p2wpkh'),
    ],

    'checkout' => [
        'currency' => env('COINVOY_CURRENCY', 'USD'),   // your shop's currency
        'fees_paid_by' => 'merchant',                   // or "customer" (adds the fees to the amount)
        'tolerance' => 0.5,                             // % underpayment accepted as paid
        'expires_in' => 60,                             // minutes the customer has to pay
        'assets' => null,                               // null = every coin the gateway offers, or ['usdt_polygon', ...]
    ],

    /*
    | Never trust a deposit address blindly: the package recomputes it from the payout terms
    | and refuses it if anything is off. The router and vault code hash are the same on every
    | chain (deterministic deployment); only change them if the gateway operator tells you.
    */
    'verify' => [
        'router' => env('COINVOY_ROUTER', '0x3D29C2e32827C9B62dde20B56320C75B5A626300'),
        'vault_init_code_hash' => env('COINVOY_VAULT_INIT_CODE_HASH', '0xf04fb1fc9be6d495c5966668c4c833a0773588b995c89d9083342ddd8e2e28f6'),
        'max_fee_percent' => (float) env('COINVOY_MAX_FEE_PERCENT', 1.0),           // refuse terms charging more
        'max_network_fee_percent' => (float) env('COINVOY_MAX_NETWORK_FEE_PERCENT', 5.0), // of the payment amount
    ],

    'webhook' => [
        'path' => 'coinvoy/webhook',
        'tolerance' => 300,   // seconds a signature stays valid
    ],

    // Customer payment page (works without your layout; publish the views to restyle).
    'pay_page' => [
        'path' => 'coinvoy/pay',
        'middleware' => ['web'],
    ],

    'dashboard' => [
        'enabled' => true,
        'path' => 'coinvoy',
        'middleware' => ['web', 'auth'],
        // Who may open it outside local development. Or define the "viewCoinvoy" gate yourself.
        'emails' => array_filter(explode(',', (string) env('COINVOY_DASHBOARD_EMAILS', ''))),
    ],

    'mail' => [
        'customer' => true,                               // "payment received" to the customer
        'admin' => env('COINVOY_ADMIN_EMAIL'),            // copy of every paid order, or null
    ],

    // Table names: {prefix}payments, {prefix}webhook_events, {prefix}settings.
    'table_prefix' => 'coinvoy_',

    'brand' => 'Coinvoy',
];
