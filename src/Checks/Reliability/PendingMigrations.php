<?php

namespace Jtargosz\Scorecard\Checks\Reliability;

use Illuminate\Database\Migrations\Migrator;
use Jtargosz\Scorecard\Checks\Category;
use Jtargosz\Scorecard\Checks\Check;
use Jtargosz\Scorecard\Checks\CheckResult;
use Jtargosz\Scorecard\Checks\Issue;
use Jtargosz\Scorecard\Checks\Severity;
use Jtargosz\Scorecard\Engine\Context;
use Jtargosz\Scorecard\Engine\DatabaseProbe;
use Throwable;

final class PendingMigrations extends Check
{
    public function id(): string
    {
        return 'pending-migrations';
    }

    public function title(): string
    {
        return 'All migrations have run';
    }

    public function category(): Category
    {
        return Category::Reliability;
    }

    public function severity(): Severity
    {
        return Severity::Medium;
    }

    public function needsDatabase(): bool
    {
        return true;
    }

    public function why(): string
    {
        return 'Code that expects a table or column which a pending migration adds fails with database errors until the migration runs.';
    }

    public function fixSteps(): array
    {
        return [
            'Run `php artisan migrate --force` in your deploy script, after installing the code.',
            'Locally, run `php artisan migrate`.',
        ];
    }

    public function run(Context $context): CheckResult
    {
        $migrator = $context->app->make('migrator');

        if (! $migrator instanceof Migrator) {
            return CheckResult::skipped('The migrator is not available.');
        }

        $paths = array_merge([$context->app->databasePath('migrations')], $migrator->paths());
        $files = $migrator->getMigrationFiles($paths);

        if ($files === []) {
            return CheckResult::skipped('There are no migrations.');
        }

        try {
            $ran = $migrator->repositoryExists() ? $migrator->getRepository()->getRan() : [];
        } catch (Throwable $e) {
            return CheckResult::skipped(DatabaseProbe::couldNotConnect($e));
        }

        $pending = array_diff_key($files, array_flip($ran));
        ksort($pending);

        if ($pending === []) {
            return CheckResult::passed();
        }

        $issues = [];
        foreach ($pending as $name => $file) {
            $path = $context->relativePath($file);
            $issues[] = new Issue(sprintf('Migration %s has not run.', $name), file: $path);
        }

        return CheckResult::failed(...$issues);
    }
}
