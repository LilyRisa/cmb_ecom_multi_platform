<?php

namespace App\Services\Parser;

/**
 * ParserService
 *
 * Service class for managing data parsing operations.
 * Supports both Horizon (Redis) and sync queue modes.
 *
 * HORIZON_ENABLED=true  -> Uses Redis queue with Horizon
 * HORIZON_ENABLED=false -> Uses sync queue (for XAMPP/development)
 */
class ParserService
{
    protected bool $horizonEnabled;
    protected string $queueConnection;

    public function __construct(bool $horizonEnabled = false, string $queueConnection = 'sync')
    {
        $this->horizonEnabled = $horizonEnabled;
        $this->queueConnection = $queueConnection;
    }

    /**
     * Check if Horizon is enabled.
     */
    public function isHorizonEnabled(): bool
    {
        return $this->horizonEnabled;
    }

    /**
     * Get the current queue connection.
     */
    public function getQueueConnection(): string
    {
        return $this->queueConnection;
    }

    /**
     * Get the parser queue name.
     */
    public function getParserQueue(): string
    {
        return config('parser.queues.parser', 'parser');
    }

    /**
     * Get parser job timeout based on mode.
     */
    public function getParserTimeout(): int
    {
        return $this->horizonEnabled
            ? config('parser.jobs.parser.timeout', 300)
            : config('parser.jobs.sync.timeout', 60);
    }

    /**
     * Get parser job retry count.
     */
    public function getParserTries(): int
    {
        return $this->horizonEnabled
            ? config('parser.jobs.parser.tries', 3)
            : config('parser.jobs.sync.tries', 1);
    }

    /**
     * Check if job metrics are enabled.
     */
    public function hasMetrics(): bool
    {
        return $this->horizonEnabled && config('parser.monitoring.metrics', false);
    }
}
