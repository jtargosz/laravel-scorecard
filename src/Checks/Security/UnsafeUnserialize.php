<?php

namespace Jtargosz\Scorecard\Checks\Security;

use Jtargosz\Scorecard\Checks\Category;
use Jtargosz\Scorecard\Checks\Check;
use Jtargosz\Scorecard\Checks\CheckResult;
use Jtargosz\Scorecard\Checks\Severity;
use Jtargosz\Scorecard\Code\Ast;
use Jtargosz\Scorecard\Code\ScansPhp;
use Jtargosz\Scorecard\Engine\Context;
use PhpParser\Node;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\Array_;
use PhpParser\Node\Expr\ConstFetch;
use PhpParser\Node\Expr\FuncCall;
use PhpParser\Node\Scalar\String_;

final class UnsafeUnserialize extends Check
{
    use ScansPhp;

    public function id(): string
    {
        return 'unsafe-unserialize';
    }

    public function title(): string
    {
        return 'unserialize() limits which classes it creates';
    }

    public function category(): Category
    {
        return Category::Security;
    }

    public function appliesToPackages(): bool
    {
        return true;
    }

    public function severity(): Severity
    {
        return Severity::Medium;
    }

    public function precision(): string
    {
        return 'high';
    }

    public function why(): string
    {
        return 'unserialize() can create objects of any class. With data an attacker controls, magic methods such as __destruct() of those classes can be chained to run code on the server.';
    }

    public function fixSteps(): array
    {
        return [
            'Store the data as JSON and read it with json_decode().',
            "If you need unserialize(), list the classes it may create: `unserialize(\$data, ['allowed_classes' => [Cart::class]])`, or `['allowed_classes' => false]` for plain arrays.",
        ];
    }

    public function falsePositives(): array
    {
        return [
            'Data the app wrote itself and stores where users cannot change it, such as a cache entry. Limiting allowed_classes still costs nothing.',
        ];
    }

    public function run(Context $context): CheckResult
    {
        $issues = $this->scanPhp($context, function (Node $node): ?string {
            if (! $node instanceof FuncCall || Ast::functionName($node) !== 'unserialize') {
                return null;
            }

            $data = Ast::argument($node, 0);

            if ($data === null || Ast::isLiteral($data) || $this->limitsClasses(Ast::argument($node, 1))) {
                return null;
            }

            return 'unserialize() may create objects of any class.';
        }, self::withoutUserInput());

        return $issues === [] ? CheckResult::passed() : CheckResult::failed(...$issues);
    }

    private function limitsClasses(?Expr $options): bool
    {
        if (! $options instanceof Array_) {
            return false;
        }

        // Null items only exist in list() destructuring, never in an argument.
        foreach ($options->items as $item) {
            if ($item->key instanceof String_ && $item->key->value === 'allowed_classes') {
                // ['allowed_classes' => true] is the unsafe default spelled out.
                return ! ($item->value instanceof ConstFetch && $item->value->name->toLowerString() === 'true');
            }
        }

        return false;
    }
}
