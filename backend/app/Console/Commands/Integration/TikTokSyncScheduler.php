<?php

namespace App\Console\Commands\Integration;

use App\Models\Store;
use App\Jobs\Integration\SyncTikTokOrders;
use App\Jobs\Integration\SyncTikTokProducts;
use App\Jobs\Integration\SyncTikTokInventory;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;

class TikTokSyncScheduler extends Command
{
    protected $signature = 'tiktok:sync
                            {action : The sync action (orders, products, inventory, all)}
                            {--store= : Specific store ID to sync}
                            {--since= : Sync since date (ISO 8601)}';

    protected $description = 'Sync data with TikTok (orders, products, inventory)';

    public function handle(): int
    {
        $action = $this->argument('action');
        $storeId = $this->option('store');
        $since = $this->option('since');

        if (!in_array($action, ['orders', 'products', 'inventory', 'all'])) {
            $this->error('Invalid action. Use: orders, products, inventory, or all');
            return Command::FAILURE;
        }

        $this->info("Starting TikTok {$action} sync...");

        // Get stores to sync
        $stores = $this->getStores($storeId);

        if ($stores->isEmpty()) {
            $this->warn('No stores found to sync');
            return Command::SUCCESS;
        }

        $synced = 0;

        foreach ($stores as $store) {
            try {
                $this->syncStore($store, $action, $since);
                $synced++;
            } catch (\Exception $e) {
                $this->error("Failed to sync store {$store->id}: {$e->getMessage()}");
                Log::error('TikTok sync scheduler error', [
                    'store_id' => $store->id,
                    'action' => $action,
                    'error' => $e->getMessage(),
                ]);
            }
        }

        $this->info("Completed. Synced {$synced} stores.");

        return Command::SUCCESS;
    }

    protected function getStores(?int $storeId)
    {
        $query = Store::whereHas('storeConnections', function ($q) {
            $q->where('platform', 'tiktok')
              ->where('status', 'active');
        });

        if ($storeId) {
            $query->where('id', $storeId);
        }

        return $query->get();
    }

    protected function syncStore(Store $store, string $action, ?string $since): void
    {
        $this->info("Syncing store {$store->id}...");

        if ($action === 'orders' || $action === 'all') {
            SyncTikTokOrders::dispatch($store->id, $since);
            $this->line("  - Orders sync dispatched");
        }

        if ($action === 'products' || $action === 'all') {
            SyncTikTokProducts::dispatch($store->id, $since);
            $this->line("  - Products sync dispatched");
        }

        if ($action === 'inventory' || $action === 'all') {
            SyncTikTokInventory::dispatch($store->id);
            $this->line("  - Inventory sync dispatched");
        }
    }
}
