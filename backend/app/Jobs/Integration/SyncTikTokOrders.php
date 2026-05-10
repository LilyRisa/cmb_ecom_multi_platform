<?php

namespace App\Jobs\Integration;

use App\Models\Store;
use App\Services\Integration\TikTok\TikTokStoreAdapter;
use App\Services\Integration\TikTok\TikTokOrderSyncService;
use App\Services\Integration\TikTok\TikTokProductSyncService;
use App\Services\Integration\TikTok\TikTokInventorySyncService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;
use Carbon\Carbon;
use App\Traits\HasParserQueue;

class SyncTikTokOrders implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels, HasParserQueue;

    public int $tries = 3;
    public int $backoff = 60;

    protected int $storeId;
    protected ?string $since;

    public function __construct(int $storeId, ?string $since = null)
    {
        $this->storeId = $storeId;
        $this->since = $since;
        $this->onQueue('sync');
    }

    public function handle(): void
    {
        $store = Store::find($this->storeId);

        if (!$store) {
            Log::warning('SyncTikTokOrders: Store not found', ['store_id' => $this->storeId]);
            return;
        }

        $adapter = new TikTokStoreAdapter();
        $adapter->setStore($store);

        if (!$adapter->isConnected()) {
            Log::warning('SyncTikTokOrders: Store not connected', ['store_id' => $this->storeId]);
            return;
        }

        $since = $this->since ? Carbon::parse($this->since) : null;

        $syncService = new TikTokOrderSyncService($adapter);
        $result = $syncService->syncOrders($since);

        Log::info('SyncTikTokOrders completed', [
            'store_id' => $this->storeId,
            'result' => $result,
        ]);
    }

    public function failed(\Throwable $exception): void
    {
        Log::error('SyncTikTokOrders failed', [
            'store_id' => $this->storeId,
            'error' => $exception->getMessage(),
        ]);
    }
}
