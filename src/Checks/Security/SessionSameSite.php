<?php

namespace Jtargosz\Scorecard\Checks\Security;

use Jtargosz\Scorecard\Checks\Category;
use Jtargosz\Scorecard\Checks\Check;
use Jtargosz\Scorecard\Checks\CheckResult;
use Jtargosz\Scorecard\Checks\Issue;
use Jtargosz\Scorecard\Checks\Severity;
use Jtargosz\Scorecard\Compat\Routes;
use Jtargosz\Scorecard\Engine\Context;

final class SessionSameSite extends Check
{
    public function id(): string
    {
        return 'session-same-site';
    }

    public function title(): string
    {
        return 'Session cookie has a SameSite policy';
    }

    public function category(): Category
    {
        return Category::Security;
    }

    public function severity(): Severity
    {
        return Severity::Low;
    }

    public function why(): string
    {
        return 'With SameSite=Lax browsers do not send the session cookie with most requests from other websites, a second layer of protection against CSRF. Without a value browsers apply different defaults.';
    }

    public function fixSteps(): array
    {
        return [
            "Set 'same_site' => 'lax' in config/session.php, or SESSION_SAME_SITE=lax. Use strict only if no link from another site needs a logged-in user, and none only together with SESSION_SECURE_COOKIE=true.",
        ];
    }

    public function run(Context $context): CheckResult
    {
        if (! $context->routes()->hasSessionRoutes()) {
            return CheckResult::skipped(Routes::NO_SESSION_ROUTES);
        }

        $value = $context->config('session.same_site');
        $policy = is_string($value) ? strtolower(trim($value)) : '';

        if ($policy === 'lax' || $policy === 'strict') {
            return CheckResult::passed();
        }

        if ($policy === 'none') {
            return (bool) $context->config('session.secure')
                ? CheckResult::passed()
                : CheckResult::failed(new Issue('SameSite=None needs the Secure flag, browsers reject the cookie without it.', configKey: 'session.same_site'));
        }

        $message = $policy === ''
            ? 'The session cookie has no SameSite policy.'
            : sprintf('"%s" is not a SameSite policy. Use lax, strict or none.', $policy);

        return CheckResult::failed(new Issue($message, configKey: 'session.same_site'));
    }
}
