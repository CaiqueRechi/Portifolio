<?php

namespace App\Mcp;

use App\Models\User;
use Illuminate\Http\Request;

class McpAuthenticator
{
    public function authenticate(Request $request): User
    {
        if (! config('mcp.enabled')) {
            throw new McpError(-32004, 'MCP is disabled.', httpStatus: 404);
        }

        $token = $request->bearerToken();

        if (! is_string($token) || $token === '') {
            throw new McpError(-32000, 'Authentication required.', httpStatus: 401);
        }

        if (app()->isProduction() || ! config('mcp.auth.local_token_enabled')) {
            throw new McpError(-32000, 'MCP OAuth authentication is not configured.', httpStatus: 401);
        }

        $expectedToken = config('mcp.auth.local_token');
        $userId = config('mcp.auth.local_user_id');

        if (! is_string($expectedToken) || $expectedToken === '' || ! hash_equals($expectedToken, $token)) {
            throw new McpError(-32000, 'Invalid MCP credentials.', httpStatus: 401);
        }

        if (! filled($userId)) {
            throw new McpError(-32000, 'MCP local user is not configured.', httpStatus: 401);
        }

        $user = User::query()->find((int) $userId);

        if (! $user instanceof User || ! $user->is_active || $user->email_verified_at === null) {
            throw new McpError(-32000, 'MCP user is unavailable.', httpStatus: 401);
        }

        return $user;
    }
}
