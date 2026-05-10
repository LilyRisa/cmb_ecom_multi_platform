<?php

namespace App\Services\Integration\TikTok;

use App\DTO\TikTok\TikTokAuthUrlDTO;
use App\DTO\TikTok\TikTokCallbackDTO;
use App\DTO\TikTok\TikTokTokenDTO;
use App\Models\TikTokShop;
use App\Models\Tenant;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Exception\BadRequestException;

/**
 * TikTok Shop OAuth Service
 * 
 * Handles OAuth authorization flow with TikTok Shop Partner API
 * - Generate authorization URLs
 * - Exchange authorization codes for tokens
 * - Refresh access tokens
 * - Manage OAuth state for CSRF protection
 */
class TikTokShopService
{
    private string $appKey;
    private string $appSecret;
    private string $redirectUri;
    private string $authUrl;
    private string $tokenUrl;

    private const STATE_CACHE_PREFIX = 'tiktok_oauth_state:';
    private const STATE_TTL_MINUTES = 10;

    public function __construct()
    {
        $this->appKey = config('tiktok.app_key', '');
        $this->appSecret = config('tiktok.app_secret', '');
        $this->redirectUri = config('tiktok.oauth.redirect_uri', '');
        $this->authUrl = config('tiktok.oauth.auth_url', 'https://partner.tiktokshop.com/tp/api/auth/open');
        $this->tokenUrl = config('tiktok.oauth.token_url', 'https://partner.tiktokshop.com/tp/api/auth/token/get');
    }

    /**
     * Check if TikTok API credentials are configured
     */
    public function isConfigured(): bool
    {
        return !empty($this->appKey) 
            && !empty($this->appSecret) 
            && !empty($this->redirectUri);
    }

    /**
     * Get configuration validation errors
     */
    public function getConfigErrors(): array
    {
        $errors = [];

        if (empty($this->appKey)) {
            $errors[] = 'TIKTOK_APP_KEY is not configured';
        }

        if (empty($this->appSecret)) {
            $errors[] = 'TIKTOK_APP_SECRET is not configured';
        }

        if (empty($this->redirectUri)) {
            $errors[] = 'TIKTOK_REDIRECT_URI is not configured';
        }

        // Check for localhost in production
        if (!empty($this->redirectUri)) {
            $parsed = parse_url($this->redirectUri);
            $host = $parsed['host'] ?? '';
            
            if (in_array($host, ['localhost', '127.0.0.1', '::1'])) {
                $errors[] = 'TIKTOK_REDIRECT_URI uses localhost which TikTok will reject in production. Use a public HTTPS URL.';
            }
        }

        return $errors;
    }

    /**
     * Generate authorization URL for TikTok OAuth
     * 
     * @param int|null $tenantId Tenant ID for multi-tenancy
     * @param int|null $storeId Optional store ID to associate with
     * @return TikTokAuthUrlDTO
     */
    public function generateAuthUrl(?int $tenantId = null, ?int $storeId = null): TikTokAuthUrlDTO
    {
        if (!$this->isConfigured()) {
            throw new \RuntimeException('TikTok API credentials not configured: ' . implode(', ', $this->getConfigErrors()));
        }

        $state = $this->generateState($tenantId, $storeId);
        
        $params = [
            'app_key' => $this->appKey,
            'redirect_uri' => $this->redirectUri,
            'state' => $state,
            'response_type' => 'code',
        ];

        $authUrl = $this->authUrl . '?' . http_build_query($params);

        Log::info('TikTok OAuth: Generated authorization URL', [
            'state' => $state,
            'tenant_id' => $tenantId,
            'store_id' => $storeId,
        ]);

        return TikTokAuthUrlDTO::fromState($state, $authUrl);
    }

    /**
     * Generate and store OAuth state for CSRF protection
     */
    private function generateState(?int $tenantId, ?int $storeId): string
    {
        $state = Str::random(32);

        $stateData = [
            'tenant_id' => $tenantId,
            'store_id' => $storeId,
            'created_at' => now()->timestamp,
            'ip' => request()->ip(),
        ];

        Cache::put(
            self::STATE_CACHE_PREFIX . $state,
            $stateData,
            now()->addMinutes(self::STATE_TTL_MINUTES)
        );

        return $state;
    }

    /**
     * Validate and retrieve OAuth state
     */
    private function validateState(string $state): ?array
    {
        $stateData = Cache::pull(self::STATE_CACHE_PREFIX . $state);

        if (!$stateData) {
            Log::warning('TikTok OAuth: Invalid or expired state', ['state' => $state]);
            return null;
        }

        // Optional: Verify IP matches for additional security
        // $currentIp = request()->ip();
        // if ($stateData['ip'] !== $currentIp) {
        //     Log::warning('TikTok OAuth: State IP mismatch', [
        //         'expected' => $stateData['ip'],
        //         'actual' => $currentIp,
        //     ]);
        //     // Comment out to allow mobile apps / different IPs
        //     // return null;
        // }

        return $stateData;
    }

    /**
     * Exchange authorization code for tokens
     * 
     * @param string $code Authorization code from TikTok
     * @param string $state OAuth state parameter
     * @return TikTokTokenDTO|null
     */
    public function exchangeCodeForTokens(string $code, string $state): ?TikTokTokenDTO
    {
        // Validate state first
        $stateData = $this->validateState($state);
        if (!$stateData) {
            return null;
        }

        try {
            $response = Http::timeout(30)
                ->asForm()
                ->post($this->tokenUrl, [
                    'app_key' => $this->appKey,
                    'app_secret' => $this->appSecret,
                    'grant_type' => 'authorized_code',
                    'auth_code' => $code,
                    'redirect_uri' => $this->redirectUri,
                ]);

            if ($response->failed()) {
                Log::error('TikTok OAuth: Token exchange HTTP error', [
                    'status' => $response->status(),
                    'body' => $response->json(),
                ]);
                return null;
            }

            $data = $response->json();

            // Check TikTok API response code
            if (isset($data['code']) && $data['code'] !== 0) {
                Log::error('TikTok OAuth: Token exchange API error', [
                    'code' => $data['code'],
                    'message' => $data['message'] ?? 'Unknown error',
                ]);
                return null;
            }

            // Extract token data from TikTok response
            $tokenData = $data['data'] ?? null;
            if (!$tokenData) {
                Log::error('TikTok OAuth: No token data in response', ['response' => $data]);
                return null;
            }

            Log::info('TikTok OAuth: Token exchange successful', [
                'shop_id' => $tokenData['shop_id'] ?? null,
                'seller_id' => $tokenData['seller_id'] ?? null,
            ]);

            return TikTokTokenDTO::fromApiResponse($tokenData);

        } catch (\Exception $e) {
            Log::error('TikTok OAuth: Token exchange exception', [
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString(),
            ]);
            return null;
        }
    }

    /**
     * Refresh access token using refresh token
     * 
     * @param TikTokShop $shop
     * @return bool
     */
    public function refreshToken(TikTokShop $shop): bool
    {
        if (!$shop->refresh_token) {
            Log::warning('TikTok OAuth: Cannot refresh - no refresh token', [
                'shop_id' => $shop->shop_id,
            ]);
            return false;
        }

        if ($shop->refresh_token_expired_at && $shop->refresh_token_expired_at->isPast()) {
            Log::warning('TikTok OAuth: Cannot refresh - refresh token expired', [
                'shop_id' => $shop->shop_id,
            ]);
            $shop->markAsExpired();
            return false;
        }

        try {
            $response = Http::timeout(30)
                ->asForm()
                ->post($this->tokenUrl, [
                    'app_key' => $this->appKey,
                    'app_secret' => $this->appSecret,
                    'grant_type' => 'refresh_token',
                    'refresh_token' => $shop->refresh_token,
                ]);

            if ($response->failed()) {
                Log::error('TikTok OAuth: Token refresh HTTP error', [
                    'status' => $response->status(),
                    'body' => $response->json(),
                ]);
                return false;
            }

            $data = $response->json();

            if (isset($data['code']) && $data['code'] !== 0) {
                Log::error('TikTok OAuth: Token refresh API error', [
                    'code' => $data['code'],
                    'message' => $data['message'] ?? 'Unknown error',
                ]);
                return false;
            }

            $tokenData = $data['data'] ?? null;
            if (!$tokenData) {
                Log::error('TikTok OAuth: No token data in refresh response');
                return false;
            }

            // Update shop with new tokens
            $shop->updateTokens([
                'access_token' => $tokenData['access_token'],
                'refresh_token' => $tokenData['refresh_token'] ?? $shop->refresh_token,
                'expires_in' => $tokenData['expires_in'] ?? 7200,
                'refresh_token_expires_in' => $tokenData['refresh_token_expires_in'] ?? 86400,
            ]);

            Log::info('TikTok OAuth: Token refreshed successfully', [
                'shop_id' => $shop->shop_id,
            ]);

            return true;

        } catch (\Exception $e) {
            Log::error('TikTok OAuth: Token refresh exception', [
                'shop_id' => $shop->shop_id,
                'error' => $e->getMessage(),
            ]);
            return false;
        }
    }

    /**
     * Create or update TikTok Shop connection
     * 
     * @param int $tenantId
     * @param TikTokTokenDTO $tokenDTO
     * @param int|null $storeId Optional store ID
     * @return TikTokShop
     */
    public function createOrUpdateShop(int $tenantId, TikTokTokenDTO $tokenDTO, ?int $storeId = null): TikTokShop
    {
        $shopId = $tokenDTO->shop_id;
        
        if (!$shopId) {
            throw new \InvalidArgumentException('Shop ID is required to create TikTok Shop connection');
        }

        // Deactivate existing connections for this shop
        TikTokShop::where('shop_id', $shopId)
            ->where('status', TikTokShop::STATUS_ACTIVE)
            ->update(['status' => TikTokShop::STATUS_INACTIVE]);

        // Create or update shop
        $shop = TikTokShop::updateOrCreate(
            [
                'tenant_id' => $tenantId,
                'shop_id' => $shopId,
            ],
            [
                'store_id' => $storeId,
                'shop_name' => $tokenDTO->shop_name,
                'seller_id' => $tokenDTO->seller_id,
                'seller_name' => $tokenDTO->seller_name,
                'access_token' => $tokenDTO->access_token,
                'refresh_token' => $tokenDTO->refresh_token,
                'access_token_expired_at' => now()->addSeconds($tokenDTO->expires_in),
                'refresh_token_expired_at' => now()->addSeconds($tokenDTO->refresh_token_expires_in),
                'status' => TikTokShop::STATUS_ACTIVE,
                'shop_cipher' => $shopId, // shop_id as cipher for API calls
            ]
        );

        Log::info('TikTok OAuth: Shop connected', [
            'shop_id' => $shop->shop_id,
            'shop_name' => $shop->shop_name,
            'tenant_id' => $tenantId,
        ]);

        return $shop;
    }

    /**
     * Handle OAuth callback
     * 
     * @param string $code
     * @param string $state
     * @return TikTokCallbackDTO
     */
    public function handleCallback(string $code, string $state): TikTokCallbackDTO
    {
        // Validate state
        $stateData = $this->validateState($state);
        if (!$stateData) {
            return TikTokCallbackDTO::error('Invalid or expired state parameter. Please try connecting again.');
        }

        // Exchange code for tokens
        $tokenDTO = $this->exchangeCodeForTokens($code, $state);
        if (!$tokenDTO) {
            return TikTokCallbackDTO::error('Failed to exchange authorization code. Please try again.');
        }

        // Create or update shop
        $tenantId = $stateData['tenant_id'] ?? auth()->user()?->tenant_id ?? 1;
        $storeId = $stateData['store_id'] ?? null;

        try {
            $shop = $this->createOrUpdateShop($tenantId, $tokenDTO, $storeId);

            return TikTokCallbackDTO::success(
                $shop->shop_id,
                $shop->shop_name ?? '',
                $shop->seller_id,
                $shop->seller_name
            );
        } catch (\Exception $e) {
            Log::error('TikTok OAuth: Failed to save shop', [
                'error' => $e->getMessage(),
            ]);
            return TikTokCallbackDTO::error('Failed to save TikTok Shop connection: ' . $e->getMessage());
        }
    }

    /**
     * Disconnect a TikTok Shop
     */
    public function disconnect(TikTokShop $shop): bool
    {
        try {
            // Try to revoke token on TikTok side
            if ($shop->access_token) {
                $this->revokeToken($shop->access_token);
            }

            $shop->update(['status' => TikTokShop::STATUS_REVOKED]);

            Log::info('TikTok OAuth: Shop disconnected', [
                'shop_id' => $shop->shop_id,
            ]);

            return true;
        } catch (\Exception $e) {
            Log::error('TikTok OAuth: Failed to disconnect shop', [
                'shop_id' => $shop->shop_id,
                'error' => $e->getMessage(),
            ]);
            return false;
        }
    }

    /**
     * Revoke an access token
     */
    public function revokeToken(string $accessToken): bool
    {
        try {
            $response = Http::timeout(30)
                ->asForm()
                ->post($this->tokenUrl, [
                    'app_key' => $this->appKey,
                    'app_secret' => $this->appSecret,
                    'grant_type' => 'revoke_token',
                    'access_token' => $accessToken,
                ]);

            return $response->successful();
        } catch (\Exception $e) {
            Log::warning('TikTok OAuth: Token revoke failed', [
                'error' => $e->getMessage(),
            ]);
            return false;
        }
    }

    /**
     * Get all active shops for a tenant
     */
    public function getActiveShops(int $tenantId): \Illuminate\Database\Eloquent\Collection
    {
        return TikTokShop::where('tenant_id', $tenantId)
            ->active()
            ->get();
    }

    /**
     * Find shop by ID
     */
    public function findShop(int $shopId): ?TikTokShop
    {
        return TikTokShop::find($shopId);
    }

    /**
     * Find shop by TikTok Shop ID
     */
    public function findByShopId(string $tiktokShopId): ?TikTokShop
    {
        return TikTokShop::where('shop_id', $tiktokShopId)->first();
    }
}
