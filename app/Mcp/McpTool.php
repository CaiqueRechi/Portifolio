<?php

namespace App\Mcp;

interface McpTool
{
    public function name(): string;

    public function description(): string;

    public function actionType(): string;

    /** @return array<int, string> */
    public function requiredScopes(): array;

    /** @return array<string, mixed> */
    public function inputSchema(): array;

    /** @param array<string, mixed> $input */
    public function handle(McpRequestContext $context, array $input): McpToolResult;
}
