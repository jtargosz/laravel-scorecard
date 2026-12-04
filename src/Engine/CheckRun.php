<?php

namespace Jtargosz\Scorecard\Engine;

use Jtargosz\Scorecard\Checks\Check;
use Jtargosz\Scorecard\Checks\CheckResult;

final class CheckRun
{
    public function __construct(
        public readonly Check $check,
        public readonly CheckResult $result,
    ) {}
}
