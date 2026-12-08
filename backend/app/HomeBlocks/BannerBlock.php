<?php

namespace App\HomeBlocks;

use App\Models\Banner;

/** The big banner on top: rows of the banners table. */
class BannerBlock implements HomeBlockSource
{
    public function items(): array
    {
        return Banner::where('is_active', true)->orderBy('position')->get()->map(fn (Banner $b) => [
            'id' => $b->id,
            'title' => $b->title,
            'subtitle' => $b->subtitle,
            'image_url' => $b->image_url,
            'link_url' => $b->link_url,
        ])->all();
    }

    public function seeAll(): ?string
    {
        return null;
    }
}
