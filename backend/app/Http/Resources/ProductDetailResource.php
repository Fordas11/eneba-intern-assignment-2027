<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;

/** Product page: the list fields plus description and the in-stock offers (already sorted by price). */
class ProductDetailResource extends ProductResource
{
    public function toArray(Request $request): array
    {
        $min = $this->offers->first()?->price_cents;

        return $this->base($min) + [
            'description' => $this->description,
            'offers' => OfferResource::collection($this->offers),
        ];
    }
}
