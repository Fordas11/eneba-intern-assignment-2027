<?php

namespace App\Services;

use App\Exceptions\InsufficientStockException;
use App\Exceptions\OrderNotPayableException;
use App\Models\Offer;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\ProductKey;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Key reservation and (simulated) payment. The rules this class guarantees:
 *  - a key is held by at most one order at a time, and a sold key never changes again;
 *  - a pending order holds its keys for Order::RESERVATION_MINUTES, after which they count as free
 *    again (lazy expiry: no background job needed);
 *  - an order only becomes paid if it still holds every one of its keys.
 * Step-by-step walkthrough: docs/decisions.md, "Checkout: the reservation transaction".
 */
class Checkout
{
    /**
     * Reserve keys for the given items and create a pending order.
     *
     * @param  array<int, array{offer_id: int, qty: int}>  $items
     *
     * @throws InsufficientStockException (HTTP 409) when any offer has too few free keys
     */
    public function reserve(User $user, array $items): Order
    {
        // Same offer order for every buyer, so transactions take row locks in a consistent order.
        $items = collect($items)->sortBy('offer_id')->values();

        return DB::transaction(function () use ($user, $items) {
            $offers = Offer::whereIn('id', $items->pluck('offer_id'))->get()->keyBy('id');
            $expiresAt = now()->addMinutes(Order::RESERVATION_MINUTES);

            // The order row first: the keys need its id. If anything below throws, this row is rolled back too.
            $order = $user->orders()->create([
                'status' => Order::PENDING,
                'total_cents' => 0,
                'expires_at' => $expiresAt,
            ]);

            $total = 0;
            $receipt = [];

            foreach ($items as $item) {
                $offer = $offers[$item['offer_id']];

                // SELECT id FROM product_keys
                //  WHERE offer_id = ? AND (status = 'available' OR (status = 'reserved' AND reserved_until < now))
                //  ORDER BY id LIMIT qty
                //  FOR UPDATE SKIP LOCKED
                // FOR UPDATE locks the rows we pick until COMMIT. SKIP LOCKED makes a concurrent checkout
                // pass over rows we hold instead of waiting for them, so it takes other keys or comes up short.
                $keyIds = ProductKey::query()
                    ->where('offer_id', $offer->id)
                    ->free()
                    ->orderBy('id')
                    ->limit($item['qty'])
                    ->lock('for update skip locked')
                    ->pluck('id');

                if ($keyIds->count() < $item['qty']) {
                    throw new InsufficientStockException($offer->id, $item['qty'], $keyIds->count());
                }

                // Safe without re-checking: nobody else can change these rows while we hold their locks.
                ProductKey::whereIn('id', $keyIds)->update([
                    'status' => ProductKey::RESERVED,
                    'order_id' => $order->id,
                    'reserved_until' => $expiresAt,
                ]);

                foreach ($keyIds as $keyId) {
                    // The price comes from the database, never from the client.
                    $receipt[] = [
                        'order_id' => $order->id,
                        'offer_id' => $offer->id,
                        'product_key_id' => $keyId,
                        'price_cents' => $offer->price_cents,
                        'created_at' => now(),
                        'updated_at' => now(),
                    ];
                    $total += $offer->price_cents;
                }
            }

            OrderItem::insert($receipt);
            $order->update(['total_cents' => $total]);

            return $order;
        });
        // COMMIT happens here: the keys are now visibly 'reserved' for everyone and the locks are released.
    }

    /**
     * Simulated payment. Success: keys become sold. Failure: keys go back on sale.
     *
     * @throws OrderNotPayableException (HTTP 409) if the order is not pending or its reservation expired
     */
    public function pay(Order $order, bool $success): Order
    {
        [$order, $payable] = DB::transaction(function () use ($order, $success) {
            // Lock the order row: two simultaneous "pay" clicks run one after the other, and the second
            // one sees status 'paid' and stops.
            $order = Order::whereKey($order->id)->lockForUpdate()->firstOrFail();

            if ($order->status !== Order::PENDING) {
                return [$order, false];
            }
            if ($order->expires_at->isPast()) {
                $this->expire($order); // committed, so the keys really go back on sale
                return [$order, false];
            }

            // Lock and count the keys this order still holds. While the order is pending and unexpired no
            // other checkout can take them (they aren't free), but we verify rather than assume.
            $held = ProductKey::where('order_id', $order->id)
                ->where('status', ProductKey::RESERVED)
                ->lockForUpdate()
                ->pluck('id');

            if ($held->count() !== $order->items()->count()) {
                $this->expire($order);
                return [$order, false];
            }

            if ($success) {
                ProductKey::whereIn('id', $held)->update(['status' => ProductKey::SOLD, 'reserved_until' => null]);
                $order->update(['status' => Order::PAID, 'paid_at' => now()]);
            } else {
                $this->releaseKeys($order);
                $order->update(['status' => Order::FAILED]);
            }

            return [$order, true];
        });

        if (! $payable) {
            throw new OrderNotPayableException($order);
        }

        return $order;
    }

    /** Lazy expiry: called when an order is read, so an abandoned order shows as expired and frees its keys. */
    public function expireIfDue(Order $order): void
    {
        if ($order->status !== Order::PENDING || $order->expires_at->isFuture()) {
            return;
        }

        DB::transaction(function () use ($order) {
            $locked = Order::whereKey($order->id)->lockForUpdate()->first();
            if ($locked->status === Order::PENDING && $locked->expires_at->isPast()) {
                $this->expire($locked);
            }
        });

        $order->refresh();
    }

    private function expire(Order $order): void
    {
        $this->releaseKeys($order);
        $order->update(['status' => Order::EXPIRED]);
    }

    /**
     * Put this order's reserved keys back on sale. Only keys whose order_id is still this order:
     * a key that expired and was already taken by another buyer belongs to them now.
     */
    private function releaseKeys(Order $order): void
    {
        ProductKey::where('order_id', $order->id)
            ->where('status', ProductKey::RESERVED)
            ->update(['status' => ProductKey::AVAILABLE, 'order_id' => null, 'reserved_until' => null]);
    }
}
