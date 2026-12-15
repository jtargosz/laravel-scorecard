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
        ];
    }

    public function run(Context $context): CheckResult
    {
        $result = $context->composerAudit();

        if ($result->failure !== null) {
            return CheckResult::skipped($result->failure);
        }

        $issues = [];

        foreach ($result->byPackage() as $package => $advisories) {
            $worst = $advisories[0];

            if ($worst->severity === 'critical') {
                $this->severity = Severity::Critical;
            }

            $issues[] = new Issue(
                $this->message($package, $advisories),
                file: 'composer.lock',
                snippet: $package,
            );
        }

        return $issues === [] ? CheckResult::passed() : CheckResult::failed(...$issues);
    }

    /**
     * @param  list<Advisory>  $advisories
     */
    private function message(string $package, array $advisories): string
    {
        $worst = $advisories[0];
        $version = $this->installedVersion($package);

        return sprintf(
            '%s%s has %d security %s%s: %s.',
            $package,
            $version !== null ? ' '.$version : '',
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
