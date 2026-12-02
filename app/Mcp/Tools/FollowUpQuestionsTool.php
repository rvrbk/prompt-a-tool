<?php

namespace App\Mcp\Tools;

use App\Models\DailyUsage;
use App\Services\MistralService;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\JsonSchema\Types\Type;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Tool;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;
use Throwable;

#[Description('Generate a few follow-up questions about an app idea. Ask them to the user, then pass the answers to generate_app_prompts for more tailored results.')]
#[IsReadOnly]
class FollowUpQuestionsTool extends Tool
{
    public function __construct(protected MistralService $mistral) {}

    public function handle(Request $request): Response
    {
        $validated = $request->validate([
            'idea' => ['required', 'string', 'max:1000'],
            'language' => ['sometimes', 'string', 'max:10'],
        ]);

        if (! $this->mistral->isConfigured()) {
            return Response::error('The generator is not available right now. Try again later.');
        }

        try {
            $questions = $this->mistral->generateFollowUpQuestions($validated['idea'], $validated['language'] ?? null);
        } catch (Throwable $exception) {
            report($exception);

            return Response::error('Could not generate questions right now. Try again in a moment.');
        }

        DailyUsage::record(DailyUsage::KIND_QUESTIONS, DailyUsage::SOURCE_MCP);

        return Response::json(['questions' => $questions]);
    }

    /**
     * @return array<string, Type>
     */
    public function schema(JsonSchema $schema): array
    {
        return [
            'idea' => $schema->string()->description('The app idea in plain language, max 1000 characters.')->required(),
            'language' => $schema->string()->description('Language code for the questions, for example en, fr, ar, sw, ha, yo, am, or, ig, lg. Defaults to English.'),
        ];
    }
}
