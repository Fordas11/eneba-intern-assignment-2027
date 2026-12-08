<?php

namespace Database\Seeders;

use App\Models\Banner;
use App\Models\HomeBlock;
use Illuminate\Database\Seeder;

class HomeSeeder extends Seeder
{
    public function run(): void
    {
        // Layout: each block names the API path that supplies its own data.
        $blocks = [
            ['banner', 'Featured', '/blocks/banners'],
            ['product_row', 'Best sellers', '/blocks/bestsellers'],
            ['product_row', 'Hot deals', '/blocks/deals'],
        ];
        foreach ($blocks as $position => [$type, $title, $source]) {
            HomeBlock::create(['position' => $position + 1, 'type' => $type, 'title' => $title, 'source' => $source]);
        }

        $banners = [
            ['Mega deals: up to 75% off', 'Top games at their lowest prices', '/store'],
            ['Nintendo Switch keys', 'Mario, Zelda, Pokemon and more', '/store?platform=Nintendo%20Switch'],
            ['PC essentials', 'Steam keys delivered instantly', '/store?platform=Steam'],
            ['Compare sellers, pick the best price', 'Every game has offers from several sellers', '/store'],
        ];
        foreach ($banners as $position => [$title, $subtitle, $link]) {
            Banner::create([
                'title' => $title,
                'subtitle' => $subtitle,
                'image_url' => null, // frontend renders a themed gradient when there is no image
                'link_url' => $link,
                'position' => $position + 1,
            ]);
        }
    }
}
