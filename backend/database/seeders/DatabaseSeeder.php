<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $this->call([
            SellerSeeder::class,
            CatalogSeeder::class,
            HomeSeeder::class,
        ]);

        // A known login for manual testing, only on a developer machine, never in production.
        if (app()->environment('local')) {
            User::create(['name' => 'Demo Buyer', 'email' => 'demo@example.com', 'password' => 'password']);
        }
    }
}
