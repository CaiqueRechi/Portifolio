<?php

namespace App\Mcp\Tools;

use App\Enums\PaymentStatus;
use App\Mcp\McpRequestContext;
use App\Mcp\McpTool;
use App\Mcp\McpToolResult;
use App\Models\IntegrationConnection;
use App\Models\Lead;
use App\Models\Order;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Schema;

class DashboardSummaryTool implements McpTool
{
    public function name(): string
    {
        return 'dashboard.summary';
    }

    public function description(): string
    {
        return 'Returns aggregate dashboard metrics that the authenticated user is authorized to view. This tool does not return customer records, payment details, or integration secrets.';
    }

    public function actionType(): string
    {
        return 'read';
    }

    public function requiredScopes(): array
    {
        return ['mcp.read'];
    }

    public function inputSchema(): array
    {
        return [
            'type' => 'object',
            'properties' => new \stdClass,
            'additionalProperties' => false,
        ];
    }

    public function handle(McpRequestContext $context, array $input): McpToolResult
    {
        Gate::forUser($context->user)->authorize('dashboard.view');

        $hasOrders = Schema::hasTable('orders');
        $hasLeads = Schema::hasTable('leads');
        $hasIntegrations = Schema::hasTable('integration_connections');
        $orders = $hasOrders ? Order::query() : null;
        $approvedOrders = $orders
            ? (clone $orders)->where('payment_status', PaymentStatus::Approved->value)
            : null;
        $orderCount = $orders ? (clone $orders)->count() : 0;
        $approvedOrderCount = $approvedOrders ? (clone $approvedOrders)->count() : 0;

        return new McpToolResult([
            'revenueCents' => $approvedOrders ? (int) (clone $approvedOrders)->sum('total_cents') : 0,
            'orderCount' => $orderCount,
            'leadCount' => $hasLeads ? Lead::query()->count() : 0,
            'approvalRate' => $orderCount > 0
                ? round(($approvedOrderCount / $orderCount) * 100, 1)
                : 0.0,
            'connectedIntegrations' => $hasIntegrations
                ? IntegrationConnection::query()->where('status', 'connected')->count()
                : null,
            'timestamp' => now()->toIso8601String(),
        ], 'dashboard', 'summary');
    }
}
