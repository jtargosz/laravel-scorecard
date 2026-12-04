<?php

namespace Jtargosz\Scorecard\Checks;

enum Status: string
{
    case Passed = 'passed';
    case Failed = 'failed';
    case Skipped = 'skipped';
    case Error = 'error';
    case Disabled = 'disabled';
}
