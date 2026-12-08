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

    private function content(HomeBlock $block): array
    {
        return $this->getJson("/api/home/blocks/{$block->id}")->assertOk()->json('data');
    }

    public function test_layout_lists_the_active_blocks_in_position_order(): void
    {
        // Created out of order on purpose: position decides, not insertion order.
        $deals = $this->block(3, 'deals');
        $banner = $this->block(1, 'banner');
        $best = $this->block(2, 'bestsellers');
        $this->block(4, 'new_releases', active: false);
        $this->block(5, 'mystery'); // a type with no class

        $layout = $this->getJson('/api/home/layout')->assertOk()->json('data');

        $this->assertSame([$banner->id, $best->id, $deals->id], array_column($layout, 'id'));
        $this->assertSame(['banner', 'bestsellers', 'deals'], array_column($layout, 'type'));
        $this->assertSame(['id', 'type', 'title'], array_keys($layout[0]));
    }

    public function test_each_block_returns_its_own_content(): void
    {
        $banner = $this->block(1, 'banner');
        $best = $this->block(2, 'bestsellers');
        $deals = $this->block(3, 'deals');
        $new = $this->block(4, 'new_releases');
        Banner::create(['title' => 'Sale', 'link_url' => '/store', 'position' => 1]);
        Banner::create(['title' => 'Old', 'link_url' => '/store', 'position' => 2, 'is_active' => false]);

        $popular = $this->product([[4000, 2]], ['slug' => 'popular', 'release_date' => '2020-01-01']);
        $this->sell($popular->offers()->first(), 5);
        $this->product([[1000, 1]], ['slug' => 'cheap', 'release_date' => '2021-01-01']); // 80% off 5000
        $this->product([[4900, 1]], ['slug' => 'fresh', 'release_date' => '2025-06-01']);

        $this->assertSame(['Sale'], array_column($this->content($banner)['items'], 'title')); // inactive banner left out
        $this->assertSame('popular', $this->content($best)['items'][0]['slug']);   // most sold first
        $this->assertSame('cheap', $this->content($deals)['items'][0]['slug']);    // biggest discount first
        $this->assertSame(80, $this->content($deals)['items'][0]['discount_percent']);
        $this->assertSame('fresh', $this->content($new)['items'][0]['slug']);      // newest first
        $this->assertSame('/store?sort=bestselling', $this->content($best)['see_all']);
        $this->assertSame('/store?sort=discount', $this->content($deals)['see_all']);
        $this->assertSame('/store?sort=newest', $this->content($new)['see_all']);
    }

    public function test_a_disabled_block_is_not_in_the_layout_and_its_content_is_404(): void
    {
        $this->block(1, 'new_releases');
        $disabled = $this->block(2, 'deals', active: false);
        $this->product([[1000, 1]]);

        $types = array_column($this->getJson('/api/home/layout')->json('data'), 'type');

        $this->assertSame(['new_releases'], $types);
        $this->getJson("/api/home/blocks/{$disabled->id}")->assertNotFound();
    }

    public function test_unknown_block_ids_and_types_are_404(): void
    {
        $mystery = $this->block(1, 'mystery');

        $this->getJson("/api/home/blocks/{$mystery->id}")->assertNotFound();
        $this->getJson('/api/home/blocks/99999')->assertNotFound();
    }

    public function test_products_without_stock_never_appear(): void
    {
        $blocks = [$this->block(1, 'bestsellers'), $this->block(2, 'deals'), $this->block(3, 'new_releases')];
        $soldOut = $this->product([[1000, 0]], ['slug' => 'sold-out']);
        $this->sell($soldOut->offers()->first(), 9);
        $this->product([[1000, 1]], ['slug' => 'in-stock']);

        foreach ($blocks as $block) {
            $this->assertSame(['in-stock'], array_column($this->content($block)['items'], 'slug'), $block->type);
        }
    }

    public function test_a_product_at_list_price_is_not_a_deal(): void
    {
        $deals = $this->block(1, 'deals');
        $this->product([[5000, 1]]); // msrp is 5000

        $this->assertSame([], $this->content($deals)['items']);
    }

    public function test_store_accepts_the_blocks_see_all_sorts(): void
    {
        $this->product([[1000, 1]], ['slug' => 'a']);
        $this->product([[4000, 1]], ['slug' => 'b']);

        $this->getJson('/api/products?sort=discount')->assertOk()->assertJsonPath('data.0.slug', 'a');
        $this->getJson('/api/products?sort=bestselling')->assertOk();
    }
}
