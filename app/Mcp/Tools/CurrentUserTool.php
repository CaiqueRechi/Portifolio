<?php

namespace App\Mcp\Tools;

use App\Mcp\McpRequestContext;
use App\Mcp\McpTool;
use App\Mcp\McpToolResult;
use App\Services\Access\AccessManager;

class CurrentUserTool implements McpTool
{
    public function __construct(private AccessManager $accessManager) {}

    public function name(): string
    {
        return 'user.me';
    }

    public function description(): string
    {
        return 'Returns the authenticated application user identity and MCP scopes. This tool does not return passwords, tokens, sessions, or two-factor secrets.';
    }

    public function actionType(): string
    {
        return 'read';
    }

    public function requiredScopes(): array
    {
        return ['mcp.read'];
    }

    public function inputSchema(): array
    {
        return [
            'type' => 'object',
            'properties' => new \stdClass,
            'additionalProperties' => false,
        ];
    }

    public function handle(McpRequestContext $context, array $input): McpToolResult
    {
        $user = $context->user;
        $roles = [];

        if ($this->accessManager->isOwner($user)) {
            $roles[] = 'owner';
        }

        if ($user->is_admin) {
            $roles[] = 'legacy_admin_flag';
        }

        return new McpToolResult([
            'id' => $user->id,
            'name' => $user->name,
            'email' => $user->email,
            'roles' => $roles,
            'mcpScopes' => [
                'read' => $this->accessManager->allows($user, 'mcp.read'),
                'write' => $this->accessManager->allows($user, 'mcp.write'),
            ],
        ], 'user', $user->getKey());
    }
}
