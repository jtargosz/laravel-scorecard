<?php

namespace Jtargosz\Scorecard\Checks\Security;

use Jtargosz\Scorecard\Checks\Category;
use Jtargosz\Scorecard\Checks\Check;
use Jtargosz\Scorecard\Checks\CheckResult;
use Jtargosz\Scorecard\Checks\Issue;
use Jtargosz\Scorecard\Checks\Severity;
use Jtargosz\Scorecard\Compat\Routes;
use Jtargosz\Scorecard\Compat\WebMiddleware;
use Jtargosz\Scorecard\Engine\Context;
use ReflectionClass;
use Throwable;

final class CsrfProtection extends Check
{
    /**
     * Laravel 9-12 extend VerifyCsrfToken, Laravel 11+ ships ValidateCsrfToken,
     * Laravel 13 renamed the base class to PreventRequestForgery.
     */
    private const CSRF_MIDDLEWARE = [
        'Illuminate\Foundation\Http\Middleware\VerifyCsrfToken',
        'Illuminate\Foundation\Http\Middleware\ValidateCsrfToken',
        'Illuminate\Foundation\Http\Middleware\PreventRequestForgery',
    ];

    public function id(): string
    {
        return 'csrf-protection';
    }

    public function title(): string
    {
        return 'CSRF protection is on for web routes';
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
        return "Without CSRF protection another website can make a logged-in user's browser submit forms to your app, for example to change their email address or password.";
    }

    public function fixSteps(): array
    {
        return [
            'Laravel 11+: in bootstrap/app.php, stop removing the CSRF middleware ($middleware->remove() or withoutMiddleware) so the web group runs it again.',
            'Laravel 9-10: add \App\Http\Middleware\VerifyCsrfToken::class to the web group in app/Http/Kernel.php.',
            'Exclude only the exact URLs that need it, such as payment webhooks: $except in the middleware, or $middleware->validateCsrfTokens(except: [...]) on Laravel 11+. Never exclude *.',
        ];
    }

    public function falsePositives(): array
    {
        return [
            'A CSRF middleware of your own that does not extend the Laravel one. Make it extend VerifyCsrfToken (Laravel 9-12) or PreventRequestForgery (Laravel 13), or disable the check.',
        ];
    }

    public function run(Context $context): CheckResult
    {
        if (! $context->routes()->hasSessionRoutes()) {
            return CheckResult::skipped(Routes::NO_SESSION_ROUTES);
        }

        $found = WebMiddleware::find($context, self::CSRF_MIDDLEWARE, 'CSRF');

        if ($found instanceof Issue) {
            return CheckResult::failed($found);
        }

        foreach ($found as $class) {
            if ($this->excludesEverything($class)) {
                return CheckResult::failed(new Issue(sprintf(
                    'The CSRF middleware %s excludes every URL (* in its except list).',
                    $class
                )));
            }
        }

        return CheckResult::passed();
    }

    private function excludesEverything(string $class): bool
    {
        try {
            $reflection = new ReflectionClass($class);
            $except = $reflection->getDefaultProperties()['except'] ?? [];
            $except = is_array($except) ? $except : [];

            // Laravel 11+ keeps validateCsrfTokens(except: [...]) in a static property.
            if ($reflection->hasProperty('neverVerify') && $reflection->getProperty('neverVerify')->isStatic()) {
                $never = $reflection->getProperty('neverVerify')->getValue();
                $except = array_merge($except, is_array($never) ? $never : []);
            }
        } catch (Throwable) {
            return false;
        }

        foreach ($except as $uri) {
            if (is_string($uri) && trim($uri, '/') === '*') {
                return true;
            }
        }

        return false;
    }
}
