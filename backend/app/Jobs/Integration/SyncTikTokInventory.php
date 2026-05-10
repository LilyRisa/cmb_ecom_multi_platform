<?php

namespace App\Jobs\Integration;

use App\Models\Store;
use App\Services\Integration\TikTok\TikTokStoreAdapter;
use App\Services\Integration\TikTok\TikTokInventorySyncService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;
use App\Traits\HasParserQueue;

class SyncTikTokInventory implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels, HasParserQueue;

    public int $tries = 3;
    public int $backoff = 60;

    protected int $storeId;
    protected ?int $warehouseId;

    public function __construct(int $storeId, ?int $warehouseId = null)
    {
        $this->storeId = $storeId;
        $this->warehouseId = $warehouseId;
        $this->onQueue('sync');
    }

    public function handle(): void
    {
        $store = Store::find($this->storeId);

        if (!$store) {
            Log::warning('SyncTikTokInventory: Store not found', ['store_id' => $this->storeId]);
            return;
        }

        $adapter = new TikTokStoreAdapter();
        $adapter->setStore($store);

        if (!$adapter->isConnected()) {
            Log::warning('SyncTikTokInventory: Store not connected', ['store_id' => $this->storeId]);
            return;
        }

        $syncService = new TikTokInventorySyncService($adapter);
        $result = $syncService->syncInventoryToTikTok($this->warehouseId);

        Log::info('SyncTikTokInventory completed', [
            'store_id' => $this->storeId,
            'warehouse_id' => $this->warehouseId,
            'result' => $result,
        ]);
    }

    public function failed(\Throwable $exception): void
    {
        Log::error('SyncTikTokInventory failed', [
            'store_id' => $this->storeId,
            'warehouse_id' => $this->warehouseId,
            'error' => $exception->getMessage(),
        ]);
    }
}
