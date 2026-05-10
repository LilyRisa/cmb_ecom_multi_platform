<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class OrderPrintLog extends Model
{
    use HasFactory;

    protected $fillable = [
        'order_id',
        'print_type',
        'status',
        'error_message',
        'printer_name',
        'metadata',
        'printed_by',
    ];

    protected $casts = [
        'metadata' => 'array',
    ];

    // Print type constants
    public const TYPE_WAYBILL = 'waybill';
    public const TYPE_INVOICE = 'invoice';
    public const TYPE_LABEL = 'label';
    public const TYPE_PICKING_LIST = 'picking_list';

    // Status constants
    public const STATUS_PENDING = 'pending';
    public const STATUS_SUCCESS = 'success';
    public const STATUS_FAILED = 'failed';

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    public function printedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'printed_by');
    }

    public function scopeForOrder($query, int $orderId)
    {
        return $query->where('order_id', $orderId);
    }

    public function scopeByType($query, string $type)
    {
        return $query->where('print_type', $type);
    }

    public function scopeSuccessful($query)
    {
        return $query->where('status', self::STATUS_SUCCESS);
    }

    public function markAsSuccess(?string $printerName = null): void
    {
        $this->update([
            'status' => self::STATUS_SUCCESS,
            'printer_name' => $printerName,
        ]);
    }

    public function markAsFailed(string $errorMessage): void
    {
        $this->update([
            'status' => self::STATUS_FAILED,
            'error_message' => $errorMessage,
        ]);
    }
}
