<?php

namespace App\Http\Middleware;

use App\Models\TikTokShop;
use App\Services\Integration\TikTok\TikTokShopService;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\Response;

/**
 * Middleware to auto-refresh TikTok access tokens before they expire
 * 
 * This middleware should be applied to routes that make TikTok API calls.
 * It checks if the token is about to expire and refreshes it automatically.
 */
class TikTokTokenRefresh
{
    protected TikTokShopService $tiktokService;

    public function __construct(TikTokShopService $tiktokService)
    {
        $this->tiktokService = $tiktokService;
    }

    /**
     * Handle an incoming request.
     *
     * @param  \Closure(\Illuminate\Http\Request): (\Symfony\Component\HttpFoundation\Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        // Get shop_id from route parameter or request
        $shopId = $request->route('shop') 
            ?? $request->route('shopId') 
            ?? $request->input('shop_id')
            ?? $request->header('X-TikTok-Shop-Id');

        if (!$shopId) {
            return $next($request);
        }

        // Find the TikTok shop
        $shop = TikTokShop::find($shopId);
        
        if (!$shop) {
            return $next($request);
        }

        // Skip if shop is not active
        if (!$shop->isActive()) {
            return $next($request);
        }

        // Check if token needs refresh
        if ($shop->needsRefresh() && $shop->canRefreshToken()) {
            Log::info('TikTok Token Refresh: Auto-refreshing token', [
                'shop_id' => $shop->shop_id,
                'expires_at' => $shop->access_token_expired_at?->toIso8601String(),
            ]);

            $refreshed = $this->tiktokService->refreshToken($shop);

            if (!$refreshed) {
                Log::warning('TikTok Token Refresh: Auto-refresh failed', [
                    'shop_id' => $shop->shop_id,
                ]);
            }
        }

        $response = $next($request);

        // Add headers indicating token status
        if ($shop->access_token_expired_at) {
            $response->headers->set('X-TikTok-Token-Expires', $shop->access_token_expired_at->toIso8601String());
        }

        return $response;
    }
}
