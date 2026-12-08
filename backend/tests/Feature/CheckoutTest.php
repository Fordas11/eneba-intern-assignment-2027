<?php

namespace Tests\Feature;

use App\Models\Order;
use App\Models\ProductKey;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Laravel\Sanctum\Sanctum;
use Tests\CreatesProducts;
use Tests\TestCase;

class CheckoutTest extends TestCase
{
    use CreatesProducts, RefreshDatabase;

    private function checkout(User $user, array $items)
    {
        Sanctum::actingAs($user); // sign in as $user for the next requests

        return $this->postJson('/api/orders', ['items' => $items]);
    }

    private function pay(User $user, int $orderId, string $outcome = 'success')
    {
        Sanctum::actingAs($user);

        return $this->postJson("/api/orders/$orderId/pay", ['outcome' => $outcome]);
    }

    private function keyStatuses(int $offerId): array
    {
        return ProductKey::where('offer_id', $offerId)->orderBy('id')->pluck('status')->all();
    }

    public function test_checkout_reserves_keys_and_creates_a_pending_order(): void
    {
        $offer = $this->offerWithKeys(5, price: 2500);

        $response = $this->checkout(User::factory()->create(), [
            // A price sent by the client is ignored; the server uses the offer's price.
            ['offer_id' => $offer->id, 'qty' => 2, 'price_cents' => 1],
        ])->assertCreated()
            ->assertJsonPath('data.status', 'pending')
            ->assertJsonPath('data.total_cents', 5000)
            ->assertJsonCount(2, 'data.items')
            ->assertJsonPath('data.items.0.key', null); // no key codes before payment

        $expiresAt = Carbon::parse($response->json('data.expires_at'));
        $this->assertEqualsWithDelta(15 * 60, now()->diffInSeconds($expiresAt), 5);

        $this->assertSame(['reserved', 'reserved', 'available', 'available', 'available'], $this->keyStatuses($offer->id));
        $this->assertSame(2, ProductKey::where('order_id', $response->json('data.id'))->count());
    }

    public function test_not_enough_keys_returns_409_and_reserves_nothing(): void
    {
        $plenty = $this->offerWithKeys(3);
        $scarce = $this->offerWithKeys(1);

        $this->checkout(User::factory()->create(), [
            ['offer_id' => $plenty->id, 'qty' => 2],
            ['offer_id' => $scarce->id, 'qty' => 2],
        ])->assertStatus(409)
            ->assertJsonPath('offer_id', $scarce->id)
            ->assertJsonPath('available', 1);

        // The whole transaction rolled back: the first offer's keys were not kept either.
        $this->assertSame(0, Order::count());
        $this->assertSame(['available', 'available', 'available'], $this->keyStatuses($plenty->id));
        $this->assertSame(['available'], $this->keyStatuses($scarce->id));
    }

    public function test_a_reserved_key_cannot_be_bought_by_a_second_buyer(): void
    {
        $offer = $this->offerWithKeys(1);
        [$alice, $bob] = User::factory()->count(2)->create();

        $aliceOrder = $this->checkout($alice, [['offer_id' => $offer->id, 'qty' => 1]])->assertCreated()->json('data.id');
        $this->checkout($bob, [['offer_id' => $offer->id, 'qty' => 1]])->assertStatus(409);

        $this->pay($alice, $aliceOrder)->assertOk();
        $this->checkout($bob, [['offer_id' => $offer->id, 'qty' => 1]])->assertStatus(409);

        $this->assertSame(['sold'], $this->keyStatuses($offer->id));
        $this->assertSame(1, Order::count());
    }

    public function test_successful_payment_sells_the_keys_but_keeps_the_codes_hidden(): void
    {
        $offer = $this->offerWithKeys(2);
        $user = User::factory()->create();
        $orderId = $this->checkout($user, [['offer_id' => $offer->id, 'qty' => 2]])->json('data.id');

        $this->getJson("/api/orders/$orderId")->assertJsonPath('data.items.0.key', null);

        $response = $this->pay($user, $orderId)
            ->assertOk()
            ->assertJsonPath('data.status', 'paid');

        // Paid is not enough: the code stays hidden until the buyer reveals it.
        $this->assertSame([null, null], collect($response->json('data.items'))->pluck('key')->all());
        $this->assertSame(['sold', 'sold'], $this->keyStatuses($offer->id));
        $this->assertNotNull(Order::find($orderId)->paid_at);
    }

    public function test_failed_payment_returns_the_keys_to_stock(): void
    {
        $offer = $this->offerWithKeys(1);
        [$alice, $bob] = User::factory()->count(2)->create();
        $orderId = $this->checkout($alice, [['offer_id' => $offer->id, 'qty' => 1]])->json('data.id');

        $this->pay($alice, $orderId, 'fail')
            ->assertOk()
            ->assertJsonPath('data.status', 'failed')
            ->assertJsonPath('data.items.0.key', null);

        $this->assertSame(['available'], $this->keyStatuses($offer->id));
        // The key is back on sale: someone else can buy it now.
        $this->checkout($bob, [['offer_id' => $offer->id, 'qty' => 1]])->assertCreated();
    }

    public function test_paying_an_expired_order_fails_and_frees_the_keys(): void
    {
        $offer = $this->offerWithKeys(1);
        $user = User::factory()->create();
        $orderId = $this->checkout($user, [['offer_id' => $offer->id, 'qty' => 1]])->json('data.id');

        $this->travel(16)->minutes(); // past the 15-minute reservation

        $this->pay($user, $orderId)
            ->assertStatus(409)
            ->assertJsonPath('status', 'expired');

        $this->assertSame(Order::EXPIRED, Order::find($orderId)->status);
        $this->assertSame(['available'], $this->keyStatuses($offer->id));
    }

    public function test_paying_an_expired_order_fails_even_after_someone_else_took_the_key(): void
    {
        $offer = $this->offerWithKeys(1);
        [$alice, $bob] = User::factory()->count(2)->create();
        $aliceOrder = $this->checkout($alice, [['offer_id' => $offer->id, 'qty' => 1]])->json('data.id');

        $this->travel(16)->minutes();

        // Alice's reservation lapsed, so the key counts as free and Bob reserves it.
        $bobOrder = $this->checkout($bob, [['offer_id' => $offer->id, 'qty' => 1]])->assertCreated()->json('data.id');

        // Alice comes back and tries to pay: refused, and Bob keeps the key.
        $this->pay($alice, $aliceOrder)->assertStatus(409)->assertJsonPath('status', 'expired');
        $this->assertSame($bobOrder, ProductKey::where('offer_id', $offer->id)->value('order_id'));

        $this->pay($bob, $bobOrder)->assertOk()->assertJsonPath('data.status', 'paid');
        $this->assertSame(['sold'], $this->keyStatuses($offer->id));
    }

    public function test_an_order_cannot_be_paid_twice(): void
    {
        $offer = $this->offerWithKeys(1);
        $user = User::factory()->create();
        $orderId = $this->checkout($user, [['offer_id' => $offer->id, 'qty' => 1]])->json('data.id');

        $this->pay($user, $orderId)->assertOk();
        $this->pay($user, $orderId)->assertStatus(409)->assertJsonPath('status', 'paid');
        $this->pay($user, $orderId, 'fail')->assertStatus(409);

        $this->assertSame(['sold'], $this->keyStatuses($offer->id));
    }

    public function test_abandoned_orders_expire_when_viewed(): void
    {
        $offer = $this->offerWithKeys(1);
        $user = User::factory()->create();
        $orderId = $this->checkout($user, [['offer_id' => $offer->id, 'qty' => 1]])->json('data.id');

        $this->travel(16)->minutes();

        $this->getJson('/api/orders')->assertJsonPath('data.0.status', 'expired');
        $this->getJson("/api/orders/$orderId")->assertJsonPath('data.status', 'expired');
        $this->assertSame(['available'], $this->keyStatuses($offer->id));
    }

    public function test_other_users_cannot_see_or_pay_my_order(): void
    {
        $offer = $this->offerWithKeys(1);
        [$alice, $mallory] = User::factory()->count(2)->create();
        $orderId = $this->checkout($alice, [['offer_id' => $offer->id, 'qty' => 1]])->json('data.id');

        Sanctum::actingAs($mallory);
        $this->getJson("/api/orders/$orderId")->assertNotFound();
        $this->postJson("/api/orders/$orderId/pay", ['outcome' => 'success'])->assertNotFound();
        $this->assertSame(['reserved'], $this->keyStatuses($offer->id));
    }

    public function test_checkout_requires_sign_in_and_valid_items(): void
    {
        $offer = $this->offerWithKeys(3);

        $this->postJson('/api/orders', ['items' => [['offer_id' => $offer->id, 'qty' => 1]]])->assertUnauthorized();

        $user = User::factory()->create();
        $this->checkout($user, [])->assertStatus(422);
        $this->checkout($user, [['offer_id' => $offer->id, 'qty' => 0]])->assertStatus(422);
        $this->checkout($user, [['offer_id' => 999999, 'qty' => 1]])->assertStatus(422);
        $this->checkout($user, [['offer_id' => $offer->id, 'qty' => 1], ['offer_id' => $offer->id, 'qty' => 1]])->assertStatus(422);
        $orderId = $this->checkout($user, [['offer_id' => $offer->id, 'qty' => 1]])->json('data.id');
        $this->pay($user, $orderId, 'maybe')->assertStatus(422);
    }

    private function paidOrder(User $user): array
    {
        $offer = $this->offerWithKeys(1);
        $orderId = $this->checkout($user, [['offer_id' => $offer->id, 'qty' => 1]])->json('data.id');
        $this->pay($user, $orderId);

        return [$orderId, Order::find($orderId)->items()->first()->id, ProductKey::where('order_id', $orderId)->value('code')];
    }

    public function test_reveal_returns_the_code_and_it_stays_visible_afterwards(): void
    {
        $user = User::factory()->create();
        [$orderId, $itemId, $code] = $this->paidOrder($user);

        $this->getJson("/api/orders/$orderId")->assertJsonPath('data.items.0.key', null);

        $this->postJson("/api/orders/$orderId/items/$itemId/reveal")
            ->assertOk()
            ->assertJsonPath('data.key', $code);
        $first = Order::find($orderId)->items()->first()->revealed_at;
        $this->assertNotNull($first);

        $this->getJson("/api/orders/$orderId")->assertJsonPath('data.items.0.key', $code);

        // Revealing twice is harmless and keeps the original time.
        $this->postJson("/api/orders/$orderId/items/$itemId/reveal")->assertOk();
        $this->assertTrue($first->equalTo(Order::find($orderId)->items()->first()->revealed_at));
    }

    public function test_other_users_get_404_when_revealing_and_nothing_is_recorded(): void
    {
        [$alice, $mallory] = User::factory()->count(2)->create();
        [$orderId, $itemId] = $this->paidOrder($alice);

        Sanctum::actingAs($mallory);
        $this->postJson("/api/orders/$orderId/items/$itemId/reveal")->assertNotFound();
        $this->assertNull(Order::find($orderId)->items()->first()->revealed_at);
    }

    public function test_an_item_id_from_another_order_is_404(): void
    {
        $user = User::factory()->create();
        [$orderA] = $this->paidOrder($user);
        [, $itemB] = $this->paidOrder($user);

        $this->postJson("/api/orders/$orderA/items/$itemB/reveal")->assertNotFound();
    }

    public function test_cannot_reveal_on_an_unpaid_order(): void
    {
        $offer = $this->offerWithKeys(1);
        $user = User::factory()->create();
        $orderId = $this->checkout($user, [['offer_id' => $offer->id, 'qty' => 1]])->json('data.id');
        $itemId = Order::find($orderId)->items()->first()->id;

        $this->postJson("/api/orders/$orderId/items/$itemId/reveal")->assertStatus(409);
        $this->assertNull(Order::find($orderId)->items()->first()->revealed_at);

        // A failed payment doesn't unlock it either.
        $this->pay($user, $orderId, 'fail');
        $this->postJson("/api/orders/$orderId/items/$itemId/reveal")->assertStatus(409);
    }

    public function test_reveal_requires_sign_in(): void
    {
        $this->postJson('/api/orders/1/items/1/reveal')->assertUnauthorized();
    }

    public function test_the_orders_list_never_contains_key_codes(): void
    {
        $user = User::factory()->create();
        [$orderId, $itemId, $code] = $this->paidOrder($user);
        $this->postJson("/api/orders/$orderId/items/$itemId/reveal")->assertOk();

        $response = $this->getJson('/api/orders')->assertOk();

        $this->assertStringNotContainsString($code, $response->getContent());
        $this->assertArrayNotHasKey('items', $response->json('data.0'));
    }
}
