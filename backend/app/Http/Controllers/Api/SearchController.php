<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\SuggestRequest;
use App\Http\Resources\ProductResource;
use App\Models\Product;
use App\Services\ProductSearch;

class SearchController extends Controller
{
    private const LIMIT = 8;

    // Laravel's service container sees the ProductSearch type hint and passes in an instance
    // ("dependency injection"), so the controller never builds it itself.
    public function __construct(private ProductSearch $search) {}

    /** Header autocomplete: best matches with their cheapest in-stock price. */
    public function suggest(SuggestRequest $request)
    {
        $term = trim($request->validated('q'));
        if (mb_strlen($term) < 2) {
            return ProductResource::collection([]); // one letter matches almost everything
        }

        $products = $this->search->withThreshold(function () use ($term) {
            $query = Product::query()->withCheapestPrice();
            $this->search->apply($query, $term);

            return $query->orderByDesc('relevance')->orderBy('cheapest.min_price')->limit(self::LIMIT)->get();
        });

        return ProductResource::collection($products);
    }
}
