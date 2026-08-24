<?php

namespace App\Mcp;

use App\Models\McpToolAudit;
use Throwable;

class McpAuditLogger
{
    public function record(
        McpRequestContext $context,
        McpTool $tool,
        string $result,
        int $durationMs,
        ?McpToolResult $toolResult = null,
        ?Throwable $exception = null,
    ): void {
        McpToolAudit::query()->create([
            'actor_id' => $context->user->getKey(),
            'source' => 'mcp',
            'client' => $context->client,
            'tool' => $tool->name(),
            'resource_type' => $toolResult?->resourceType,
            'resource_id' => $toolResult?->resourceId === null ? null : (string) $toolResult->resourceId,
            'action_type' => $tool->actionType(),
            'result' => $result,
            'request_id' => $context->requestId,
            'duration_ms' => $durationMs,
            'error_code' => $exception instanceof McpError ? (string) $exception->rpcCode : null,
            'metadata' => $toolResult?->metadata,
            'ip_address' => $context->request->ip(),
            'user_agent' => $context->request->userAgent(),
        ]);
    }
}
