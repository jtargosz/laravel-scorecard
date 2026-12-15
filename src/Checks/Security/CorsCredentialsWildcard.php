<?php

namespace Jtargosz\Scorecard\Checks\Security;

use Jtargosz\Scorecard\Checks\Category;
use Jtargosz\Scorecard\Checks\Check;
use Jtargosz\Scorecard\Checks\CheckResult;
use Jtargosz\Scorecard\Checks\Issue;
use Jtargosz\Scorecard\Checks\Severity;
use Jtargosz\Scorecard\Engine\Context;

final class CorsCredentialsWildcard extends Check
{
    /** An origin no real allow-list contains. */
    private const PROBE_ORIGIN = 'https://scorecard-probe.invalid';

    public function id(): string
    {
        return 'cors-credentials-wildcard';
    }

    public function title(): string
    {
        return 'CORS does not allow credentials from any origin';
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
        return "With supports_credentials on and a wildcard origin, Laravel sends back any Origin header as allowed. Any website can then send requests with your users' cookies and read the responses.";
    }

    public function fixSteps(): array
    {
        return [
            "List the exact frontend origins in allowed_origins in config/cors.php, for example [env('FRONTEND_URL')]. On Laravel 11+ publish the file first with `php artisan config:publish cors`.",
            'Or set supports_credentials to false if no frontend on another origin needs cookies.',
        ];
    }

    public function run(Context $context): CheckResult
    {
        $cors = $context->config('cors');

        if (! is_array($cors)) {
            return CheckResult::skipped('There is no CORS config.');
        }

        if (! (bool) ($cors['supports_credentials'] ?? false)) {
            return CheckResult::passed();
        }

        $issues = [];

        if (in_array('*', (array) ($cors['allowed_origins'] ?? []), true)) {
            $issues[] = new Issue("allowed_origins contains '*' while supports_credentials is true.", configKey: 'cors.allowed_origins');
        }

        foreach ((array) ($cors['allowed_origins_patterns'] ?? []) as $pattern) {
            if (is_string($pattern) && @preg_match($pattern, self::PROBE_ORIGIN) === 1) {
                $issues[] = new Issue(
                    sprintf('The pattern %s in allowed_origins_patterns matches any origin while supports_credentials is true.', $pattern),
                    configKey: 'cors.allowed_origins_patterns'
                );
            }
        }

        return $issues === [] ? CheckResult::passed() : CheckResult::failed(...$issues);
    }
}
