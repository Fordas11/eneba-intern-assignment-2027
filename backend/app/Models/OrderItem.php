<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

class OrderItem extends Model
{
    protected $fillable = ['order_id', 'offer_id', 'product_key_id', 'price_cents', 'revealed_at'];

    protected $casts = ['revealed_at' => 'datetime'];

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    public function offer(): BelongsTo
    {
        return $this->belongsTo(Offer::class);
    }

    public function review(): HasOne
    {
        return $this->hasOne(Review::class);
    }

    public function productKey(): BelongsTo
    {
        return $this->belongsTo(ProductKey::class);
    }
}
