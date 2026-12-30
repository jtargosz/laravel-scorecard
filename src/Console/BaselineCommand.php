<?php

namespace Jtargosz\Scorecard\Console;

use Illuminate\Console\Command;
use Jtargosz\Scorecard\Baseline\Baseline;
use Jtargosz\Scorecard\Checks\Status;
use Jtargosz\Scorecard\Engine\Invocation;
use Jtargosz\Scorecard\Engine\ReportBuilder;
use Symfony\Component\Console\Formatter\OutputFormatter;
use Throwable;

/**
 * Records the current issues, so `scorecard --fail-on` fails CI only on new
 * ones. The score still counts every issue.
 */
class BaselineCommand extends Command
{
    use ResolvesPackage;

    /** @var string */
    protected $signature = 'scorecard:baseline
        {--production : Score with the production profile, even outside production}
        {--package : Score the code of the Composer package in the current directory instead of a running app}
        {--root= : With --package, the package directory (default: the current directory)}
        {--offline : Skip checks that need the network}
        {--ci : Skip checks that need a database}
        {--composer= : Path to composer or composer.phar, when it is not on the PATH}
        {--path= : Write the baseline here instead of the path in config/scorecard.php}';

    /** @var string */
    protected $description = 'Record the current issues, so CI fails only on new ones';

    public function handle(ReportBuilder $builder): int
    {
        MemoryLimit::raise();

        [$root, $problem] = $this->package();

        if ($problem !== null) {
            return $this->invalid($problem);
        }

        $option = $this->option('path');
        $path = $builder->baselinePath(is_string($option) && $option !== '' ? $option : null, $root);

        if ($path === null) {
            return $this->invalid('Set "baseline" in config/scorecard.php or pass --path.');
        }

        try {
            // The old baseline is not applied: every current issue goes in.
            $report = $builder->build(
                $builder->profileFor((bool) $this->option('production'), $root !== null),
                offline: (bool) $this->option('offline'),
                composer: is_string($this->option('composer')) ? $this->option('composer') : null,
                ci: (bool) $this->option('ci'),
                root: $root,
            );
        } catch (Throwable $e) {
            return $this->invalid(sprintf('Laravel Scorecard failed: %s: %s', get_class($e), $e->getMessage()));
        }

        try {
            $payload = Baseline::fromReport($report);
            $contents = Baseline::encode($payload);
        } catch (Throwable $e) {
            return $this->invalid(sprintf('Laravel Scorecard could not write the baseline: %s: %s', get_class($e), $e->getMessage()));
        }

        $directory = dirname($path);

        if ((! is_dir($directory) && ! @mkdir($directory, 0775, true) && ! is_dir($directory))
            || @file_put_contents($path, $contents) === false) {
            return $this->invalid(sprintf('Could not write the baseline to %s.', $path));
        }

        $count = count($payload['issues']);
        $this->line(sprintf(
            'Baseline with %d %s written to %s. Commit it, then run `%s --fail-on=high` in CI.',
            $count,
            $count === 1 ? 'issue' : 'issues',
            $builder->displayPath($path),
            Invocation::command('scorecard', $root)
        ));

        $errors = $report->withStatus(Status::Error);

        if ($errors !== []) {
            $this->line(sprintf(
                '<comment>%d %s crashed and %s not in the baseline: %s.</comment>',
                count($errors),
                count($errors) === 1 ? 'check' : 'checks',
                count($errors) === 1 ? 'is' : 'are',
                OutputFormatter::escape(implode(', ', array_map(static fn ($run): string => $run->check->id(), $errors)))
            ));
        }

        return self::SUCCESS;
    }

    /**
     * Errors go to stderr. Not named fail(): Laravel 11+ has a public fail() that throws.
     */
    private function invalid(string $message): int
    {
        $this->output->getErrorStyle()->writeln('<error>'.OutputFormatter::escape($message).'</error>');

        return self::INVALID;
    }
}
