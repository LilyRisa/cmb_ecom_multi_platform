<?php

namespace App\Models;

use App\Traits\BelongsToTenant;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;

class Order extends Model
{
    use BelongsToTenant, HasFactory, SoftDeletes;

    protected $fillable = [
        'tenant_id',
        'store_id',
        'order_number',
        'store_order_id',
        'external_order_id',
        'external_platform',
        'status',
        'workflow_status',
        'print_status',
        'source',
        'subtotal',
        'discount_amount',
        'shipping_amount',
        'tax_amount',
        'total_amount',
        'currency',
        'customer_name',
        'customer_email',
        'customer_phone',
        'shipping_address',
        'billing_address',
        'customer_notes',
        'seller_note',
        'internal_notes',
        'order_date',
        'paid_at',
        'shipped_at',
        'delivered_at',
        'handed_over_at',
        'handed_over_by',
        'carrier_confirmed_at',
        'delivery_attempts',
        'estimated_delivery',
        // TikTok specific fields
        'tiktok_data',
    ];

    protected $casts = [
        'shipping_address' => 'array',
        'billing_address' => 'array',
        'tiktok_data' => 'array',
        'subtotal' => 'decimal:2',
        'discount_amount' => 'decimal:2',
        'shipping_amount' => 'decimal:2',
        'tax_amount' => 'decimal:2',
        'total_amount' => 'decimal:2',
        'order_date' => 'datetime',
        'paid_at' => 'datetime',
        'shipped_at' => 'datetime',
        'delivered_at' => 'datetime',
        'handed_over_at' => 'datetime',
        'carrier_confirmed_at' => 'datetime',
        'delivery_attempts' => 'integer',
        'estimated_delivery' => 'date',
        'printed_at' => 'datetime',
    ];

    // Order status constants
    public const STATUS_PENDING = 'pending';
    public const STATUS_CONFIRMED = 'confirmed';
    public const STATUS_PROCESSING = 'processing';
    public const STATUS_AWAITING_PRINT = 'awaiting_print';
    public const STATUS_READY_TO_SHIP = 'ready_to_ship';
    public const STATUS_PICKING_UP = 'picking_up';
    public const STATUS_SHIPPED = 'shipped';
    public const STATUS_IN_TRANSIT = 'in_transit';
    public const STATUS_DELIVERED = 'delivered';
    public const STATUS_CANCELLED = 'cancelled';

    // Extended statuses for TikTok and returns
    public const STATUS_ON_HOLD = 'on_hold';
    public const STATUS_PARTIALLY_SHIPPED = 'partially_shipped';
    public const STATUS_FAILED_DELIVERY = 'failed_delivery';
    public const STATUS_REJECTED = 'rejected';      // Order rejected (did not pass validation)
    public const STATUS_RETURNED = 'returned';       // Order returned by customer
    public const STATUS_RETURNING = 'returning';      // Order in process of being returned

    public const STATUSES = [
        self::STATUS_PENDING,
        self::STATUS_CONFIRMED,
        self::STATUS_PROCESSING,
        self::STATUS_AWAITING_PRINT,
        self::STATUS_READY_TO_SHIP,
        self::STATUS_PICKING_UP,
        self::STATUS_SHIPPED,
        self::STATUS_IN_TRANSIT,
        self::STATUS_DELIVERED,
        self::STATUS_CANCELLED,
        self::STATUS_ON_HOLD,
        self::STATUS_PARTIALLY_SHIPPED,
        self::STATUS_FAILED_DELIVERY,
        self::STATUS_REJECTED,
        self::STATUS_RETURNED,
        self::STATUS_RETURNING,
    ];

    // Status labels
    public const STATUS_LABELS = [
        self::STATUS_PENDING => 'Chờ xử lý',
        self::STATUS_CONFIRMED => 'Đã xác nhận',
        self::STATUS_PROCESSING => 'Đang chuẩn bị',
        self::STATUS_AWAITING_PRINT => 'Chờ in',
        self::STATUS_READY_TO_SHIP => 'Sẵn sàng giao',
        self::STATUS_PICKING_UP => 'Chờ lấy hàng',
        self::STATUS_SHIPPED => 'Đã giao cho ĐVVC',
        self::STATUS_IN_TRANSIT => 'Đang vận chuyển',
        self::STATUS_DELIVERED => 'Đã giao hàng',
        self::STATUS_CANCELLED => 'Đã hủy',
        self::STATUS_ON_HOLD => 'Tạm giữ',
        self::STATUS_PARTIALLY_SHIPPED => 'Giao một phần',
        self::STATUS_FAILED_DELIVERY => 'Giao thất bại',
        self::STATUS_REJECTED => 'Từ chối',
        self::STATUS_RETURNED => 'Đã hoàn hàng',
        self::STATUS_RETURNING => 'Đang hoàn hàng',
    ];

    // Workflow status constants (chi tiết hơn status chính)
    public const WORKFLOW_PENDING = 'pending';
    public const WORKFLOW_CONFIRMED = 'confirmed';
    public const WORKFLOW_PREPARING = 'preparing';
    public const WORKFLOW_AWAITING_PRINT = 'awaiting_print';
    public const WORKFLOW_PRINTED = 'printed';
    public const WORKFLOW_READY_TO_SHIP = 'ready_to_ship';
    public const WORKFLOW_PICKING_UP = 'picking_up';
    public const WORKFLOW_PICKED_UP = 'picked_up';
    public const WORKFLOW_IN_TRANSIT = 'in_transit';
    public const WORKFLOW_OUT_FOR_DELIVERY = 'out_for_delivery';
    public const WORKFLOW_DELIVERED = 'delivered';
    public const WORKFLOW_FAILED = 'failed';
    public const WORKFLOW_RETURNED = 'returned';
    public const WORKFLOW_CANCELLED = 'cancelled';

    public const WORKFLOW_STATUSES = [
        self::WORKFLOW_PENDING,
        self::WORKFLOW_CONFIRMED,
        self::WORKFLOW_PREPARING,
        self::WORKFLOW_AWAITING_PRINT,
        self::WORKFLOW_PRINTED,
        self::WORKFLOW_READY_TO_SHIP,
        self::WORKFLOW_PICKING_UP,
        self::WORKFLOW_PICKED_UP,
        self::WORKFLOW_IN_TRANSIT,
        self::WORKFLOW_OUT_FOR_DELIVERY,
        self::WORKFLOW_DELIVERED,
        self::WORKFLOW_FAILED,
        self::WORKFLOW_RETURNED,
        self::WORKFLOW_CANCELLED,
    ];

    // Workflow status labels
    public const WORKFLOW_STATUS_LABELS = [
        self::WORKFLOW_PENDING => 'Chờ xác nhận',
        self::WORKFLOW_CONFIRMED => 'Đã xác nhận',
        self::WORKFLOW_PREPARING => 'Đang chuẩn bị hàng',
        self::WORKFLOW_AWAITING_PRINT => 'Chờ in đơn',
        self::WORKFLOW_PRINTED => 'Đã in đơn',
        self::WORKFLOW_READY_TO_SHIP => 'Sẵn sàng giao',
        self::WORKFLOW_PICKING_UP => 'Đang chờ lấy hàng',
        self::WORKFLOW_PICKED_UP => 'Đã lấy hàng',
        self::WORKFLOW_IN_TRANSIT => 'Đang vận chuyển',
        self::WORKFLOW_OUT_FOR_DELIVERY => 'Đang giao hàng',
        self::WORKFLOW_DELIVERED => 'Đã giao hàng',
        self::WORKFLOW_FAILED => 'Giao thất bại',
        self::WORKFLOW_RETURNED => 'Hoàn hàng',
        self::WORKFLOW_CANCELLED => 'Đã hủy',
    ];

    // Print status constants
    public const PRINT_PENDING = 'pending';
    public const PRINT_PRINTED = 'printed';
    public const PRINT_FAILED = 'failed';

    // Source constants
    public const SOURCE_MANUAL = 'manual';
    public const SOURCE_TIKTOK = 'tiktok';
    public const SOURCE_SHOPEE = 'shopee';
    public const SOURCE_LAZADA = 'lazada';

    public const SOURCES = [
        self::SOURCE_MANUAL,
        self::SOURCE_TIKTOK,
        self::SOURCE_SHOPEE,
        self::SOURCE_LAZADA,
    ];

    // Source labels
    public const SOURCE_LABELS = [
        self::SOURCE_MANUAL => 'Thủ công',
        self::SOURCE_TIKTOK => 'TikTok Shop',
        self::SOURCE_SHOPEE => 'Shopee',
        self::SOURCE_LAZADA => 'Lazada',
    ];

    public function items(): HasMany
    {
        return $this->hasMany(OrderItem::class);
    }

    public function store(): BelongsTo
    {
        return $this->belongsTo(Store::class);
    }

    public function fulfillment(): HasOne
    {
        return $this->hasOne(Fulfillment::class);
    }

    public function statusHistory(): HasMany
    {
        return $this->hasMany(OrderStatusHistory::class)->orderBy('created_at', 'asc');
    }

    public function printLogs(): HasMany
    {
        return $this->hasMany(OrderPrintLog::class);
    }

    public function deliveryLogs(): HasMany
    {
        return $this->hasMany(OrderDeliveryLog::class)->orderBy('event_time', 'desc');
    }

    public function handedOverBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'handed_over_by');
    }

    public function printedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'printed_by');
    }

    public function isPaid(): bool
    {
        return $this->paid_at !== null;
    }

    public function isCancelled(): bool
    {
        return $this->status === self::STATUS_CANCELLED;
    }

    public function isCompleted(): bool
    {
        return $this->status === self::STATUS_DELIVERED;
    }

    public function isCod(): bool
    {
        return $this->tiktok_data['is_cod'] ?? false;
    }

    public function getStatusLabel(): string
    {
        return self::STATUS_LABELS[$this->status] ?? $this->status;
    }

    public function getSourceLabel(): string
    {
        return self::SOURCE_LABELS[$this->source] ?? $this->source;
    }

    public function getShippingAddressFormatted(): ?string
    {
        $address = $this->shipping_address;
        if (!$address) {
            return null;
        }

        if (is_string($address)) {
            $address = json_decode($address, true);
        }

        return $address['full_address'] ?? $address['address1'] ?? null;
    }

    /**
     * Kiểm tra trạng thái có thể chuyển đổi
     */
    public function canChangeStatus(string $newStatus): bool
    {
        $transitions = $this->getAllowedTransitions();
        return in_array($newStatus, $transitions);
    }

    /**
     * Lấy danh sách trạng thái có thể chuyển đổi
     */
    public function getAllowedTransitions(): array
    {
        return match ($this->status) {
            self::STATUS_PENDING => [self::STATUS_CONFIRMED, self::STATUS_CANCELLED, self::STATUS_REJECTED],
            self::STATUS_CONFIRMED => [self::STATUS_PROCESSING, self::STATUS_AWAITING_PRINT, self::STATUS_CANCELLED, self::STATUS_REJECTED],
            self::STATUS_PROCESSING => [self::STATUS_AWAITING_PRINT, self::STATUS_CANCELLED],
            self::STATUS_AWAITING_PRINT => [self::STATUS_READY_TO_SHIP, self::STATUS_CANCELLED],
            self::STATUS_READY_TO_SHIP => [self::STATUS_PICKING_UP, self::STATUS_CANCELLED],
            self::STATUS_PICKING_UP => [self::STATUS_SHIPPED, self::STATUS_CANCELLED],
            self::STATUS_SHIPPED => [self::STATUS_IN_TRANSIT],
            self::STATUS_IN_TRANSIT => [self::STATUS_DELIVERED, self::STATUS_FAILED_DELIVERY],
            self::STATUS_DELIVERED => [self::STATUS_RETURNING, self::STATUS_RETURNED],  // Can initiate return
            self::STATUS_CANCELLED => [],
            self::STATUS_ON_HOLD => [self::STATUS_PENDING, self::STATUS_CANCELLED],
            self::STATUS_PARTIALLY_SHIPPED => [self::STATUS_SHIPPED, self::STATUS_DELIVERED, self::STATUS_CANCELLED],
            self::STATUS_FAILED_DELIVERY => [self::STATUS_SHIPPED, self::STATUS_DELIVERED, self::STATUS_CANCELLED],
            self::STATUS_REJECTED => [self::STATUS_PENDING],  // Can re-evaluate rejected orders
            self::STATUS_RETURNING => [self::STATUS_RETURNED, self::STATUS_DELIVERED],  // Return in progress
            self::STATUS_RETURNED => [],  // Final state
            default => [],
        };
    }

    /**
     * Lấy label cho trạng thái workflow
     */
    public function getWorkflowStatusLabel(): string
    {
        return self::WORKFLOW_STATUS_LABELS[$this->workflow_status] ?? $this->workflow_status ?? 'Chưa xác định';
    }

    /**
     * Kiểm tra đơn đã in chưa
     */
    public function isPrinted(): bool
    {
        return $this->print_status === self::PRINT_PRINTED;
    }

    /**
     * Kiểm tra đơn có thể in
     */
    public function canPrint(): bool
    {
        return in_array($this->status, [
            self::STATUS_AWAITING_PRINT,
            self::STATUS_READY_TO_SHIP,
            self::STATUS_PICKING_UP,
        ]) && !$this->isPrinted();
    }

    /**
     * Kiểm tra đơn đã giao thành công
     */
    public function isDelivered(): bool
    {
        return $this->status === self::STATUS_DELIVERED;
    }

    /**
     * Kiểm tra đơn đang ở trạng thái chờ in
     */
    public function isAwaitingPrint(): bool
    {
        return $this->status === self::STATUS_AWAITING_PRINT;
    }

    /**
     * Kiểm tra đơn đang chờ lấy hàng
     */
    public function isPickingUp(): bool
    {
        return $this->status === self::STATUS_PICKING_UP;
    }

    /**
     * Kiểm tra đơn đang vận chuyển
     */
    public function isInTransit(): bool
    {
        return in_array($this->status, [self::STATUS_SHIPPED, self::STATUS_IN_TRANSIT]);
    }

    /**
     * Lấy thông tin bước tiếp theo trong workflow
     */
    public function getNextWorkflowStep(): ?array
    {
        $steps = $this->getWorkflowSteps();
        $currentIndex = array_search($this->workflow_status ?? self::WORKFLOW_PENDING, array_column($steps, 'status'));

        if ($currentIndex === false || $currentIndex >= count($steps) - 1) {
            return null;
        }

        return $steps[$currentIndex + 1];
    }

    /**
     * Lấy danh sách các bước trong workflow
     */
    public function getWorkflowSteps(): array
    {
        return [
            ['status' => self::WORKFLOW_PENDING, 'label' => 'Chờ xác nhận', 'icon' => 'clock'],
            ['status' => self::WORKFLOW_CONFIRMED, 'label' => 'Đã xác nhận', 'icon' => 'check'],
            ['status' => self::WORKFLOW_PREPARING, 'label' => 'Chuẩn bị hàng', 'icon' => 'package'],
            ['status' => self::WORKFLOW_AWAITING_PRINT, 'label' => 'Chờ in đơn', 'icon' => 'printer'],
            ['status' => self::WORKFLOW_PRINTED, 'label' => 'Đã in đơn', 'icon' => 'check-circle'],
            ['status' => self::WORKFLOW_READY_TO_SHIP, 'label' => 'Sẵn sàng giao', 'icon' => 'truck'],
            ['status' => self::WORKFLOW_PICKING_UP, 'label' => 'Chờ lấy hàng', 'icon' => 'truck'],
            ['status' => self::WORKFLOW_PICKED_UP, 'label' => 'Đã lấy hàng', 'icon' => 'check'],
            ['status' => self::WORKFLOW_IN_TRANSIT, 'label' => 'Đang vận chuyển', 'icon' => 'truck'],
            ['status' => self::WORKFLOW_DELIVERED, 'label' => 'Đã giao hàng', 'icon' => 'home'],
        ];
    }

    public function scopePending($query)
    {
        return $query->where('status', self::STATUS_PENDING);
    }

    public function scopeConfirmed($query)
    {
        return $query->where('status', self::STATUS_CONFIRMED);
    }

    public function scopeProcessing($query)
    {
        return $query->where('status', self::STATUS_PROCESSING);
    }

    public function scopeAwaitingPrint($query)
    {
        return $query->where('status', self::STATUS_AWAITING_PRINT);
    }

    public function scopeReadyToShip($query)
    {
        return $query->where('status', self::STATUS_READY_TO_SHIP);
    }

    public function scopePickingUp($query)
    {
        return $query->where('status', self::STATUS_PICKING_UP);
    }

    public function scopeShipped($query)
    {
        return $query->where('status', self::STATUS_SHIPPED);
    }

    public function scopeInTransit($query)
    {
        return $query->where('status', self::STATUS_IN_TRANSIT);
    }

    public function scopeDelivered($query)
    {
        return $query->where('status', self::STATUS_DELIVERED);
    }

    public function scopeCancelled($query)
    {
        return $query->where('status', self::STATUS_CANCELLED);
    }

    public function scopeFromStore($query, $storeId)
    {
        return $query->where('store_id', $storeId);
    }

    public function scopeFromSource($query, $source)
    {
        return $query->where('source', $source);
    }

    public function scopeBetweenDates($query, $startDate, $endDate)
    {
        return $query->whereBetween('order_date', [$startDate, $endDate]);
    }

    public function scopeAwaitingPrintOrders($query)
    {
        return $query->whereIn('status', [
            self::STATUS_AWAITING_PRINT,
            self::STATUS_READY_TO_SHIP,
            self::STATUS_PICKING_UP,
        ])->where('print_status', self::PRINT_PENDING);
    }
}
