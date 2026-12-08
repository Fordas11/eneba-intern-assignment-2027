<?php

namespace App\Http\Resources;

use App\Models\Order;
use App\Models\ProductKey;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** One order line. Expects offer.product, offer.seller, productKey, review and order loaded. */
class OrderItemResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'price_cents' => $this->price_cents,
            'seller' => $this->offer->seller->name,
            'product' => [
                'slug' => $this->offer->product->slug,
                'title' => $this->offer->product->title,
                'platform' => $this->offer->product->platform,
                'region' => $this->offer->product->region,
            ],
            'seller_id' => $this->offer->seller->id,
            'review' => $this->review ? ['rating' => $this->review->rating, 'comment' => $this->review->comment] : null,
            // Whether the review form should be offered. The API checks the same rules again on submit.
            'can_review' => $this->review === null && $this->order->status === Order::PAID
                && $this->offer->seller->user_id !== $request->user()?->id,
            'revealed_at' => $this->revealed_at?->toIso8601String(),
            'key' => $this->keyCode(),
        ];
    }

    /**
     * The code is returned only after the buyer has revealed it, and only for a paid order that
     * really owns the sold key. (ProductKey hides `code` from JSON by default; this is the one
     * place that reads it on purpose.)
     */
    private function keyCode(): ?string
    {
        $key = $this->productKey;
        $owned = $key->order_id === $this->order_id && $key->status === ProductKey::SOLD;

        return $this->revealed_at !== null && $this->order->status === Order::PAID && $owned ? $key->code : null;
    }
}
