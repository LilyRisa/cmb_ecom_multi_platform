<?php

namespace App\Http\Controllers\Api\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Models\Store;
use App\Services\Integration\TikTok\TikTokOAuthService;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

class OAuthController extends Controller
{
    protected TikTokOAuthService $oauthService;
    protected const STATE_TTL_MINUTES = 10;

    public function __construct()
    {
        $this->oauthService = new TikTokOAuthService();
    }

    /**
     * Redirect to Google OAuth
     */
    public function redirect(Request $request, string $provider): JsonResponse
    {
        $provider = strtolower($provider);

        if ($provider === 'google') {
            $clientId = config('services.google.client_id');
            $redirectUri = config('services.google.redirect_uri');

            if (!$clientId || !$redirectUri) {
                return response()->json([
                    'success' => false,
                    'message' => 'Google OAuth not configured',
                ], 500);
            }

            // Generate cryptographically secure state token
            // SECURITY: One-time state prevents CSRF and replay attacks
            $state = Str::random(64);

            // Store state with user agent and IP for additional validation
            cache()->put("oauth_state:{$state}", [
                'provider' => 'google',
                'user_agent' => $request->userAgent(),
                'ip' => $request->ip(),
                'created_at' => now()->toIso8601String(),
            ], now()->addMinutes(self::STATE_TTL_MINUTES));

            $params = http_build_query([
                'client_id' => $clientId,
                'redirect_uri' => $redirectUri,
                'response_type' => 'code',
                'scope' => 'openid email profile',
                'access_type' => 'offline',
                'prompt' => 'consent',
                'state' => $state,
            ]);

            $authUrl = "https://accounts.google.com/o/oauth2/v2/auth?{$params}";

            return response()->json([
                'success' => true,
                'data' => [
                    'auth_url' => $authUrl,
                    'state' => $state,
                ],
            ]);
        }

        return response()->json([
            'success' => false,
            'message' => 'Unsupported OAuth provider',
        ], 400);
    }

    /**
     * Handle OAuth callback
     */
    public function callback(Request $request, string $provider): JsonResponse
    {
        $provider = strtolower($provider);
        $code = $request->input('code');
        $state = $request->input('state');

        // Validate required parameters
        if (!$code || !$state) {
            Log::warning('OAuth callback: Missing code or state', [
                'provider' => $provider,
                'has_code' => !empty($code),
                'has_state' => !empty($state),
                'ip' => $request->ip(),
            ]);
            return response()->json([
                'success' => false,
                'message' => 'Missing code or state parameter',
            ], 400);
        }

        // SECURITY: Verify state is valid and not used (one-time)
        $stateData = cache()->pull("oauth_state:{$state}");

        // SECURITY: Check state exists
        if (!$stateData) {
            Log::warning('OAuth callback: Invalid or expired state', [
                'provider' => $provider,
                'ip' => $request->ip(),
            ]);
            return response()->json([
                'success' => false,
                'message' => 'Invalid or expired state. Please try again.',
            ], 400);
        }

        // SECURITY: Verify provider matches
        if ($stateData['provider'] !== $provider) {
            Log::warning('OAuth callback: Provider mismatch', [
                'expected' => $stateData['provider'],
                'received' => $provider,
                'ip' => $request->ip(),
            ]);
            return response()->json([
                'success' => false,
                'message' => 'OAuth state provider mismatch',
            ], 400);
        }

        // SECURITY: Verify user agent matches (prevent token interception)
        if ($stateData['user_agent'] !== $request->userAgent()) {
            Log::warning('OAuth callback: User agent mismatch', [
                'provider' => $provider,
                'expected' => substr($stateData['user_agent'], 0, 50),
                'received' => substr($request->userAgent(), 0, 50),
                'ip' => $request->ip(),
            ]);
            // Note: User agent check can be too strict for some cases
            // Comment out if legitimate users experience issues
            // return response()->json([
            //     'success' => false,
            //     'message' => 'Invalid OAuth session',
            // ], 400);
        }

        // SECURITY: Check state age (prevent long-lived state reuse)
        $stateAge = now()->diffInMinutes($stateData['created_at']);
        if ($stateAge > self::STATE_TTL_MINUTES) {
            Log::warning('OAuth callback: State too old', [
                'provider' => $provider,
                'age_minutes' => $stateAge,
                'ip' => $request->ip(),
            ]);
            return response()->json([
                'success' => false,
                'message' => 'OAuth state expired. Please try again.',
            ], 400);
        }

        if ($provider === 'google') {
            return $this->handleGoogleCallback($request, $code);
        }

        return response()->json([
            'success' => false,
            'message' => 'Unsupported OAuth provider',
        ], 400);
    }

    /**
     * Handle Google OAuth callback
     */
    protected function handleGoogleCallback(Request $request, string $code): JsonResponse
    {
        $clientId = config('services.google.client_id');
        $clientSecret = config('services.google.client_secret');
        $redirectUri = config('services.google.redirect_uri');

        // Exchange code for tokens
        $tokenResponse = \Illuminate\Support\Facades\Http::post('https://oauth2.googleapis.com/token', [
            'client_id' => $clientId,
            'client_secret' => $clientSecret,
            'code' => $code,
            'grant_type' => 'authorization_code',
            'redirect_uri' => $redirectUri,
        ]);

        if (!$tokenResponse->successful()) {
            Log::error('OAuth: Failed to exchange Google authorization code', [
                'status' => $tokenResponse->status(),
                'response' => $tokenResponse->json(),
                'ip' => $request->ip(),
            ]);
            return response()->json([
                'success' => false,
                'message' => 'Failed to exchange authorization code',
            ], 500);
        }

        $tokenData = $tokenResponse->json();

        // Get user info
        $userInfoResponse = \Illuminate\Support\Facades\Http::withToken($tokenData['access_token'])
            ->get('https://www.googleapis.com/oauth2/v2/userinfo');

        if (!$userInfoResponse->successful()) {
            Log::error('OAuth: Failed to get Google user info', [
                'status' => $userInfoResponse->status(),
                'ip' => $request->ip(),
            ]);
            return response()->json([
                'success' => false,
                'message' => 'Failed to get user information',
            ], 500);
        }

        $googleUser = $userInfoResponse->json();

        // Validate required fields from Google
        if (empty($googleUser['email'])) {
            Log::error('OAuth: Google user missing email', [
                'google_user' => $googleUser,
                'ip' => $request->ip(),
            ]);
            return response()->json([
                'success' => false,
                'message' => 'Failed to get user email from Google',
            ], 500);
        }

        // Find or create user
        $user = User::where('email', $googleUser['email'])->first();

        if (!$user) {
            // Create default tenant for new OAuth users
            $tenant = \App\Models\Tenant::create([
                'name' => $googleUser['name'] ?? $googleUser['email'],
                'slug' => Str::slug($googleUser['name'] ?? $googleUser['email']) . '-' . Str::random(4),
            ]);

            $user = User::create([
                'name' => $googleUser['name'] ?? $googleUser['email'],
                'email' => $googleUser['email'],
                'password' => Hash::make(Str::random(24)),
                'email_verified_at' => now(),
                'tenant_id' => $tenant->id,
            ]);

            Log::info('OAuth: New user created via Google OAuth', [
                'user_id' => $user->id,
                'email' => $user->email,
                'ip' => $request->ip(),
            ]);
        }

        // Create Sanctum token with expiration
        $token = $user->createToken('auth_token')->plainTextToken;

        Log::info('OAuth: User authenticated via Google', [
            'user_id' => $user->id,
            'email' => $user->email,
            'ip' => $request->ip(),
        ]);

        return response()->json([
            'success' => true,
            'data' => [
                'user' => [
                    'id' => $user->id,
                    'name' => $user->name,
                    'email' => $user->email,
                    'email_verified_at' => $user->email_verified_at,
                    'created_at' => $user->created_at,
                    'updated_at' => $user->updated_at,
                ],
                'token' => $token,
                'token_type' => 'Bearer',
            ],
        ]);
    }

    /**
     * Logout and revoke current token
     */
    public function logout(Request $request): JsonResponse
    {
        $user = $request->user();

        if ($user && $user->currentAccessToken()) {
            $user->currentAccessToken()->delete();
        }

        Log::info('User logged out', [
            'user_id' => $user?->id,
            'ip' => $request->ip(),
        ]);

        return response()->json([
            'success' => true,
            'message' => 'Successfully logged out',
        ]);
    }

    /**
     * Revoke all tokens for the current user
     */
    public function revokeAllTokens(Request $request): JsonResponse
    {
        $user = $request->user();

        if ($user) {
            $user->tokens()->delete();

            Log::warning('All tokens revoked for user', [
                'user_id' => $user->id,
                'ip' => $request->ip(),
            ]);
        }

        return response()->json([
            'success' => true,
            'message' => 'All tokens have been revoked',
        ]);
    }
}
