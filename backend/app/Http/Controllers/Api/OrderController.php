<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\CreateOrderRequest;
use App\Http\Requests\PayOrderRequest;
use App\Http\Resources\OrderDetailResource;
use App\Http\Resources\OrderItemResource;
use App\Http\Resources\OrderResource;
use App\Models\Order;
use App\Services\Checkout;
use Illuminate\Http\Request;

class OrderController extends Controller
{
    public function __construct(private Checkout $checkout) {}

    /** The signed-in user's orders, newest first. */
    public function index(Request $request)
    {
        // Lazy expiry: abandoned pending orders are marked expired (and their keys freed) when looked at.
        $request->user()->orders()
            ->where('status', Order::PENDING)
            ->where('expires_at', '<=', now())
            ->get()
            ->each(fn (Order $order) => $this->checkout->expireIfDue($order));

        return OrderResource::collection($request->user()->orders()->withCount('items')->latest('id')->get());
    }

    /** Checkout: reserve keys and create a pending order. 409 if there aren't enough keys. */
    public function store(CreateOrderRequest $request)
    {
        $order = $this->checkout->reserve($request->user(), $request->validated('items'));

        return (new OrderDetailResource($this->withDetails($order)))->response()->setStatusCode(201);
    }

    public function show(Request $request, Order $order)
    {
        $this->authorizeOwner($request, $order);
        $this->checkout->expireIfDue($order);

        return new OrderDetailResource($this->withDetails($order));
    }

    /** Simulated payment. 409 if the order is no longer pending (paid, failed or expired). */
    public function pay(PayOrderRequest $request, Order $order)
    {
        $this->authorizeOwner($request, $order);
        $order = $this->checkout->pay($order, $request->validated('outcome') === 'success');

        return new OrderDetailResource($this->withDetails($order));
    }

    /**
     * The buyer confirms and reveals one key. Recorded on the server because revealed keys can't be
     * refunded. Calling it again is harmless: the first reveal time is kept.
     */
    public function reveal(Request $request, Order $order, int $item)
    {
        $this->authorizeOwner($request, $order);
        $orderItem = $order->items()->findOrFail($item); // an item of another order is a 404 too

        abort_unless($order->status === Order::PAID, 409, 'Keys can only be revealed once the order is paid.');

        if ($orderItem->revealed_at === null) {
            $orderItem->update(['revealed_at' => now()]);
        }

        $orderItem->load(['order', 'offer.product', 'offer.seller', 'productKey', 'review']);

        return new OrderItemResource($orderItem);
    }

    /** Someone else's order answers 404, not 403, so order ids can't be probed. */
    private function authorizeOwner(Request $request, Order $order): void
    {
        abort_unless($order->user_id === $request->user()->id, 404);
    }

    private function withDetails(Order $order): Order
    {
        return $order->load(['items.order', 'items.offer.product', 'items.offer.seller', 'items.productKey', 'items.review']);
    }
}
