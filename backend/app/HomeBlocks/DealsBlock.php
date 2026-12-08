<?php

namespace App\HomeBlocks;

use App\Http\Resources\ProductResource;
use App\Models\Product;

/** Biggest discount against the list price first, only products that really are cheaper than it. Only products with an in-stock offer. */
class DealsBlock implements HomeBlockSource
{
    private const LIMIT = 12;

    public function items(): array
    {
        $products = Product::query()
            ->withCheapestPrice() // in-stock only, adds min_price
            ->biggestDiscount()->whereColumn('cheapest.min_price', '<', 'products.msrp_cents')
            ->limit(self::LIMIT)
            ->get();

        return ProductResource::collection($products)->resolve();
    }

    public function seeAll(): ?string
    {
        return '/store?sort=discount';
    }
}
