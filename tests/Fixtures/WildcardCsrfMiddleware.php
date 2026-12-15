<?php

namespace Jtargosz\Scorecard\Tests\Fixtures;

use Illuminate\Foundation\Http\Middleware\VerifyCsrfToken;

/**
 * A CSRF middleware that skips every URL, as in "fixing" a 419 error the wrong way.
 */
class WildcardCsrfMiddleware extends VerifyCsrfToken
{
    /** @var array<int, string> */
    protected $except = ['*'];
}
