<?php

namespace Jtargosz\Scorecard\Checks\Reliability;

use Illuminate\Foundation\Application as FoundationApplication;
use Jtargosz\Scorecard\Checks\Category;
use Jtargosz\Scorecard\Checks\Check;
use Jtargosz\Scorecard\Checks\CheckResult;
use Jtargosz\Scorecard\Checks\Severity;
use Jtargosz\Scorecard\Code\CodeIssue;
use Jtargosz\Scorecard\Engine\Context;
use PhpParser\Node;
use PhpParser\Node\Expr\FuncCall;
use PhpParser\Node\Expr\StaticCall;
use PhpParser\Node\Identifier;
use PhpParser\Node\Name;

final class EnvCallOutsideConfig extends Check
{
    public function id(): string
    {
        return 'env-call-outside-config';
    }

    public function title(): string
    {
        return 'env() is called only in config files';
    }

    public function category(): Category
    {
        return Category::Reliability;
    }

    public function appliesToPackages(): bool
    {
        return true;
    }

    public function severity(): Severity
    {
        return Severity::High;
    }

    public function why(): string
    {
        return 'Once the config is cached (`php artisan config:cache`, part of every production deploy), Laravel stops loading .env and env() returns null outside config files. Code that works locally then breaks in production.';
    }

    public function fixSteps(): array
    {
        return [
            "Add the value to a config file, for example `'key' => env('SERVICE_KEY')` in config/services.php.",
            "Read it with config(), for example `config('services.key')`, where env() was called.",
        ];
    }

    public function run(Context $context): CheckResult
    {
        $issues = [];

        // Some apps keep their config elsewhere, for example BookStack in app/Config.
        $root = $context->code()->root().'/';
        $configPath = str_replace('\\', '/', $context->app instanceof FoundationApplication ? $context->app->configPath() : $context->app->basePath('config'));
        $configDirectories = ['config/'];

        if (stripos($configPath, $root) === 0) {
            $configDirectories[] = rtrim(substr($configPath, strlen($root)), '/').'/';
        }

        foreach ($context->code()->phpFiles() as $file) {
            foreach ($configDirectories as $directory) {
                if (str_starts_with($file->path, $directory) || ($context->isPackage() && str_contains($file->path, '/'.$directory))) {
                    continue 2;
                }
            }

            foreach ($file->nodes(FuncCall::class, StaticCall::class) as $call) {
                if ($this->isEnvCall($call)) {
                    $issues[] = CodeIssue::atNode($file, $call, 'env() is called outside config/, so it returns null once the config is cached.');
                }
            }
        }

        return $issues === [] ? CheckResult::passed() : CheckResult::failed(...$issues);
    }

    /**
     * @internal
     */
    public function isEnvCall(Node $node): bool
    {
        if ($node instanceof FuncCall) {
            return CodeIssue::functionName($node) === 'env';
        }

        return $node instanceof StaticCall
            && $node->class instanceof Name
            && $node->class->toString() === 'Illuminate\Support\Env'
            && $node->name instanceof Identifier
            && $node->name->toLowerString() === 'get';
    }
}
