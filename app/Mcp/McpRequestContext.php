<?php

namespace App\Mcp;

use App\Models\User;
use Illuminate\Http\Request;

class McpRequestContext
{
    public function __construct(
        public readonly User $user,
        public readonly Request $request,
        public readonly string $requestId,
        public readonly ?string $client,
    ) {}
}
