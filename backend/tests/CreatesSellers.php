<?php

namespace Tests;

use App\Models\Seller;
use App\Models\User;

/** Test helper: seller accounts with their store. */
trait CreatesSellers
{
    protected function sellerAccount(string $store = 'Test Store'): User
    {
        $user = User::factory()->create(['role' => User::SELLER]);
        Seller::create(['name' => $store.' '.$user->id, 'user_id' => $user->id]);

        return $user->fresh();
    }
}
