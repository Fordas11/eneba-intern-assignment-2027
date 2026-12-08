<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Order extends Model
{
    public const PENDING = 'pending';
    public const PAID = 'paid';
    public const FAILED = 'failed';
    public const EXPIRED = 'expired';

    /** Minutes a pending order (and its key reservations) is held. */
    public const RESERVATION_MINUTES = 15;

    protected $fillable = ['user_id', 'status', 'total_cents', 'expires_at', 'paid_at'];

    protected $casts = [
        'expires_at' => 'datetime',
        'paid_at' => 'datetime',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function items(): HasMany
    {
        return $this->hasMany(OrderItem::class);
    }

    public function keys(): HasMany
    {
        return $this->hasMany(ProductKey::class);
    }
}
