<?php

namespace App\Models;

use App\Traits\BelongsToTenant;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Store extends Model
{
    use HasFactory, BelongsToTenant;

    protected $fillable = [
        'name',
        'code',
        'platform',
        'api_key',
        'api_secret',
        'shop_id',
        'status',
        'settings',
        'webhook_config',
        'is_active',
        'last_sync_at',
    ];

    protected $casts = [
        'settings' => 'array',
        'webhook_config' => 'array',
        'is_active' => 'boolean',
        'last_sync_at' => 'datetime',
    ];

    public const PLATFORMS = ['tiktok', 'shopee', 'lazada', 'manual'];

    public function storeConnections(): HasMany
    {
        return $this->hasMany(StoreConnection::class);
    }

    public function connection(): HasMany
    {
        return $this->storeConnections();
    }

    public function orders(): HasMany
    {
        return $this->hasMany(Order::class);
    }

    public function isConnected(): bool
    {
        return $this->connection()->where('status', 'active')->exists();
    }

    public function markSynced(): void
    {
        $this->update(['last_sync_at' => now()]);
    }
}
