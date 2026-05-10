<?php

namespace App\Services\Integration\TikTok;

use Exception;

class TikTokApiException extends Exception
{
    protected int $errorCode;
    protected array $responseData;
    protected bool $isRetryable;

    public function __construct(
        string $message,
        int $errorCode = 0,
        array $responseData = [],
        ?\Throwable $previous = null
    ) {
        parent::__construct($message, $errorCode, $previous);
        $this->errorCode = $errorCode;
        $this->responseData = $responseData;
        $this->isRetryable = $this->determineRetryable($errorCode, $responseData);
    }

    /**
     * Get error code
     */
    public function getErrorCode(): int
    {
        return $this->errorCode;
    }

    /**
     * Get response data
     */
    public function getResponseData(): array
    {
        return $this->responseData;
    }

    /**
     * Check if error is retryable
     */
    public function isRetryable(): bool
    {
        return $this->isRetryable;
    }

    /**
     * Determine if error should be retried
     */
    protected function determineRetryable(int $errorCode, array $responseData): bool
    {
        // HTTP status codes that are retryable
        $retryableHttpCodes = [429, 500, 502, 503, 504];

        // TikTok API error codes that are retryable
        $retryableApiCodes = [
            10013, // Invalid access token
            10014, // Token expired (should refresh)
            40101, // Rate limited
            50000, // Internal server error
            50001, // Service temporarily unavailable
            50002, // API server error
        ];

        // Check for rate limit in response
        if (isset($responseData['code'])) {
            if (in_array($responseData['code'], $retryableApiCodes)) {
                return true;
            }
        }

        return in_array($errorCode, $retryableHttpCodes);
    }

    /**
     * Check if this is an authentication error
     */
    public function isAuthError(): bool
    {
        $authErrorCodes = [10013, 10014, 40101];

        return in_array($this->errorCode, $authErrorCodes)
            || str_contains(strtolower($this->getMessage()), 'auth')
            || str_contains(strtolower($this->getMessage()), 'token');
    }

    /**
     * Check if this is a rate limit error
     */
    public function isRateLimitError(): bool
    {
        return $this->errorCode === 40101
            || str_contains(strtolower($this->getMessage()), 'rate limit');
    }

    /**
     * Get formatted error message
     */
    public function getFormattedMessage(): string
    {
        $message = "TikTok API Error [{$this->errorCode}]: {$this->getMessage()}";

        if (!empty($this->responseData)) {
            $message .= "\nResponse: " . json_encode($this->responseData, JSON_PRETTY_PRINT);
        }

        return $message;
    }
}
