<?php

namespace Jtargosz\Scorecard\Checks\Security;

use Jtargosz\Scorecard\Checks\Category;
use Jtargosz\Scorecard\Checks\Check;
use Jtargosz\Scorecard\Checks\CheckResult;
use Jtargosz\Scorecard\Checks\Severity;
use Jtargosz\Scorecard\Code\Ast;
use Jtargosz\Scorecard\Code\ScansPhp;
use Jtargosz\Scorecard\Code\SourceFile;
use Jtargosz\Scorecard\Engine\Context;
use PhpParser\Node;
use PhpParser\Node\Expr\StaticCall;

final class UnguardedMassAssignment extends Check
{
    use ScansPhp;

    private const FORCE_METHODS = ['forcefill' => 'forceFill', 'forcecreate' => 'forceCreate'];

    /** Seeders and factories may unguard models, they never see user input. */
    private const UNGUARD_ALLOWED_IN = ['database/', 'tests/'];

    public function id(): string
    {
        return 'unguarded-mass-assignment';
    }

    public function title(): string
    {
        return 'Mass assignment protection is not switched off for user input';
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
        return Severity::High;
    }

    public function precision(): string
    {
        return 'high';
    }

    public function why(): string
    {
        return 'forceFill(), forceCreate() and Model::unguard() skip $fillable and $guarded. Combined with request data, users can write any column, for example make themselves an admin.';
    }

    public function fixSteps(): array
    {
        return [
            'Use fill() or create() with validated fields instead: `$user->fill($request->validated())`.',
            'Keep forceFill() for values your code sets itself, such as `forceFill([\'email_verified_at\' => now()])`.',
            'Remove Model::unguard() from application code. In seeders, wrap the code in Model::unguarded(fn () => ...).',
        ];
    }

    public function run(Context $context): CheckResult
    {
        $issues = $this->scanPhp($context, static function (Node $node, SourceFile $file): ?string {
            $method = Ast::methodName($node);

            if ($method === 'unguard' && $node instanceof StaticCall) {
                foreach (self::UNGUARD_ALLOWED_IN as $directory) {
                    if (str_starts_with($file->path, $directory)) {
                        return null;
                    }
                }

                return 'Model::unguard() switches off mass assignment protection for every model.';
            }

            if ($method === null || ! isset(self::FORCE_METHODS[$method])) {
                return null;
            }

            foreach (Ast::arguments($node) as $argument) {
                if (Ast::isRequestAll($argument)) {
                    return sprintf('%s() writes every field of the request, ignoring $fillable and $guarded.', self::FORCE_METHODS[$method]);
                }
            }

            return null;
        });

        return $issues === [] ? CheckResult::passed() : CheckResult::failed(...$issues);
    }
}
