<?php

use App\Mcp\Servers\PromptServer;
use Laravel\Mcp\Facades\Mcp;

Mcp::web('/mcp/prompts', PromptServer::class)
    ->middleware(['auth:sanctum', 'throttle:20,60'])
    ->name('mcp.prompts');
