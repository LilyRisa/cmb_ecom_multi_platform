<?php

namespace App\Services\Order;

use App\Models\Order;
use App\Models\Tenant;
use Illuminate\Support\Collection;

class DuplicateOrderDetectionService
{
    // Detection thresholds (in minutes)
    protected const HIGH_RISK_WINDOW = 5;    // Same customer + same items within 5 minutes
    protected const MEDIUM_RISK_WINDOW = 1440; // Same customer + same items within 24 hours (1 day)

    /**
     * Check for potential duplicate orders
     *
     * @param Tenant $tenant
     * @param array $orderData New order data to check
     * @return array Detection result with risk level and details
     */
    public function detect(Tenant $tenant, array $orderData): array
    {
        $customerPhone = $orderData['customer_phone'] ?? null;
        $customerEmail = $orderData['customer_email'] ?? null;
        $items = $orderData['items'] ?? [];
        $storeId = $orderData['store_id'] ?? null;
        $externalOrderId = $orderData['external_order_id'] ?? null;

        // If external order ID exists, check for exact duplicate
        if ($externalOrderId && $storeId) {
            $exactDuplicate = $this->findExactDuplicateByExternalId($tenant, $storeId, $externalOrderId);
            if ($exactDuplicate) {
                return [
                    'is_duplicate' => true,
                    'risk_level' => 'exact',
                    'confidence' => 100,
                    'matched_order_id' => $exactDuplicate->id,
                    'matched_order_number' => $exactDuplicate->order_number,
                    'message' => 'Order already exists with same external order ID',
                    'action' => 'skip',
                ];
            }
        }

        // Check for potential duplicates based on customer and items
        $duplicates = $this->findPotentialDuplicates($tenant, $customerPhone, $customerEmail, $items, $storeId);

        if ($duplicates->isEmpty()) {
            return [
                'is_duplicate' => false,
                'risk_level' => 'none',
                'confidence' => 0,
                'matched_orders' => [],
                'message' => 'No duplicates detected',
                'action' => 'allow',
            ];
        }

        // Categorize duplicates by risk level
        $highRisk = $duplicates->filter(fn($d) => $d['risk_level'] === 'high');
        $mediumRisk = $duplicates->filter(fn($d) => $d['risk_level'] === 'medium');
        $lowRisk = $duplicates->filter(fn($d) => $d['risk_level'] === 'low');

        $highestRisk = !$highRisk->isEmpty() ? 'high' : (!$mediumRisk->isEmpty() ? 'medium' : 'low');
        $confidence = !$highRisk->isEmpty() ? 95 : (!$mediumRisk->isEmpty() ? 75 : 50);

        return [
            'is_duplicate' => true,
            'risk_level' => $highestRisk,
            'confidence' => $confidence,
            'matched_orders' => $duplicates->toArray(),
            'high_risk_count' => $highRisk->count(),
            'medium_risk_count' => $mediumRisk->count(),
            'low_risk_count' => $lowRisk->count(),
            'message' => $this->getRiskMessage($highestRisk, $duplicates->count()),
            'action' => $this->getRecommendedAction($highestRisk),
        ];
    }

    /**
     * Find exact duplicate by external order ID
     */
    protected function findExactDuplicateByExternalId(Tenant $tenant, int $storeId, string $externalOrderId): ?Order
    {
        return Order::where('tenant_id', $tenant->id)
            ->where('store_id', $storeId)
            ->where('external_order_id', $externalOrderId)
            ->first();
    }

    /**
     * Find potential duplicates based on customer and items
     */
    protected function findPotentialDuplicates(
        Tenant $tenant,
        ?string $customerPhone,
        ?string $customerEmail,
        array $items,
        ?int $storeId
    ): Collection {
        $duplicates = collect();

        if (!$customerPhone && !$customerEmail) {
            return $duplicates;
        }

        // Build base query for orders in recent time window
        $recentTime = now()->subMinutes(self::MEDIUM_RISK_WINDOW);
        $query = Order::where('tenant_id', $tenant->id)
            ->where('created_at', '>=', $recentTime)
            ->whereNotIn('status', ['cancelled', 'refunded']);

        if ($storeId) {
            $query->where('store_id', $storeId);
        }

        // Find orders with same phone or email
        $candidateOrders = clone $query;
        if ($customerPhone) {
            $candidateOrders->orWhere('customer_phone', $customerPhone);
        }
        if ($customerEmail) {
            $candidateOrders->orWhere('customer_email', $customerEmail);
        }

        $candidateOrders = $candidateOrders->get();

        // Extract SKU list from new order items
        $newSkus = collect($items)
            ->pluck('sku')
            ->filter()
            ->map(fn($sku) => strtoupper(trim($sku)))
            ->toArray();

        foreach ($candidateOrders as $order) {
            $riskLevel = 'low';
            $matchingItems = [];

            // Get existing order SKUs
            $existingSkus = $order->items
                ->pluck('sku')
                ->filter()
                ->map(fn($sku) => strtoupper(trim($sku)))
                ->toArray();

            // Check for matching items
            $commonSkus = array_intersect($newSkus, $existingSkus);

            if (!empty($commonSkus)) {
                $matchPercentage = count($commonSkus) / max(count($newSkus), 1) * 100;

                if ($matchPercentage >= 80) {
                    // Check time window for risk level
                    $minutesAgo = now()->diffInMinutes($order->created_at);

                    if ($minutesAgo <= self::HIGH_RISK_WINDOW) {
                        $riskLevel = 'high';
                    } elseif ($minutesAgo <= self::MEDIUM_RISK_WINDOW) {
                        $riskLevel = 'medium';
                    }
                }

                $matchingItems = array_values($commonSkus);
            }

            if (!empty($matchingItems)) {
                $duplicates->push([
                    'order_id' => $order->id,
                    'order_number' => $order->order_number,
                    'created_at' => $order->created_at->toIso8601String(),
                    'minutes_ago' => now()->diffInMinutes($order->created_at),
                    'risk_level' => $riskLevel,
                    'customer_phone' => $order->customer_phone,
                    'customer_email' => $order->customer_email,
                    'total_amount' => $order->total_amount,
                    'status' => $order->status,
                    'matching_items' => $matchingItems,
                    'match_percentage' => count($matchingItems) / max(count($newSkus), 1) * 100,
                ]);
            }
        }

        // Sort by risk level (high first) then by creation time (recent first)
        return $duplicates->sortByDesc(function ($d) {
            $riskScore = match($d['risk_level']) {
                'high' => 100,
                'medium' => 50,
                'low' => 10,
            };
            return $riskScore - $d['minutes_ago'];
        })->values();
    }

    /**
     * Get risk message based on level
     */
    protected function getRiskMessage(string $riskLevel, int $count): string
    {
        return match($riskLevel) {
            'high' => "HIGH RISK: Found {$count} potential duplicate(s) with same customer and items within 5 minutes. This could be a duplicate order.",
            'medium' => "MEDIUM RISK: Found {$count} potential duplicate(s) with same customer and items within 24 hours.",
            'low' => "LOW RISK: Found {$count} potential duplicate(s) with similar customer information.",
            default => 'No duplicates detected.',
        };
    }

    /**
     * Get recommended action based on risk level
     */
    protected function getRecommendedAction(string $riskLevel): string
    {
        return match($riskLevel) {
            'high' => 'block',     // Block creation, require confirmation
            'medium' => 'warn',     // Warn user but allow creation
            'low' => 'log',        // Just log for audit
            default => 'allow',
        };
    }

    /**
     * Check if order should be blocked based on detection result
     */
    public function shouldBlock(array $detectionResult): bool
    {
        return ($detectionResult['risk_level'] ?? 'none') === 'high';
    }

    /**
     * Check if user should be warned based on detection result
     */
    public function shouldWarn(array $detectionResult): bool
    {
        $riskLevel = $detectionResult['risk_level'] ?? 'none';
        return in_array($riskLevel, ['high', 'medium']);
    }
}
