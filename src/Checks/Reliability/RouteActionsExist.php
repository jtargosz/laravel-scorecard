<?php

namespace Jtargosz\Scorecard\Checks\Reliability;

use Illuminate\Routing\Route;
use Illuminate\Routing\RouteAction;
use Jtargosz\Scorecard\Checks\Category;
use Jtargosz\Scorecard\Checks\Check;
use Jtargosz\Scorecard\Checks\CheckResult;
use Jtargosz\Scorecard\Checks\Issue;
use Jtargosz\Scorecard\Checks\Severity;
use Jtargosz\Scorecard\Engine\Context;
use Throwable;

final class RouteActionsExist extends Check
{
    public function id(): string
    {
        return 'route-actions-exist';
    }

    public function title(): string
    {
        return 'Every route points to an existing controller method';
    }

    public function category(): Category
    {
        return Category::Reliability;
    }

    public function severity(): Severity
    {
        return Severity::High;
    }

    public function why(): string
    {
        return 'A route whose controller class or method does not exist fails with a 500 error for every visitor. It usually remains after a rename or a deleted controller.';
    }

    public function fixSteps(): array
    {
        return [
            'Point the route to the right controller and method, or delete the route.',
            "For Route::resource() and Route::apiResource(), register only the methods the controller has: `->only(['index', 'show', 'update'])`.",
            'Run `php artisan route:clear` if the routes are cached, then cache them again after the fix.',
        ];
    }

    public function run(Context $context): CheckResult
    {
        $issues = [];

        foreach ($context->routes()->all() as $route) {
            $issue = $this->inspect($route);

            if ($issue !== null) {
                $issues[] = $issue;
            }
        }

        return $issues === [] ? CheckResult::passed() : CheckResult::failed(...$issues);
    }

    private function inspect(Route $route): ?Issue
    {
        $action = $route->getAction();
        $uses = $action['uses'] ?? null;

        // Closures, including closures serialized in the route cache.
        if (! is_string($uses) || ! str_contains($uses, '@') || RouteAction::containsSerializedClosure($action)) {
            return null;
        }

        [$class, $method] = explode('@', $uses, 2);
        $class = ltrim($class, '\\');

        try {
            if (! class_exists($class)) {
                return new Issue(sprintf('%s points to %s, which does not exist.', $this->describe($route), $class));
            }

            if (! method_exists($class, $method) && ! method_exists($class, '__call')) {
                return new Issue(sprintf('%s points to %s::%s(), which does not exist.', $this->describe($route), $class, $method));
            }
        } catch (Throwable $e) {
            return new Issue(sprintf('%s points to %s, which cannot be loaded (%s).', $this->describe($route), $class, get_class($e)));
        }

        return null;
    }

    private function describe(Route $route): string
    {
        $methods = array_values(array_diff($route->methods(), ['HEAD']));

        return implode('|', $methods).' /'.ltrim($route->uri(), '/');
    }
}
