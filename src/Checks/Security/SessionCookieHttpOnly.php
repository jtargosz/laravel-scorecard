<?php

namespace Jtargosz\Scorecard\Checks\Security;

use Jtargosz\Scorecard\Checks\Category;
use Jtargosz\Scorecard\Checks\Check;
use Jtargosz\Scorecard\Checks\CheckResult;
use Jtargosz\Scorecard\Checks\Issue;
use Jtargosz\Scorecard\Checks\Severity;
use Jtargosz\Scorecard\Compat\Routes;
use Jtargosz\Scorecard\Engine\Context;

final class SessionCookieHttpOnly extends Check
{
    public function id(): string
    {
        return 'session-cookie-http-only';
    }

    public function title(): string
    {
        return 'Session cookie is HttpOnly';
    }

    public function category(): Category
    {
        return Category::Security;
    }

    public function severity(): Severity
    {
        return Severity::High;
    }

    public function why(): string
    {
        return 'JavaScript cannot read an HttpOnly cookie, so an XSS bug cannot steal the session cookie and log in as the user.';
    }

    public function fixSteps(): array
    {
        return [
            "Set 'http_only' => true in config/session.php. On Laravel 11+ without a published config/session.php, set SESSION_HTTP_ONLY=true or remove the variable.",
        ];
    }

    public function run(Context $context): CheckResult
    {
        if (! $context->routes()->hasSessionRoutes()) {
            return CheckResult::skipped(Routes::NO_SESSION_ROUTES);
        }

        // Laravel treats a missing value as true.
        $value = $context->config('session.http_only');

        if ($value !== null && ! (bool) $value) {
            return CheckResult::failed(new Issue('The session cookie is readable by JavaScript.', configKey: 'session.http_only'));
        }

        return CheckResult::passed();
    }
}
