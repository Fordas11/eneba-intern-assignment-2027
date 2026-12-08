<?php

namespace Tests\Feature;

use App\Models\Seller;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SellerRegistrationTest extends TestCase
{
    use RefreshDatabase;

    private function register(array $extra)
    {
        return $this->postJson('/api/auth/register', $extra + ['name' => 'Sam', 'email' => 'sam@example.com', 'password' => 'long-enough']);
    }

    public function test_registering_without_an_account_type_makes_a_buyer(): void
    {
        $this->register([])->assertCreated()
            ->assertJsonPath('data.user.role', 'buyer')
            ->assertJsonPath('data.user.seller_id', null);
        $this->assertSame(0, Seller::count());
    }

    public function test_registering_as_a_seller_creates_the_store_linked_to_the_account(): void
    {
        $response = $this->register(['account_type' => 'seller', 'store_name' => ' Sam Keys '])->assertCreated()
            ->assertJsonPath('data.user.role', 'seller');

        $seller = Seller::firstWhere('user_id', User::first()->id);
        $this->assertSame('Sam Keys', $seller->name);
        $this->assertNull($seller->rating); // a new store has no rating until it gets reviews
        $response->assertJsonPath('data.user.seller_id', $seller->id);

        $this->withToken($response->json('data.token'))->getJson('/api/me')->assertJsonPath('data.role', 'seller');
    }

    public function test_a_seller_needs_a_store_name_that_is_not_taken(): void
    {
        Seller::create(['name' => 'PixelDepot', 'rating' => 4.5]);

        $this->register(['account_type' => 'seller'])->assertStatus(422)->assertJsonValidationErrors('store_name');
        $this->register(['account_type' => 'seller', 'store_name' => 'PixelDepot'])->assertStatus(422)->assertJsonValidationErrors('store_name');
        $this->register(['account_type' => 'admin'])->assertStatus(422)->assertJsonValidationErrors('account_type');
        $this->assertSame(0, User::count()); // nothing half-created
    }
}
