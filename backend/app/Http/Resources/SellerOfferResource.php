<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** One offer on the seller dashboard. Expects product loaded and the stock/sold/revenue_cents aggregates. */
class SellerOfferResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'price_cents' => $this->price_cents,
            'stock' => (int) $this->stock,
            'sold' => (int) $this->sold,
            'revenue_cents' => (int) $this->revenue_cents,
            'product' => [
                'id' => $this->product->id,
                'slug' => $this->product->slug,
                'title' => $this->product->title,
                'platform' => $this->product->platform,
                'region' => $this->product->region,
                'msrp_cents' => $this->product->msrp_cents,
            ],
        ];
    }
}
