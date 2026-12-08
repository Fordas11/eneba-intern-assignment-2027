<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\ListProductsRequest;
use App\Http\Resources\ProductDetailResource;
use App\Http\Resources\ProductResource;
use App\Models\Product;
use App\Services\ProductSearch;

class ProductController extends Controller
{
    private const PER_PAGE = 24;

    // Injected by Laravel's service container (see SearchController).
    public function __construct(private ProductSearch $search) {}

    public function index(ListProductsRequest $request)
    {
        $v = $request->validated();
        $term = trim($v['q'] ?? '');

        // Only products with an in-stock offer, with that cheapest price as `min_price`.
        $query = Product::query()->withCheapestPrice();

        if ($term !== '') {
            $this->search->apply($query, $term);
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

        // With a search term the default order is best match first; otherwise newest first.
        $sort = $v['sort'] ?? ($term !== '' ? 'relevance' : 'newest');
        if ($sort === 'relevance' && $term === '') {
            $sort = 'newest';
        }
        match ($sort) {
            // Equal relevance (same game on two platforms): cheaper first.
            'relevance' => $query->orderByDesc('relevance')->orderBy('cheapest.min_price'),
            'price_asc' => $query->orderBy('cheapest.min_price'),
            'bestselling' => $query->bestselling(),
            'discount' => $query->biggestDiscount(),
            'price_desc' => $query->orderByDesc('cheapest.min_price'),
            default => $query->orderByDesc('products.release_date'),
        };
        // products.id as the last sort key keeps page boundaries stable when values tie.
        $query->orderBy('products.id');

        $paginate = fn () => $query->paginate(self::PER_PAGE);
        $page = $term !== '' ? $this->search->withThreshold($paginate) : $paginate();

        return ProductResource::collection($page);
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
                ->with(['seller' => fn ($seller) => $seller->withRating()])
                ->orderBy('price_cents')
                ->orderBy('id');
        }]);

        return new ProductDetailResource($product);
    }
}
