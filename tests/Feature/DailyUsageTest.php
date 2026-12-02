<?php

namespace Tests\Feature;

use App\Mcp\Servers\PromptServer;
use App\Mcp\Tools\FollowUpQuestionsTool;
use App\Mcp\Tools\GenerateAppPromptsTool;
use App\Models\DailyUsage;
use App\Models\PromptGeneration;
use App\Models\User;
use App\Services\MistralService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Mockery\MockInterface;
use Tests\TestCase;

class DailyUsageTest extends TestCase
{
    use RefreshDatabase;

    private function mockMistral(array $methods): void
    {
        $this->mock(MistralService::class, function (MockInterface $mock) use ($methods) {
            $mock->shouldReceive('isConfigured')->andReturn(true);
            foreach ($methods as $method => $result) {
                $mock->shouldReceive($method)->andReturn($result);
            }
        });
    }

    private function usageOf(string $kind, string $source): int
    {
        return (int) DailyUsage::where(['kind' => $kind, 'source' => $source])->sum('count');
    }

    public function test_successful_web_calls_are_counted_by_kind(): void
    {
        $this->mockMistral([
            'generatePrompts' => ['roles' => [['name' => 'Farmer']]],
            'generateFollowUpQuestions' => [['id' => 1]],
            'roastIdea' => ['verdict' => 'Bold'],
            'surpriseIdea' => 'A ladder-sharing app',
        ]);

        $this->postJson('/api/generate-prompts', ['idea' => 'A booking app', 'targetPlatform' => 'web'])->assertOk();
        $this->postJson('/api/generate-prompts', ['idea' => 'A booking app', 'targetPlatform' => 'web'])->assertOk();
        $this->postJson('/api/generate-questions', ['idea' => 'A booking app'])->assertOk();
        $this->postJson('/api/roast-idea', ['idea' => 'A booking app'])->assertOk();
        $this->postJson('/api/surprise-idea')->assertOk();

        $this->assertSame(2, $this->usageOf(DailyUsage::KIND_PROMPTS, DailyUsage::SOURCE_WEB));
        $this->assertSame(1, $this->usageOf(DailyUsage::KIND_QUESTIONS, DailyUsage::SOURCE_WEB));
        $this->assertSame(1, $this->usageOf(DailyUsage::KIND_ROAST, DailyUsage::SOURCE_WEB));
        $this->assertSame(1, $this->usageOf(DailyUsage::KIND_SURPRISE, DailyUsage::SOURCE_WEB));
        $this->assertSame(1, DailyUsage::where('kind', DailyUsage::KIND_PROMPTS)->count(), 'one row per day, kind and source');
    }

    public function test_a_failed_call_is_not_counted(): void
    {
        $this->mock(MistralService::class, function (MockInterface $mock) {
            $mock->shouldReceive('isConfigured')->andReturn(true);
            $mock->shouldReceive('generatePrompts')->andThrow(new \Exception('Mistral is down'));
        });

        $this->postJson('/api/generate-prompts', ['idea' => 'A booking app', 'targetPlatform' => 'web'])->assertStatus(500);

        $this->assertSame(0, DailyUsage::count());
    }

    public function test_mcp_calls_are_counted_separately(): void
    {
        $this->mockMistral([
            'generatePrompts' => ['roles' => [['name' => 'Farmer']]],
            'generateFollowUpQuestions' => [['id' => 1]],
        ]);

        PromptServer::tool(GenerateAppPromptsTool::class, ['idea' => 'A booking app', 'target_platform' => 'web'])->assertOk();
        PromptServer::tool(FollowUpQuestionsTool::class, ['idea' => 'A booking app'])->assertOk();

        $this->assertSame(1, $this->usageOf(DailyUsage::KIND_PROMPTS, DailyUsage::SOURCE_MCP));
        $this->assertSame(1, $this->usageOf(DailyUsage::KIND_QUESTIONS, DailyUsage::SOURCE_MCP));
        $this->assertSame(0, $this->usageOf(DailyUsage::KIND_PROMPTS, DailyUsage::SOURCE_WEB));
    }

    public function test_the_lore_endpoint_needs_the_shared_token(): void
    {
        config(['services.lore.token' => 'secret']);

        $this->getJson('/integrations/lore/usage')->assertUnauthorized();
        $this->withToken('wrong')->getJson('/integrations/lore/usage')->assertUnauthorized();
    }

    public function test_the_lore_endpoint_is_off_without_a_configured_token(): void
    {
        config(['services.lore.token' => '']);

        $this->getJson('/integrations/lore/usage')->assertNotFound();
    }

    public function test_the_lore_endpoint_returns_recent_counts_only(): void
    {
        config(['services.lore.token' => 'secret']);
        DailyUsage::create(['day' => today()->toDateString(), 'kind' => 'prompts', 'source' => 'web', 'count' => 4]);
        DailyUsage::create(['day' => today()->subDays(60)->toDateString(), 'kind' => 'prompts', 'source' => 'web', 'count' => 9]);

        $this->withToken('secret')->getJson('/integrations/lore/usage')
            ->assertOk()
            ->assertJsonCount(1, 'rows')
            ->assertJsonPath('rows.0.count', 4)
            ->assertJsonPath('rows.0.kind', 'prompts');
    }

    public function test_the_lore_endpoint_lists_recently_active_accounts(): void
    {
        config(['services.lore.token' => 'secret']);
        $generator = User::factory()->create(['name' => 'Ada', 'email' => 'ada@example.test']);
        PromptGeneration::factory()->for($generator)->create(['created_at' => now()->subHour()]);
        $mcpUser = User::factory()->create(['name' => 'Bob']);
        $mcpUser->createToken('cli')->accessToken->forceFill(['last_used_at' => now()])->save();
        $stale = User::factory()->create(['name' => 'Old']);
        PromptGeneration::factory()->for($stale)->create(['created_at' => now()->subDays(60)]);
        User::factory()->create(['name' => 'Idle']);

        $response = $this->withToken('secret')->getJson('/integrations/lore/usage')->assertOk();

        $response->assertJsonCount(2, 'accounts')
            ->assertJsonPath('accounts.0.name', 'Bob')
            ->assertJsonPath('accounts.0.mcp', true)
            ->assertJsonPath('accounts.1.name', 'Ada')
            ->assertJsonPath('accounts.1.email', 'ada@example.test')
            ->assertJsonPath('accounts.1.generations', 1)
            ->assertJsonPath('accounts.1.mcp', false);
    }
}
