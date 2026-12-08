<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreReviewRequest;
use App\Models\Order;
use App\Models\Review;
use Illuminate\Database\UniqueConstraintViolationException;

class ReviewController extends Controller
{
    /** A buyer reviews the seller of one bought key: once per order item, only after payment. */
    public function store(StoreReviewRequest $request, Order $order, int $item)
    {
        $orderItem = $order->items()->with(['offer.seller', 'review'])->findOrFail($item); // ownership: StoreReviewRequest

        abort_unless($order->status === Order::PAID, 409, 'You can review the seller once the order is paid.');
        abort_if($orderItem->offer->seller->user_id === $request->user()->id, 403, "You can't review your own offer.");
        abort_if($orderItem->review !== null, 409, 'You already reviewed this purchase.');

        try {
            $review = Review::create([
                'order_item_id' => $orderItem->id,
                'seller_id' => $orderItem->offer->seller_id,
                'user_id' => $request->user()->id,
                'rating' => $request->validated('rating'),
                'comment' => trim((string) $request->validated('comment')) ?: null,
            ]);
        } catch (UniqueConstraintViolationException) {
            // Two submits at the same moment: the unique index on order_item_id lets only one through.
            abort(409, 'You already reviewed this purchase.');
        }

        return response()->json(['data' => ['rating' => $review->rating, 'comment' => $review->comment]], 201);
    }
}
