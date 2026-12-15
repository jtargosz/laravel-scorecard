<?php

namespace Jtargosz\Scorecard\Checks\Security;

use Jtargosz\Scorecard\Checks\Category;
use Jtargosz\Scorecard\Checks\Check;
use Jtargosz\Scorecard\Checks\CheckResult;
use Jtargosz\Scorecard\Checks\Issue;
use Jtargosz\Scorecard\Checks\Severity;
use Jtargosz\Scorecard\Compat\Routes;
use Jtargosz\Scorecard\Engine\Context;

final class SessionCookieSecure extends Check
{
    public function id(): string
    {
        return 'session-cookie-secure';
    }

    public function title(): string
    {
        return 'Session cookie is sent over HTTPS only';
    }

    public function category(): Category
    {
        return Category::Security;
    }

    public function severity(): Severity
    {
        return Severity::Medium;
    }

    public function productionOnly(): bool
    {
        return true;
    }

    public function why(): string
    {
        return 'Without the Secure flag the browser also sends the session cookie over plain HTTP, where anyone on the same network can read it and take over the session.';
    }

    public function fixSteps(): array
    {
        return [
            'Set SESSION_SECURE_COOKIE=true in the production environment.',
            'Serve the whole site over HTTPS and redirect HTTP to HTTPS.',
        ];
    }

    public function run(Context $context): CheckResult
    {
        if (! $context->routes()->hasSessionRoutes()) {
            return CheckResult::skipped(Routes::NO_SESSION_ROUTES);
        }

        if (! str_starts_with(strtolower((string) $context->config('app.url')), 'https://')) {
            return CheckResult::skipped('APP_URL does not use https, so a secure-only cookie would break logins.');
        }

        if (! (bool) $context->config('session.secure')) {
            return CheckResult::failed(new Issue('The session cookie is also sent over plain HTTP.', configKey: 'session.secure'));
        }

        return CheckResult::passed();
    }
}
