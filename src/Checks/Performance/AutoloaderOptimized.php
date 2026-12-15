<?php

namespace Jtargosz\Scorecard\Checks\Performance;

use Jtargosz\Scorecard\Checks\Category;
use Jtargosz\Scorecard\Checks\Check;
use Jtargosz\Scorecard\Checks\CheckResult;
use Jtargosz\Scorecard\Checks\Issue;
use Jtargosz\Scorecard\Checks\Severity;
use Jtargosz\Scorecard\Engine\Context;

final class AutoloaderOptimized extends Check
{
    public function id(): string
    {
        return 'autoloader-optimized';
    }

    public function title(): string
    {
        return 'Composer autoloader is optimized';
    }

    public function category(): Category
    {
        return Category::Performance;
    }

    public function severity(): Severity
    {
        return Severity::Medium;
    }

    public function productionOnly(): bool
    {
        return true;
    }

    public function why(): string
    {
        return 'An optimized autoloader finds each class in one prepared map. Without it Composer checks the file system for every class it loads.';
    }

    public function fixSteps(): array
    {
        return [
            'Deploy with `composer install --no-dev --optimize-autoloader`, or run `composer dump-autoload --optimize` after installing.',
        ];
    }

    public function run(Context $context): CheckResult
    {
        $composer = $context->composer();
        $namespaces = $composer->rootNamespaces();

        if ($namespaces === []) {
            return CheckResult::skipped('composer.json has no PSR-4 namespaces to check.');
        }

        $classmap = $composer->classmap();

        if ($classmap === null) {
            return CheckResult::skipped('The Composer classmap was not found.');
        }

        // An optimized classmap lists the app's own classes, a plain one does not.
        foreach (array_keys($classmap) as $class) {
            foreach ($namespaces as $namespace) {
                if (str_starts_with($class, $namespace)) {
                    return CheckResult::passed();
                }
            }
        }

        return CheckResult::failed(new Issue(sprintf(
            'The Composer classmap has no classes from %s.',
            implode(', ', $namespaces)
        )));
    }
}
