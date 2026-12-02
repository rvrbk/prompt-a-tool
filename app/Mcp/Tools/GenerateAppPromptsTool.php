<?php

namespace App\Mcp\Tools;

use App\Models\DailyUsage;
use App\Services\MistralService;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\JsonSchema\Types\Type;
use Illuminate\Validation\Rule;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Tool;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;
use Throwable;

#[Description('Turn an app idea into user roles, AI agents, and backend and frontend prompts for building it with an AI coding assistant. Nothing is saved.')]
#[IsReadOnly]
class GenerateAppPromptsTool extends Tool
{
    public function __construct(protected MistralService $mistral) {}

    public function handle(Request $request): Response
    {
        $validated = $request->validate([
            'idea' => ['required', 'string', 'max:1000'],
            'target_platform' => ['required', 'string', Rule::in(['web', 'ios', 'android', 'both'])],
            'follow_up_answers' => ['sometimes', 'array', 'max:10'],
            'follow_up_answers.*' => ['string', 'max:500'],
            'language' => ['sometimes', 'string', 'max:10'],
            'personality' => ['sometimes', 'string', Rule::in(MistralService::PERSONALITIES)],
        ]);

        if (! $this->mistral->isConfigured()) {
            return Response::error('The generator is not available right now. Try again later.');
        }

        $answers = [];
        foreach (array_values($validated['follow_up_answers'] ?? []) as $index => $answer) {
            $answers[$index + 1] = $answer;
        }

        try {
            $result = $this->mistral->generatePrompts([
                'idea' => $validated['idea'],
                'targetPlatform' => $validated['target_platform'],
                'followUpAnswers' => $answers,
                'personality' => $validated['personality'] ?? 'default',
            ], $validated['language'] ?? null);
        } catch (Throwable $exception) {
            report($exception);

            return Response::error('Could not generate prompts right now. Try again in a moment.');
        }

        DailyUsage::record(DailyUsage::KIND_PROMPTS, DailyUsage::SOURCE_MCP);

        return Response::json([
            'roles' => $result['roles'] ?? [],
            'agents' => $result['agents'] ?? [],
            'backend_prompts' => $result['backend_prompts'] ?? [],
            'frontend_prompts' => $result['frontend_prompts'] ?? [],
        ]);
    }

    /**
     * @return array<string, Type>
     */
    public function schema(JsonSchema $schema): array
    {
        return [
            'idea' => $schema->string()->description('The app idea in plain language, max 1000 characters.')->required(),
            'target_platform' => $schema->string()->enum(['web', 'ios', 'android', 'both'])->description('Where the app will run. "both" means iOS and Android.')->required(),
            'follow_up_answers' => $schema->array()->items($schema->string())->description('Answers to the questions from follow_up_questions, in the same order. Optional.'),
            'language' => $schema->string()->description('Language code for the output, for example en, fr, ar, sw, ha, yo, am, or, ig, lg. Defaults to English.'),
            'personality' => $schema->string()->enum(MistralService::PERSONALITIES)->description('Writing style of the descriptions. Defaults to "default".'),
        ];
    }
}
