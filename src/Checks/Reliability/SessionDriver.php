<?php

namespace Jtargosz\Scorecard\Checks\Reliability;

use Jtargosz\Scorecard\Checks\Category;
use Jtargosz\Scorecard\Checks\Check;
use Jtargosz\Scorecard\Checks\CheckResult;
use Jtargosz\Scorecard\Checks\Issue;
use Jtargosz\Scorecard\Checks\Severity;
use Jtargosz\Scorecard\Compat\Routes;
use Jtargosz\Scorecard\Engine\Context;

final class SessionDriver extends Check
{
    public function id(): string
    {
        return 'session-driver';
    }

    public function title(): string
    {
        return 'Sessions are stored between requests';
    }

    public function category(): Category
    {
        return Category::Reliability;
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
        return 'The array session driver forgets the session at the end of each request. Users are logged out right after logging in and every form fails with a 419 error.';
    }

    public function fixSteps(): array
    {
        return [
            'Set SESSION_DRIVER to file, database, redis or cookie in the production environment.',
        ];
    }

    public function run(Context $context): CheckResult
    {
        if (! $context->routes()->hasSessionRoutes()) {
            return CheckResult::skipped(Routes::NO_SESSION_ROUTES);
        }

        if ($context->config('session.driver') === 'array') {
            return CheckResult::failed(new Issue('The session driver is array.', configKey: 'session.driver'));
        }

        return CheckResult::passed();
    }
}
