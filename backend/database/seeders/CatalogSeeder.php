<?php

namespace Database\Seeders;

use App\Models\Offer;
use App\Models\Product;
use App\Models\ProductKey;
use App\Models\Seller;
use Carbon\Carbon;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Products, offers (2-5 sellers each) and keys.
 *
 * Deterministic: mt_srand() with a fixed seed, so every run produces the same catalogue.
 * Guarantees for the homepage and checkout tests:
 *  - DEAL_COUNT products have their cheapest offer 55-75% below msrp (the "deals" block)
 *  - BESTSELLER_COUNT products have 40-150 sold keys per offer (the "bestsellers" block)
 *  - a few offers have exactly 1 key or 0 keys (race / sold-out cases)
 */
class CatalogSeeder extends Seeder
{
    private const DEAL_COUNT = 20;
    private const BESTSELLER_COUNT = 15;

    // [name, genre, msrp in cents, platform letters]
    private const GAMES = [
        ['Elden Ring', 'RPG', 5999, 'SXP'],
        ['Cyberpunk 2077', 'RPG', 5999, 'SXP'],
        ['The Witcher 3: Wild Hunt', 'RPG', 3999, 'SXPN'],
        ['Red Dead Redemption 2', 'Action', 5999, 'SXP'],
        ['Grand Theft Auto V', 'Action', 2999, 'SXP'],
        ["Baldur's Gate 3", 'RPG', 5999, 'SXP'],
        ['Hogwarts Legacy', 'RPG', 5999, 'SXP'],
        ['God of War', 'Action', 4999, 'SP'],
        ['Starfield', 'RPG', 6999, 'SX'],
        ['Forza Horizon 5', 'Racing', 5999, 'SX'],
        ['EA Sports FC 25', 'Sports', 6999, 'SXPE'],
        ['Call of Duty: Modern Warfare III', 'Shooter', 6999, 'BXP'],
        ['Diablo IV', 'RPG', 6999, 'BXP'],
        ['World of Warcraft: The War Within', 'RPG', 4999, 'B'],
        ["Assassin's Creed Mirage", 'Action', 4999, 'UXP'],
        ['Far Cry 6', 'Shooter', 3999, 'UXP'],
        ['The Sims 4', 'Simulation', 3999, 'SEXP'],
        ['Minecraft', 'Sandbox', 2999, 'XN'],
        ['Stardew Valley', 'Simulation', 1399, 'SXPN'],
        ['Hades', 'Roguelike', 2499, 'SXPN'],
        ['Hollow Knight', 'Platformer', 1499, 'SXPN'],
        ['Celeste', 'Platformer', 1999, 'SXPN'],
        ['Terraria', 'Sandbox', 999, 'SXPN'],
        ['Dark Souls III', 'RPG', 5999, 'SXP'],
        ['Sekiro: Shadows Die Twice', 'Action', 5999, 'SXP'],
        ['Resident Evil 4', 'Horror', 3999, 'SXP'],
        ['Resident Evil Village', 'Horror', 3999, 'SXP'],
        ['Monster Hunter: World', 'Action', 2999, 'SXP'],
        ['Monster Hunter Rise', 'Action', 3999, 'SN'],
        ['The Legend of Zelda: Tears of the Kingdom', 'Adventure', 6999, 'N'],
        ['Super Mario Odyssey', 'Platformer', 5999, 'N'],
        ['Mario Kart 8 Deluxe', 'Racing', 5999, 'N'],
        ['Animal Crossing: New Horizons', 'Simulation', 5999, 'N'],
        ['Pokemon Scarlet', 'RPG', 5999, 'N'],
        ['Splatoon 3', 'Shooter', 5999, 'N'],
        ['Metroid Dread', 'Action', 5999, 'N'],
        ['Fire Emblem Engage', 'Strategy', 5999, 'N'],
        ['Civilization VI', 'Strategy', 5999, 'SXN'],
        ['Total War: Warhammer III', 'Strategy', 5999, 'S'],
        ['Age of Empires IV', 'Strategy', 3999, 'SX'],
        ['Football Manager 2024', 'Sports', 5499, 'SX'],
        ['NBA 2K25', 'Sports', 6999, 'SXP'],
        ['F1 24', 'Racing', 6999, 'SEXP'],
        ['Need for Speed Unbound', 'Racing', 6999, 'SEXP'],
        ['It Takes Two', 'Adventure', 3999, 'SEXP'],
        ['Battlefield 2042', 'Shooter', 3999, 'SEXP'],
        ['Star Wars Jedi: Survivor', 'Action', 5999, 'SEXP'],
        ['Dragon Age: The Veilguard', 'RPG', 5999, 'EXP'],
        ['Mass Effect Legendary Edition', 'RPG', 5999, 'SE'],
        ['Titanfall 2', 'Shooter', 2999, 'SE'],
        ["Tom Clancy's Rainbow Six Siege", 'Shooter', 1999, 'UXP'],
        ['Anno 1800', 'Strategy', 3999, 'U'],
        ['Prince of Persia: The Lost Crown', 'Platformer', 4999, 'UXPN'],
        ['Borderlands 3', 'Shooter', 3999, 'SGXP'],
        ['Fallout 4', 'RPG', 2999, 'SXP'],
        ['The Elder Scrolls V: Skyrim Special Edition', 'RPG', 3999, 'SXPN'],
        ['Doom Eternal', 'Shooter', 3999, 'SXPN'],
        ['Mortal Kombat 1', 'Fighting', 6999, 'SXPN'],
        ['Tekken 8', 'Fighting', 6999, 'SXP'],
        ['Street Fighter 6', 'Fighting', 5999, 'SXP'],
        ['Persona 3 Reload', 'RPG', 6999, 'SXP'],
        ['Final Fantasy VII Remake', 'RPG', 5999, 'SP'],
        ['Sea of Thieves', 'Adventure', 3999, 'SX'],
        ['Subnautica', 'Adventure', 2999, 'SXPN'],
        ['Cities: Skylines II', 'Simulation', 4999, 'SXP'],
        ['Satisfactory', 'Simulation', 3499, 'SG'],
        ['Control', 'Action', 2999, 'SGXP'],
        ["Death Stranding Director's Cut", 'Action', 3999, 'SGP'],
        ['Slay the Spire', 'Roguelike', 2499, 'SXPN'],
        ['Dead Cells', 'Roguelike', 2499, 'SXPN'],
        ['Cuphead', 'Platformer', 1999, 'SXN'],
        ['Phasmophobia', 'Horror', 1399, 'S'],
        ['Lethal Company', 'Horror', 999, 'S'],
        ['Palworld', 'Survival', 2999, 'SX'],
        ['Helldivers 2', 'Shooter', 3999, 'SP'],
        ['Black Myth: Wukong', 'Action', 5999, 'SP'],
        ["Ghost of Tsushima Director's Cut", 'Action', 5999, 'SP'],
        ["Marvel's Spider-Man Remastered", 'Action', 5999, 'SP'],
        ['Horizon Zero Dawn', 'Action', 4999, 'SP'],
        ['Mount & Blade II: Bannerlord', 'Strategy', 4999, 'SX'],
    ];

    private const PLATFORMS = [
        'S' => 'Steam', 'X' => 'Xbox', 'P' => 'PlayStation', 'N' => 'Nintendo Switch',
        'E' => 'EA App', 'U' => 'Ubisoft Connect', 'B' => 'Battle.net', 'G' => 'Epic Games',
    ];

    // Console keys are region-locked; PC keys are mostly global. Repeats weight the pick.
    private const REGIONS = [
        'Xbox' => ['Global', 'Europe', 'North America'],
        'PlayStation' => ['Europe', 'North America'],
        'Nintendo Switch' => ['Europe', 'North America'],
        'default' => ['Global', 'Global', 'Global', 'Europe'],
    ];

    /** @var array<string, true> keys already generated, to guarantee unique codes */
    private array $usedCodes = [];

    public function run(): void
    {
        mt_srand(2027);

        $sellerIds = Seller::pluck('id')->all();
        $products = $this->createProducts();

        $indexes = array_keys($products);
        $dealIdx = array_flip($this->pick($indexes, self::DEAL_COUNT));
        $bestIdx = array_flip($this->pick($indexes, self::BESTSELLER_COUNT));

        $keyRows = [];
        $offerNumber = 0;

        foreach ($products as $i => $product) {
            $isDeal = isset($dealIdx[$i]);
            $isBest = isset($bestIdx[$i]);

            // Price level for this product: normal discounts 5-35%, deals 55-75%.
            $discount = $isDeal ? mt_rand(55, 75) / 100 : mt_rand(5, 35) / 100;
            $basePrice = $product->msrp_cents * (1 - $discount);

            foreach ($this->pick($sellerIds, mt_rand(2, 5)) as $n => $sellerId) {
                // The first seller sits exactly at the base price (so the cheapest offer is
                // predictable); the others are 3-25% more expensive.
                $markup = $n === 0 ? 0 : mt_rand(3, 25) / 100;

                $offer = Offer::create([
                    'product_id' => $product->id,
                    'seller_id' => $sellerId,
                    'price_cents' => $this->priceEnding99($basePrice * (1 + $markup)),
                ]);

                $offerNumber++;
                $sold = $isBest ? mt_rand(40, 150) : mt_rand(0, 6);
                $available = mt_rand(8, 30);
                if ($offerNumber % 17 === 0) {
                    $available = 1;   // last-key case for concurrency testing
                } elseif ($offerNumber % 23 === 0) {
                    $available = 0;   // sold-out case for the UI
                    $sold = max($sold, 3);
                }

                foreach ([ProductKey::AVAILABLE => $available, ProductKey::SOLD => $sold] as $status => $count) {
                    for ($k = 0; $k < $count; $k++) {
                        $keyRows[] = [
                            'offer_id' => $offer->id,
                            'code' => $this->makeCode(),
                            'status' => $status,
                            'created_at' => now(),
                            'updated_at' => now(),
                        ];
                    }
                }

                // Flush in chunks: a plain INSERT is far faster than thousands of Eloquent saves.
                if (count($keyRows) >= 1000) {
                    DB::table('product_keys')->insert($keyRows);
                    $keyRows = [];
                }
            }
        }

        if ($keyRows) {
            DB::table('product_keys')->insert($keyRows);
        }

        // Seeded 'sold' keys represent historical sales and have no order row (order_id NULL).
    }

    /** @return Product[] */
    private function createProducts(): array
    {
        $products = [];
        $slugs = [];

        foreach (self::GAMES as [$name, $genre, $msrp, $letters]) {
            // At most 2 platforms per game keeps the catalogue around 150 products.
            foreach ($this->pick(str_split($letters), min(2, strlen($letters))) as $letter) {
                $platform = self::PLATFORMS[$letter];
                $regions = self::REGIONS[$platform] ?? self::REGIONS['default'];
                $region = $regions[mt_rand(0, count($regions) - 1)];

                // Title mirrors store listings, e.g. "Elden Ring Steam Key (Global)".
                $title = "$name $platform Key ($region)";
                $slug = Str::slug($title);
                if (isset($slugs[$slug])) {
                    continue; // same game/platform/region twice: skip
                }
                $slugs[$slug] = true;

                $products[] = Product::create([
                    'slug' => $slug,
                    'title' => $title,
                    'platform' => $platform,
                    'region' => $region,
                    'genre' => $genre,
                    'image_url' => null, // frontend draws a placeholder tile; no real cover art is bundled
                    'description' => "$name is a $genre game. This listing is a $platform key valid in: $region. "
                        . 'You receive the key instantly after payment, in your order history.',
                    'release_date' => Carbon::create(mt_rand(2014, 2024), mt_rand(1, 12), mt_rand(1, 28)),
                    'msrp_cents' => $msrp,
                ]);
            }
        }

        return $products;
    }

    /** Pick $n distinct items using mt_rand (so results follow mt_srand's seed). */
    private function pick(array $items, int $n): array
    {
        $items = array_values($items);
        $picked = [];
        while (count($picked) < $n && $items) {
            $j = mt_rand(0, count($items) - 1);
            $picked[] = $items[$j];
            array_splice($items, $j, 1);
        }

        return $picked;
    }

    /** 14.37 -> 13.99 style retail price, never below 0.99. */
    private function priceEnding99(float $cents): int
    {
        return max(99, (int) (round($cents / 10) * 10) - 1);
    }

    /** Fake key like "K7Q2M-9XJ4A-PL3ZD". Fake data only, not real game keys. */
    private function makeCode(): string
    {
        $chars = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';
        do {
            $parts = [];
            for ($g = 0; $g < 3; $g++) {
                $part = '';
                for ($c = 0; $c < 5; $c++) {
                    $part .= $chars[mt_rand(0, strlen($chars) - 1)];
                }
                $parts[] = $part;
            }
            $code = implode('-', $parts);
        } while (isset($this->usedCodes[$code]));

        $this->usedCodes[$code] = true;

        return $code;
    }
}
