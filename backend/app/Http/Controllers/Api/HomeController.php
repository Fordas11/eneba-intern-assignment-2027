<?php

namespace App\Http\Controllers\Api;

use App\HomeBlocks\BannerBlock;
use App\HomeBlocks\BestsellersBlock;
use App\HomeBlocks\DealsBlock;
use App\HomeBlocks\HomeBlockSource;
use App\HomeBlocks\NewReleasesBlock;
use App\Http\Controllers\Controller;
use App\Models\HomeBlock;

class HomeController extends Controller
{
    /** home_blocks.type => the class that builds that block's content. */
    private const BLOCKS = [
        'banner' => BannerBlock::class,
        'bestsellers' => BestsellersBlock::class,
        'deals' => DealsBlock::class,
        'new_releases' => NewReleasesBlock::class,
    ];

    /** The homepage: the active blocks in order, each with its own content. */
    public function index()
    {
        $blocks = [];

        foreach (HomeBlock::where('is_active', true)->orderBy('position')->orderBy('id')->get() as $row) {
            $class = self::BLOCKS[$row->type] ?? null;
            if ($class === null) {
                continue; // a row with an unknown type is ignored, not a crash
            }

            /** @var HomeBlockSource $source */
            $source = new $class;
            $items = $source->items();
            if ($items === []) {
                continue; // an empty block would only show a bare heading
            }

            $blocks[] = ['id' => $row->id, 'type' => $row->type, 'title' => $row->title, 'see_all' => $source->seeAll(), 'items' => $items];
        }

        return response()->json(['data' => $blocks]);
    }
}
