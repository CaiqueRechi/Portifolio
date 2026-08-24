<?php

namespace App\Providers;

use App\Http\Responses\LoginResponse;
use App\Mcp\McpToolRegistry;
use App\Mcp\Tools\CurrentUserTool;
use App\Mcp\Tools\DashboardSummaryTool;
use App\Mcp\Tools\KanbanBoardGetTool;
use App\Mcp\Tools\KanbanBoardsSearchTool;
use App\Mcp\Tools\KanbanCardGetTool;
use App\Mcp\Tools\KanbanCardsSearchTool;
use App\Mcp\Tools\SystemHealthTool;
use App\Models\User;
use App\Services\Access\AccessManager;
use App\Services\Payments\MercadoPagoPaymentGateway;
use App\Services\Payments\PaymentGatewayInterface;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Events\Login;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;
use Laravel\Fortify\Contracts\LoginResponse as LoginResponseContract;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->bind(PaymentGatewayInterface::class, MercadoPagoPaymentGateway::class);
        $this->app->scoped(AccessManager::class);
        $this->app->singleton(LoginResponseContract::class, LoginResponse::class);
        $this->app->singleton(McpToolRegistry::class, fn ($app): McpToolRegistry => new McpToolRegistry([
            $app->make(SystemHealthTool::class),
            $app->make(CurrentUserTool::class),
            $app->make(DashboardSummaryTool::class),
            $app->make(KanbanBoardsSearchTool::class),
            $app->make(KanbanBoardGetTool::class),
            $app->make(KanbanCardsSearchTool::class),
            $app->make(KanbanCardGetTool::class),
        ]));
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        $this->configureAccessGates();
        $this->configureRateLimiting();

        Event::listen(Login::class, function (Login $event): void {
            if ($event->user instanceof User) {
                $event->user->forceFill(['last_login_at' => now()])->save();
            }
        });

        $this->configureDefaults();
    }

    private function configureRateLimiting(): void
    {
        RateLimiter::for('mcp', function (Request $request): array {
            $authorization = (string) $request->header('Authorization', '');
            $fingerprint = $authorization !== ''
                ? hash('sha256', $authorization)
                : 'anonymous';

            return [
                Limit::perMinute((int) config('mcp.rate_limits.requests_per_minute', 60))
                    ->by('mcp:'.$fingerprint.'|'.$request->ip()),
            ];
        });

        RateLimiter::for('device-configuration', function (Request $request): array {
            $deviceId = strtolower((string) $request->route('deviceId'));

            return [
                Limit::perMinute(30)->by('device-ip:'.$request->ip()),
                Limit::perMinute(10)->by('device-id:'.hash('sha256', $deviceId)),
            ];
        });
    }

    private function configureAccessGates(): void
    {
        foreach (config('access.modules', []) as $moduleKey => $module) {
            foreach (array_keys($module['permissions']) as $permissionKey) {
                $permission = "{$moduleKey}.{$permissionKey}";

                Gate::define(
                    $permission,
                    fn (User $user): bool => app(AccessManager::class)->allows($user, $permission),
                );
            }
        }
    }

    /**
     * Configure default behaviors for production-ready applications.
     */
    protected function configureDefaults(): void
    {
        Date::use(CarbonImmutable::class);

        DB::prohibitDestructiveCommands(
            app()->isProduction(),
        );

        Password::defaults(fn (): ?Password => app()->isProduction()
            ? Password::min(12)
                ->mixedCase()
                ->letters()
                ->numbers()
                ->symbols()
                ->uncompromised()
            : null,
        );
    }
}
