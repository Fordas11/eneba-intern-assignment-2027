<?php

namespace Tests\Feature;

use App\Models\Offer;
use App\Models\Product;
use App\Models\ProductKey;
use App\Models\Seller;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CatalogTest extends TestCase
{
    use RefreshDatabase;

    private static int $n = 0;

    /**
     * Creates a product with offers. Each offer is [price_cents, free_key_count].
     */
    private function product(array $offers, array $attrs = []): Product
    {
        $n = ++self::$n;
        $product = Product::create($attrs + [
            'slug' => "game-$n",
            'title' => "Game $n",
            'platform' => 'Steam',
            'region' => 'Global',
            'genre' => 'RPG',
            'description' => 'desc',
            'release_date' => '2024-01-01',
            'msrp_cents' => 5000,
        ]);

        foreach ($offers as [$price, $keys]) {
            $offer = Offer::create([
                'product_id' => $product->id,
                'seller_id' => Seller::create(['name' => "Seller $n-$price", 'rating' => 4.5])->id,
                'price_cents' => $price,
            ]);
            for ($i = 0; $i < $keys; $i++) {
                ProductKey::create(['offer_id' => $offer->id, 'code' => "K-$n-$price-$i"]);
            }
        }

        return $product;
    }

    public function test_list_shows_cheapest_in_stock_price_and_discount(): void
    {
        // The 500 offer has no keys, so it must not count as the price.
        $this->product([[500, 0], [2500, 3], [3000, 1]]);

        $this->getJson('/api/products')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.min_price_cents', 2500)
            ->assertJsonPath('data.0.discount_percent', 50);
    }

    public function test_products_without_stock_are_not_listed(): void
    {
        $this->product([[1000, 0]]);
        $this->product([[1000, 2]], ['slug' => 'in-stock']);

        $this->getJson('/api/products')
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.slug', 'in-stock');
    }

    public function test_filters_by_platform_region_and_price(): void
    {
        $this->product([[1000, 1]], ['slug' => 'steam-eu', 'platform' => 'Steam', 'region' => 'Europe']);
        $this->product([[2000, 1]], ['slug' => 'xbox-global', 'platform' => 'Xbox']);
        $this->product([[3000, 1]], ['slug' => 'ps-us', 'platform' => 'PlayStation', 'region' => 'North America']);

        $slugs = fn (string $qs) => collect($this->getJson("/api/products?$qs")->assertOk()->json('data'))
            ->pluck('slug')->sort()->values()->all();

        $this->assertSame(['xbox-global'], $slugs('platform=Xbox'));
        $this->assertSame(['ps-us', 'xbox-global'], $slugs('platform=Xbox,PlayStation'));
        $this->assertSame(['steam-eu'], $slugs('region=Europe'));
        $this->assertSame(['ps-us', 'xbox-global'], $slugs('min_price=2000'));
        $this->assertSame(['steam-eu', 'xbox-global'], $slugs('max_price=2000'));
        $this->assertSame(['xbox-global'], $slugs('min_price=1500&max_price=2500&platform=Xbox,Steam'));
    }

    public function test_sorting(): void
    {
        $this->product([[2000, 1]], ['slug' => 'mid', 'release_date' => '2022-01-01']);
        $this->product([[1000, 1]], ['slug' => 'cheap', 'release_date' => '2020-01-01']);
        $this->product([[3000, 1]], ['slug' => 'pricey', 'release_date' => '2024-06-01']);

        $order = fn (string $sort) => collect($this->getJson("/api/products?sort=$sort")->json('data'))->pluck('slug')->all();

        $this->assertSame(['cheap', 'mid', 'pricey'], $order('price_asc'));
        $this->assertSame(['pricey', 'mid', 'cheap'], $order('price_desc'));
        $this->assertSame(['pricey', 'mid', 'cheap'], $order('newest'));
    }

    public function test_pagination_and_validation(): void
    {
        for ($i = 0; $i < 30; $i++) {
            $this->product([[1000 + $i, 1]]);
        }

        $this->getJson('/api/products')->assertJsonCount(24, 'data')->assertJsonPath('meta.total', 30);
        $this->getJson('/api/products?page=2')->assertJsonCount(6, 'data');
        $this->getJson('/api/products?sort=bogus')->assertStatus(422);
        $this->getJson('/api/products?min_price=-5')->assertStatus(422);
    }

    public function test_simple_title_search_matches_substring_and_treats_percent_literally(): void
    {
        $this->product([[1000, 1]], ['slug' => 'a', 'title' => 'Elden Ring Steam Key']);
        $this->product([[1000, 1]], ['slug' => 'b', 'title' => 'Hades Steam Key']);

        $this->getJson('/api/products?q=elden')->assertJsonCount(1, 'data')->assertJsonPath('data.0.slug', 'a');
        $this->getJson('/api/products?q=%25')->assertJsonCount(0, 'data');
    }

    public function test_filters_endpoint_lists_platforms_and_regions(): void
    {
        $this->product([[1000, 1]], ['platform' => 'Xbox', 'region' => 'Europe']);
        $this->product([[1000, 1]], ['platform' => 'Steam', 'region' => 'Global']);

        $this->getJson('/api/filters')
            ->assertOk()
            ->assertExactJson(['data' => ['platforms' => ['Steam', 'Xbox'], 'regions' => ['Europe', 'Global']]]);
    }

    public function test_product_page_lists_in_stock_offers_cheapest_first(): void
    {
        $product = $this->product([[3000, 2], [1000, 0], [2000, 5]], ['slug' => 'the-game']);

        // A reservation that has expired counts as free stock; one still running does not.
        $expired = Offer::create(['product_id' => $product->id, 'seller_id' => Seller::create(['name' => 'S', 'rating' => 4])->id, 'price_cents' => 1500]);
        ProductKey::create(['offer_id' => $expired->id, 'code' => 'X1', 'status' => 'reserved', 'reserved_until' => now()->subMinute()]);
        ProductKey::create(['offer_id' => $expired->id, 'code' => 'X2', 'status' => 'reserved', 'reserved_until' => now()->addMinutes(10)]);

        $response = $this->getJson('/api/products/the-game')->assertOk();

        $this->assertSame([1500, 2000, 3000], collect($response->json('data.offers'))->pluck('price_cents')->all());
        $this->assertSame([1, 5, 2], collect($response->json('data.offers'))->pluck('stock')->all());
        $response->assertJsonPath('data.min_price_cents', 1500)->assertJsonPath('data.description', 'desc');
        $this->assertArrayNotHasKey('code', $response->json('data.offers.0'));
    }

    public function test_unknown_product_is_404(): void
    {
        $this->getJson('/api/products/nope')->assertNotFound();
    }
}
