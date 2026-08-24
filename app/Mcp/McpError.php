<?php

namespace App\Mcp;

use RuntimeException;

class McpError extends RuntimeException
{
    /** @param array<string, mixed>|null $data */
    public function __construct(
        public readonly int $rpcCode,
        string $message,
        public readonly ?array $data = null,
        public readonly int $httpStatus = 200,
    ) {
        parent::__construct($message);
    }
}
