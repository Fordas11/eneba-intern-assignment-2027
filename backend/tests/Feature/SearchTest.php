<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\CreatesProducts;
use Tests\TestCase;

class SearchTest extends TestCase
{
    use CreatesProducts, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        // A small catalogue with realistic, similar-looking titles.
        foreach ([
            'The Witcher 3: Wild Hunt Steam Key (Global)',
            'Cyberpunk 2077 Steam Key (Global)',
            'Elden Ring Steam Key (Global)',
            'The Elder Scrolls V: Skyrim Special Edition Steam Key (Global)',
            'Hollow Knight Steam Key (Global)',
            "Assassin's Creed Mirage Ubisoft Connect Key (Global)",
            'The Legend of Zelda: Tears of the Kingdom Nintendo Switch Key (Europe)',
            'Mount & Blade II: Bannerlord Steam Key (Global)',
            'Hades Steam Key (Global)',
        ] as $title) {
            $this->titled($title);
        }
    }

    private function titles(string $url): array
    {
        return collect($this->getJson($url)->assertOk()->json('data'))->pluck('title')->all();
    }

    public static function typos(): array
    {
        return [
            'missing letter' => ['witchr', 'The Witcher 3'],
            'missing vowel' => ['cyberpnk', 'Cyberpunk 2077'],
            'swapped letters' => ['elden rign', 'Elden Ring'],
            'wrong word' => ['hollow night', 'Hollow Knight'],
            'misspelling' => ['assasins creed', "Assassin's Creed"],
        ];
    }

    #[DataProvider('typos')]
    public function test_typos_find_the_intended_game_first(string $query, string $expected): void
    {
        $titles = $this->titles('/api/products?q='.urlencode($query));

        $this->assertNotEmpty($titles, "no results for '$query'");
        $this->assertStringStartsWith($expected, $titles[0]);
    }

    public function test_partial_names_match(): void
    {
        // A word from the middle of the title.
        $this->assertSame(['The Witcher 3: Wild Hunt Steam Key (Global)'], $this->titles('/api/products?q=witcher'));
        // The start of a word (found by the substring match). "elde" is also the start of "Elder".
        $this->assertSame(
            ['Elden Ring Steam Key (Global)', 'The Elder Scrolls V: Skyrim Special Edition Steam Key (Global)'],
            $this->titles('/api/products?q=elde'),
        );
        // Two words that are not next to each other in the title ("Zelda: Tears").
        $this->assertStringContainsString('Zelda', $this->titles('/api/products?q=zelda%20tears')[0]);
    }

    public function test_no_match_returns_nothing(): void
    {
        $this->assertSame([], $this->titles('/api/products?q=xyzzy'));
        // Shares trigrams with "Bannerlord" (word_similarity 0.50) but is below our 0.55 threshold.
        $this->assertSame([], $this->titles('/api/products?q=banana'));
        $this->assertSame([], $this->titles('/api/search/suggest?q=xyzzy'));
    }

    public function test_closer_match_ranks_higher(): void
    {
        $this->titled('Celest Island Steam Key (Global)'); // fuzzy match for "celeste"
        $this->titled('Celeste Steam Key (Global)');       // exact word

        $titles = $this->titles('/api/products?q=celeste');

        $this->assertSame(['Celeste Steam Key (Global)', 'Celest Island Steam Key (Global)'], $titles);
    }

    public function test_explicit_sort_overrides_relevance(): void
    {
        $this->titled('Hades II Steam Key (Global)', 3000);

        $prices = collect($this->getJson('/api/products?q=hades&sort=price_desc')->json('data'))->pluck('min_price_cents')->all();

        $this->assertSame([3000, 1000], $prices);
    }

    public function test_search_combines_with_filters(): void
    {
        $this->product([[1000, 1]], ['title' => 'Elden Ring Xbox Key (Europe)', 'slug' => 'er-xbox', 'platform' => 'Xbox']);

        $this->assertSame(['Elden Ring Xbox Key (Europe)'], $this->titles('/api/products?q=elden&platform=Xbox'));
    }

    public function test_suggest_returns_best_matches_with_cheapest_price(): void
    {
        $this->product([[2500, 0], [1999, 3]], ['title' => 'Witcher 2 Steam Key (Global)', 'slug' => 'w2']);

        $data = $this->getJson('/api/search/suggest?q=witcher')->assertOk()->json('data');

        $this->assertCount(2, $data);
        $this->assertSame(1999, collect($data)->firstWhere('slug', 'w2')['min_price_cents']);
    }

    public function test_suggest_limits_results_and_ignores_too_short_queries(): void
    {
        for ($i = 1; $i <= 10; $i++) {
            $this->titled("Witcher Fan Pack $i Steam Key (Global)");
        }

        $this->getJson('/api/search/suggest?q=witcher')->assertJsonCount(8, 'data');
        $this->getJson('/api/search/suggest?q=w')->assertJsonCount(0, 'data');
        $this->getJson('/api/search/suggest')->assertStatus(422);
    }

    public function test_suggest_skips_out_of_stock_products(): void
    {
        $this->product([[1000, 0]], ['title' => 'Witcher Sold Out Steam Key (Global)', 'slug' => 'gone']);

        $slugs = collect($this->getJson('/api/search/suggest?q=witcher')->json('data'))->pluck('slug');

        $this->assertNotContains('gone', $slugs);
    }
}
