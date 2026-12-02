<?php

use App\Http\Controllers\ApiTokenController;
use App\Mcp\Servers\PromptServer;
use Laravel\Mcp\Facades\Mcp;

Mcp::web('/mcp/prompts', PromptServer::class)
    ->middleware(['auth:sanctum', 'throttle:'.ApiTokenController::REQUESTS_PER_HOUR.',60'])
    ->name('mcp.prompts');
