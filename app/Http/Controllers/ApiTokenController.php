<?php

namespace App\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Laravel\Sanctum\PersonalAccessToken;

/**
 * Access tokens that let a coding assistant use the MCP server on the signed-in user's behalf
 *
 * Every query goes through the user's own tokens, so one user can never see or revoke another user's token.
 */
class ApiTokenController extends Controller
{
    /**
     * How many MCP requests one token may make per hour
     */
    public const REQUESTS_PER_HOUR = 10;

    /**
     * List the user's tokens and the address of the MCP server
     */
    public function index(Request $request): JsonResponse
    {
        return response()->json([
            'mcp_url' => url('/mcp/prompts'),
            'requests_per_hour' => self::REQUESTS_PER_HOUR,
            'tokens' => $request->user()->tokens()->latest()->get()->map(fn (PersonalAccessToken $token) => [
                'id' => $token->id,
                'name' => $token->name,
                'last_used_at' => $token->last_used_at?->toIso8601String(),
                'created_at' => $token->created_at->toIso8601String(),
            ]),
        ]);
    }

    /**
     * Create a token. The plain text value is returned once and cannot be read again.
     */
    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate(['name' => ['required', 'string', 'max:100']]);

        $token = $request->user()->createToken($validated['name'], ['mcp']);

        return response()->json([
            'id' => $token->accessToken->id,
            'name' => $token->accessToken->name,
            'token' => $token->plainTextToken,
        ], 201);
    }

    /**
     * Revoke a token
     */
    public function destroy(Request $request, int $id): JsonResponse
    {
        $deleted = $request->user()->tokens()->whereKey($id)->delete();

        abort_if($deleted === 0, 404);

        return response()->json(null, 204);
    }
}
