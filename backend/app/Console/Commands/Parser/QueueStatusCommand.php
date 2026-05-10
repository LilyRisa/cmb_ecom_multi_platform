<?php

namespace App\Console\Commands\Parser;

use Illuminate\Console\Command;

/**
 * QueueStatusCommand
 *
 * Check the status of the queue system.
 * Shows whether Horizon or sync mode is active.
 */
class QueueStatusCommand extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'parser:status';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Show parser queue status (Horizon vs Sync mode)';

    /**
     * Execute the console command.
     */
    public function handle(): int
    {
        $horizonEnabled = config('parser.horizon.enabled', false);
        $queueConnection = config('parser.queue_connection', 'sync');

        $this->info('===========================================');
        $this->info('        PARSER QUEUE STATUS              ');
        $this->info('===========================================');

        $this->table(
            ['Setting', 'Value'],
            [
                ['HORIZON_ENABLED', $horizonEnabled ? 'true (Redis)' : 'false (Sync)'],
                ['Queue Connection', $queueConnection],
                ['Parser Queue', config('parser.queues.parser', 'parser')],
                ['Parser Timeout', config('parser.jobs.parser.timeout', 300) . 's'],
                ['Parser Tries', config('parser.jobs.parser.tries', 3)],
            ]
        );

        $this->newLine();

        if ($horizonEnabled) {
            $this->info('Mode: HORIZON (Production with Redis)');
            $this->line('  - Run: php artisan horizon');
            $this->line('  - Dashboard: /horizon');
            $this->line('  - Monitor at: ' . config('app.url') . '/horizon');
        } else {
            $this->warn('Mode: SYNC (Development/XAMPP)');
            $this->line('  - Jobs execute immediately');
            $this->line('  - No background processing');
            $this->line('  - No dashboard available');
        }

        $this->newLine();
        $this->info('To change mode, update HORIZON_ENABLED in .env:');
        $this->line('  HORIZON_ENABLED=true  -> Use Horizon (requires Redis)');
        $this->line('  HORIZON_ENABLED=false -> Use Sync queue (XAMPP/development)');

        return Command::SUCCESS;
    }
}
