<?php

namespace App\Http\Controllers;

use App\Models\DailyUsage;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Read-only daily AI call counts for the Lore analytics page. Guarded by a shared bearer token.
 */
class LoreUsageController extends Controller
{
    private const DAYS = 30;

    public function __invoke(Request $request): JsonResponse
    {
        $token = (string) config('services.lore.token');
        abort_if($token === '', 404);
        abort_unless(hash_equals($token, (string) $request->bearerToken()), 401);

        $rows = DailyUsage::where('day', '>=', today()->subDays(self::DAYS - 1))
            ->orderBy('day')
            ->get(['day', 'kind', 'source', 'count'])
            ->map(fn (DailyUsage $row) => [
                'day' => $row->day->toDateString(),
                'kind' => $row->kind,
                'source' => $row->source,
                'count' => $row->count,
            ]);

        return response()->json(['days' => self::DAYS, 'rows' => $rows]);
    }
}
