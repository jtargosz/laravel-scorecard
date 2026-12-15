<?php

namespace Jtargosz\Scorecard\Checks\Security;

use Jtargosz\Scorecard\Checks\Category;
use Jtargosz\Scorecard\Checks\Check;
use Jtargosz\Scorecard\Checks\CheckResult;
use Jtargosz\Scorecard\Checks\Issue;
use Jtargosz\Scorecard\Checks\Severity;
use Jtargosz\Scorecard\Engine\Context;

final class DebugModeOff extends Check
{
    public function id(): string
    {
        return 'debug-mode-off';
    }

    public function title(): string
    {
        return 'Debug mode is off';
    }

    public function category(): Category
    {
        return Category::Security;
    }

    public function severity(): Severity
    {
        return Severity::Critical;
    }

    public function productionOnly(): bool
    {
        return true;
    }

    public function why(): string
    {
        return 'With APP_DEBUG on, error pages show stack traces, SQL queries and environment variables, including passwords and keys, to anyone who triggers an error.';
    }

    public function fixSteps(): array
    {
        return [
            'Set APP_DEBUG=false in the production environment: the server .env file or the environment variables of your host. Do not edit config/app.php.',
            'If the config is cached, run `php artisan config:cache` again so the new value is used.',
        ];
    }

    public function run(Context $context): CheckResult
    {
        if ((bool) $context->config('app.debug')) {
            return CheckResult::failed(new Issue('APP_DEBUG is on.', configKey: 'app.debug'));
        }

        return CheckResult::passed();
    }
}
