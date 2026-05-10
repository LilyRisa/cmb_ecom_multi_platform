<?php

namespace App\Services\Integration\TikTok;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

class TikTokApiClient
{
    private string $appKey;
    private string $appSecret;
    private string $accessToken;
    private string $shopCipher;
    private string $baseUrl;
    private bool $useSandbox;

    public function __construct(
        string $appKey,
        string $appSecret,
        ?string $accessToken = null,
        ?string $shopCipher = null,
        ?string $baseUrl = null
    ) {
        $this->appKey = $appKey;
        $this->appSecret = $appSecret;
        $this->accessToken = $accessToken ?? '';
        $this->shopCipher = $shopCipher ?? '';
        $this->useSandbox = config('tiktok.api.use_sandbox', false);
        $this->baseUrl = $baseUrl ?? ($this->useSandbox
            ? config('tiktok.api.sandbox_url')
            : config('tiktok.api.base_url'));
    }

    public function setAccessToken(string $token): self
    {
        $this->accessToken = $token;
        return $this;
    }

    public function setShopCipher(string $cipher): self
    {
        $this->shopCipher = $cipher;
        return $this;
    }

    /**
     * Generate signature for API request
     * Based on TikTok Shop API signature algorithm
     */
    public function generateSignature(string $method, string $path, array $params = [], ?array $body = null): string
    {
        // Step 1: Sort query parameters alphabetically and exclude sign/access_token
        $excludedKeys = ['sign', 'access_token'];
        ksort($params);
        $paramString = '';
        foreach ($params as $key => $value) {
            if (!in_array($key, $excludedKeys) && $value !== null && $value !== '') {
                $paramString .= $key . $value;
            }
        }

        // Step 2: Append path
        $signString = $path . $paramString;

        // Step 3: Append body if not multipart
        if ($body && !empty($body)) {
            $signString .= json_encode($body);
        }

        // Step 4: Wrap with app_secret
        $signString = $this->appSecret . $signString . $this->appSecret;

        // Step 5: HMAC-SHA256
        return hash_hmac('sha256', $signString, $this->appSecret);
    }

    /**
     * Make authenticated GET request
     */
    public function get(string $path, array $params = [], array $options = []): ?array
    {
        return $this->request('GET', $path, $params, null, $options);
    }

    /**
     * Make authenticated POST request
     */
    public function post(string $path, array $params = [], ?array $body = null, array $options = []): ?array
    {
        return $this->request('POST', $path, $params, $body, $options);
    }

    /**
     * Make authenticated DELETE request
     */
    public function delete(string $path, array $params = [], array $options = []): ?array
    {
        return $this->request('DELETE', $path, $params, null, $options);
    }

    /**
     * Make API request with signature
     */
    protected function request(
        string $method,
        string $path,
        array $params = [],
        ?array $body = null,
        array $options = []
    ): ?array {
        $maxRetries = config('tiktok.retry.max_attempts', 3);
        $attempt = 0;

        while ($attempt < $maxRetries) {
            $attempt++;
            try {
                return $this->doRequest($method, $path, $params, $body, $options);
            } catch (TikTokApiException $e) {
                // Only retry on rate limit or server errors
                if ($e->isRetryable() && $attempt < $maxRetries) {
                    $backoff = config('tiktok.retry.backoff_seconds', 60) * $attempt;
                    Log::warning("TikTok API retry attempt {$attempt} after {$backoff}s", [
                        'path' => $path,
                        'error' => $e->getMessage()
                    ]);
                    sleep($backoff);
                    continue;
                }
                throw $e;
            }
        }

        return null;
    }

    /**
     * Execute the actual HTTP request
     */
    protected function doRequest(
        string $method,
        string $path,
        array $params,
        ?array $body,
        array $options
    ): ?array {
        // Generate signature
        $params['app_key'] = $this->appKey;
        $params['timestamp'] = (string) time();

        if (!empty($this->shopCipher)) {
            $params['shop_cipher'] = $this->shopCipher;
        }

        $params['sign'] = $this->generateSignature($method, $path, $params, $body);

        $url = $this->baseUrl . $path;

        $requestOptions = [
            'headers' => [
                'Content-Type' => 'application/json',
                'Accept' => 'application/json',
                'x-tts-access-token' => $this->accessToken,
            ],
        ];

        // Merge additional options
        if (!empty($options['headers'])) {
            $requestOptions['headers'] = array_merge($requestOptions['headers'], $options['headers']);
        }

        $http = Http::timeout(30)->withHeaders($requestOptions['headers']);

        if (!empty($params)) {
            $http = $http->withOptions(['query' => $params]);
        }

        if ($method === 'GET') {
            $response = $http->get($url);
        } elseif ($method === 'POST') {
            $payload = $body ?? [];
            $response = $http->asJson()->post($url, $payload);
        } elseif ($method === 'DELETE') {
            $response = $http->delete($url);
        } else {
            throw new \InvalidArgumentException("Unsupported HTTP method: {$method}");
        }

        if ($response->failed()) {
            $statusCode = $response->status();
            $errorBody = $response->json();

            Log::error('TikTok API request failed', [
                'method' => $method,
                'path' => $path,
                'status' => $statusCode,
                'error' => $errorBody,
            ]);

            throw new TikTokApiException(
                $errorBody['message'] ?? 'API request failed',
                $statusCode,
                $errorBody
            );
        }

        $data = $response->json();

        // Check for API errors in response
        if (isset($data['code']) && $data['code'] !== 0) {
            $errorCode = $data['code'];
            $errorMessage = $data['message'] ?? 'Unknown error';

            // Check if retryable
            $retryableCodes = config('tiktok.retry.retry_on_status', []);

            throw new TikTokApiException(
                $errorMessage,
                $errorCode,
                $data
            );
        }

        return $data;
    }

    /**
     * Get shop information
     */
    public function getShopInfo(): ?array
    {
        $response = $this->get(config('tiktok.endpoints.seller.shops'));
        return $response['data'] ?? null;
    }

    /**
     * Get active shops
     */
    public function getActiveShops(): array
    {
        $response = $this->get(config('tiktok.endpoints.seller.shops'));
        return $response['data']['shops'] ?? [];
    }

    /**
     * Get seller permissions
     */
    public function getSellerPermissions(): ?array
    {
        $response = $this->get(config('tiktok.endpoints.seller.permissions'));
        return $response['data'] ?? null;
    }

    /**
     * Get order list with pagination
     * Endpoint: GET /order/202309/orders
     * Matches TikTok SDK: TiktokShopRetailSDK.order.search(params)
     */
    public function getOrders(array $params = []): array
    {
        $defaultParams = [
            'page_size' => config('tiktok.sync.order_batch_size', 50),
            'sort_field' => 'create_time',
            'sort_order' => 'DESC',
            'order_status' => 'ALL',
        ];
        $params = array_merge($defaultParams, $params);

        $queryParams = [
            'page_size' => $params['page_size'],
        ];

        if (isset($params['sort_field'])) {
            $queryParams['sort_field'] = $params['sort_field'];
        }

        if (isset($params['sort_order'])) {
            $queryParams['sort_order'] = $params['sort_order'];
        }

        if (isset($params['page_token'])) {
            $queryParams['page_token'] = $params['page_token'];
        }

        $body = array_diff_key($params, array_flip(['page_size', 'sort_field', 'sort_order', 'page_token']));

        $response = $this->post(
            config('tiktok.endpoints.order.list'),
            $queryParams,
            $body
        );

        return [
            'orders' => $response['data']['orders'] ?? [],
            'next_page_token' => $response['data']['next_page_token'] ?? null,
            'total_count' => $response['data']['total_count'] ?? 0,
        ];
    }

    /**
     * Get order details by IDs
     * Endpoint: GET /order/202309/orders
     * Matches TikTok SDK: TiktokShopRetailSDK.order.getOrderDetail(params)
     */
    public function getOrderDetails(array $orderIds): array
    {
        if (empty($orderIds)) {
            return [];
        }

        $response = $this->get(
            config('tiktok.endpoints.order.detail'),
            ['order_ids' => implode(',', $orderIds)]
        );

        return $response['data']['orders'] ?? [];
    }

    /**
     * Get product list
     */
    public function getProducts(array $params = []): array
    {
        $defaultParams = [
            'page_size' => config('tiktok.sync.product_batch_size', 20),
        ];
        $params = array_merge($defaultParams, $params);

        $response = $this->post(
            config('tiktok.endpoints.product.list'),
            [],
            $params
        );

        return [
            'products' => $response['data']['products'] ?? [],
            'next_page_token' => $response['data']['next_page_token'] ?? null,
            'total_count' => $response['data']['total_count'] ?? 0,
        ];
    }

    /**
     * Get product details
     */
    public function getProductDetails(array $productIds): array
    {
        if (empty($productIds)) {
            return [];
        }

        $response = $this->post(
            config('tiktok.endpoints.product.detail'),
            [],
            ['product_ids' => $productIds]
        );

        return $response['data']['products'] ?? [];
    }

    /**
     * Update inventory
     */
    public function updateInventory(array $inventoryItems): bool
    {
        $response = $this->post(
            config('tiktok.endpoints.inventory.update'),
            [],
            ['inventory_items' => $inventoryItems]
        );

        return isset($response['code']) && $response['code'] === 0;
    }

    /**
     * Decrease inventory
     */
    public function decreaseInventory(array $inventoryItems): bool
    {
        $response = $this->post(
            config('tiktok.endpoints.inventory.decrease'),
            [],
            ['inventory_items' => $inventoryItems]
        );

        return isset($response['code']) && $response['code'] === 0;
    }

    /**
     * Get return/refund list
     */
    public function getReturnRefundList(array $params = []): array
    {
        $response = $this->post(
            config('tiktok.endpoints.return_refund.list'),
            [],
            $params
        );

        return [
            'return_refunds' => $response['data']['return_refunds'] ?? [],
            'next_page_token' => $response['data']['next_page_token'] ?? null,
        ];
    }
}
