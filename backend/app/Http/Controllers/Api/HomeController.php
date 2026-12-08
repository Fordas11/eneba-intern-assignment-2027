<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\HomeBlock;

class HomeController extends Controller
{
    /** Which blocks the homepage has, in order. Content comes from block() so each block loads (and fails) on its own. */
    public function layout()
    {
        return response()->json([
            'data' => HomeBlock::shown()->get(['id', 'type', 'title']),
        ]);
    }

    /** One block's content, built by the class for its type. A disabled or unknown block is a 404. */
    public function block(HomeBlock $block)
    {
        abort_unless($block->is_active && isset(HomeBlock::SOURCES[$block->type]), 404);

        $source = $block->source();

        return response()->json(['data' => [
            'id' => $block->id,
            'type' => $block->type,
            'title' => $block->title,
            'see_all' => $source->seeAll(),
            'items' => $source->items(),
        ]]);
    }
}
