<?php

namespace Jtargosz\Scorecard\Checks\Reliability;

use Jtargosz\Scorecard\Checks\Category;
use Jtargosz\Scorecard\Checks\Check;
use Jtargosz\Scorecard\Checks\CheckResult;
use Jtargosz\Scorecard\Checks\Issue;
use Jtargosz\Scorecard\Checks\Severity;
use Jtargosz\Scorecard\Engine\Context;

final class AbandonedDependencies extends Check
{
    public function id(): string
    {
        return 'abandoned-dependencies';
    }

    public function title(): string
    {
        return 'No required package is abandoned';
    }

    public function category(): Category
    {
        return Category::Reliability;
    }

    public function appliesToPackages(): bool
    {
        return true;
    }

    public function severity(): Severity
    {
        return Severity::Low;
    }

    public function needsNetwork(): bool
    {
        return true;
    }

    public function why(): string
    {
        return 'An abandoned package gets no more fixes or support for new Laravel and PHP versions, so it ends up blocking upgrades and leaving bugs and vulnerabilities open.';
    }

    public function fixSteps(): array
    {
        return [
            'Replace each package with the suggested replacement, or with a maintained alternative, and remove it with `composer remove vendor/package`.',
        ];
    }

    public function run(Context $context): CheckResult
    {
        $result = $context->composerAudit();

        if ($result->failure !== null) {
            return CheckResult::skipped($result->failure);
        }

        // Only packages the app requires itself: a dependency of a dependency
        // is up to that package's maintainers.
        $required = $context->composer()->rootRequirements();
        $issues = [];

        foreach ($result->abandoned as $package => $replacement) {
            if ($required !== [] && ! in_array(strtolower($package), $required, true)) {
                continue;
            }

            $issues[] = new Issue(
                $replacement !== null
                    ? sprintf('%s is abandoned, use %s instead.', $package, $replacement)
                    : sprintf('%s is abandoned and has no suggested replacement.', $package),
                file: 'composer.json',
                snippet: $package,
            );
        }

        return $issues === [] ? CheckResult::passed() : CheckResult::failed(...$issues);
    }
}
