<?php

return [
    /*
    |--------------------------------------------------------------------------
    | TikTok Shop API Configuration
    |--------------------------------------------------------------------------
    |
    | Configuration for TikTok Shop integration including API credentials,
    | endpoints, and OAuth settings.
    |
    */

    // TikTok Partner API credentials
    'app_key' => env('TIKTOK_APP_KEY'),
    'app_secret' => env('TIKTOK_APP_SECRET'),

    // Webhook configuration
    'webhook_secret' => env('TIKTOK_WEBHOOK_SECRET'),

    // OAuth configuration
    'oauth' => [
        'redirect_uri' => env('TIKTOK_REDIRECT_URI'),
        'auth_url' => 'https://partner.tiktokshop.com/tp/api/auth/open',
        'token_url' => 'https://partner.tiktokshop.com/tp/api/auth/token/get',
        'authorize_path' => '/tiktok/auth/authorize',
    ],

    // API Base URLs
    'api' => [
        // TikTok Open API (for sellers)
        'base_url' => 'https://open-api.tiktokglobalshop.com',

        // Sandbox environment
        'sandbox_url' => 'https://open-api-sandbox.tiktokglobalshop.com',
        'use_sandbox' => env('TIKTOK_USE_SANDBOX', false),
    ],

    // API Versions and Endpoints
    'endpoints' => [
        // Seller API
        'seller' => [
            'shops' => '/seller/202309/shops',
            'permissions' => '/seller/202309/permissions',
        ],

        // Order API
        'order' => [
            'list' => '/order/202309/orders/search',
            'detail' => '/order/202309/orders',
            'ship' => '/order/202309/orders/package',
        ],

        // Product API
        'product' => [
            'list' => '/product/202405/products',
            'detail' => '/product/202405/products/details',
            'create' => '/product/202405/products',
            'update' => '/product/202405/products',
            'delete' => '/product/202405/products',
        ],

        // Inventory API
        'inventory' => [
            'get' => '/inventory/202405/warehouses',
            'update' => '/inventory/202405/stock/increase',
            'decrease' => '/inventory/202405/stock/decrease',
        ],

        // Logistics API
        'logistics' => [
            'shipping' => '/logistics/202405/ship',
            'tracking' => '/logistics/202405/tracking',
        ],

        // Return/Refund API
        'return_refund' => [
            'list' => '/return_refund/202405/return_refund_list',
            'detail' => '/return_refund/202405/return_refund_detail',
            'reject' => '/return_refund/202405/handle',
            'approve' => '/return_refund/202405/handle',
        ],
    ],

    // Rate limiting configuration
    'rate_limits' => [
        'order_list' => 100,           // per minute
        'order_detail' => 500,         // per minute
        'product_list' => 50,          // per minute
        'inventory_update' => 100,     // per minute
        'default' => 100,              // per minute
    ],

    // Retry configuration
    'retry' => [
        'max_attempts' => 3,
        'backoff_seconds' => 60,
        'retry_on_status' => [429, 500, 502, 503, 504],
    ],

    // Sync configuration
    'sync' => [
        'order_batch_size' => 50,
        'product_batch_size' => 20,
        'inventory_batch_size' => 100,
        'max_sync_age_hours' => 24,
    ],

    // Webhook events
    'webhook_events' => [
        'order' => [
            'order_created' => 'order.created',
            'order_paid' => 'order.paid',
            'order_shipped' => 'order.shipped',
            'order_delivered' => 'order.delivered',
            'order_cancelled' => 'order.cancelled',
            'order_refund' => 'order.refund',
        ],
        'product' => [
            'product_created' => 'product.created',
            'product_updated' => 'product.updated',
            'product_deleted' => 'product.deleted',
        ],
    ],
];
