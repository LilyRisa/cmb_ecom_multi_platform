<?php

namespace App\Jobs;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;

/**
 * ParseDataJob
 *
 * Sample job for parsing data.
 * Works with both Horizon (Redis) and sync queue modes.
 *
 * Usage:
 *   // When HORIZON_ENABLED=true (production with Redis):
 *   ParseDataJob::dispatch($data)->onQueue('parser');
 *
 *   // When HORIZON_ENABLED=false (XAMPP/development):
 *   ParseDataJob::dispatchSync($data);
 *
 * To run jobs:
 *   - Horizon mode: php artisan horizon
 *   - Sync mode: Jobs execute immediately when dispatched
 */
class ParseDataJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    /**
     * The number of times the job may be attempted.
     *
     * Note: In sync mode, tries is always 1 regardless of this value.
     *
     * @var int
     */
    public $tries;

    /**
     * The number of seconds the job can run before timing out.
     *
     * @var int
     */
    public $timeout;

    /**
     * The data to parse.
     *
     * @var array
     */
    public array $data;

    /**
     * Create a new job instance.
     *
     * @param array $data The data to parse
     */
    public function __construct(array $data)
    {
        $this->data = $data;
        $this->tries = config('parser.jobs.parser.tries', 3);
        $this->timeout = config('parser.jobs.parser.timeout', 300);
    }

    /**
     * Execute the job.
     *
     * @return void
     */
    public function handle(): void
    {
        Log::info('ParseDataJob started', [
            'data' => $this->data,
            'attempt' => $this->attempts(),
        ]);

        try {
            // Your parsing logic here
            $this->parseData();

            Log::info('ParseDataJob completed successfully', [
                'data' => $this->data,
            ]);
        } catch (\Exception $e) {
            Log::error('ParseDataJob failed', [
                'error' => $e->getMessage(),
                'data' => $this->data,
            ]);

            throw $e;
        }
    }

    /**
     * Parse the data.
     *
     * Override this method in your actual implementation.
     *
     * @return void
     */
    protected function parseData(): void
    {
        // TODO: Implement actual parsing logic
        // Example:
        // - Parse CSV/Excel files
        // - Parse JSON/XML data
        // - Parse HTML content
        // - Parse API responses

        // Simulate processing time
        if (config('parser.queue_connection') === 'sync') {
            // In sync mode, keep it fast
            usleep(100000); // 0.1 seconds
        } else {
            // In Horizon mode, can handle longer tasks
            sleep(1);
        }
    }

    /**
     * Handle a job failure.
     *
     * @param \Throwable $exception
     * @return void
     */
    public function failed(\Throwable $exception): void
    {
        Log::error('ParseDataJob permanently failed', [
            'error' => $exception->getMessage(),
            'data' => $this->data,
            'attempts' => $this->attempts(),
        ]);
    }

    /**
     * Get the tags that should be assigned to the job.
     *
     * Only works with Horizon.
     *
     * @return array
     */
    public function tags(): array
    {
        return ['parser', 'parse-data'];
    }
}
