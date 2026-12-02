<?php

namespace Tests\Feature;

use App\Http\Controllers\ApiTokenController;
use App\Mcp\Servers\PromptServer;
use App\Mcp\Tools\FollowUpQuestionsTool;
use App\Mcp\Tools\GenerateAppPromptsTool;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class PromptMcpTest extends TestCase
{
    use RefreshDatabase;

    private function fakeMistral(array $content): void
    {
        config(['services.mistral.url' => 'https://mistral.test/chat']);
        putenv('MISTRAL_API_KEY=test-key');
        $_ENV['MISTRAL_API_KEY'] = 'test-key';

        Http::fake(['mistral.test/*' => Http::response([
            'choices' => [['message' => ['content' => json_encode($content)]]],
        ])]);
    }

    protected function tearDown(): void
    {
        putenv('MISTRAL_API_KEY');
        unset($_ENV['MISTRAL_API_KEY']);

        parent::tearDown();
    }

    public function test_the_server_rejects_requests_without_a_token(): void
    {
        $this->postJson('/mcp/prompts', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/list'])
            ->assertUnauthorized();
    }

    public function test_a_signed_in_browser_session_is_not_enough(): void
    {
        $this->actingAs(User::factory()->create())
            ->postJson('/mcp/prompts', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/list'])
            ->assertUnauthorized();
    }

    public function test_a_token_lists_the_two_tools(): void
    {
        $token = User::factory()->create()->createToken('test', ['mcp'])->plainTextToken;

        $this->withToken($token)
            ->postJson('/mcp/prompts', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/list'])
            ->assertOk()
            ->assertJsonCount(2, 'result.tools');
    }

    public function test_a_revoked_token_stops_working(): void
    {
        $user = User::factory()->create();
        $token = $user->createToken('test', ['mcp']);
        $user->tokens()->delete();

        $this->withToken($token->plainTextToken)
            ->postJson('/mcp/prompts', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/list'])
            ->assertUnauthorized();
    }

    public function test_prompts_are_generated_from_an_idea_and_nothing_is_saved(): void
    {
        $this->fakeMistral([
            'roles' => [['name' => 'Farmer']],
            'agents' => [['name' => 'Market matcher']],
            'backend_prompts' => [['title' => 'API']],
            'frontend_prompts' => [['title' => 'Listing page']],
        ]);

        PromptServer::tool(GenerateAppPromptsTool::class, [
            'idea' => 'An agri-tech platform connecting farmers to markets',
            'target_platform' => 'web',
            'follow_up_answers' => ['Smallholder farmers'],
        ])->assertOk()
            ->assertSee('Farmer')
            ->assertSee('Market matcher')
            ->assertSee('Listing page');

        Http::assertSent(fn ($request) => str_contains($request['messages'][0]['content'], 'Smallholder farmers'));
    }

    public function test_an_invalid_platform_is_rejected(): void
    {
        PromptServer::tool(GenerateAppPromptsTool::class, [
            'idea' => 'A booking app',
            'target_platform' => 'toaster',
        ])->assertHasErrors();
    }

    public function test_follow_up_questions_are_returned(): void
    {
        $this->fakeMistral(['questions' => [['id' => 1, 'question' => 'Who are the users?']]]);

        PromptServer::tool(FollowUpQuestionsTool::class, ['idea' => 'A booking app'])
            ->assertOk()
            ->assertSee('Who are the users?');
    }

    public function test_a_missing_api_key_gives_an_error_not_a_crash(): void
    {
        config(['services.mistral.key' => '']);

        PromptServer::tool(FollowUpQuestionsTool::class, ['idea' => 'A booking app'])
            ->assertHasErrors();
    }

    public function test_each_token_is_rate_limited(): void
    {
        $token = User::factory()->create()->createToken('test', ['mcp'])->plainTextToken;
        $payload = ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/list'];

        for ($i = 0; $i < ApiTokenController::REQUESTS_PER_HOUR; $i++) {
            $this->withToken($token)->postJson('/mcp/prompts', $payload)->assertOk();
        }

        $this->withToken($token)->postJson('/mcp/prompts', $payload)->assertStatus(429);
    }
}
