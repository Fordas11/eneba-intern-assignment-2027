<?php

namespace Tests\Feature;

use App\Models\Order;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\CreatesProducts;
use Tests\CreatesSellers;
use Tests\TestCase;

/** Seller-created offers going through the normal checkout (app/Services/Checkout.php is unchanged). */
class SellerCheckoutTest extends TestCase
{
    use CreatesProducts, CreatesSellers, RefreshDatabase;

    /** Seller creates an offer and uploads keys through the API; returns the offer id. */
    private function sellerOffer(User $seller, int $price, string $keys): int
    {
        Sanctum::actingAs($seller);
        $offerId = $this->postJson('/api/seller/offers', ['product_id' => $this->product([])->id, 'price_cents' => $price])->json('data.id');
        $this->postJson("/api/seller/offers/$offerId/keys", ['keys' => $keys])->assertOk();

        return $offerId;
    }

    public function test_buying_a_seller_created_offer_end_to_end(): void
    {
        $seller = $this->sellerAccount();
        $offerId = $this->sellerOffer($seller, 1500, "SELL-0001\nSELL-0002");

        // The product page shows the new offer with its stock.
        $slug = \App\Models\Offer::find($offerId)->product->slug;
        $this->getJson("/api/products/$slug")->assertJsonPath('data.offers.0.id', $offerId)->assertJsonPath('data.offers.0.stock', 2);

        $buyer = User::factory()->create();
        Sanctum::actingAs($buyer);
        $orderId = $this->postJson('/api/orders', ['items' => [['offer_id' => $offerId, 'qty' => 1]]])->assertCreated()->json('data.id');
        $this->postJson("/api/orders/$orderId/pay", ['outcome' => 'success'])->assertJsonPath('data.status', 'paid');
        $itemId = Order::find($orderId)->items()->first()->id;
        $code = $this->postJson("/api/orders/$orderId/items/$itemId/reveal")->assertOk()->json('data.key');
        $this->assertContains($code, ['SELL-0001', 'SELL-0002']);

        Sanctum::actingAs($seller);
        $this->getJson('/api/seller/dashboard')->assertOk()
            ->assertJsonPath('data.0.stock', 1)
            ->assertJsonPath('data.0.sold', 1)
            ->assertJsonPath('data.0.revenue_cents', 1500)
            ->assertJsonPath('totals.sold', 1)
            ->assertJsonPath('totals.revenue_cents', 1500);
    }

    public function test_unpaid_orders_do_not_count_as_sales(): void
    {
        $seller = $this->sellerAccount();
        $offerId = $this->sellerOffer($seller, 1500, "SELL-0001\nSELL-0002");
        Sanctum::actingAs(User::factory()->create());
        $this->postJson('/api/orders', ['items' => [['offer_id' => $offerId, 'qty' => 1]]])->assertCreated();

        Sanctum::actingAs($seller);
        $this->getJson('/api/seller/dashboard')
            ->assertJsonPath('data.0.stock', 1) // reserved, so not sellable right now
            ->assertJsonPath('data.0.sold', 0)
            ->assertJsonPath('data.0.revenue_cents', 0);
    }

    public function test_a_seller_cannot_buy_their_own_offer(): void
    {
        $seller = $this->sellerAccount();
        $own = $this->sellerOffer($seller, 1500, 'SELL-0001');
        $other = $this->offerWithKeys(1)->id;

        Sanctum::actingAs($seller);
        $this->postJson('/api/orders', ['items' => [['offer_id' => $other, 'qty' => 1], ['offer_id' => $own, 'qty' => 1]]])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['items.1.offer_id' => "You can't buy your own offer."])
            ->assertJsonMissingValidationErrors('items.0.offer_id');
        $this->assertSame(0, Order::count()); // reserve() was never called

        // Other sellers' offers are fine.
        $this->postJson('/api/orders', ['items' => [['offer_id' => $other, 'qty' => 1]]])->assertCreated();
    }

    public function test_a_price_change_does_not_change_a_pending_order(): void
    {
        $seller = $this->sellerAccount();
        $offerId = $this->sellerOffer($seller, 1500, 'SELL-0001');
        $buyer = User::factory()->create();
        Sanctum::actingAs($buyer);
        $orderId = $this->postJson('/api/orders', ['items' => [['offer_id' => $offerId, 'qty' => 1]]])->json('data.id');

        Sanctum::actingAs($seller);
        $this->patchJson("/api/seller/offers/$offerId", ['price_cents' => 9900])->assertOk()->assertJsonPath('data.price_cents', 9900);

        Sanctum::actingAs($buyer);
        $this->postJson("/api/orders/$orderId/pay", ['outcome' => 'success'])
            ->assertJsonPath('data.status', 'paid')
            ->assertJsonPath('data.total_cents', 1500)
            ->assertJsonPath('data.items.0.price_cents', 1500);

        Sanctum::actingAs($seller);
        $this->getJson('/api/seller/dashboard')->assertJsonPath('data.0.revenue_cents', 1500); // what was really paid
    }
}
