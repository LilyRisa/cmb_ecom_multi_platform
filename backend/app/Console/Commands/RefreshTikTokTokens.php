<?php

namespace App\Console\Commands;

use App\Models\TikTokShop;
use App\Services\Integration\TikTok\TikTokShopService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;

/**
 * Command to refresh expired TikTok access tokens
 * 
 * Should be scheduled to run periodically (e.g., every 5 minutes)
 * 
 * Usage:
 *   php artisan tiktok:refresh-tokens
 * 
 * Schedule example (in Kernel.php):
 *   $schedule->command('tiktok:refresh-tokens')->everyFiveMinutes();
 */
class RefreshTikTokTokens extends Command
{
    protected $signature = 'tiktok:refresh-tokens 
                            {--dry-run : Show what would be refreshed without actually refreshing}
                            {--force : Force refresh even if not needed}';

    protected $description = 'Refresh expired TikTok access tokens';

    protected TikTokShopService $tiktokService;

    public function __construct(TikTokShopService $tiktokService)
    {
        parent::__construct();
        $this->tiktokService = $tiktokService;
    }

    public function handle(): int
    {
        $this->info('Starting TikTok token refresh...');

        $dryRun = $this->option('dry-run');
        $force = $this->option('force');

        // Find shops that need token refresh
        $query = TikTokShop::active()
            ->whereNotNull('refresh_token');

        if ($force) {
            $shops = $query->get();
        } else {
            $shops = $query->needsRefresh()->get();
        }

        if ($shops->isEmpty()) {
            $this->info('No TikTok shops need token refresh.');
            return Command::SUCCESS;
        }

        $this->info("Found {$shops->count()} shop(s) to refresh.");

        $successCount = 0;
        $failCount = 0;

        $bar = $this->output->createProgressBar($shops->count());
        $bar->start();

        foreach ($shops as $shop) {
            if ($dryRun) {
                $this->line("\n  Would refresh: {$shop->shop_name} ({$shop->shop_id})");
            } else {
                $this->line("\n  Refreshing: {$shop->shop_name} ({$shop->shop_id})");

                if ($this->tiktokService->refreshToken($shop)) {
                    $this->line("    ✓ Token refreshed successfully");
                    $successCount++;
                } else {
                    $this->line("    ✗ Token refresh failed");
                    $failCount++;
                }
            }

            $bar->advance();
        }

        $bar->finish();
        $this->newLine(2);

        if ($dryRun) {
            $this->info('Dry run complete. No tokens were actually refreshed.');
        } else {
            $this->info("Refresh complete. Success: {$successCount}, Failed: {$failCount}");
        }

        // Log summary
        Log::info('TikTok token refresh completed', [
            'total' => $shops->count(),
            'success' => $successCount,
            'failed' => $failCount,
            'dry_run' => $dryRun,
        ]);

        return $failCount > 0 ? Command::FAILURE : Command::SUCCESS;
    }
}
