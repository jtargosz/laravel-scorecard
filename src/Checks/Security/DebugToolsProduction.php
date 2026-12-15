<?php

namespace Jtargosz\Scorecard\Checks\Security;

use Illuminate\Foundation\Application as FoundationApplication;
use Jtargosz\Scorecard\Checks\Category;
use Jtargosz\Scorecard\Checks\Check;
use Jtargosz\Scorecard\Checks\CheckResult;
use Jtargosz\Scorecard\Checks\Issue;
use Jtargosz\Scorecard\Checks\Severity;
use Jtargosz\Scorecard\Engine\Context;

final class DebugToolsProduction extends Check
{
    private const TELESCOPE = 'Laravel\Telescope\TelescopeServiceProvider';

    /** barryvdh/laravel-debugbar and its successor fruitcake/laravel-debugbar. */
    private const DEBUGBAR = [
        'Barryvdh\Debugbar\ServiceProvider',
        'Fruitcake\LaravelDebugbar\ServiceProvider',
    ];

    public function id(): string
    {
        return 'debug-tools-production';
    }

    public function title(): string
    {
        return 'Debug tools are off in production';
    }

    public function category(): Category
    {
        return Category::Security;
    }

    public function severity(): Severity
    {
        return Severity::High;
    }

    public function productionOnly(): bool
    {
        return true;
    }

    public function why(): string
    {
        return 'Telescope and Debugbar record requests, queries, sessions and exceptions. In production they store data that should not be kept and slow down every request, and an enabled Debugbar shows that data to every visitor.';
    }

    public function fixSteps(): array
    {
        return [
            'Install debug tools as dev dependencies (`composer require --dev`) and deploy with `composer install --no-dev`.',
            'Or turn them off in production with TELESCOPE_ENABLED=false and DEBUGBAR_ENABLED=false.',
        ];
    }

    public function run(Context $context): CheckResult
    {
        $issues = [];

        if ($this->loaded($context, self::TELESCOPE) && (bool) $context->config('telescope.enabled', true)) {
            $issues[] = new Issue('Laravel Telescope is enabled.', configKey: 'telescope.enabled');
        }

        foreach (self::DEBUGBAR as $provider) {
            if ($this->loaded($context, $provider) && $this->debugbarEnabled($context)) {
                $issues[] = new Issue('Laravel Debugbar is enabled.', configKey: 'debugbar.enabled');
                break;
            }
        }

        return $issues === [] ? CheckResult::passed() : CheckResult::failed(...$issues);
    }

    private function loaded(Context $context, string $provider): bool
    {
        $app = $context->app;

        // getProviders() is on the contract only in newer Laravel versions.
        return $app instanceof FoundationApplication && $app->getProviders($provider) !== [];
    }

    /**
     * Debugbar follows APP_DEBUG unless DEBUGBAR_ENABLED is set.
     */
    private function debugbarEnabled(Context $context): bool
    {
        $enabled = $context->config('debugbar.enabled');

        return $enabled === null ? (bool) $context->config('app.debug') : (bool) $enabled;
    }
}
