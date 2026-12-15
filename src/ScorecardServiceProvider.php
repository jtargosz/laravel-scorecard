<?php

namespace Jtargosz\Scorecard;

use Illuminate\Support\ServiceProvider;
use Jtargosz\Scorecard\Console\BaselineCommand;
use Jtargosz\Scorecard\Console\ScorecardCommand;
use Jtargosz\Scorecard\Mcp\ScorecardServer;
use Laravel\Mcp\Facades\Mcp;
use Throwable;

class ScorecardServiceProvider extends ServiceProvider
{
    /**
     * Same as ScorecardServer::HANDLE. Reading that constant would load the
     * server class, which extends a laravel/mcp class, on every artisan
     * command; if a future laravel/mcp were incompatible with it, PHP would
     * stop with a fatal error that no try/catch can handle.
     */
    public const MCP_HANDLE = 'laravel-scorecard';

    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__.'/../config/scorecard.php', 'scorecard');
    }

    public function boot(): void
    {
        if (! $this->app->runningInConsole()) {
            return;
        }

        $this->publishes([
            __DIR__.'/../config/scorecard.php' => $this->app->configPath('scorecard.php'),
        ], 'scorecard-config');

        $this->commands([
            ScorecardCommand::class,
            BaselineCommand::class,
        ]);

        $this->registerMcpServer();
    }

    /**
     * laravel/mcp needs Laravel 12.41+, so the server exists only where it is
     * installed. A problem here must never break the app's console.
     */
    private function registerMcpServer(): void
    {
        if (! class_exists('Laravel\Mcp\Server') || ! class_exists('Laravel\Mcp\Facades\Mcp')) {
            return;
        }

        try {
            // ::class does not load the class; laravel/mcp loads it on mcp:start.
            Mcp::local(self::MCP_HANDLE, ScorecardServer::class);
        } catch (Throwable) {
            // laravel/mcp is present but not usable, for example its provider is not registered.
        }
    }
}
