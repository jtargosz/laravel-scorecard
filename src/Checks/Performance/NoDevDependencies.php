<?php

namespace Jtargosz\Scorecard\Checks\Performance;

use Jtargosz\Scorecard\Checks\Category;
use Jtargosz\Scorecard\Checks\Check;
use Jtargosz\Scorecard\Checks\CheckResult;
use Jtargosz\Scorecard\Checks\Issue;
use Jtargosz\Scorecard\Checks\Severity;
use Jtargosz\Scorecard\Engine\Context;

final class NoDevDependencies extends Check
{
    public function id(): string
    {
        return 'no-dev-dependencies';
    }

    public function title(): string
    {
        return 'Dev dependencies are not installed';
    }

    public function category(): Category
    {
        return Category::Performance;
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
        return 'Dev packages such as test tools and debuggers make the autoloader bigger, register extra service providers and add code that was never meant to run on a server.';
    }

    public function fixSteps(): array
    {
        return [
            'Deploy with `composer install --no-dev --optimize-autoloader`.',
            'If a package is needed in production, move it from require-dev to require.',
        ];
    }

    public function run(Context $context): CheckResult
    {
        $dev = $context->composer()->devInstalled;

        if ($dev === null) {
            return CheckResult::skipped('Composer did not record whether dev dependencies are installed.');
        }

        return $dev
            ? CheckResult::failed(new Issue('Composer installed the require-dev packages.'))
            : CheckResult::passed();
    }
}
