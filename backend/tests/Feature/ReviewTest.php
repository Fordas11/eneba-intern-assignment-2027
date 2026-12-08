<?php

namespace Tests\Feature;

use App\Models\Offer;
use App\Models\Order;
use App\Models\Seller;
use App\Models\User;
use App\Services\Checkout;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\CreatesProducts;
use Tests\CreatesSellers;
use Tests\TestCase;

class ReviewTest extends TestCase
{
    use CreatesProducts, CreatesSellers, RefreshDatabase;

    /** $buyer checks out one key of $offer (and pays unless $pay is false). Returns [orderId, itemId]. */
    private function buy(User $buyer, Offer $offer, ?string $pay = 'success'): array
    {
        Sanctum::actingAs($buyer);
        $orderId = $this->postJson('/api/orders', ['items' => [['offer_id' => $offer->id, 'qty' => 1]]])->assertCreated()->json('data.id');
        if ($pay) {
            $this->postJson("/api/orders/$orderId/pay", ['outcome' => $pay]);
        }

        return [$orderId, Order::find($orderId)->items()->first()->id];
    }

    private function review(int $orderId, int $itemId, int $rating = 5, ?string $comment = null)
    {
        return $this->postJson("/api/orders/$orderId/items/$itemId/review", ['rating' => $rating, 'comment' => $comment]);
    }

    public function test_a_buyer_reviews_a_paid_item_once(): void
    {
        $offer = $this->offerWithKeys(2);
        [$orderId, $itemId] = $this->buy(User::factory()->create(), $offer);

        $this->getJson("/api/orders/$orderId")->assertJsonPath('data.items.0.can_review', true)->assertJsonPath('data.items.0.review', null);

        $this->review($orderId, $itemId, 4, '  Fast key, worked.  ')->assertCreated()
            ->assertJsonPath('data.rating', 4)
            ->assertJsonPath('data.comment', 'Fast key, worked.');

        $this->getJson("/api/orders/$orderId")
            ->assertJsonPath('data.items.0.review.rating', 4)
            ->assertJsonPath('data.items.0.can_review', false);

        $this->review($orderId, $itemId, 1)->assertStatus(409); // one review per item
        $this->assertSame(1, $offer->seller->reviews()->count());
    }

    public function test_reviews_are_only_possible_after_payment(): void
    {
        $offer = $this->offerWithKeys(2);
        $buyer = User::factory()->create();

        [$pending, $pendingItem] = $this->buy($buyer, $offer, pay: null);
        $this->review($pending, $pendingItem)->assertStatus(409);

        [$failed, $failedItem] = $this->buy($buyer, $offer, pay: 'fail');
        $this->review($failed, $failedItem)->assertStatus(409);
        $this->getJson("/api/orders/$failed")->assertJsonPath('data.items.0.can_review', false);

        $this->assertSame(0, $offer->seller->reviews()->count());
    }

    public function test_only_the_buyer_can_review_and_input_is_validated(): void
    {
        $offer = $this->offerWithKeys(1);
        [$orderId, $itemId] = $this->buy(User::factory()->create(), $offer);

        $this->review($orderId, $itemId, 0)->assertStatus(422)->assertJsonValidationErrors('rating');
        $this->review($orderId, $itemId, 6)->assertStatus(422)->assertJsonValidationErrors('rating');
        $this->review($orderId, $itemId, 5, str_repeat('x', 1001))->assertStatus(422)->assertJsonValidationErrors('comment');

        Sanctum::actingAs(User::factory()->create());
        $this->review($orderId, $itemId)->assertNotFound();
        $this->review($orderId, $itemId, 99)->assertNotFound(); // still 404, not 422: doesn't reveal the order exists

        $this->assertSame(0, $offer->seller->reviews()->count());
    }

    public function test_an_item_of_another_order_is_404(): void
    {
        $offer = $this->offerWithKeys(2);
        $buyer = User::factory()->create();
        [$orderA] = $this->buy($buyer, $offer);
        [, $itemB] = $this->buy($buyer, $offer);

        $this->review($orderA, $itemB)->assertNotFound();
    }

    public function test_a_seller_cannot_review_their_own_offer(): void
    {
        // Checkout already refuses own offers (SellerCheckoutTest). This builds such an order directly
        // through the service, to prove the review rule holds on its own too.
        $seller = $this->sellerAccount();
        $offer = Offer::create(['product_id' => $this->product([])->id, 'seller_id' => $seller->seller->id, 'price_cents' => 1000]);
        \App\Models\ProductKey::create(['offer_id' => $offer->id, 'code' => 'OWN-0001']);
        $checkout = app(Checkout::class);
        $order = $checkout->reserve($seller, [['offer_id' => $offer->id, 'qty' => 1]]);
        $checkout->pay($order, true);

        Sanctum::actingAs($seller);
        $this->getJson("/api/orders/{$order->id}")->assertJsonPath('data.items.0.can_review', false);
        $this->review($order->id, $order->items()->first()->id)->assertForbidden();
        $this->assertSame(0, $seller->seller->reviews()->count());
    }

    public function test_rating_is_the_review_average_with_the_seeded_rating_as_fallback(): void
    {
        $offer = $this->offerWithKeys(3); // its seeded seller has rating 4.5
        $product = $offer->product;

        $this->getJson("/api/products/{$product->slug}")
            ->assertJsonPath('data.offers.0.seller.rating', 4.5)
            ->assertJsonPath('data.offers.0.seller.reviews_count', 0);

        foreach ([5, 2] as $stars) {
            [$orderId, $itemId] = $this->buy(User::factory()->create(['name' => 'Ada Lovelace']), $offer);
            $this->review($orderId, $itemId, $stars, $stars === 2 ? 'Slow' : null)->assertCreated();
        }

        $this->getJson("/api/products/{$product->slug}")
            ->assertJsonPath('data.offers.0.seller.rating', 3.5) // (5 + 2) / 2, the seeded 4.5 no longer counts
            ->assertJsonPath('data.offers.0.seller.reviews_count', 2);

        $page = $this->getJson("/api/sellers/{$offer->seller_id}")->assertOk();
        $page->assertJsonPath('data.rating', 3.5)
            ->assertJsonPath('data.reviews_count', 2)
            ->assertJsonPath('data.reviews.0.rating', 2) // newest first
            ->assertJsonPath('data.reviews.0.comment', 'Slow')
            ->assertJsonPath('data.reviews.0.buyer', 'Ada') // first name only
            ->assertJsonPath('data.reviews.0.product', $product->title);
    }

    public function test_a_new_seller_without_reviews_has_no_rating(): void
    {
        $seller = $this->sellerAccount();

        $this->getJson("/api/sellers/{$seller->seller->id}")->assertOk()
            ->assertJsonPath('data.rating', null)
            ->assertJsonPath('data.reviews_count', 0)
            ->assertJsonPath('data.reviews', []);
        $this->getJson('/api/sellers/99999')->assertNotFound();
    }

    public function test_reviews_need_sign_in(): void
    {
        $this->postJson('/api/orders/1/items/1/review', ['rating' => 5])->assertUnauthorized();
    }
}
