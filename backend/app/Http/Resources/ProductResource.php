<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A Resource turns a model into the JSON shape the API promises, so the response
 * doesn't depend on table columns. This is the compact version used in lists.
 * Expects the `min_price` column added by ProductController::index().
 */
class ProductResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $min = $this->min_price !== null ? (int) $this->min_price : null;

        return $this->base($min);
    }

    protected function base(?int $minPrice): array
    {
        return [
            'id' => $this->id,
            'slug' => $this->slug,
            'title' => $this->title,
            'platform' => $this->platform,
            'region' => $this->region,
            'genre' => $this->genre,
            'image_url' => $this->image_url,
            'release_date' => $this->release_date->toDateString(),
            'msrp_cents' => $this->msrp_cents,
            'min_price_cents' => $minPrice,
            'discount_percent' => $this->resource->discountPercent($minPrice),
        ];
    }
}
