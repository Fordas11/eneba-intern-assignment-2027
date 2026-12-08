<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Offer extends Model
{
    protected $fillable = ['product_id', 'seller_id', 'price_cents'];

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function seller(): BelongsTo
    {
        return $this->belongsTo(Seller::class);
    }

    /** Receipt lines of every order that reserved a key of this offer. */
    public function items(): HasMany
    {
        return $this->hasMany(OrderItem::class);
    }

    public function keys(): HasMany
    {
        return $this->hasMany(ProductKey::class);
    }
}
