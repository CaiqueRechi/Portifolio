<?php

namespace App\Mcp;

class McpToolResult
{
    /**
     * @param  array<string, mixed>  $data
     * @param  array<string, mixed>  $metadata
     */
    public function __construct(
        public readonly array $data,
        public readonly ?string $resourceType = null,
        public readonly string|int|null $resourceId = null,
        public readonly array $metadata = [],
    ) {}
}
