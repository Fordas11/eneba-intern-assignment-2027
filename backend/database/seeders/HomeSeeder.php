<?php

namespace Database\Seeders;

use App\Models\Banner;
use App\Models\HomeBlock;
use Illuminate\Database\Seeder;

class HomeSeeder extends Seeder
{
    public function run(): void
    {
        // Layout: `type` picks the PHP class in app/HomeBlocks that builds the block's content.
        $blocks = [
            ['banner', 'Featured'],
            ['bestsellers', 'Best sellers'],
            ['deals', 'Hot deals'],
            ['new_releases', 'New releases'],
        ];
        foreach ($blocks as $position => [$type, $title]) {
            HomeBlock::create(['position' => $position + 1, 'type' => $type, 'title' => $title]);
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
