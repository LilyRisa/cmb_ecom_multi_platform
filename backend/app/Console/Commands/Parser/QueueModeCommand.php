<?php

namespace App\Console\Commands\Parser;

use Illuminate\Console\Command;

/**
 * QueueModeCommand
 *
 * Toggle between Horizon and Sync queue modes.
 * Updates HORIZON_ENABLED in .env file.
 */
class QueueModeCommand extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'parser:mode
                            {mode? : The mode to set (horizon|sync)}
                            {--show : Show current mode without changing}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Toggle between Horizon (redis) and Sync queue modes';

    /**
     * Execute the console command.
     */
    public function handle(): int
    {
        if ($this->option('show')) {
            return $this->showCurrentMode();
        }

        $mode = $this->argument('mode');

        if (!$mode) {
            $this->error('Missing mode argument');
            $this->line('');
            $this->info('Usage:');
            $this->line('  php artisan parser:mode horizon  # Enable Horizon (requires Redis)');
            $this->line('  php artisan parser:mode sync    # Disable Horizon (sync queue for XAMPP)');
            $this->line('  php artisan parser:mode --show  # Show current mode');

            return Command::FAILURE;
        }

        $mode = strtolower($mode);

        if (!in_array($mode, ['horizon', 'sync'])) {
            $this->error('Invalid mode. Use "horizon" or "sync"');
            $this->line('');
            $this->info('Usage:');
            $this->line('  php artisan parser:mode horizon  # Enable Horizon (requires Redis)');
            $this->line('  php artisan parser:mode sync    # Disable Horizon (sync queue for XAMPP)');
            $this->line('  php artisan parser:mode --show  # Show current mode');

            return Command::FAILURE;
        }

        return $this->setMode($mode);
    }

    /**
     * Show current queue mode.
     */
    protected function showCurrentMode(): int
    {
        $horizonEnabled = config('parser.horizon.enabled', false);

        $this->info('Current Queue Mode: ' . ($horizonEnabled ? 'HORIZON' : 'SYNC'));
        $this->newLine();
        $this->table(
            ['Setting', 'Current Value'],
            [
                ['HORIZON_ENABLED', $horizonEnabled ? 'true' : 'false'],
                ['QUEUE_CONNECTION', config('parser.queue_connection', 'sync')],
            ]
        );

        return Command::SUCCESS;
    }

    /**
     * Set the queue mode.
     */
    protected function setMode(string $mode): int
    {
        $envFile = base_path('.env');
        $envContent = file_get_contents($envFile);

        $newValue = $mode === 'horizon' ? 'true' : 'false';

        // Update or add HORIZON_ENABLED
        if (preg_match('/^HORIZON_ENABLED=/m', $envContent)) {
            $envContent = preg_replace(
                '/^HORIZON_ENABLED=.*/m',
                'HORIZON_ENABLED=' . $newValue,
                $envContent
            );
        } else {
            $envContent .= "\nHORIZON_ENABLED=" . $newValue;
        }

        // Also update QUEUE_CONNECTION
        $queueConnection = $mode === 'horizon' ? 'redis' : 'sync';
        if (preg_match('/^QUEUE_CONNECTION=/m', $envContent)) {
            $envContent = preg_replace(
                '/^QUEUE_CONNECTION=.*/m',
                'QUEUE_CONNECTION=' . $queueConnection,
                $envContent
            );
        }

        file_put_contents($envFile, $envContent);

        // Clear config cache
        $this->call('config:clear');

        $this->info('Queue mode updated to: ' . strtoupper($mode));
        $this->newLine();

        if ($mode === 'horizon') {
            $this->info('Horizon mode enabled. Requirements:');
            $this->line('  - Redis server must be running');
            $this->line('  - Run: php artisan horizon');
            $this->line('  - Dashboard: /horizon');
        } else {
            $this->warn('Sync mode enabled. Jobs will run immediately.');
            $this->line('  - No Redis required');
            $this->line('  - Works on XAMPP without additional setup');
        }

        return Command::SUCCESS;
    }
}
