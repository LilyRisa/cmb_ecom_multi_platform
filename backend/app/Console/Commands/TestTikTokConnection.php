<?php

namespace App\Console\Commands;

use App\Models\TikTokShop;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Command to test TikTok Shop connection
 * 
 * Usage:
 *   php artisan tiktok:test-connection {shop_id}
 *   php artisan tiktok:test-connection --shop-id=123
 */
class TestTikTokConnection extends Command
{
    protected $signature = 'tiktok:test-connection 
                            {shop_id? : The TikTok Shop ID to test}
                            {--shop-id= : The TikTok Shop ID to test}';

    protected $description = 'Test TikTok Shop API connection';

    public function handle(): int
    {
        $shopId = $this->argument('shop_id') ?? $this->option('shop-id');

        if (!$shopId) {
            $this->error('Shop ID is required. Provide it as an argument or use --shop-id option.');
            return Command::FAILURE;
        }

        $shop = TikTokShop::where('shop_id', $shopId)->first();

        if (!$shop) {
            $this->error("TikTok Shop with ID '{$shopId}' not found.");
            return Command::FAILURE;
        }

        $this->info("Testing connection for: {$shop->shop_name} ({$shop->shop_id})");
        $this->newLine();

        // Check token status
        $this->table(
            ['Property', 'Value'],
            [
                ['Status', $shop->status],
                ['Token Expired', $shop->isTokenExpired() ? 'Yes' : 'No'],
                ['Token Expires At', $shop->access_token_expired_at?->toIso8601String() ?? 'N/A'],
                ['Needs Refresh', $shop->needsRefresh() ? 'Yes' : 'No'],
                ['Can Refresh', $shop->canRefreshToken() ? 'Yes' : 'No'],
            ]
        );
        $this->newLine();

        if (!$shop->isActive()) {
            $this->warn('Shop is not active. Connection test skipped.');
            return Command::FAILURE;
        }

        // Test API call
        $this->info('Testing API call to get shop info...');

        $apiClient = new \App\Services\Integration\TikTok\TikTokApiClient(
            config('tiktok.app_key'),
            config('tiktok.app_secret'),
            $shop->access_token,
            $shop->shop_cipher
        );

        try {
            $result = $apiClient->getShopInfo();

            if ($result) {
                $this->info('✓ API connection successful!');
                $this->newLine();
                $this->table(
                    ['Property', 'Value'],
                    collect($result)->map(fn($v, $k) => [$k, is_array($v) ? json_encode($v) : $v])->toArray()
                );
                return Command::SUCCESS;
            } else {
                $this->warn('API call returned empty result.');
                return Command::FAILURE;
            }
        } catch (\Exception $e) {
            $this->error('✗ API connection failed!');
            $this->error('Error: ' . $e->getMessage());
            return Command::FAILURE;
        }
    }
}
