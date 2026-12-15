<?php

namespace Jtargosz\Scorecard\Checks\Performance;

use Jtargosz\Scorecard\Checks\Category;
use Jtargosz\Scorecard\Checks\Check;
use Jtargosz\Scorecard\Checks\CheckResult;
use Jtargosz\Scorecard\Checks\Issue;
use Jtargosz\Scorecard\Checks\Severity;
use Jtargosz\Scorecard\Engine\Context;
use PhpParser\Node\Expr\StaticCall;
use PhpParser\Node\Identifier;

final class LazyLoadingPrevention extends Check
{
    private const METHODS = ['preventlazyloading', 'shouldbestrict'];

    public function id(): string
    {
        return 'lazy-loading-prevention';
    }

    public function title(): string
    {
        return 'Lazy loading is reported during development';
    }

    public function category(): Category
    {
        return Category::Performance;
    }

    public function severity(): Severity
    {
        return Severity::Suggestion;
    }

    public function why(): string
    {
        return 'Model::preventLazyLoading() turns every lazy-loaded relation into an exception while you develop, so N+1 queries show up before they slow down production pages.';
    }

    public function fixSteps(): array
    {
        return [
            'In AppServiceProvider::boot() add `Model::preventLazyLoading(! $this->app->isProduction());`, or `Model::shouldBeStrict(! $this->app->isProduction());` for the stricter mode.',
            'Keep it off in production, where a lazy load would throw an exception for the user.',
        ];
    }

    public function run(Context $context): CheckResult
    {
        $files = $context->code()->phpFiles();

        if ($files === []) {
            return CheckResult::skipped('No PHP files were scanned.');
        }

        foreach ($files as $file) {
            foreach ($file->nodes(StaticCall::class) as $call) {
                if ($call->name instanceof Identifier && in_array($call->name->toLowerString(), self::METHODS, true)) {
                    return CheckResult::passed();
                }
            }
        }

        return CheckResult::failed(new Issue('Lazy loading is not prevented, so N+1 queries are not reported.'));
    }
}
