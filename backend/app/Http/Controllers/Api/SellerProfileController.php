<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Review;
use App\Models\Seller;

/** Public seller page: name, rating and the latest reviews. */
class SellerProfileController extends Controller
{
    private const REVIEWS = 20;

    public function __invoke(int $seller)
    {
        $seller = Seller::withRating()->findOrFail($seller);
        $reviews = $seller->reviews()->with(['user', 'orderItem.offer.product'])->latest('id')->limit(self::REVIEWS)->get();

        return response()->json(['data' => [
            'id' => $seller->id,
            'name' => $seller->name,
            'rating' => $seller->displayRating(),
            'reviews_count' => (int) $seller->reviews_count,
            'reviews' => $reviews->map(fn (Review $r) => [
                'id' => $r->id,
                'rating' => $r->rating,
                'comment' => $r->comment,
                'created_at' => $r->created_at->toIso8601String(),
                // Only the first name: the buyer didn't sign up to have their full name published.
                'buyer' => strtok($r->user->name, ' '),
                'product' => $r->orderItem->offer->product->title,
            ]),
        ]]);
    }
}
