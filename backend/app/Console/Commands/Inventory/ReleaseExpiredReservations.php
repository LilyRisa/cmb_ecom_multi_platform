<?php

namespace App\Console\Commands;

use App\Jobs\Inventory\ProcessExpiredReservations;
use Illuminate\Console\Command;

class ReleaseExpiredReservations extends Command
{
    protected $signature = 'inventory:release-expired
                            {--tenant= : Specific tenant ID to process}
                            {--timeout=30 : Reservation timeout in minutes}';

    protected $description = 'Release stock reservations that have exceeded their timeout';

    public function handle(): int
    {
        $tenantId = $this->option('tenant');
        $timeoutMinutes = (int) $this->option('timeout');

        $this->info("Processing expired stock reservations (timeout: {$timeoutMinutes} minutes)...");

        ProcessExpiredReservations::dispatch($tenantId, $timeoutMinutes);

        $this->info('Job dispatched to queue for processing.');

        return Command::SUCCESS;
    }
}
