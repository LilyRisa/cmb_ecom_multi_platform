<?php

namespace App\Models;

use App\Traits\BelongsToTenant;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class IntegrationLog extends Model
{
    use BelongsToTenant, HasFactory;

    protected $table = 'integration_logs';

    protected $fillable = [
        'tenant_id',
        'store_id',
        'platform',
        'event_type',
        'event_name',
        'request_payload',
        'response_payload',
        'status_code',
        'status',
        'error_message',
        'source',
        'action',
        'metadata',
        'ip_address',
        'user_agent',
        'started_at',
        'completed_at',
        'duration_ms',
    ];

    protected $casts = [
        'request_payload' => 'array',
        'response_payload' => 'array',
        'metadata' => 'array',
        'started_at' => 'datetime',
        'completed_at' => 'datetime',
        'duration_ms' => 'integer',
    ];

    public const STATUS_PENDING = 'pending';
    public const STATUS_SUCCESS = 'success';
    public const STATUS_FAILED = 'failed';

    public const SOURCE_INTERNAL = 'internal';
    public const SOURCE_WEBHOOK = 'webhook';
    public const SOURCE_API = 'api';

    public function scopeSuccess($query)
    {
        return $query->where('status', self::STATUS_SUCCESS);
    }

    public function scopeFailed($query)
    {
        return $query->where('status', self::STATUS_FAILED);
    }

    public function scopeByPlatform($query, string $platform)
    {
        return $query->where('platform', $platform);
    }

    public function scopeByStore($query, int $storeId)
    {
        return $query->where('store_id', $storeId);
    }

    public function scopeByEventType($query, string $eventType)
    {
        return $query->where('event_type', $eventType);
    }

    public function scopeByDateRange($query, $startDate, $endDate)
    {
        return $query->whereBetween('created_at', [$startDate, $endDate]);
    }

    public function markAsSuccess(array $responsePayload = [], ?int $statusCode = 200): void
    {
        $this->update([
            'status' => self::STATUS_SUCCESS,
            'response_payload' => $responsePayload,
            'status_code' => $statusCode,
            'completed_at' => now(),
            'duration_ms' => $this->started_at ? now()->diffInMilliseconds($this->started_at) : null,
        ]);
    }

    public function markAsFailed(string $errorMessage, array $responsePayload = [], ?int $statusCode = 500): void
    {
        $this->update([
            'status' => self::STATUS_FAILED,
            'error_message' => $errorMessage,
            'response_payload' => $responsePayload,
            'status_code' => $statusCode,
            'completed_at' => now(),
            'duration_ms' => $this->started_at ? now()->diffInMilliseconds($this->started_at) : null,
        ]);
    }

    public function isSuccess(): bool
    {
        return $this->status === self::STATUS_SUCCESS;
    }

    public function isFailed(): bool
    {
        return $this->status === self::STATUS_FAILED;
    }
}
