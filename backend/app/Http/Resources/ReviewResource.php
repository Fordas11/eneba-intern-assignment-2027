<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** One review as shown to the seller and to the public. Expects user and orderItem.offer.product loaded. */
class ReviewResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'rating' => $this->rating,
            'comment' => $this->comment,
            'created_at' => $this->created_at->toIso8601String(),
            // Only the first name: the buyer didn't sign up to have their full name published.
            'buyer' => strtok($this->user->name, ' '),
            'product' => $this->orderItem->offer->product->title,
        ];
    }
}
