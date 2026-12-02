<?php

namespace App\Http\Controllers;

use App\Models\DailyUsage;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Read-only daily AI call counts and recently active accounts for the Lore analytics page. Guarded by a shared bearer token.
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

        return response()->json(['days' => self::DAYS, 'rows' => $rows, 'accounts' => $this->activeAccounts()]);
    }

    /**
     * Accounts that saved a generation or used an MCP token within the window, most recently active first.
     *
     * @return Collection<int, array{name: string, email: string, last_active: string, generations: int, mcp: bool}>
     */
    private function activeAccounts(): Collection
    {
        $since = today()->subDays(self::DAYS - 1);

        return User::query()
            ->withCount(['promptGenerations as generations' => fn ($query) => $query->where('created_at', '>=', $since)])
            ->withMax(['promptGenerations as last_generated_at' => fn ($query) => $query->where('created_at', '>=', $since)], 'created_at')
            ->withMax(['tokens as last_token_use' => fn ($query) => $query->where('last_used_at', '>=', $since)], 'last_used_at')
            ->get()
            ->filter(fn (User $user) => $user->last_generated_at !== null || $user->last_token_use !== null)
            ->map(fn (User $user) => [
                'name' => (string) $user->name,
                'email' => (string) $user->email,
                'last_active' => Carbon::parse(max($user->last_generated_at, $user->last_token_use))->toIso8601String(),
                'generations' => (int) $user->generations,
                'mcp' => $user->last_token_use !== null,
            ])
            ->sortByDesc('last_active')
            ->values();
    }
}
