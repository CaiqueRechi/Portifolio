<?php

namespace App\Mcp;

use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;

class McpServer
{
    public function __construct(
        private McpAuthenticator $authenticator,
        private McpAuthorizer $authorizer,
        private McpAuditLogger $auditLogger,
        private McpToolRegistry $tools,
    ) {}

    public function handle(Request $request): JsonResponse
    {
        if ($originResponse = $this->rejectInvalidOrigin($request)) {
            return $originResponse;
        }

        if ($request->isMethod('options')) {
            return $this->withMcpHeaders(response()->json(null, 204));
        }

        if (! $request->isMethod('post')) {
            return $this->error(null, -32600, 'MCP endpoint accepts POST requests only.', 405);
        }

        try {
            $user = $this->authenticator->authenticate($request);
            $payload = $this->decodePayload($request);
            $client = $this->clientName($request);

            if ($this->isBatch($payload)) {
                $responses = [];

                foreach ($payload as $message) {
                    $response = $this->handleMessage($request, $user, $message, $client);

                    if ($response !== null) {
                        $responses[] = $response;
                    }
                }

                if ($responses === []) {
                    return $this->withMcpHeaders(response()->json(null, 202));
                }

                return $this->withMcpHeaders(response()->json($responses));
            }

            $response = $this->handleMessage($request, $user, $payload, $client);

            if ($response === null) {
                return $this->withMcpHeaders(response()->json(null, 202));
            }

            return $this->withMcpHeaders(response()->json($response));
        } catch (McpError $error) {
            return $this->error(null, $error->rpcCode, $error->getMessage(), $error->httpStatus, $error->data);
        }
    }

    /**
     * @param  array<string, mixed>  $message
     * @return array<string, mixed>|null
     */
    private function handleMessage(Request $request, User $user, mixed $message, ?string $client): ?array
    {
        if (! is_array($message) || ($message['jsonrpc'] ?? null) !== '2.0' || ! is_string($message['method'] ?? null)) {
            return $this->errorPayload(null, -32600, 'Invalid JSON-RPC request.');
        }

        $id = $message['id'] ?? null;
        $method = $message['method'];
        $params = is_array($message['params'] ?? null) ? $message['params'] : [];

        try {
            $result = match ($method) {
                'initialize' => $this->initialize(),
                'ping' => new \stdClass,
                'tools/list' => $this->listTools($user),
                'tools/call' => $this->callTool($request, $user, $params, $client),
                default => throw new McpError(-32601, "Unsupported MCP method [{$method}]."),
            };

            if (! array_key_exists('id', $message)) {
                return null;
            }

            return $this->resultPayload($id, $result);
        } catch (McpError $error) {
            return $this->errorPayload($id, $error->rpcCode, $error->getMessage(), $error->data);
        } catch (ValidationException $exception) {
            return $this->errorPayload($id, -32602, 'Validation failed.', [
                'errors' => $exception->errors(),
            ]);
        } catch (AuthorizationException $exception) {
            return $this->errorPayload($id, -32003, $exception->getMessage() ?: 'Forbidden.');
        } catch (ModelNotFoundException) {
            return $this->errorPayload($id, -32004, 'Resource not found.');
        } catch (Throwable $exception) {
            report($exception);

            return $this->errorPayload($id, -32603, 'Internal MCP error.');
        }
    }

    /** @return array<string, mixed> */
    private function initialize(): array
    {
        return [
            'protocolVersion' => config('mcp.protocol_version'),
            'serverInfo' => [
                'name' => config('app.name', 'Laravel'),
                'version' => config('mcp.version'),
            ],
            'capabilities' => [
                'tools' => [
                    'listChanged' => false,
                ],
            ],
        ];
    }

    /** @return array<string, mixed> */
    private function listTools(User $user): array
    {
        $tools = $this->tools->all()
            ->filter(function (McpTool $tool) use ($user): bool {
                try {
                    $this->authorizer->authorize($user, $tool);

                    return true;
                } catch (McpError) {
                    return false;
                }
            })
            ->map(fn (McpTool $tool): array => [
                'name' => $tool->name(),
                'description' => $tool->description(),
                'inputSchema' => $tool->inputSchema(),
                'annotations' => [
                    'readOnlyHint' => $tool->actionType() === 'read',
                    'destructiveHint' => false,
                    'openWorldHint' => false,
                ],
            ])
            ->values()
            ->all();

        return ['tools' => $tools];
    }

    /** @param array<string, mixed> $params */
    private function callTool(Request $request, User $user, array $params, ?string $client): array
    {
        if (! is_string($params['name'] ?? null)) {
            throw new McpError(-32602, 'Tool name is required.');
        }

        $arguments = $params['arguments'] ?? [];

        if (! is_array($arguments)) {
            throw new McpError(-32602, 'Tool arguments must be an object.');
        }

        $tool = $this->tools->get($params['name']);
        $requestId = (string) Str::uuid();
        $context = new McpRequestContext($user, $request, $requestId, $client);
        $startedAt = hrtime(true);
        $toolResult = null;

        try {
            $this->authorizer->authorize($user, $tool);
            $toolResult = $tool->handle($context, $arguments);
            $this->auditLogger->record($context, $tool, 'success', $this->durationMs($startedAt), $toolResult);

            return [
                'content' => [
                    [
                        'type' => 'text',
                        'text' => json_encode($toolResult->data, JSON_THROW_ON_ERROR),
                    ],
                ],
                'structuredContent' => $toolResult->data,
                'isError' => false,
            ];
        } catch (Throwable $exception) {
            $this->auditLogger->record($context, $tool, 'failure', $this->durationMs($startedAt), $toolResult, $exception);

            throw $exception;
        }
    }

    /** @return array<string, mixed>|array<int, mixed> */
    private function decodePayload(Request $request): array
    {
        $content = $request->getContent();

        if (strlen($content) > (int) config('mcp.http.max_body_bytes')) {
            throw new McpError(-32600, 'MCP request body is too large.', httpStatus: 413);
        }

        try {
            $payload = json_decode($content, true, 512, JSON_THROW_ON_ERROR);
        } catch (Throwable) {
            throw new McpError(-32700, 'Invalid JSON payload.');
        }

        if (! is_array($payload)) {
            throw new McpError(-32600, 'JSON-RPC payload must be an object or array.');
        }

        return $payload;
    }

    /** @param array<string, mixed>|array<int, mixed> $payload */
    private function isBatch(array $payload): bool
    {
        return array_is_list($payload);
    }

    private function durationMs(int $startedAt): int
    {
        return (int) round((hrtime(true) - $startedAt) / 1_000_000);
    }

    private function clientName(Request $request): ?string
    {
        $client = $request->header('MCP-Client-Name') ?? $request->header('User-Agent');

        return is_string($client) ? str($client)->limit(120, '')->toString() : null;
    }

    private function rejectInvalidOrigin(Request $request): ?JsonResponse
    {
        $origin = $request->headers->get('Origin');

        if ($origin === null) {
            return null;
        }

        $allowedOrigins = config('mcp.http.allowed_origins', []);

        if (is_array($allowedOrigins) && in_array($origin, $allowedOrigins, true)) {
            return null;
        }

        return $this->error(null, -32003, 'Origin is not allowed.', 403);
    }

    /** @param array<string, mixed>|object $result */
    private function resultPayload(string|int|null $id, array|object $result): array
    {
        return [
            'jsonrpc' => '2.0',
            'id' => $id,
            'result' => $result,
        ];
    }

    /** @param array<string, mixed>|null $data */
    private function errorPayload(string|int|null $id, int $code, string $message, ?array $data = null): array
    {
        $error = [
            'code' => $code,
            'message' => $message,
        ];

        if ($data !== null) {
            $error['data'] = $data;
        }

        return [
            'jsonrpc' => '2.0',
            'id' => $id,
            'error' => $error,
        ];
    }

    /** @param array<string, mixed>|null $data */
    private function error(string|int|null $id, int $code, string $message, int $status = 200, ?array $data = null): JsonResponse
    {
        return $this->withMcpHeaders(
            response()->json($this->errorPayload($id, $code, $message, $data), $status),
        );
    }

    private function withMcpHeaders(JsonResponse $response): JsonResponse
    {
        return $response
            ->header('Cache-Control', 'no-store, private')
            ->header('X-Content-Type-Options', 'nosniff');
    }
}
