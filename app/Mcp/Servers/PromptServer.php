<?php

namespace App\Mcp\Servers;

use App\Mcp\Tools\FollowUpQuestionsTool;
use App\Mcp\Tools\GenerateAppPromptsTool;
use Laravel\Mcp\Server;
use Laravel\Mcp\Server\Attributes\Instructions;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Attributes\Version;

#[Name('Prompt a Tool')]
#[Version('1.0.0')]
#[Instructions(<<<'TEXT'
Turns an app idea into a structured plan for building it with an AI coding assistant: user roles, AI agents, and backend and frontend prompts.

Workflow: optionally call follow_up_questions with the idea, ask the user the questions, then call generate_app_prompts with the idea, the target platform and the answers in the same order as the questions. Skip the questions when the user has already described the idea in enough detail.

Both tools call an AI model and can take up to a minute. Requests are rate limited per client, so call them once per idea and reuse the result instead of regenerating it. Tell the user the output is a starting point to adapt, not a finished specification.
TEXT)]
class PromptServer extends Server
{
    protected array $tools = [
        FollowUpQuestionsTool::class,
        GenerateAppPromptsTool::class,
    ];
}
