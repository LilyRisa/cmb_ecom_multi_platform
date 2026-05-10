<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class OrderDeliveryLog extends Model
{
    use HasFactory;

    protected $fillable = [
        'order_id',
        'event_type',
        'event_description',
        'location',
        'event_time',
        'event_data',
        'source',
        'created_by',
    ];

    protected $casts = [
        'event_time' => 'datetime',
        'event_data' => 'array',
    ];

    // Event type constants
    public const EVENT_PICKED_UP = 'picked_up';              // Đã lấy hàng
    public const EVENT_IN_TRANSIT = 'in_transit';            // Đang vận chuyển
    public const EVENT_OUT_FOR_DELIVERY = 'out_for_delivery'; // Đang giao hàng
    public const EVENT_DELIVERED = 'delivered';              // Đã giao thành công
    public const EVENT_FAILED_DELIVERY = 'failed_delivery';  // Giao hàng thất bại
    public const EVENT_RETURNED = 'returned';                // Hoàn hàng
    public const EVENT_AT_PICKUP_POINT = 'at_pickup_point'; // Đến điểm nhận
    public const EVENT_LEFT_PICKUP_POINT = 'left_pickup_point'; // Rời điểm nhận

    // Event type labels
    public const EVENT_LABELS = [
        self::EVENT_PICKED_UP => 'Đã lấy hàng',
        self::EVENT_IN_TRANSIT => 'Đang vận chuyển',
        self::EVENT_OUT_FOR_DELIVERY => 'Đang giao hàng',
        self::EVENT_DELIVERED => 'Đã giao hàng',
        self::EVENT_FAILED_DELIVERY => 'Giao hàng thất bại',
        self::EVENT_RETURNED => 'Hoàn hàng',
        self::EVENT_AT_PICKUP_POINT => 'Đến điểm nhận',
        self::EVENT_LEFT_PICKUP_POINT => 'Rời điểm nhận',
    ];

    // Source constants
    public const SOURCE_INTERNAL = 'internal';           // Thao tác nội bộ
    public const SOURCE_CARRIER_API = 'carrier_api';    // API từ ĐVVC
    public const SOURCE_WEBHOOK = 'webhook';            // Webhook từ ĐVVC
    public const SOURCE_SCANNER = 'scanner';           // Quét mã vạch

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function scopeForOrder($query, int $orderId)
    {
        return $query->where('order_id', $orderId);
    }

    public function scopeByEventType($query, string $eventType)
    {
        return $query->where('event_type', $eventType);
    }

    public function scopeFromSource($query, string $source)
    {
        return $query->where('source', $source);
    }

    public function scopeInternal($query)
    {
        return $query->where('source', self::SOURCE_INTERNAL);
    }

    public function scopeFromCarrier($query)
    {
        return $query->whereIn('source', [self::SOURCE_CARRIER_API, self::SOURCE_WEBHOOK]);
    }

    public function getEventLabel(): string
    {
        return self::EVENT_LABELS[$this->event_type] ?? $this->event_type;
    }

    /**
     * Tạo log từ webhook/event bên ngoài
     */
    public static function createFromCarrierEvent(
        Order $order,
        string $eventType,
        array $eventData = [],
        ?string $location = null
    ): self {
        return self::create([
            'order_id' => $order->id,
            'event_type' => $eventType,
            'event_description' => $eventData['description'] ?? self::EVENT_LABELS[$eventType] ?? null,
            'location' => $location ?? $eventData['location'] ?? null,
            'event_time' => $eventData['timestamp'] ?? now(),
            'event_data' => $eventData,
            'source' => $eventData['source'] ?? self::SOURCE_CARRIER_API,
        ]);
    }

    /**
     * Tạo log từ thao tác nội bộ
     */
    public static function createInternalEvent(
        Order $order,
        string $eventType,
        ?string $description = null,
        ?int $userId = null
    ): self {
        return self::create([
            'order_id' => $order->id,
            'event_type' => $eventType,
            'event_description' => $description ?? self::EVENT_LABELS[$eventType] ?? null,
            'event_time' => now(),
            'source' => self::SOURCE_INTERNAL,
            'created_by' => $userId,
        ]);
    }
}
