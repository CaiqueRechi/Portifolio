<?php

namespace App\Mcp\Tools;

use App\Mcp\McpRequestContext;
use App\Mcp\McpTool;
use App\Mcp\McpToolResult;

class SystemHealthTool implements McpTool
{
    public function name(): string
    {
        return 'system.health';
    }

    public function description(): string
    {
        return 'Returns basic MCP and application health metadata. This tool does not expose secrets, environment variables, or infrastructure details.';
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
        return new McpToolResult([
            'status' => 'ok',
            'application' => config('app.name', 'Laravel'),
            'mcpVersion' => config('mcp.version'),
            'protocolVersion' => config('mcp.protocol_version'),
            'timestamp' => now()->toIso8601String(),
        ], 'system', 'health');
    }
}
