<?php

namespace App\Http\Resources;

use App\Models\Order;
use App\Models\OrderItem;
use App\Models\ProductKey;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** One order with its items. Expects items.offer.product, items.offer.seller and items.productKey loaded. */
class OrderDetailResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'status' => $this->status,
            'total_cents' => $this->total_cents,
            'expires_at' => $this->expires_at->toIso8601String(),
            'paid_at' => $this->paid_at?->toIso8601String(),
            'created_at' => $this->created_at->toIso8601String(),
            'items' => $this->items->map(fn (OrderItem $item) => [
                'id' => $item->id,
                'price_cents' => $item->price_cents,
                'seller' => $item->offer->seller->name,
                'product' => [
                    'slug' => $item->offer->product->slug,
                    'title' => $item->offer->product->title,
                    'platform' => $item->offer->product->platform,
                    'region' => $item->offer->product->region,
                ],
                'key' => $this->keyCode($item),
            ]),
        ];
    }

    /**
     * The key code is only revealed for a paid order, and only if this order really owns the sold key.
     * (ProductKey hides `code` from JSON by default; this is the one place that reads it on purpose.)
     */
    private function keyCode(OrderItem $item): ?string
    {
        $key = $item->productKey;
        $owned = $key->order_id === $this->id && $key->status === ProductKey::SOLD;

        return $this->status === Order::PAID && $owned ? $key->code : null;
    }
}
