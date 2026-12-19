<?php

namespace Jtargosz\Scorecard\Checks\Reliability;

use Jtargosz\Scorecard\Checks\Category;
use Jtargosz\Scorecard\Checks\Check;
use Jtargosz\Scorecard\Checks\CheckResult;
use Jtargosz\Scorecard\Checks\Issue;
use Jtargosz\Scorecard\Checks\Severity;
use Jtargosz\Scorecard\Code\BladeScanner;
use Jtargosz\Scorecard\Code\CodeIssue;
use Jtargosz\Scorecard\Code\SourceFile;
use Jtargosz\Scorecard\Engine\Context;
use PhpParser\Node;
use PhpParser\Node\Expr\FuncCall;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\NullsafeMethodCall;
use PhpParser\Node\Expr\Variable;
use PhpParser\Node\Identifier;

final class DebugCallsLeft extends Check
{
    private const FUNCTIONS = ['dd', 'ddd', 'dump', 'ray', 'var_dump'];

    /** Query builders and collections have these too. */
    private const METHODS = ['dd', 'dump'];

    // Blade directives @dd(...) and @dump(...), but not the escaped @@dump.
    private const BLADE_DIRECTIVE = '/(?<!@)@(dd|dump)\s*\(/';

    // Echoes such as {{ dd(...) }} and {!! dump(...) !!}.
    private const BLADE_ECHO = '/(\{\{|\{!!)\s*(dd|ddd|dump|ray|var_dump)\s*\(/';

    public function id(): string
    {
        return 'debug-calls-left';
    }

    public function title(): string
    {
        return 'No debug calls are left in the code';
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
        return Severity::Medium;
    }

    public function why(): string
    {
        return 'dd() stops the request and dump() prints variables into the page. Left in the code, they break pages and show internal data to users.';
    }

    public function fixSteps(): array
    {
        return [
            'Delete the call. To keep the information, log it with Log::debug() instead.',
        ];
    }

    public function falsePositives(): array
    {
        return [
            'A dump() or dd() method of another object, for example a value object with its own dump(). Calls on $this are already skipped.',
            'Debug code on purpose, such as an internal diagnostics page. Silence it with a scorecard-ignore comment that says why.',
        ];
    }

    public function run(Context $context): CheckResult
    {
        $issues = [];

        foreach ($context->code()->phpFiles() as $file) {
            foreach ($file->nodes(FuncCall::class, MethodCall::class, NullsafeMethodCall::class) as $call) {
                if ($this->isDebugCall($call)) {
                    $issues[] = CodeIssue::atNode($file, $call, $this->describe($call).' is left in the code.');
                }
            }
        }

        foreach ($context->code()->bladeFiles() as $file) {
            array_push($issues, ...$this->inBlade($file));
        }

        return $issues === [] ? CheckResult::passed() : CheckResult::failed(...$issues);
    }

    /**
     * @internal
     */
    public function isDebugCall(Node $node): bool
    {
        if ($node instanceof FuncCall) {
            return in_array(CodeIssue::functionName($node), self::FUNCTIONS, true);
        }

        // $query->dump(), but not a dump() method the class defines itself.
        return ($node instanceof MethodCall || $node instanceof NullsafeMethodCall)
            && $node->name instanceof Identifier
            && in_array($node->name->toLowerString(), self::METHODS, true)
            && ! ($node->var instanceof Variable && $node->var->name === 'this');
    }

    private function describe(Node $call): string
    {
        if ($call instanceof FuncCall) {
            return CodeIssue::functionName($call).'()';
        }

        /** @var MethodCall|NullsafeMethodCall $call */
        return '->'.($call->name instanceof Identifier ? $call->name->toString() : 'dump').'()';
    }

    /**
     * @return list<Issue>
     */
    private function inBlade(SourceFile $file): array
    {
        $issues = [];

        foreach ([self::BLADE_DIRECTIVE, self::BLADE_ECHO] as $pattern) {
            foreach (BladeScanner::find($file, $pattern) as $found) {
                // "@dump(" becomes "@dump", "{{ dd(" becomes "dd()".
                $name = (string) preg_replace('/[^a-z_@]/', '', $found['match']);
                $label = str_starts_with($name, '@') ? $name : $name.'()';
                $issues[] = CodeIssue::at($file, $found['line'], $label.' is left in the template.');
            }
        }

        usort($issues, static fn (Issue $a, Issue $b): int => $a->line <=> $b->line);

        return $issues;
    }
}
