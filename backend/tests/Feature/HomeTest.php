<?php

namespace Tests\Feature;

use App\Models\Banner;
use App\Models\HomeBlock;
use App\Models\Offer;
use App\Models\ProductKey;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\CreatesProducts;
use Tests\TestCase;

class HomeTest extends TestCase
{
    use CreatesProducts, RefreshDatabase;

    private function block(int $position, string $type, bool $active = true): HomeBlock
    {
        return HomeBlock::create(['position' => $position, 'type' => $type, 'title' => "Block $position", 'is_active' => $active]);
    }

    private function sell(Offer $offer, int $count): void
    {
        for ($i = 0; $i < $count; $i++) {
            ProductKey::create(['offer_id' => $offer->id, 'code' => "SOLD-{$offer->id}-$i", 'status' => ProductKey::SOLD]);
        }
    }

    public function test_blocks_come_back_in_position_order_with_content(): void
    {
        // Created out of order on purpose: position decides, not insertion order.
        $this->block(3, 'deals');
        $this->block(1, 'banner');
        $this->block(2, 'bestsellers');
        $this->block(4, 'new_releases');
        Banner::create(['title' => 'Sale', 'link_url' => '/store', 'position' => 1]);

        $popular = $this->product([[4000, 2]], ['title' => 'Popular', 'slug' => 'popular', 'release_date' => '2020-01-01']);
        $this->sell($popular->offers()->first(), 5);
        $this->product([[1000, 1]], ['title' => 'Cheap', 'slug' => 'cheap', 'release_date' => '2021-01-01']); // 80% off 5000
        $this->product([[4900, 1]], ['title' => 'Fresh', 'slug' => 'fresh', 'release_date' => '2025-06-01']);

        $blocks = $this->getJson('/api/home')->assertOk()->json('data');

        $this->assertSame(['banner', 'bestsellers', 'deals', 'new_releases'], array_column($blocks, 'type'));
        $this->assertSame('Sale', $blocks[0]['items'][0]['title']);
        $this->assertSame('popular', $blocks[1]['items'][0]['slug']);     // most sold first
        $this->assertSame('cheap', $blocks[2]['items'][0]['slug']);       // biggest discount first
        $this->assertSame(80, $blocks[2]['items'][0]['discount_percent']);
        $this->assertSame('fresh', $blocks[3]['items'][0]['slug']);       // newest first
        $this->assertSame(['/store?sort=bestselling', '/store?sort=discount', '/store?sort=newest'], array_column(array_slice($blocks, 1), 'see_all'));
    }

    public function test_a_disabled_block_is_not_returned(): void
    {
        $this->block(1, 'new_releases');
        $this->block(2, 'deals', active: false);
        $this->product([[1000, 1]]);

        $types = array_column($this->getJson('/api/home')->json('data'), 'type');

        $this->assertSame(['new_releases'], $types);
    }

    public function test_inactive_banners_and_unknown_or_empty_blocks_are_left_out(): void
    {
        $this->block(1, 'banner');
        $this->block(2, 'mystery');
        $this->block(3, 'deals');
        Banner::create(['title' => 'Old', 'link_url' => '/store', 'position' => 1, 'is_active' => false]);
        $this->product([[4900, 1]]); // 2% below list price: still counts as a deal

        $types = array_column($this->getJson('/api/home')->json('data'), 'type');

        $this->assertSame(['deals'], $types); // no active banner, unknown type skipped
    }

    public function test_products_without_stock_never_appear(): void
    {
        $this->block(1, 'bestsellers');
        $this->block(2, 'deals');
        $this->block(3, 'new_releases');
        $soldOut = $this->product([[1000, 0]], ['slug' => 'sold-out']);
        $this->sell($soldOut->offers()->first(), 9);
        $this->product([[1000, 1]], ['slug' => 'in-stock']);

        foreach ($this->getJson('/api/home')->json('data') as $block) {
            $this->assertSame(['in-stock'], array_column($block['items'], 'slug'), $block['type']);
        }
    }

    public function test_a_product_at_list_price_is_not_a_deal(): void
    {
        $this->block(1, 'deals');
        $this->product([[5000, 1]]); // msrp is 5000

        $this->assertSame([], $this->getJson('/api/home')->json('data'));
    }

    public function test_store_accepts_the_blocks_see_all_sorts(): void
    {
        $this->product([[1000, 1]], ['slug' => 'a']);
        $this->product([[4000, 1]], ['slug' => 'b']);

        $this->getJson('/api/products?sort=discount')->assertOk()->assertJsonPath('data.0.slug', 'a');
        $this->getJson('/api/products?sort=bestselling')->assertOk();
    }
}
