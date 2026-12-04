<?php

namespace Jtargosz\Scorecard\Engine;

use Jtargosz\Scorecard\Checks\Check;
use Jtargosz\Scorecard\Checks\CheckResult;
use Throwable;

final class Runner
{
    public const PRODUCTION_ONLY = 'Runs only with the production profile.';

    /**
     * @param  list<Check>  $checks
     * @param  list<string>  $disabled  check ids
     * @return list<CheckRun>
     */
    public function run(array $checks, Context $context, array $disabled = []): array
    {
        $runs = [];

        foreach ($checks as $check) {
            $runs[] = new CheckRun($check, $this->runOne($check, $context, $disabled));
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

        if ($check->productionOnly() && ! $context->isProduction()) {
            return CheckResult::skipped(self::PRODUCTION_ONLY);
        }

        // One broken check must not stop the others.
        try {
            return $check->run($context);
        } catch (Throwable $e) {
            return CheckResult::error(get_class($e).': '.$e->getMessage());
        }
    }
}
