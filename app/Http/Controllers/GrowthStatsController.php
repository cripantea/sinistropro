<?php

namespace App\Http\Controllers;

use App\Support\GrowthStats;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * GET /api/growth/stats?days=N — sola lettura per gli agenti della crescita.
 * Authorization: Bearer <GROWTH_STATS_TOKEN>. Solo numeri aggregati (vedi GrowthStats): nessun dato personale.
 */
class GrowthStatsController extends Controller
{
    public function __invoke(Request $request): JsonResponse
    {
        $token = (string) config('services.growth.stats_token');
        if ($token === '') {
            return response()->json(['error' => 'Endpoint non configurato.'], 503);
        }
        if (! hash_equals($token, (string) $request->bearerToken())) {
            return response()->json(['error' => 'Non autorizzato.'], 401);
        }

        return response()->json(GrowthStats::dati(GrowthStats::giorni($request->query('days'))))
            ->header('Cache-Control', 'no-store');
    }
}
