<?php

namespace App\Http\Controllers;

use App\Mcp\McpServer;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class McpController extends Controller
{
    public function __invoke(Request $request, McpServer $server): JsonResponse
    {
        return $server->handle($request);
    }
}
