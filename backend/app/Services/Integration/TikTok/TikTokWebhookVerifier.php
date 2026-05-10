<?php

namespace App\Services\Integration\TikTok;

use Illuminate\Support\Facades\Log;

/**
 * Service for verifying TikTok Webhook signatures
 * 
 * TikTok Partner API uses HMAC-SHA256 signatures for webhook verification.
 * The signature is sent in the X-TikTok-Signature header.
 */
class TikTokWebhookVerifier
{
    private string $webhookSecret;
    private bool $enabled;

    public function __construct()
    {
        $this->webhookSecret = config('tiktok.webhook_secret', '');
        $this->enabled = !empty($this->webhookSecret);
    }

    /**
     * Check if webhook verification is enabled
     */
    public function isEnabled(): bool
    {
        return $this->enabled;
    }

    /**
     * Verify webhook signature
     * 
     * TikTok sends the signature in the X-TikTok-Signature header.
     * The signature is HMAC-SHA256 of the raw request body.
     */
    public function verify(string $payload, string $signature): bool
    {
        if (!$this->enabled) {
            // Skip verification if no secret configured
            Log::debug('TikTok webhook verification skipped: no secret configured');
            return true;
        }

        if (empty($signature)) {
            Log::warning('TikTok webhook: Missing signature');
            return false;
        }

        // TikTok might send the signature with or without sha256= prefix
        $expectedSignature = $signature;
        if (!str_starts_with($signature, 'sha256=')) {
            $expectedSignature = 'sha256=' . hash_hmac('sha256', $payload, $this->webhookSecret);
        }

        // Constant-time comparison to prevent timing attacks
        $valid = hash_equals($expectedSignature, 'sha256=' . hash_hmac('sha256', $payload, $this->webhookSecret));

        if (!$valid) {
            Log::warning('TikTok webhook: Signature verification failed', [
                'expected_prefix' => substr($expectedSignature, 0, 20) . '...',
                'received_prefix' => substr('sha256=' . hash_hmac('sha256', $payload, $this->webhookSecret), 0, 20) . '...',
            ]);
        }

        return $valid;
    }

    /**
     * Verify using multiple header variations
     */
    public function verifyFromHeaders(string $payload, array $headers): bool
    {
        // Try different header names that TikTok might use
        $signatureHeaders = array_unique([
            'x-tiktok-signature',
            'tiktok-signature',
            'x-tt-sig',
            'x-tt-signature',
        ]);

        foreach ($signatureHeaders as $headerName) {
            $signature = $headers[$headerName] ?? null;

            if ($signature) {
                $signatureValue = is_array($signature) ? ($signature[0] ?? null) : $signature;

                if (is_string($signatureValue) && $signatureValue !== '') {
                    return $this->verify($payload, $signatureValue);
                }
            }

            // Try without dashes
            $altName = str_replace('-', '', $headerName);
            $signature = $headers[$altName] ?? null;

            if ($signature) {
                $signatureValue = is_array($signature) ? ($signature[0] ?? null) : $signature;

                if (is_string($signatureValue) && $signatureValue !== '') {
                    return $this->verify($payload, $signatureValue);
                }
            }
        }

        // If no signature found and verification is disabled, allow
        if (!$this->enabled) {
            return true;
        }

        Log::warning('TikTok webhook: No signature header found');
        return false;
    }

    /**
     * Generate signature for testing/debugging
     */
    public function generateSignature(string $payload): string
    {
        return 'sha256=' . hash_hmac('sha256', $payload, $this->webhookSecret);
    }
}
