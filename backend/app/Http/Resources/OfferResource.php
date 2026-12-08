<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** A seller's offer on the product page. Expects `seller` loaded and a `stock` count. */
class OfferResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'price_cents' => $this->price_cents,
            'stock' => (int) $this->stock,
            'seller' => [
                'id' => $this->seller->id,
                'name' => $this->seller->name,
                'rating' => (float) $this->seller->rating,
            ],
        ];
    }
}
