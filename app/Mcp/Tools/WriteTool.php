<?php

namespace App\Mcp\Tools;

use Laravel\Mcp\Request;

/**
 * A tool that changes data (U-42): only a connection the user gave write access sees and runs it, and its input goes
 * into the log line. It calls the same Action as the panel, with the token owner as the actor. The only delete tools
 * remove a record nothing uses (U-44); there is never a cancel, archive or undo tool.
 */
abstract class WriteTool extends BaseTool
{
    protected function requiresWrite(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    protected function loggedArguments(Request $request): array
    {
        return ['arguments' => $request->all()];
    }
}
