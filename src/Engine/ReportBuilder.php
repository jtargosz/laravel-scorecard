<?php

namespace Jtargosz\Scorecard\Engine;

use Illuminate\Contracts\Foundation\Application;
use Illuminate\Foundation\Application as FoundationApplication;
use Jtargosz\Scorecard\Baseline\Baseline;
use Jtargosz\Scorecard\Baseline\Fingerprint;
use Jtargosz\Scorecard\Checks\Check;
use Jtargosz\Scorecard\Checks\Status;
use Jtargosz\Scorecard\Compat\ConfigLocator;
use Jtargosz\Scorecard\Compat\PackageLayout;
use Jtargosz\Scorecard\Report\Report;
use Jtargosz\Scorecard\Scorecard;
use Jtargosz\Scorecard\Scoring\ScoreCalculator;
use RuntimeException;

/**
 * Runs the selected checks and turns the results into a report.
 * Shared by the Artisan commands and the MCP server.
 *
 * Filters apply in this order: disabled checks, ignore rules from the
 * config, scorecard-ignore comments, then the baseline, which only marks
 * issues as known and never changes the score.
 */
final class ReportBuilder
{
    public function __construct(
        private Application $app,
        private CheckRegistry $registry,
        private Runner $runner,
        private ScoreCalculator $calculator,
    ) {}

    /**
     * @param  list<string>|null  $only  null runs every check
     * @param  list<string>  $except
     * @param  string|null  $baselinePath  absolute path; null or a missing file means no baseline
     * @param  string|null  $root  the package to score, with Profile::Package; the app when null
     */
    public function build(
        Profile $profile,
        ?array $only = null,
        array $except = [],
        bool $offline = false,
        ?string $composer = null,
        bool $ci = false,
        ?string $baselinePath = null,
        ?string $root = null,
    ): Report {
        $checks = array_values(array_filter(
            $this->registry->all(),
            static fn (Check $check): bool => ($only === null || in_array($check->id(), $only, true))
                && ! in_array($check->id(), $except, true)
        ));

        $context = new Context($this->app, $profile, ['offline' => $offline, 'composer' => $composer, 'ci' => $ci, 'root' => $root]);

        if ($profile === Profile::Package) {
            $name = (new PackageLayout($context->root()))->name();
            $context->note(sprintf(
                'Package mode: scored the code%s. Checks that need a running app are not run, so a category can be n/a.',
                $name !== null ? ' of '.$name : ''
            ));

            // A score of code nobody read would put a perfect badge on a package.
            if ($context->code()->phpFiles() === [] && $context->code()->bladeFiles() === []) {
                throw new RuntimeException(sprintf(
                    'There are no PHP files to score in %s. The scorecard reads the autoload directories in composer.json.',
                    $context->root()
                ));
            }
        }

        $disabled = array_values(array_map('strval', (array) $context->config('scorecard.disabled', [])));
        $this->noteUnknownIds($context, $disabled);

        $runs = $this->runner->run($checks, $context, $disabled);

        [$baselined, $baselineFile] = $this->applyBaseline($context, $runs, $baselinePath);

        $impacts = [];
        $locations = [];
        $locator = new ConfigLocator(
            $this->app->basePath(),
            $this->app instanceof FoundationApplication ? $this->app->configPath() : $this->app->basePath('config')
        );

        foreach ($runs as $run) {
            if ($run->result->status !== Status::Failed) {
                continue;
            }

            $impacts[$run->check->id()] = $this->calculator->impact($runs, $run);

            foreach ($run->result->issues as $issue) {
                if ($issue->configKey !== null && ! isset($locations[$issue->configKey])) {
                    $locations[$issue->configKey] = $locator->locate($issue->configKey);
                }
            }
        }

        return new Report(
            Scorecard::version(),
            $this->app->version(),
            PHP_VERSION,
            $this->app->environment(),
            $profile,
            $runs,
            $this->calculator->calculate($runs),
            $impacts,
            $context->notes(),
            $context->now(),
            $locations,
            $baselined,
            $baselineFile,
            $this->rerunOptions($context, $offline, $composer, $ci, $baselinePath, $root),
            Invocation::command('scorecard', $context->isPackage() ? $context->root() : null),
        );
    }

    /**
     * The options that make a suggested command, such as the one that lists
     * the next issues of a check, see what this run saw. The profile is
     * added by the renderers.
     *
     * @return list<string>
     */
    private function rerunOptions(Context $context, bool $offline, ?string $composer, bool $ci, ?string $baselinePath, ?string $root): array
    {
        $options = [];

        if ($offline) {
            $options[] = '--offline';
        }

        if ($ci) {
            $options[] = '--ci';
        }

        if ($composer !== null && $composer !== '') {
            $options[] = '--composer='.Invocation::quote($composer);
        }

        $default = $this->baselinePath(null, $root);

        if ($baselinePath === null) {
            if ($default !== null && is_file($default)) {
                $options[] = '--no-baseline';
            }
        } elseif ($baselinePath !== $default) {
            $options[] = '--baseline='.Invocation::quote($context->relativePath($baselinePath));
        }

        return $options;
    }

    public function profileFor(bool $forceProduction, bool $package = false): Profile
    {
        if ($package) {
            return Profile::Package;
        }

        $environments = (array) $this->app->make('config')->get('scorecard.production_environments', ['production']);

        return $forceProduction || in_array($this->app->environment(), $environments, true)
            ? Profile::Production
            : Profile::Development;
    }

    /**
     * Absolute path of the baseline file, from the override or the config.
     * Null when the config sets no baseline.
     */
    public function baselinePath(?string $override = null, ?string $root = null): ?string
    {
        $path = $override ?? $this->app->make('config')->get('scorecard.baseline', 'scorecard-baseline.json');

        if (! is_string($path) || trim($path) === '') {
            return null;
        }

        return preg_match('~^([a-zA-Z]:[\\\\/]|[\\\\/])~', $path) === 1 ? $path : rtrim($root ?? $this->app->basePath(), '/\\').DIRECTORY_SEPARATOR.$path;
    }

    public function displayPath(string $path): string
    {
        return (new Context($this->app))->relativePath($path);
    }

    /**
     * @return list<string>
     */
    public function knownIds(): array
    {
        return array_map(static fn (Check $check): string => $check->id(), $this->registry->all());
    }

    /**
     * @param  list<string>  $ids
     * @return list<string>
     */
    public function unknownIds(array $ids): array
    {
        return array_values(array_diff($ids, $this->knownIds()));
    }

    /**
     * A typo in an id would silently do nothing, so unknown ids get a note.
     *
     * @param  list<string>  $disabled
     */
    private function noteUnknownIds(Context $context, array $disabled): void
    {
        $known = $this->knownIds();

        foreach ($context->ignoreRules() as $rule) {
            if (! in_array($rule->check, $known, true)) {
                $context->note(sprintf('An ignore rule in config/scorecard.php names the unknown check "%s".', $rule->check));
            }
        }

        foreach (array_diff($disabled, $known) as $id) {
            $context->note(sprintf('config/scorecard.php disables the unknown check "%s", so nothing is disabled by it.', $id));
        }
    }

    /**
     * @param  list<CheckRun>  $runs
     * @return array{0: array<string, true>, 1: string|null}
     */
    private function applyBaseline(Context $context, array $runs, ?string $path): array
    {
        if ($path === null || ! is_file($path)) {
            return [[], null];
        }

        $display = $context->relativePath($path);

        try {
            $baseline = Baseline::load($path);
        } catch (RuntimeException $e) {
            $context->note(sprintf('%s could not be read (%s), so no baseline was used.', $display, $e->getMessage()));

            return [[], null];
        }

        $baselined = [];
        $ran = [];

        foreach ($runs as $run) {
            if ($run->result->status === Status::Passed || $run->result->status === Status::Failed) {
                $ran[$run->check->id()] = true;
            }

            if ($run->result->status !== Status::Failed) {
                continue;
            }

            foreach (Fingerprint::forIssues($run->check->id(), $run->result->issues) as $fingerprint) {
                if ($baseline->contains($fingerprint)) {
                    $baselined[$fingerprint] = true;
                }
            }
        }

        // Only entries of checks that ran: skipped checks prove nothing.
        $stale = 0;
        foreach ($baseline->entries() as $fingerprint => $check) {
            if (isset($ran[$check]) && ! isset($baselined[$fingerprint])) {
                $stale++;
            }
        }

        if ($stale > 0) {
            $context->note(sprintf(
                '%d %s in %s no longer %s an issue, %s fixed or changed. Run `%s` to update it.',
                $stale,
                $stale === 1 ? 'entry' : 'entries',
                $display,
                $stale === 1 ? 'matches' : 'match',
                $stale === 1 ? 'it was' : 'they were',
                Invocation::command('scorecard:baseline', $context->isPackage() ? $context->root() : null)
            ));
        }

        return [$baselined, $display];
    }
}
