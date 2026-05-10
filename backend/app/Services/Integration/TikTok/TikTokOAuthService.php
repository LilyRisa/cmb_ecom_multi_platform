<?php

namespace App\Services\Integration\TikTok;

use App\Models\Store;
use App\Models\StoreConnection;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

class TikTokOAuthService
{
    private string $appKey;
    private string $appSecret;
    private string $redirectUri;

    public function __construct()
    {
        $this->appKey = config('tiktok.app_key');
        $this->appSecret = config('tiktok.app_secret');
        $this->redirectUri = config('tiktok.oauth.redirect_uri');
    }

    /**
     * Generate OAuth authorization URL
     */
    public function getAuthorizationUrl(?string $state = null, ?int $storeId = null): string
    {
        $state = $state ?? Str::random(32);

        // Store state in cache for verification
        Cache::put("tiktok_oauth_state:{$state}", [
            'store_id' => $storeId,
            'created_at' => now()->timestamp,
        ], now()->addMinutes(10));

        $params = [
            'app_key' => $this->appKey,
            'redirect_uri' => $this->redirectUri,
            'state' => $state,
            'response_type' => 'code',
        ];

        $authUrl = config('tiktok.oauth.auth_url');

        return $authUrl . '?' . http_build_query($params);
    }

    /**
     * Exchange authorization code for tokens
     */
    public function exchangeCodeForTokens(string $code, ?string $state = null): ?array
    {
        // Verify state
        if ($state) {
            $cachedState = Cache::pull("tiktok_oauth_state:{$state}");
            if (!$cachedState) {
                Log::warning('TikTok OAuth: Invalid or expired state', ['state' => $state]);
                return null;
            }
        }

        try {
            $response = Http::asForm()->post(config('tiktok.oauth.token_url'), [
                'app_key' => $this->appKey,
                'app_secret' => $this->appSecret,
                'grant_type' => 'authorized_code',
                'auth_code' => $code,
                'redirect_uri' => $this->redirectUri,
            ]);

            if ($response->successful()) {
                $data = $response->json();

                if (isset($data['data'])) {
                    return [
                        'access_token' => $data['data']['access_token'],
                        'refresh_token' => $data['data']['refresh_token'] ?? null,
                        'expires_in' => $data['data']['expires_in'] ?? 7200,
                        'refresh_token_expires_in' => $data['data']['refresh_token_expires_in'] ?? 86400,
                        'seller_id' => $data['data']['seller_id'] ?? null,
                        'seller_name' => $data['data']['seller_name'] ?? null,
                        'shop_id' => $data['data']['shop_id'] ?? null,
                        'shop_name' => $data['data']['shop_name'] ?? null,
                    ];
                }
            }

            Log::error('TikTok OAuth: Token exchange failed', [
                'response' => $response->json(),
            ]);
        } catch (\Exception $e) {
            Log::error('TikTok OAuth: Token exchange exception', [
                'error' => $e->getMessage(),
            ]);
        }

        return null;
    }

    /**
     * Refresh access token
     */
    public function refreshAccessToken(string $refreshToken): ?array
    {
        try {
            $response = Http::asForm()->post(config('tiktok.oauth.token_url'), [
                'app_key' => $this->appKey,
                'app_secret' => $this->appSecret,
                'grant_type' => 'refresh_token',
                'refresh_token' => $refreshToken,
            ]);

            if ($response->successful()) {
                $data = $response->json();

                if (isset($data['data'])) {
                    return [
                        'access_token' => $data['data']['access_token'],
                        'refresh_token' => $data['data']['refresh_token'] ?? $refreshToken,
                        'expires_in' => $data['data']['expires_in'] ?? 7200,
                        'refresh_token_expires_in' => $data['data']['refresh_token_expires_in'] ?? 86400,
                    ];
                }
            }

            Log::error('TikTok OAuth: Token refresh failed', [
                'response' => $response->json(),
            ]);
        } catch (\Exception $e) {
            Log::error('TikTok OAuth: Token refresh exception', [
                'error' => $e->getMessage(),
            ]);
        }

        return null;
    }

    /**
     * Revoke access token
     */
    public function revokeToken(string $accessToken): bool
    {
        try {
            $response = Http::post(config('tiktok.oauth.token_url'), [
                'app_key' => $this->appKey,
                'app_secret' => $this->appSecret,
                'grant_type' => 'revoke_token',
                'access_token' => $accessToken,
            ]);

            return $response->successful();
        } catch (\Exception $e) {
            Log::error('TikTok OAuth: Token revoke exception', [
                'error' => $e->getMessage(),
            ]);
            return false;
        }
    }

    /**
     * Create or update store connection from OAuth tokens
     */
    public function createConnection(
        Store $store,
        array $tokens,
        ?int $oauthStoreId = null,
        ?string $shopCipher = null
    ): ?StoreConnection {
        $expiresAt = now()->addSeconds($tokens['expires_in']);

        $connectionData = [
            'platform' => 'tiktok',
            'status' => 'active',
            'access_token' => $tokens['access_token'],
            'refresh_token' => $tokens['refresh_token'] ?? null,
            'expires_at' => $expiresAt,
            'metadata' => [
                'seller_id' => $tokens['seller_id'] ?? null,
                'seller_name' => $tokens['seller_name'] ?? null,
                'shop_id' => $tokens['shop_id'] ?? null,
                'shop_name' => $tokens['shop_name'] ?? null,
                'shop_cipher' => $shopCipher,
                'oauth_store_id' => $oauthStoreId,
            ],
        ];

        // Deactivate existing connections
        $store->storeConnections()
            ->where('platform', 'tiktok')
            ->where('status', 'active')
            ->update(['status' => 'inactive']);

        // Create new connection
        return $store->storeConnections()->create($connectionData);
    }

    /**
     * Get OAuth service credentials
     */
    public function getCredentials(): array
    {
        return [
            'app_key' => $this->appKey,
            'app_secret' => $this->appSecret,
            'redirect_uri' => $this->redirectUri,
        ];
    }

    /**
     * Validate credentials
     */
    public function validateCredentials(): bool
    {
        return !empty($this->appKey) && !empty($this->appSecret) && !empty($this->redirectUri);
    }

    /**
     * Get validation errors for better user feedback
     */
    public function getValidationErrors(): array
    {
        $errors = [];
        if (empty($this->appKey)) {
            $errors[] = 'TIKTOK_APP_KEY is not set';
        }
        if (empty($this->appSecret)) {
            $errors[] = 'TIKTOK_APP_SECRET is not set';
        }
        if (empty($this->redirectUri)) {
            $errors[] = 'TIKTOK_REDIRECT_URI is not set';
        }
        // Warn if redirect URI doesn't match expected patterns
        if (!empty($this->redirectUri)) {
            $host = parse_url($this->redirectUri, PHP_URL_HOST);
            if ($host && !filter_var("http://{$host}", FILTER_VALIDATE_URL) === false) {
                // Check if it's localhost or 127.0.0.1
                if (in_array($host, ['localhost', '127.0.0.1'])) {
                    $errors[] = "TIKTOK_REDIRECT_URI uses localhost ({$host}) which TikTok will reject in production. Update .env to a public HTTPS URL.";
                }
            }
        }
        return $errors;
    }
}
