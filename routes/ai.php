<?php

use App\Mcp\Servers\PromptServer;
use Laravel\Mcp\Facades\Mcp;

Mcp::web('/mcp/prompts', PromptServer::class)
    ->middleware('throttle:20,60')
    ->name('mcp.prompts');
