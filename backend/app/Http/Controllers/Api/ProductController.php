<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\ListProductsRequest;
use App\Http\Resources\ProductDetailResource;
use App\Http\Resources\ProductResource;
use App\Models\Offer;
use App\Models\Product;
use Illuminate\Database\Eloquent\Builder;

class ProductController extends Controller
{
    private const PER_PAGE = 24;

    public function index(ListProductsRequest $request)
    {
        $v = $request->validated();

        // Cheapest price among offers that have at least one free key. Products with no
        // in-stock offer are not in this subquery, so the join below drops them from the store.
        $cheapest = Offer::query()
            ->select('product_id')
            ->selectRaw('min(price_cents) as min_price')
            ->whereHas('keys', fn ($keys) => $keys->free())
            ->groupBy('product_id');

        $query = Product::query()
            ->joinSub($cheapest, 'cheapest', 'cheapest.product_id', '=', 'products.id')
            ->select('products.*', 'cheapest.min_price');

        if (! empty($v['q'])) {
            $this->applySearch($query, $v['q']);
        }
        if (! empty($v['platform'])) {
            $query->whereIn('products.platform', explode(',', $v['platform']));
        }
        if (! empty($v['region'])) {
            $query->whereIn('products.region', explode(',', $v['region']));
        }
        if (isset($v['min_price'])) {
            $query->where('cheapest.min_price', '>=', $v['min_price']);
        }
        if (isset($v['max_price'])) {
            $query->where('cheapest.min_price', '<=', $v['max_price']);
        }

        // products.id as the last sort key keeps page boundaries stable when values tie.
        match ($v['sort'] ?? 'newest') {
            'price_asc' => $query->orderBy('cheapest.min_price'),
            'price_desc' => $query->orderByDesc('cheapest.min_price'),
            default => $query->orderByDesc('products.release_date'),
        };
        $query->orderBy('products.id');

        return ProductResource::collection($query->paginate(self::PER_PAGE));
    }

    /**
     * {product:slug} in the route makes Laravel look the product up by its slug column
     * ("route model binding") and answer 404 itself if there is none.
     */
    public function show(Product $product)
    {
        $product->load(['offers' => function ($offers) {
            $offers->whereHas('keys', fn ($keys) => $keys->free())
                ->withCount(['keys as stock' => fn ($keys) => $keys->free()])
                ->with('seller')
                ->orderBy('price_cents')
                ->orderBy('id');
        }]);

        return new ProductDetailResource($product);
    }

    /**
     * Simple substring match on the title. The typo-tolerant pg_trgm search replaces this
     * (see docs/decisions.md, "Search").
     */
    private function applySearch(Builder $query, string $q): void
    {
        // Escape LIKE wildcards so a user typing "%" or "_" searches for the character itself.
        $escaped = addcslashes($q, '\\%_');
        $query->where('products.title', 'ilike', "%{$escaped}%");
    }
}
