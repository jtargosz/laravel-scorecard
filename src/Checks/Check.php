<?php

namespace Jtargosz\Scorecard\Checks;

use Jtargosz\Scorecard\Engine\Context;

/**
 * One rule with an id, a category and a severity. The metadata below is the
 * single source for the console output, JSON, the agent fix plan, SARIF and
 * the docs, so keep it accurate and self-contained.
 */
abstract class Check
{
    /** Stable kebab-case id, used in config, baselines and --only. */
    abstract public function id(): string;

    /** What a passing app looks like, e.g. "Application key is set". */
    abstract public function title(): string;

    abstract public function category(): Category;

    abstract public function severity(): Severity;

    /** Why this matters, in one or two sentences. */
    abstract public function why(): string;

    /**
     * Ordered steps that fix the problem.
     *
     * @return list<string>
     */
    abstract public function fixSteps(): array;

    abstract public function run(Context $context): CheckResult;

    /** Checks that only make sense on a live server run only with the production profile. */
    public function productionOnly(): bool
    {
        return false;
    }

    /**
     * Whether the check also judges the code of a package. Checks of the
     * configuration of a running app, such as the app key or the caches, do
     * not, and are skipped with the package profile.
     */
    public function appliesToPackages(): bool
    {
        return false;
    }

    /**
     * How often a reported issue is a real problem: very-high, high, medium
     * or low. Code Scanning sorts results by it. Code checks that cannot see
     * where a value comes from report medium.
     */
    public function precision(): string
    {
        return 'very-high';
    }

    /**
     * Safe code or settings the check still reports, for the docs.
     *
     * @return list<string>
     */
    public function falsePositives(): array
    {
        return [];
    }

    /** Checks that query the database are skipped with --ci. */
    public function needsDatabase(): bool
    {
        return false;
    }

    /** Checks that call external services are skipped with --offline. */
    public function needsNetwork(): bool
    {
        return false;
    }

    /** Command that confirms the fix. */
    public function verify(): string
    {
        return 'php artisan scorecard --only='.$this->id().($this->productionOnly() ? ' --production' : '');
    }
}
