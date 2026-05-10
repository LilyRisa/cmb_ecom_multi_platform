<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Parser Queue Configuration
    |--------------------------------------------------------------------------
    |
    | This file configures the parser queue system that supports both
    | Laravel Horizon (production with Redis) and sync queue (development/XAMPP).
    |
    | Set HORIZON_ENABLED=true in production with Redis
    | Set HORIZON_ENABLED=false (or leave) for XAMPP/development (sync queue)
    |
    */

    /*
    |--------------------------------------------------------------------------
    | Queue Connection Settings
    |--------------------------------------------------------------------------
    |
    | When HORIZON_ENABLED is true, uses Redis with Horizon for:
    | - Better performance
    | - Job monitoring dashboard
    | - Automatic retries
    | - Metrics and insights
    |
    | When HORIZON_ENABLED is false, uses sync queue:
    | - Works on XAMPP without Redis
    | - Jobs execute immediately
    | - No background processing
    |
    */

    'queue_connection' => env('HORIZON_ENABLED', false) ? 'redis' : 'sync',

    /*
    |--------------------------------------------------------------------------
    | Horizon Configuration
    |--------------------------------------------------------------------------
    */

    'horizon' => [
        'enabled' => env('HORIZON_ENABLED', false),

        // Queue balancing strategy: 'auto', 'simple', or 'balanced'
        'balance' => env('HORIZON_BALANCE', 'auto'),

        // Maximum processes per supervisor
        'max_processes' => env('HORIZON_MAX_PROCESSES', 3),

        // Memory limit per worker (MB)
        'memory_limit' => env('HORIZON_MEMORY_LIMIT', 128),

        // Job timeout (seconds)
        'timeout' => env('HORIZON_TIMEOUT', 60),

        // Number of retries
        'tries' => env('HORIZON_TRIES', 3),
    ],

    /*
    |--------------------------------------------------------------------------
    | Parser Job Settings
    |--------------------------------------------------------------------------
    */

    'jobs' => [
        // Parser-specific queue settings
        'parser' => [
            'timeout' => 300,      // 5 minutes
            'tries' => 3,
            'maxExceptions' => 2,
        ],

        // Sync job settings (for sync queue mode)
        'sync' => [
            'timeout' => 60,
            'tries' => 1,
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Queue Names
    |--------------------------------------------------------------------------
    */

    'queues' => [
        'default' => env('QUEUE_DEFAULT', 'default'),
        'parser' => env('QUEUE_PARSER', 'parser'),
        'sync' => env('QUEUE_SYNC', 'sync'),
        'high' => env('QUEUE_HIGH', 'high'),
        'low' => env('QUEUE_LOW', 'low'),
    ],

    /*
    |--------------------------------------------------------------------------
    | Redis Configuration (for Horizon)
    |--------------------------------------------------------------------------
    */

    'redis' => [
        'connection' => 'default',
        'prefix' => env('HORIZON_PREFIX', 'cmb_horizon:'),
    ],

    /*
    |--------------------------------------------------------------------------
    | Retry Configuration
    |--------------------------------------------------------------------------
    */

    'retry' => [
        // Delay between retries (seconds)
        'delay' => [
            'parser' => 60,      // 1 minute
            'default' => 30,     // 30 seconds
        ],

        // Maximum attempts
        'max_attempts' => [
            'parser' => 3,
            'default' => 3,
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Monitoring
    |--------------------------------------------------------------------------
    */

    'monitoring' => [
        // Enable detailed logging
        'log_jobs' => env('PARSER_LOG_JOBS', false),

        // Enable job metrics (only when Horizon is enabled)
        'metrics' => env('PARSER_METRICS', false),
    ],
];
