<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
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

    /**
     * Local scope (call as Product::query()->withCheapestPrice()): keeps only products that have an
     * offer with a free key and adds that offer's price as `min_price`. Store, search and autocomplete
     * all use this, so they always agree on a product's price.
     */
    public function scopeWithCheapestPrice(Builder $query): void
    {
        $cheapest = Offer::query()
            ->select('product_id')
            ->selectRaw('min(price_cents) as min_price')
            ->whereHas('keys', fn ($keys) => $keys->free())
            ->groupBy('product_id');

        $query->joinSub($cheapest, 'cheapest', 'cheapest.product_id', '=', 'products.id')
            ->select('products.*', 'cheapest.min_price');
    }

    /** Order by number of sold keys, most first. Use after withCheapestPrice(). */
    public function scopeBestselling(Builder $query): void
    {
        $query->orderByRaw(
            '(select count(*) from product_keys k join offers o on o.id = k.offer_id where o.product_id = products.id and k.status = ?) desc',
            [ProductKey::SOLD],
        )->orderBy('products.id');
    }

    /** Order by relative discount (cheapest in-stock price vs list price), biggest first. Needs withCheapestPrice(). */
    public function scopeBiggestDiscount(Builder $query): void
    {
        $query->orderByRaw('(products.msrp_cents - cheapest.min_price)::float / products.msrp_cents desc')->orderBy('products.id');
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
