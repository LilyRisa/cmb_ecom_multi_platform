<?php

namespace App\Console\Commands\Parser;

use Illuminate\Console\Command;

/**
 * QueueStartCommand
 *
 * Start the queue worker based on HORIZON_ENABLED setting.
 *
 * HORIZON_ENABLED=true  -> Start Horizon supervisor
 * HORIZON_ENABLED=false -> Show message that jobs run synchronously
 */
class QueueStartCommand extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'parser:start {--force : Force start even if Horizon is disabled}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Start the parser queue worker';

    /**
     * Execute the console command.
     */
    public function handle(): int
    {
        $horizonEnabled = config('parser.horizon.enabled', false);

        if (!$horizonEnabled && !$this->option('force')) {
            $this->warn('Horizon is not enabled (HORIZON_ENABLED=false)');
            $this->newLine();
            $this->info('Jobs are running in SYNC mode.');
            $this->line('  - Jobs execute immediately when dispatched');
            $this->line('  - No background worker needed');
            $this->line('');
            $this->info('To enable Horizon mode:');
            $this->line('  1. Make sure Redis is running');
            $this->line('  2. Set HORIZON_ENABLED=true in .env');
            $this->line('  3. Run: php artisan parser:start --force');
            $this->newLine();

            return Command::SUCCESS;
        }

        $this->info('Starting Horizon...');
        $this->line('');

        $this->call('horizon');

        return Command::SUCCESS;
    }
}
