<?php

namespace Jtargosz\Scorecard\Checks\Security;

use Composer\InstalledVersions;
use Jtargosz\Scorecard\Checks\Category;
use Jtargosz\Scorecard\Checks\Check;
use Jtargosz\Scorecard\Checks\CheckResult;
use Jtargosz\Scorecard\Checks\Issue;
use Jtargosz\Scorecard\Checks\Severity;
use Jtargosz\Scorecard\Dependencies\Advisory;
use Jtargosz\Scorecard\Engine\Context;
use Throwable;

/**
 * The only check whose severity depends on the result: high by default,
 * critical when an advisory is critical. A new instance runs every time,
 * so the severity set by run() belongs to this run only.
 */
final class VulnerableDependencies extends Check
{
    private Severity $severity = Severity::High;

    public function id(): string
    {
        return 'vulnerable-dependencies';
    }

    public function title(): string
    {
        return 'No installed package has a known vulnerability';
    }

    public function category(): Category
    {
        return Category::Security;
    }

    public function appliesToPackages(): bool
    {
        return true;
    }

    public function severity(): Severity
    {
        return $this->severity;
    }

    public function needsNetwork(): bool
    {
        return true;
    }

    public function why(): string
    {
        return 'These package versions have published vulnerabilities. Attackers scan for them, and the advisory often describes exactly how to exploit them.';
    }

    public function fixSteps(): array
    {
        return [
            'Run `composer update vendor/package` for each listed package, or `composer update` to update everything within your constraints.',
            'If the fix needs a new major version, raise the constraint in composer.json and follow the package upgrade guide.',
            'Run `composer audit` to see every advisory with links.',
            'In a package, widen the constraint in composer.json so that a patched release is allowed, or raise its minimum past the vulnerable versions: a package cannot update the dependencies of its users.',
        ];
    }

    public function run(Context $context): CheckResult
    {
        $result = $context->composerAudit();

        if ($result->failure !== null) {
            return CheckResult::skipped($result->failure);
        }

        $advisoriesByPackage = $result->byPackage();
        $constraints = [];

        // A package decides only about what it requires itself, and what is installed
        // after a composer update is the newest its constraint allows. If that is
        // still vulnerable, the constraint keeps its users on vulnerable versions.
        if ($context->isPackage()) {
            $constraints = $context->composer()->runtimeRequirements();
            $advisoriesByPackage = array_filter(
                $advisoriesByPackage,
                static fn (array $advisories, string $package): bool => isset($constraints[strtolower($package)]),
                ARRAY_FILTER_USE_BOTH
            );
        }

        $issues = [];

        foreach ($advisoriesByPackage as $package => $advisories) {
            $worst = $advisories[0];

            if ($worst->severity === 'critical') {
                $this->severity = Severity::Critical;
            }

            $issues[] = new Issue(
                $this->message($package, $advisories, $constraints[strtolower($package)] ?? null),
                file: $context->isPackage() ? 'composer.json' : 'composer.lock',
                snippet: $package,
            );
        }

        return $issues === [] ? CheckResult::passed() : CheckResult::failed(...$issues);
    }

    /**
     * @param  list<Advisory>  $advisories
     */
    private function message(string $package, array $advisories, ?string $constraint = null): string
    {
        $worst = $advisories[0];
        $version = $this->installedVersion($package);

        return sprintf(
            '%s%s%s has %d security %s%s: %s.',
            $package,
            $version !== null ? ' '.$version : '',
            $constraint !== null ? sprintf(', installed under your constraint "%s",', $constraint) : '',
            count($advisories),
            count($advisories) === 1 ? 'advisory' : 'advisories',
            $worst->severity !== null ? sprintf(', the most severe %s', $worst->severity) : '',
            $worst->describe()
        );
    }

    private function installedVersion(string $package): ?string
    {
        try {
            return InstalledVersions::isInstalled($package) ? InstalledVersions::getPrettyVersion($package) : null;
        } catch (Throwable) {
            return null;
        }
    }
}
