<?php

namespace Jtargosz\Scorecard\Engine;

use Jtargosz\Scorecard\Checks\Check;
use Jtargosz\Scorecard\Checks\CheckResult;
use Jtargosz\Scorecard\Checks\Status;
use Jtargosz\Scorecard\Checks\SuppressedIssue;
use Throwable;

final class Runner
{
    public const PRODUCTION_ONLY = 'Runs only with the production profile.';

    public const NOT_FOR_PACKAGES = 'Needs a running app, so it is not run for a package.';

    public const OFFLINE = 'Needs the network, skipped with --offline.';

    public const CI_NO_DATABASE = 'Needs a database, skipped with --ci.';

    /**
     * @param  list<Check>  $checks
     * @param  list<string>  $disabled  check ids
     * @return list<CheckRun>
     */
    public function run(array $checks, Context $context, array $disabled = []): array
    {
        $runs = [];

        foreach ($checks as $check) {
            $result = $this->runOne($check, $context, $disabled);

            if ($result->status === Status::Failed) {
                $result = $this->applySuppressions($check, $result, $context);
            }

            $runs[] = new CheckRun($check, $result);
        }

        return $runs;
    }

    /**
     * @param  list<string>  $disabled
     */
    private function runOne(Check $check, Context $context, array $disabled): CheckResult
    {
        if (in_array($check->id(), $disabled, true)) {
            return CheckResult::disabled();
        }

        if ($context->isPackage() && ! $check->appliesToPackages()) {
            return CheckResult::skipped(self::NOT_FOR_PACKAGES);
        }

        if ($check->productionOnly() && ! $context->isProduction()) {
            return CheckResult::skipped(self::PRODUCTION_ONLY);
        }

        if ($check->needsNetwork() && $context->isOffline()) {
            return CheckResult::skipped(self::OFFLINE);
        }

        if ($check->needsDatabase() && $context->isCi()) {
            return CheckResult::skipped(self::CI_NO_DATABASE);
        }

        if ($check->needsDatabase() && ($problem = $context->databaseProblem()) !== null) {
            return CheckResult::skipped($problem);
        }

        // One broken check must not stop the others.
        try {
            return $check->run($context);
        } catch (Throwable $e) {
            return CheckResult::error(get_class($e).': '.$e->getMessage());
        }
    }

    /**
     * Moves issues silenced by an ignore rule in config/scorecard.php or by
     * a scorecard-ignore comment out of the score, in that order.
     */
    private function applySuppressions(Check $check, CheckResult $result, Context $context): CheckResult
    {
        $kept = [];
        $suppressed = [];

        foreach ($result->issues as $issue) {
            $rule = $issue->file !== null ? $context->ignoreRuleFor($check->id(), $issue->file) : null;

            if ($rule !== null) {
                $suppressed[] = new SuppressedIssue($issue, $rule->reason, 'config');

                continue;
            }

            $reason = $issue->file !== null && $issue->line !== null
                ? $context->suppressions()->reasonFor($check->id(), $issue->file, $issue->line)
                : null;

            if ($reason === null) {
                $kept[] = $issue;
            } else {
                $suppressed[] = new SuppressedIssue($issue, $reason);
            }
        }

        return $result->withSuppressed($kept, $suppressed);
    }
}
