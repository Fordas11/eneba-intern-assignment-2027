<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ProductKey extends Model
{
    public const AVAILABLE = 'available';
    public const RESERVED = 'reserved';
    public const SOLD = 'sold';

    protected $fillable = ['offer_id', 'code', 'status', 'order_id', 'reserved_until'];

    // $hidden keeps attributes out of toArray()/JSON, so a key code can't leak by accident.
    // Only the order endpoint for a paid order may expose it, explicitly.
    protected $hidden = ['code'];

    protected $casts = [
        'reserved_until' => 'datetime',
    ];

    public function offer(): BelongsTo
    {
        return $this->belongsTo(Offer::class);
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    /**
     * Keys a buyer could take right now: 'available', or 'reserved' with an expired reservation.
     * This is the single definition of "in stock"; stock counts and checkout both use it.
     * (An Eloquent "local scope": call it as ProductKey::free()->count().)
     */
    public function scopeFree(Builder $query): Builder
    {
        return $query->where(function (Builder $q) {
            $q->where('status', self::AVAILABLE)
              ->orWhere(function (Builder $q) {
                  $q->where('status', self::RESERVED)->where('reserved_until', '<', now());
              });
        });
    }
}
