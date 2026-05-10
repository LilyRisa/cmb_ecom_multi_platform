<?php

namespace App\Traits;

use Illuminate\Support\Facades\Log;

/*
|--------------------------------------------------------------------------
| HasParserQueue Trait
|--------------------------------------------------------------------------
|
| This trait provides methods to dispatch jobs that work with both
| Horizon (Redis) and sync queue modes. It respects the HORIZON_ENABLED
| environment variable.
|
| Usage:
|   use HasParserQueue;
|
|   // Dispatch a job
|   $this->dispatchToParser(new ParseDataJob($data));
|
*/

trait HasParserQueue
{
    /**
     * Get the queue connection based on HORIZON_ENABLED setting.
     */
    protected function getQueueConnection(): string
    {
        return config('parser.queue_connection', 'sync');
    }

    /**
     * Check if Horizon is enabled.
     */
    protected function isHorizonEnabled(): bool
    {
        return config('parser.horizon.enabled', false);
    }

    /**
     * Dispatch a job to the parser queue.
     *
     * @param  \Illuminate\Contracts\Queue\Job  $job
     * @param  string  $queue
     * @return mixed
     */
    protected function dispatchToParser($job, string $queue = 'parser')
    {
        if ($this->isHorizonEnabled()) {
            return $job->onQueue($queue);
        }

        return $job->onQueue($queue);
    }

    /**
     * Dispatch a job synchronously (bypasses queue).
     *
     * @param  \Illuminate\Contracts\Queue\Job  $job
     * @return mixed
     */
    protected function dispatchToParserSync($job)
    {
        return dispatch_sync($job);
    }

    /**
     * Dispatch a job with delay.
     *
     * @param  \Illuminate\Contracts\Queue\Job  $job
     * @param  int  $delay  Delay in seconds
     * @param  string  $queue
     * @return mixed
     */
    protected function dispatchWithDelay($job, int $delay, string $queue = 'parser')
    {
        if ($this->isHorizonEnabled()) {
            return $job->delay($delay)->onQueue($queue);
        }

        // For sync queue, no delay supported - execute immediately
        return $job;
    }

    /**
     * Get timeout for parser jobs.
     */
    protected function getParserTimeout(): int
    {
        return $this->isHorizonEnabled()
            ? config('parser.jobs.parser.timeout', 300)
            : config('parser.jobs.sync.timeout', 60);
    }

    /**
     * Get retry count for parser jobs.
     */
    protected function getParserTries(): int
    {
        return $this->isHorizonEnabled()
            ? config('parser.jobs.parser.tries', 3)
            : config('parser.jobs.sync.tries', 1);
    }

    /**
     * Log job dispatch for monitoring.
     *
     * @param  string  $jobClass
     * @param  array  $data
     * @param  string  $queue
     */
    protected function logJobDispatch(string $jobClass, array $data = [], string $queue = 'parser'): void
    {
        if (! config('parser.monitoring.log_jobs', false)) {
            return;
        }

        Log::info('Parser job dispatched', [
            'job' => $jobClass,
            'queue' => $queue,
            'horizon_enabled' => $this->isHorizonEnabled(),
            'connection' => $this->getQueueConnection(),
            'data' => $data,
        ]);
    }
}
