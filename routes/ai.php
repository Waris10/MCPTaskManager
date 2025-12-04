<?php

// routes/ai.php

use App\Mcp\Servers\TaskServer;
use Laravel\Mcp\Facades\Mcp;

/*
|--------------------------------------------------------------------------
| AI Routes
|--------------------------------------------------------------------------
|
| Here you can register MCP servers that AI assistants can connect to.
| These servers expose tools, resources, and prompts for AI interactions.
|
*/

Mcp::web('/mcp/tasks', TaskServer::class)
    ->name('tasks')
    ->middleware(['auth:sanctum']); // Protect with authentication
