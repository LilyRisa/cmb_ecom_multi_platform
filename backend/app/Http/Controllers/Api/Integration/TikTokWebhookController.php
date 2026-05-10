<?php

namespace App\Http\Controllers\Api\Integration;

use App\Http\Controllers\Controller;
use App\Services\Integration\TikTok\TikTokWebhookVerifier;
use App\Jobs\Integration\ProcessTikTokWebhook;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Log;

/**
 * TikTok Webhook Controller
 * 
 * Handles incoming webhooks from TikTok Partner API.
 * 
 * Security:
 * - Verifies HMAC-SHA256 signatures
 * - Validates shop_id from payload
 * - Handles challenge verification for webhook setup
 * 
 * Webhook events handled:
 * - order.created
 * - order.paid
 * - order.shipped
 * - order.delivered
 * - order.cancelled
 * - order.refund
 * - product.created
 * - product.updated
 * - product.deleted
 */
class TikTokWebhookController extends Controller
{
    public function __construct(
        protected TikTokWebhookVerifier $webhookVerifier
    ) {}

    /**
     * Handle incoming webhook from TikTok
     * 
     * @api {POST} /api/v1/webhooks/tiktok
     * @apiName TikTokWebhook
     * @apiGroup Webhooks
     * @apiDescription Receives and processes TikTok Shop webhooks
     * 
     * @apiHeader {String} X-TikTok-Signature HMAC-SHA256 signature of the request body
     * 
     * @apiSuccess {Integer} code 0
     * @apiSuccess {String} message Webhook received
     */
    public function handle(Request $request): JsonResponse
    {
        $rawPayload = $request->getContent();
        $headers = array_change_key_case($request->headers->all(), CASE_LOWER);
        $headers = array_map(function ($value) {
            if (is_array($value)) {
                return $value;
            }

            return [$value];
        }, $headers);

        // Verify webhook signature
        if (!$this->webhookVerifier->verifyFromHeaders($rawPayload, $headers)) {
            Log::warning('TikTok webhook: Invalid signature', [
                'ip' => $request->ip(),
                'user_agent' => $request->userAgent(),
            ]);

            return response()->json([
                'code' => 401,
                'message' => 'Invalid signature',
            ], 401);
        }

        // Parse JSON payload
        $payload = json_decode($rawPayload, true);
        if (json_last_error() !== JSON_ERROR_NONE) {
            Log::warning('TikTok webhook: Invalid JSON payload');
            return response()->json([
                'code' => 400,
                'message' => 'Invalid JSON payload',
            ], 400);
        }

        // Log webhook receipt
        Log::info('TikTok webhook received', [
            'event_type' => $payload['event_type'] ?? 'unknown',
            'event_id' => $payload['event_id'] ?? null,
            'shop_id' => $payload['shop_id'] ?? null,
            'timestamp' => $payload['timestamp'] ?? null,
        ]);

        // Validate required fields
        if (empty($payload['event_type'])) {
            Log::warning('TikTok webhook: Missing event_type');
            return response()->json([
                'code' => 400,
                'message' => 'Missing event_type',
            ], 400);
        }

        // Extract shop ID from payload
        $shopId = $this->extractShopId($payload);

        if (!$shopId) {
            Log::warning('TikTok webhook: Missing shop identifier', [
                'event_type' => $payload['event_type'] ?? 'unknown',
                'payload_keys' => array_keys($payload),
            ]);

            return response()->json([
                'code' => 400,
                'message' => 'Missing shop identifier',
            ], 400);
        }

        // Dispatch webhook processing job
        ProcessTikTokWebhook::dispatch($shopId, $payload);

        // Return immediately to acknowledge receipt (TikTok expects quick response)
        return response()->json([
            'code' => 0,
            'message' => 'Webhook received',
        ]);
    }

    /**
     * Verify webhook endpoint for TikTok Partner API
     * 
     * Called by TikTok during webhook setup to verify the URL is valid.
     * 
     * @api {GET} /api/v1/webhooks/tiktok/verify
     * @apiName VerifyTikTokWebhook
     * @apiGroup Webhooks
     * 
     * @apiQuery {String} challenge Challenge string from TikTok
     * @apiQuery {String} verify_token Token for verification
     * 
     * @apiSuccess {String} challenge The challenge string echoed back
     */
    public function verify(Request $request): JsonResponse|Response
    {
        $challenge = $request->query('challenge');
        $verifyToken = $request->query('verify_token');

        // Validate challenge exists
        if (empty($challenge)) {
            return response()->json([
                'code' => 400,
                'message' => 'Challenge parameter is required',
            ], 400);
        }

        // Optionally verify the token if one was provided
        $expectedToken = config('tiktok.webhook_verify_token');
        if ($expectedToken && $verifyToken !== $expectedToken) {
            Log::warning('TikTok webhook verify: Invalid verify_token', [
                'expected' => $expectedToken,
                'received' => $verifyToken,
            ]);
            return response()->json([
                'code' => 403,
                'message' => 'Invalid verify token',
            ], 403);
        }

        // TikTok requires the challenge to be returned as plain text
        Log::info('TikTok webhook verification successful', [
            'challenge' => $challenge,
        ]);

        return response($challenge, 200, [
            'Content-Type' => 'text/plain; charset=utf-8',
        ]);
    }

    /**
     * Extract shop ID from webhook payload
     */
    protected function extractShopId(array $payload): ?string
    {
        // Try top-level shop_id
        if (!empty($payload['shop_id'])) {
            return (string) $payload['shop_id'];
        }

        // Try from data object
        if (!empty($payload['data']['shop_id'])) {
            return (string) $payload['data']['shop_id'];
        }

        // Try from object_id (some webhook types use this)
        if (!empty($payload['object_id'])) {
            return (string) $payload['object_id'];
        }

        // Try from open_id
        if (!empty($payload['open_id'])) {
            return (string) $payload['open_id'];
        }

        return null;
    }

    /**
     * Get supported webhook events
     * 
     * @api {GET} /api/v1/webhooks/tiktok/events
     * @apiName GetTikTokWebhookEvents
     * @apiGroup Webhooks
     */
    public function events(): JsonResponse
    {
        return response()->json([
            'success' => true,
            'data' => [
                'supported_events' => [
                    'order' => [
                        'order.created',
                        'order.paid',
                        'order.shipped',
                        'order.delivered',
                        'order.cancelled',
                        'order.refund',
                    ],
                    'product' => [
                        'product.created',
                        'product.updated',
                        'product.deleted',
                    ],
                ],
            ],
        ]);
    }
}
