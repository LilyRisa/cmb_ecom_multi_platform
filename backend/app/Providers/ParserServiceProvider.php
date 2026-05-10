<?php

namespace App\Providers;

use App\Services\Parser\ParserService;
use Illuminate\Support\ServiceProvider;

/**
 * ParserServiceProvider
 *
 * This provider handles the parser queue system configuration.
 * It registers the parser service and sets up queue behavior
 * based on HORIZON_ENABLED environment variable.
 *
 * HORIZON_ENABLED=true  -> Use Redis queue with Horizon (production)
 * HORIZON_ENABLED=false -> Use sync queue (development/XAMPP)
 */
class ParserServiceProvider extends ServiceProvider
{
    /**
     * Register services.
     */
    public function register(): void
    {
        // Merge parser configuration
        $this->mergeConfigFrom(
            __DIR__ . '/../../config/parser.php',
            'parser'
        );

        // Register ParserService as singleton
        $this->app->singleton(ParserService::class, function ($app) {
            return new ParserService(
                horizonEnabled: $this->isHorizonEnabled(),
                queueConnection: config('parser.queue_connection', 'sync')
            );
        });
    }

    /**
     * Bootstrap services.
     */
    public function boot(): void
    {
        // Publish configuration file
        $this->publishes([
            __DIR__ . '/../../config/parser.php' => config_path('parser.php'),
        ], 'parser-config');

        // Set queue connection based on HORIZON_ENABLED
        $this->configureQueueConnection();
    }

    /**
     * Check if Horizon is enabled.
     */
    protected function isHorizonEnabled(): bool
    {
        return filter_var(
            env('HORIZON_ENABLED', false),
            FILTER_VALIDATE_BOOLEAN
        );
    }

    /**
     * Configure the queue connection based on HORIZON_ENABLED.
     *
     * This ensures that when HORIZON_ENABLED=true, the app uses Redis.
     * When HORIZON_ENABLED=false, the app uses sync queue.
     */
    protected function configureQueueConnection(): void
    {
        $connection = $this->isHorizonEnabled() ? 'redis' : 'sync';

        config(['queue.default' => $connection]);
    }
}
