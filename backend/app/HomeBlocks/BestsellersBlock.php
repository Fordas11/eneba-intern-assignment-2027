<?php

namespace App\HomeBlocks;

use App\Http\Resources\ProductResource;
use App\Models\Product;

/** Most sold keys first. Only products with an in-stock offer. */
class BestsellersBlock implements HomeBlockSource
{
    private const LIMIT = 12;

    public function items(): array
    {
        $products = Product::query()
            ->withCheapestPrice() // in-stock only, adds min_price
            ->bestselling()
            ->limit(self::LIMIT)
            ->get();

        return ProductResource::collection($products)->resolve();
    }

    public function seeAll(): ?string
    {
        return '/store?sort=bestselling';
    }
}
