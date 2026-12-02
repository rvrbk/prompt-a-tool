<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ApiTokenTest extends TestCase
{
    use RefreshDatabase;

    public function test_guests_cannot_manage_tokens(): void
    {
        $this->getJson('/api/account/tokens')->assertUnauthorized();
        $this->postJson('/api/account/tokens', ['name' => 'x'])->assertUnauthorized();
    }

    public function test_a_token_is_created_listed_and_only_shown_once(): void
    {
        $user = User::factory()->create();

        $created = $this->actingAs($user)
            ->postJson('/api/account/tokens', ['name' => 'Claude Code'])
            ->assertCreated()
            ->assertJsonStructure(['id', 'name', 'token']);

        $this->actingAs($user)->getJson('/api/account/tokens')
            ->assertOk()
            ->assertJsonPath('mcp_url', url('/mcp/prompts'))
            ->assertJsonPath('requests_per_hour', 10)
            ->assertJsonPath('tokens.0.name', 'Claude Code')
            ->assertJsonMissingPath('tokens.0.token');

        $this->withToken($created->json('token'))
            ->postJson('/mcp/prompts', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/list'])
            ->assertOk();
    }

    public function test_a_name_is_required(): void
    {
        $this->actingAs(User::factory()->create())
            ->postJson('/api/account/tokens', ['name' => ''])
            ->assertUnprocessable();
    }

    public function test_a_user_can_revoke_only_their_own_tokens(): void
    {
        $owner = User::factory()->create();
        $other = User::factory()->create();
        $token = $owner->createToken('mine', ['mcp'])->accessToken;

        $this->actingAs($other)->deleteJson("/api/account/tokens/{$token->id}")->assertNotFound();
        $this->assertDatabaseHas('personal_access_tokens', ['id' => $token->id]);

        $this->actingAs($owner)->deleteJson("/api/account/tokens/{$token->id}")->assertNoContent();
        $this->assertDatabaseMissing('personal_access_tokens', ['id' => $token->id]);
    }
}
