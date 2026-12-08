<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\ReviewResource;
use App\Models\Offer;
use App\Models\ProductKey;
use App\Models\Seller;

/** Public seller page: rating, what they sell and the latest reviews. */
class SellerProfileController extends Controller
{
    public const REVIEWS = 20;

    private const OFFERS = 24;

    public function __invoke(int $seller)
    {
        $seller = Seller::withRating()->findOrFail($seller);
        $reviews = $seller->reviews()->with(['user', 'orderItem.offer.product'])->latest('id')->limit(self::REVIEWS)->get();

        // The seller's offers that can be bought right now (same stock rule as checkout), cheapest first.
        $inStock = $seller->offers()->whereHas('keys', fn ($keys) => $keys->free());
        $offers = (clone $inStock)->with('product')
            ->withCount(['keys as stock' => fn ($keys) => $keys->free()])
            ->orderBy('price_cents')->orderBy('id')->limit(self::OFFERS)->get();

        return response()->json(['data' => [
            'id' => $seller->id,
            'name' => $seller->name,
            'rating' => $seller->displayRating(),
            'reviews_count' => (int) $seller->reviews_count,
            'since' => $seller->created_at->toDateString(),
            'keys_sold' => ProductKey::where('status', ProductKey::SOLD)->whereIn('offer_id', $seller->offers()->select('id'))->count(),
            'offers_count' => $inStock->count(),
            // Same fields as a store product card, but the price is this seller's own price.
            'offers' => $offers->map(fn (Offer $offer) => [
                'id' => $offer->id,
                'slug' => $offer->product->slug,
                'title' => $offer->product->title,
                'platform' => $offer->product->platform,
                'region' => $offer->product->region,
                'genre' => $offer->product->genre,
                'image_url' => $offer->product->image_url,
                'release_date' => $offer->product->release_date->toDateString(),
                'msrp_cents' => $offer->product->msrp_cents,
                'min_price_cents' => $offer->price_cents,
                'discount_percent' => $offer->product->discountPercent($offer->price_cents),
                'stock' => (int) $offer->stock,
            ]),
            'reviews' => ReviewResource::collection($reviews)->resolve(),
        ]]);
    }
}
