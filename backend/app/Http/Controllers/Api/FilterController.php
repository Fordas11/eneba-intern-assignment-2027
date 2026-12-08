<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Product;
use Illuminate\Http\JsonResponse;

/** Values the store sidebar offers, so the frontend doesn't hardcode platforms or regions. */
class FilterController extends Controller
{
    public function __invoke(): JsonResponse
    {
        return response()->json(['data' => [
            'platforms' => Product::query()->distinct()->orderBy('platform')->pluck('platform'),
            'regions' => Product::query()->distinct()->orderBy('region')->pluck('region'),
        ]]);
    }
}
