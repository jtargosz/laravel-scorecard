<?php

namespace Jtargosz\Scorecard\Checks\Security;

use DateTimeImmutable;
use Jtargosz\Scorecard\Dependencies\SupportPolicy;
use Jtargosz\Scorecard\Engine\Context;

final class FrameworkEol extends VersionSupport
{
    public function id(): string
    {
        return 'framework-eol';
    }

    public function title(): string
    {
        return 'Laravel still gets security fixes';
    }

    public function why(): string
    {
        return 'After the end of security fixes, vulnerabilities found in this Laravel version stay open. Security advisories then list them with no patched release.';
    }

    public function fixSteps(): array
    {
        return [
            'Upgrade one major version at a time with the official guide of the next version, for example https://laravel.com/docs/12.x/upgrade from Laravel 11 to 12. The issue links to the guide for your version.',
            'Run your tests and `php artisan scorecard` after each step.',
        ];
    }

    protected function label(Context $context): string
    {
        return 'Laravel '.$this->major($context);
    }

    protected function nextStep(Context $context): string
    {
        $next = $this->major($context) + 1;

        return sprintf('https://laravel.com/docs/%d.x/upgrade explains the upgrade to Laravel %d.', $next, $next);
    }

    protected function securityUntil(Context $context, SupportPolicy $policy): ?DateTimeImmutable
    {
        return $policy->laravelSecurityUntil($this->major($context));
    }

    private function major(Context $context): int
    {
        return (int) explode('.', $context->app->version())[0];
    }
}
