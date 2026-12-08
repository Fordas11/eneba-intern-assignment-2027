<?php

namespace App\HomeBlocks;

use App\Http\Resources\ProductResource;
use App\Models\Product;

/** Most recently released first. Only products with an in-stock offer. */
class NewReleasesBlock implements HomeBlockSource
{
    private const LIMIT = 12;

    public function items(): array
    {
        $products = Product::query()
            ->withCheapestPrice() // in-stock only, adds min_price
            ->orderByDesc('products.release_date')->orderBy('products.id')
            ->limit(self::LIMIT)
            ->get();

        return ProductResource::collection($products)->resolve();
    }

    public function seeAll(): ?string
    {
        return '/store?sort=newest';
    }
}
