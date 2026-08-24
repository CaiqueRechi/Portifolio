<?php

namespace App\Mcp;

use Illuminate\Support\Collection;

class McpToolRegistry
{
    /** @var array<string, McpTool> */
    private array $tools;

    /** @param array<int, McpTool> $tools */
    public function __construct(array $tools)
    {
        $this->tools = [];

        foreach ($tools as $tool) {
            $this->tools[$tool->name()] = $tool;
        }
    }

    public function get(string $name): McpTool
    {
        return $this->tools[$name] ?? throw new McpError(-32602, "Unknown MCP tool [{$name}].");
    }

    /** @return Collection<int, McpTool> */
    public function all(): Collection
    {
        return collect(array_values($this->tools));
    }
}
