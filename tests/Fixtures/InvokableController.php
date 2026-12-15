<?php

namespace Jtargosz\Scorecard\Tests\Fixtures;

class InvokableController
{
    public function __invoke(): string
    {
        return 'ok';
    }
}
