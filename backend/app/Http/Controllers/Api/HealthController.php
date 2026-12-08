<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Throwable;

class HealthController extends Controller
{
    /**
     * Used by the frontend to wake the (sleeping) Render instance and by us to
     * verify the DB connection and that pg_trgm is installed.
     */
    public function __invoke(): JsonResponse
    {
        try {
            $trgm = DB::selectOne("select extversion from pg_extension where extname = 'pg_trgm'");

            return response()->json([
                'status' => 'ok',
                'db' => 'ok',
                'pg_trgm' => $trgm?->extversion,
            ]);
        } catch (Throwable $e) {
            report($e);

            return response()->json(['status' => 'degraded', 'db' => 'error'], 503);
        }
    }
}
