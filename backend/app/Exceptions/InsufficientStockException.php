<?php

namespace App\Exceptions;

use Illuminate\Http\JsonResponse;
use RuntimeException;

/**
 * Thrown inside the reservation transaction when an offer doesn't have enough free keys.
 * Throwing rolls the whole transaction back, so nothing from the order is kept.
 * Laravel calls render() to turn it into the HTTP response.
 */
class InsufficientStockException extends RuntimeException
{
    public function __construct(public int $offerId, public int $requested, public int $available)
    {
        parent::__construct("Offer $offerId: requested $requested, only $available available.");
    }

    /** An expected business outcome, not a bug: answer the client but don't write it to the error log. */
    public function report(): void {}

    public function render(): JsonResponse
    {
        return response()->json([
            'message' => $this->available === 0
                ? 'This offer just sold out.'
                : "Only {$this->available} key(s) left for this offer.",
            'offer_id' => $this->offerId,
            'requested' => $this->requested,
            'available' => $this->available,
        ], 409);
    }
}
