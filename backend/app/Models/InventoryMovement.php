<?php

namespace App\Models;

use App\Traits\BelongsToTenant;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;

class InventoryMovement extends Model
{
    use BelongsToTenant, HasFactory;

    protected $table = 'inventory_movements';

    protected $fillable = [
        'variant_id',
        'warehouse_id',
        'type',
        'quantity_before',
        'quantity_change',
        'quantity_after',
        'reference_type',
        'reference_id',
        'reason',
        'notes',
        'created_by',
    ];

    protected $casts = [
        'quantity_before' => 'integer',
        'quantity_change' => 'integer',
        'quantity_after' => 'integer',
    ];

    public const TYPE_ADDITION = 'addition';
    public const TYPE_REDUCTION = 'reduction';
    public const TYPE_DAMAGE = 'damage';
    public const TYPE_RETURN = 'return';
    public const TYPE_TRANSFER_IN = 'transfer_in';
    public const TYPE_TRANSFER_OUT = 'transfer_out';
    public const TYPE_SYNC = 'sync';
    public const TYPE_ORDER = 'order';
    public const TYPE_ORDER_CANCEL = 'order_cancel';
    public const TYPE_INITIAL = 'initial';

    public const TYPES = [
        self::TYPE_ADDITION,
        self::TYPE_REDUCTION,
        self::TYPE_DAMAGE,
        self::TYPE_RETURN,
        self::TYPE_TRANSFER_IN,
        self::TYPE_TRANSFER_OUT,
        self::TYPE_SYNC,
        self::TYPE_ORDER,
        self::TYPE_ORDER_CANCEL,
        self::TYPE_INITIAL,
    ];

    public function variant(): BelongsTo
    {
        return $this->belongsTo(ProductVariant::class, 'variant_id');
    }

    public function warehouse(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function reference(): MorphTo
    {
        return $this->morphTo(__FUNCTION__, 'reference_type', 'reference_id');
    }

    public function isAddition(): bool
    {
        return in_array($this->type, [self::TYPE_ADDITION, self::TYPE_RETURN, self::TYPE_TRANSFER_IN, self::TYPE_SYNC]);
    }

    public function isDeduction(): bool
    {
        return in_array($this->type, [self::TYPE_REDUCTION, self::TYPE_DAMAGE, self::TYPE_TRANSFER_OUT, self::TYPE_ORDER, self::TYPE_ORDER_CANCEL]);
    }

    public function getSignedQuantityAttribute(): int
    {
        if ($this->isAddition()) {
            return $this->quantity_change;
        }
        return -$this->quantity_change;
    }

    public function scopeOfType($query, string $type)
    {
        return $query->where('type', $type);
    }

    public function scopeForVariant($query, int $variantId)
    {
        return $query->where('variant_id', $variantId);
    }

    public function scopeForWarehouse($query, int $warehouseId)
    {
        return $query->where('warehouse_id', $warehouseId);
    }

    public function scopeInDateRange($query, $startDate, $endDate)
    {
        return $query->whereBetween('created_at', [$startDate, $endDate]);
    }
}
