<?php

namespace Tests\Feature;

use App\Models\Offer;
use App\Models\ProductKey;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\CreatesProducts;
use Tests\CreatesSellers;
use Tests\TestCase;

class SellerDashboardTest extends TestCase
{
    use CreatesProducts, CreatesSellers, RefreshDatabase;

    private function offerOf(User $seller, int $price = 2000): Offer
    {
        return Offer::create(['product_id' => $this->product([])->id, 'seller_id' => $seller->seller->id, 'price_cents' => $price]);
    }

    public function test_dashboard_routes_need_sign_in_and_a_seller_account(): void
    {
        $this->getJson('/api/seller/dashboard')->assertUnauthorized();

        Sanctum::actingAs(User::factory()->create()); // a buyer
        $this->getJson('/api/seller/dashboard')->assertForbidden();
        $this->getJson('/api/seller/products?q=game')->assertForbidden();
        $this->postJson('/api/seller/offers', ['product_id' => $this->product([])->id, 'price_cents' => 1000])->assertForbidden();
        $offer = $this->offerOf($this->sellerAccount());
        $this->patchJson("/api/seller/offers/{$offer->id}", ['price_cents' => 1000])->assertForbidden();
        $this->postJson("/api/seller/offers/{$offer->id}/keys", ['keys' => 'BUYER-KEY'])->assertForbidden();
        $this->assertSame(0, Offer::where('price_cents', 1000)->count());
        $this->assertSame(0, $offer->keys()->count());
    }

    public function test_sellers_only_see_and_change_their_own_offers(): void
    {
        $alice = $this->sellerAccount('Alice');
        $bob = $this->sellerAccount('Bob');
        $alicesOffer = $this->offerOf($alice);
        $bobsOffer = $this->offerOf($bob);

        Sanctum::actingAs($bob);
        $this->getJson('/api/seller/dashboard')->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $bobsOffer->id);
        $this->patchJson("/api/seller/offers/{$alicesOffer->id}", ['price_cents' => 999])->assertNotFound();
        // An invalid body is still a 404, not a 422: the answer doesn't reveal that the offer exists.
        $this->patchJson("/api/seller/offers/{$alicesOffer->id}", ['price_cents' => 1])->assertNotFound();
        $this->postJson("/api/seller/offers/{$alicesOffer->id}/keys", ['keys' => 'BOB-KEY-1'])->assertNotFound();

        $this->assertSame(2000, $alicesOffer->fresh()->price_cents);
        $this->assertSame(0, $alicesOffer->keys()->count());
    }

    public function test_a_seller_can_offer_an_existing_product_once(): void
    {
        $seller = $this->sellerAccount();
        $product = $this->product([]);
        Sanctum::actingAs($seller);

        $this->postJson('/api/seller/offers', ['product_id' => $product->id, 'price_cents' => 1999])
            ->assertCreated()
            ->assertJsonPath('data.price_cents', 1999)
            ->assertJsonPath('data.stock', 0)
            ->assertJsonPath('data.product.id', $product->id);

        $this->postJson('/api/seller/offers', ['product_id' => $product->id, 'price_cents' => 1500])
            ->assertStatus(422)->assertJsonValidationErrors('product_id');
        $this->postJson('/api/seller/offers', ['product_id' => 99999, 'price_cents' => 1500])
            ->assertStatus(422)->assertJsonValidationErrors('product_id'); // can't invent products
        $this->postJson('/api/seller/offers', ['product_id' => $this->product([])->id, 'price_cents' => 0])
            ->assertStatus(422)->assertJsonValidationErrors('price_cents');
    }

    public function test_product_picker_includes_out_of_stock_products_and_marks_my_offers(): void
    {
        $seller = $this->sellerAccount();
        $noStock = $this->product([[1000, 0]], ['title' => 'Elden Ring', 'slug' => 'elden-ring']);
        $offer = $this->offerOf($seller);
        $offer->update(['product_id' => $this->product([], ['title' => 'Elden Ring Nightreign', 'slug' => 'nightreign'])->id]);
        Sanctum::actingAs($seller);

        $rows = collect($this->getJson('/api/seller/products?q=eldn')->assertOk()->json('data'))->keyBy('id');

        $this->assertTrue($rows->has($noStock->id));
        $this->assertNull($rows[$noStock->id]['my_offer_id']);
        $this->assertSame($offer->id, $rows[$offer->product_id]['my_offer_id']);
    }

    public function test_pasted_keys_are_added_and_duplicates_are_rejected(): void
    {
        $seller = $this->sellerAccount();
        $offer = $this->offerOf($seller);
        $this->offerWithKeys(1); // someone else's key "K-<n>-1000-0" already in the store
        $existing = ProductKey::first()->code;
        Sanctum::actingAs($seller);

        $pasted = "AAAA-1111\n\n  BBBB-2222  \r\nAAAA-1111\n$existing\nbad key\nCCCC-3333\n";
        $response = $this->postJson("/api/seller/offers/{$offer->id}/keys", ['keys' => $pasted])->assertOk();

        $response->assertJsonPath('data.added', 3)->assertJsonPath('data.offer.stock', 3);
        $rejected = collect($response->json('data.rejected'))->map(fn ($r) => $r['code'].':'.$r['reason'])->sort()->values()->all();
        $this->assertSame(['AAAA-1111:duplicate', "$existing:duplicate", 'bad key:invalid'], $rejected);
        // The response never says whose key a duplicate is.
        $this->assertStringNotContainsString('seller', json_encode($response->json('data.rejected')));

        $this->assertSame(['AAAA-1111', 'BBBB-2222', 'CCCC-3333'], $offer->keys()->orderBy('code')->pluck('code')->all());
        $this->assertSame(['available'], $offer->keys()->distinct()->pluck('status')->all());

        // Pasting the same list again adds nothing.
        $this->postJson("/api/seller/offers/{$offer->id}/keys", ['keys' => "AAAA-1111\nBBBB-2222"])
            ->assertJsonPath('data.added', 0)->assertJsonCount(2, 'data.rejected');
    }

    public function test_key_upload_validates_the_paste(): void
    {
        $seller = $this->sellerAccount();
        $offer = $this->offerOf($seller);
        Sanctum::actingAs($seller);

        $this->postJson("/api/seller/offers/{$offer->id}/keys", ['keys' => ''])->assertStatus(422);
        $tooMany = implode("\n", array_map(fn ($i) => "KEY-$i", range(1, 501)));
        $this->postJson("/api/seller/offers/{$offer->id}/keys", ['keys' => $tooMany])->assertStatus(422)->assertJsonValidationErrors('keys');
        $this->assertSame(0, $offer->keys()->count());
    }

    public function test_dashboard_shows_my_rating_and_latest_reviews(): void
    {
        $seller = $this->sellerAccount();
        $offer = Offer::create(['product_id' => $this->product([], ['title' => 'Terraria', 'slug' => 'terraria'])->id, 'seller_id' => $seller->seller->id, 'price_cents' => 1000]);
        $other = $this->offerWithKeys(1); // another seller's offer: their reviews must not show up here
        foreach (['XX-0001', 'XX-0002'] as $code) {
            ProductKey::create(['offer_id' => $offer->id, 'code' => $code]);
        }

        Sanctum::actingAs($seller);
        $empty = $this->getJson('/api/seller/dashboard')->assertOk();
        $empty->assertJsonPath('reviews.count', 0)->assertJsonPath('reviews.rating', null)->assertJsonPath('reviews.latest', []);

        // Two buyers buy and review (5 and 2 stars); a third review goes to someone else.
        foreach ([[5, 'Great', 'Ada Lovelace'], [2, 'Slow', 'Bo Peep']] as [$stars, $comment, $name]) {
            $buyer = User::factory()->create(['name' => $name]);
            Sanctum::actingAs($buyer);
            $orderId = $this->postJson('/api/orders', ['items' => [['offer_id' => $offer->id, 'qty' => 1]]])->json('data.id');
            $this->postJson("/api/orders/$orderId/pay", ['outcome' => 'success']);
            $itemId = \App\Models\Order::find($orderId)->items()->first()->id;
            $this->postJson("/api/orders/$orderId/items/$itemId/review", ['rating' => $stars, 'comment' => $comment])->assertCreated();
        }
        $buyer = User::factory()->create();
        Sanctum::actingAs($buyer);
        $orderId = $this->postJson('/api/orders', ['items' => [['offer_id' => $other->id, 'qty' => 1]]])->json('data.id');
        $this->postJson("/api/orders/$orderId/pay", ['outcome' => 'success']);
        $this->postJson("/api/orders/$orderId/items/".\App\Models\Order::find($orderId)->items()->first()->id.'/review', ['rating' => 1])->assertCreated();

        Sanctum::actingAs($seller);
        $response = $this->getJson('/api/seller/dashboard')->assertOk()
            ->assertJsonPath('reviews.rating', 3.5)
            ->assertJsonPath('reviews.count', 2)
            ->assertJsonCount(2, 'reviews.latest')
            ->assertJsonPath('reviews.latest.0.rating', 2) // newest first
            ->assertJsonPath('reviews.latest.0.comment', 'Slow')
            ->assertJsonPath('reviews.latest.0.buyer', 'Bo')
            ->assertJsonPath('reviews.latest.0.product', 'Terraria')
            ->assertJsonPath('reviews.latest.1.buyer', 'Ada');
        $this->assertNotNull($response->json('reviews.latest.0.created_at'));
    }

    public function test_dashboard_reviews_need_a_seller_account(): void
    {
        Sanctum::actingAs(User::factory()->create());
        $this->getJson('/api/seller/dashboard')->assertForbidden();
    }
}
