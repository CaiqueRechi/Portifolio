# MCP integration

## Overview

This application exposes a small, explicit Model Context Protocol (MCP) surface at `/mcp`.
The integration is an adapter over the Laravel application. It does not expose raw SQL,
arbitrary Eloquent queries, shell execution, filesystem access, route execution, or generic
code execution.

V1 is read-only. Write tools are disabled by configuration and no write tools are registered.

## Architecture

```text
ChatGPT / MCP client
        |
        v
/mcp HTTP endpoint
        |
        v
MCP authentication
        |
        v
MCP scope checks
        |
        v
Laravel Gate / Policy / AccessManager
        |
        v
Application models and services
        |
        v
Database
```

MCP tools live under `app/Mcp/Tools`. The endpoint uses `App\Mcp\McpServer`,
`McpAuthenticator`, `McpAuthorizer`, `McpToolRegistry`, and `McpAuditLogger`.
Each tool is a small class implementing `App\Mcp\McpTool`.

## Configuration

```dotenv
MCP_ENABLED=false
MCP_WRITE_ENABLED=false
MCP_LOCAL_TOKEN_ENABLED=false
MCP_LOCAL_TOKEN=
MCP_LOCAL_USER_ID=
MCP_ALLOWED_ORIGINS=
MCP_RATE_LIMIT_PER_MINUTE=60
MCP_MAX_BODY_BYTES=1048576
```

Production defaults are intentionally closed. `MCP_ENABLED` must be set to `true`.
`MCP_WRITE_ENABLED` remains available for a future write-tool release, but V1 registers
no write tools.

`MCP_LOCAL_TOKEN_ENABLED` is for local and testing only. It is ignored in production.
Do not commit `MCP_LOCAL_TOKEN`.

## Authentication

The current application has Laravel Fortify session authentication and no OAuth/OIDC
provider for remote bearer tokens. V1 therefore provides only a local/testing bearer-token
bridge:

```http
Authorization: Bearer <MCP_LOCAL_TOKEN>
```

The token maps to `MCP_LOCAL_USER_ID`, and all tool execution runs as that real application
user. The user must be active and email-verified.

For production ChatGPT usage, add an OAuth/OIDC provider and replace `McpAuthenticator`
with access-token validation that resolves the authenticated human user. Do not create a
superuser service account for MCP execution.

## Authorization

Authorization has two layers:

1. MCP scopes stored in the existing access matrix:
   - `mcp.read`
   - `mcp.write`
2. Existing Laravel Gate / Policy checks inside each domain tool.

For example, `mcp.read` alone does not allow reading an arbitrary Kanban board.
`kanban.board.get` still checks `BoardPolicy::view`, including board membership.

## Audit

Every `tools/call` execution writes `mcp_tool_audits` with:

- actor user ID
- client identifier when supplied
- tool name
- resource type and ID when applicable
- action type
- success/failure
- request ID
- duration
- sanitized error code
- IP and user agent

Tool arguments are not stored.

## Rate limiting

The `/mcp` route uses Laravel's `throttle:mcp` limiter. The key is derived from a hash of
the `Authorization` header plus IP address. The default is 60 requests per minute.

## Available tools

| Tool | Type | Scope | Description |
| --- | --- | --- | --- |
| `system.health` | READ | `mcp.read` | Returns basic application and MCP health metadata. |
| `user.me` | READ | `mcp.read` | Returns safe fields for the authenticated user and MCP scopes. |
| `dashboard.summary` | READ | `mcp.read` + `dashboard.view` | Returns aggregate dashboard metrics only. |
| `kanban.boards.search` | READ | `mcp.read` + `kanban.view` | Searches boards visible to the user with bounded pagination. |
| `kanban.board.get` | READ | `mcp.read` + `BoardPolicy::view` | Returns a board summary with active columns and card summaries. |
| `kanban.cards.search` | READ | `mcp.read` + `kanban.view` + `kanban.view_card` | Searches visible cards with bounded pagination. |
| `kanban.card.get` | READ | `mcp.read` + `CardPolicy::view` | Returns a safe card summary without comments, checklists, attachments, activity history, file paths, or storage keys. |

## Example request

```bash
curl -X POST "http://localhost:8000/mcp" \
  -H "Accept: application/json, text/event-stream" \
  -H "Content-Type: application/json" \
  -H "Authorization: Bearer $MCP_LOCAL_TOKEN" \
  -d '{
    "jsonrpc": "2.0",
    "id": "health-1",
    "method": "tools/call",
    "params": {
      "name": "system.health",
      "arguments": {}
    }
  }'
```

## Local development

1. Set `MCP_ENABLED=true`.
2. Set `MCP_LOCAL_TOKEN_ENABLED=true`.
3. Set `MCP_LOCAL_TOKEN` to a strong local secret.
4. Set `MCP_LOCAL_USER_ID` to an active, verified user ID.
5. Grant that user `mcp.read` and the domain permissions required by the tools.
6. Run the Laravel app normally.

The official MCP Inspector can be used against the HTTP endpoint:

```bash
npx @modelcontextprotocol/inspector http://localhost:8000/mcp
```

## ChatGPT connection

As of 2026-08-24, ChatGPT connects to remote MCP servers from ChatGPT web through custom
apps/developer mode for supported workspace plans. OpenAI documentation says local MCP
servers are not connected directly; use Secure MCP Tunnel for private/local servers.

Current high-level setup:

1. Deploy this Laravel app behind HTTPS.
2. Configure production OAuth/OIDC authentication before enabling remote production use.
3. Enable MCP in environment configuration.
4. In ChatGPT developer mode, create a custom app and provide the MCP endpoint URL.
5. Choose the authentication mechanism.
6. Scan tools, review permissions, test, and publish according to workspace policy.

References:

- https://help.openai.com/en/articles/12584461-developer-mode-and-mcp-apps-in-chatgpt-beta
- https://php.sdk.modelcontextprotocol.io/run/http/
- https://github.com/modelcontextprotocol/modelcontextprotocol/blob/main/docs/specification/2026-07-28/basic/transports/streamable-http.mdx

## Security notes

- MCP is disabled by default.
- Production cannot use the local token bridge.
- All tools require `mcp.read`.
- Domain data still goes through Gate/Policy checks.
- Responses are explicit arrays, not full Eloquent serialization.
- Sensitive fields such as passwords, tokens, OAuth credentials, private keys, session IDs,
  cookies, storage paths, and integration credentials are not returned.
- Collection tools are bounded by `limit` and `cursor`.
- There is no raw database, arbitrary HTTP, filesystem, shell, code execution, or unrestricted CRUD tool.

## V2 candidates

- Replace local bearer-token bridge with OAuth/OIDC validation.
- Add persistent idempotency support for future write tools.
- Consider tightly scoped write tools only where existing services already provide safe workflows.
- Add SDK-backed transport after `mcp/sdk` can be installed in this repository's Composer environment.
