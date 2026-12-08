<?php

namespace App\Exceptions;

use App\Models\Order;
use Illuminate\Http\JsonResponse;
use RuntimeException;

/** Paying an order that is not pending (already paid, failed, or its reservation expired). */
class OrderNotPayableException extends RuntimeException
{
    public function __construct(public Order $order)
    {
        parent::__construct("Order {$order->id} is {$order->status}.");
    }

    /** An expected business outcome, not a bug: answer the client but don't write it to the error log. */
    public function report(): void {}

    public function render(): JsonResponse
    {
        return response()->json([
            'message' => $this->order->status === Order::EXPIRED
                ? 'Your reservation expired. The keys went back on sale; please check out again.'
                : "This order is already {$this->order->status}.",
            'status' => $this->order->status,
        ], 409);
    }
}
