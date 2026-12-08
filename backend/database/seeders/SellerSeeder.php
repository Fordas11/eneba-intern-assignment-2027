<?php

namespace Database\Seeders;

use App\Models\Seller;
use Illuminate\Database\Seeder;

class SellerSeeder extends Seeder
{
    public function run(): void
    {
        // Fictional sellers. No seller UI exists, so they are seeded data only.
        $sellers = [
            ['GameVault', 4.9], ['KeyHub Store', 4.7], ['PixelDepot', 4.5], ['LootLane', 4.2],
            ['CodeCrate', 4.8], ['Nordic Keys', 4.6], ['ArcadeBay', 3.9], ['TurboKeys', 4.0],
        ];

        foreach ($sellers as [$name, $rating]) {
            Seller::create(['name' => $name, 'rating' => $rating]);
        }
    }
}
