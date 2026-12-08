<?php

namespace Tests;

use App\Models\Offer;
use App\Models\Product;
use App\Models\ProductKey;
use App\Models\Seller;

/** Test helper: build products with offers and keys without running the big seeder. */
trait CreatesProducts
{
    private static int $productCounter = 0;

    /**
     * Each offer is [price_cents, free_key_count].
     */
    protected function product(array $offers, array $attrs = []): Product
    {
        $n = ++self::$productCounter;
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

    /** Shorthand: an in-stock product with just a title (slug derived from it). */
    protected function titled(string $title, int $price = 1000): Product
    {
        return $this->product([[$price, 1]], ['title' => $title, 'slug' => str($title)->slug()->toString()]);
    }

    /** An in-stock offer on a new product with exactly $keys free keys. */
    protected function offerWithKeys(int $keys, int $price = 1000): Offer
    {
        return $this->product([[$price, $keys]])->offers()->first();
    }
}
