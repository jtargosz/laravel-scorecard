<?php

namespace Jtargosz\Scorecard\Checks\Security;

use Illuminate\Cookie\Middleware\EncryptCookies;
use Jtargosz\Scorecard\Checks\Category;
use Jtargosz\Scorecard\Checks\Check;
use Jtargosz\Scorecard\Checks\CheckResult;
use Jtargosz\Scorecard\Checks\Issue;
use Jtargosz\Scorecard\Checks\Severity;
use Jtargosz\Scorecard\Compat\Routes;
use Jtargosz\Scorecard\Compat\WebMiddleware;
use Jtargosz\Scorecard\Engine\Context;

final class CookieEncryption extends Check
{
    public function id(): string
    {
        return 'cookie-encryption';
    }

    public function title(): string
    {
        return 'Cookies are encrypted';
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
        return 'EncryptCookies encrypts and signs the cookies your app sets. Without it users can read and change cookie values that your app trusts.';
    }

    public function fixSteps(): array
    {
        return [
            'Laravel 11+: in bootstrap/app.php, stop removing EncryptCookies from the web group. To leave single cookies unencrypted use $middleware->encryptCookies(except: [...]).',
            'Laravel 9-10: add \App\Http\Middleware\EncryptCookies::class as the first middleware of the web group in app/Http/Kernel.php.',
        ];
    }

    public function run(Context $context): CheckResult
    {
        if (! $context->routes()->hasSessionRoutes()) {
            return CheckResult::skipped(Routes::NO_SESSION_ROUTES);
        }

        $found = WebMiddleware::find($context, [EncryptCookies::class], 'EncryptCookies');

        return $found instanceof Issue ? CheckResult::failed($found) : CheckResult::passed();
    }
}
