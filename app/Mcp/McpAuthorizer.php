<?php

namespace App\Mcp;

use App\Models\User;
use App\Services\Access\AccessManager;

class McpAuthorizer
{
    public function __construct(private AccessManager $accessManager) {}

    public function authorize(User $user, McpTool $tool): void
    {
        if ($tool->actionType() === 'write' && ! config('mcp.write_enabled')) {
            throw new McpError(-32003, 'MCP write tools are disabled.', httpStatus: 403);
        }

        foreach ($tool->requiredScopes() as $scope) {
            if (! $this->accessManager->allows($user, $scope)) {
                throw new McpError(-32003, "Missing MCP scope [{$scope}].", httpStatus: 403);
            }
        }
    }
}
