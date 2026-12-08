<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Product extends Model
{
    protected $fillable = [
        'slug', 'title', 'platform', 'region', 'genre',
        'image_url', 'description', 'release_date', 'msrp_cents',
    ];

    // $casts tells Eloquent to convert raw DB values into PHP types.
    protected $casts = [
        'release_date' => 'date',
    ];

    public function offers(): HasMany
    {
        return $this->hasMany(Offer::class);
    }

    /** How much cheaper $priceCents is than the list price, as a whole percent. Null if not cheaper. */
    public function discountPercent(?int $priceCents): ?int
    {
        if ($priceCents === null || $priceCents >= $this->msrp_cents) {
            return null;
        }

        return (int) round((1 - $priceCents / $this->msrp_cents) * 100);
    }
}
