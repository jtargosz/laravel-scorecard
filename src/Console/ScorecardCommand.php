<?php

namespace Jtargosz\Scorecard\Console;

use Illuminate\Console\Command;
use Jtargosz\Scorecard\Checks\Severity;
use Jtargosz\Scorecard\Engine\Invocation;
use Jtargosz\Scorecard\Engine\ReportBuilder;
use Jtargosz\Scorecard\Report\AgentRenderer;
use Jtargosz\Scorecard\Report\ConsoleRenderer;
use Jtargosz\Scorecard\Report\GithubRenderer;
use Jtargosz\Scorecard\Report\HtmlRenderer;
use Jtargosz\Scorecard\Report\JsonRenderer;
use Jtargosz\Scorecard\Report\Report;
use Jtargosz\Scorecard\Report\SarifRenderer;
use Jtargosz\Scorecard\Report\ShieldsBadge;
use Jtargosz\Scorecard\Report\SvgBadge;
use Jtargosz\Scorecard\Report\Terminal;
use Jtargosz\Scorecard\Scorecard;
use Symfony\Component\Console\Formatter\OutputFormatter;
use Symfony\Component\Console\Output\BufferedOutput;
use Symfony\Component\Console\Output\OutputInterface;
use Throwable;

/**
 * Exit codes: 0 OK, 1 score below --fail-under, 2 bad options or tool error.
 */
class ScorecardCommand extends Command
{
    use ResolvesPackage;

    private const FORMATS = ['console', 'json', 'agent', 'sarif', 'github', 'html'];

    private const FAIL_ON = ['critical', 'high', 'medium', 'low'];

    /** @var string */
    protected $signature = 'scorecard
        {--format=console : Output format: console, json, agent, sarif, github or html}
        {--output= : Write the report to this file instead of the terminal}
        {--badge= : Also write an SVG badge with the overall score to this file}
        {--badge-json= : Also write the overall score as a shields.io endpoint badge (JSON) to this file}
        {--only= : Run only these check ids, comma-separated}
        {--except= : Skip these check ids, comma-separated}
        {--fail-under= : Exit with code 1 when the overall score is below this number (0-100)}
        {--fail-on= : Exit with code 1 when an issue that is not in the baseline has this severity or higher: critical, high, medium or low}
        {--production : Score with the production profile, even outside production}
        {--package : Score the code of the Composer package in the current directory instead of a running app}
        {--root= : With --package, the package directory (default: the current directory)}
        {--offline : Skip checks that need the network}
        {--ci : No colors, and skip checks that need a database}
        {--baseline= : Use this baseline file instead of the one in config/scorecard.php}
        {--no-baseline : Ignore the baseline, every issue counts as new}
        {--composer= : Path to composer or composer.phar, when it is not on the PATH}';

    /** @var string */
    protected $description = 'Score your Laravel app for security, performance and reliability';

    public function handle(ReportBuilder $builder): int
    {
        $started = microtime(true);
        MemoryLimit::raise();

        $ci = (bool) $this->option('ci');

        if ($ci) {
            $this->output->setDecorated(false);
        }

        $format = strtolower((string) $this->option('format'));

        if (! in_array($format, self::FORMATS, true)) {
            return $this->invalid(sprintf('Unknown --format "%s". Use one of: %s.', $format, implode(', ', self::FORMATS)));
        }

        $only = $this->ids('only');
        $except = $this->ids('except') ?? [];
        $unknown = $builder->unknownIds(array_merge($only ?? [], $except));

        if ($unknown !== []) {
            return $this->invalid(sprintf(
                "Unknown check id: %s.\nValid ids: %s",
                implode(', ', $unknown),
                implode(', ', $builder->knownIds())
            ));
        }

        $failUnder = $this->option('fail-under');

        if ($failUnder !== null && (! preg_match('/^\d{1,3}$/', (string) $failUnder) || (int) $failUnder > 100)) {
            return $this->invalid('--fail-under must be a whole number from 0 to 100.');
        }

        $failOn = $this->option('fail-on');

        if ($failOn !== null && ! in_array(strtolower((string) $failOn), self::FAIL_ON, true)) {
            return $this->invalid(sprintf('--fail-on must be one of: %s.', implode(', ', self::FAIL_ON)));
        }

        [$root, $problem] = $this->package();

        if ($problem !== null) {
            return $this->invalid($problem);
        }

        $baselinePath = null;

        if (! $this->option('no-baseline')) {
            $explicit = $this->option('baseline');
            $explicit = is_string($explicit) && $explicit !== '' ? $explicit : null;
            $baselinePath = $builder->baselinePath($explicit, $root);

            if ($explicit !== null && ($baselinePath === null || ! is_file($baselinePath))) {
                return $this->invalid(sprintf(
                    'The baseline file %s does not exist. Create it with `%s`.',
                    $explicit,
                    Invocation::command('scorecard:baseline', $root)
                ));
            }
        }

        try {
            $report = $builder->build(
                $builder->profileFor((bool) $this->option('production'), $root !== null),
                $only,
                $except,
                (bool) $this->option('offline'),
                is_string($this->option('composer')) ? $this->option('composer') : null,
                $ci,
                $baselinePath,
                $root,
            );
        } catch (Throwable $e) {
            $this->stderr(sprintf('Laravel Scorecard failed: %s: %s', get_class($e), $e->getMessage()));

            return self::INVALID;
        }

        // A report that cannot be written is a tool error: a message and exit
        // code 2 instead of a stack trace in the user's CI log.
        try {
            $failed = $this->writeReport($report, $format);
        } catch (Throwable $e) {
            return $this->invalid(sprintf('Laravel Scorecard could not write the report: %s: %s', get_class($e), $e->getMessage()));
        }

        if ($failed !== null) {
            return $failed;
        }

        if ($this->output->isVerbose()) {
            $this->output->getErrorStyle()->writeln(sprintf(
                'Scored %d checks in %.1f s, peak memory %d MB.',
                count($report->runs),
                microtime(true) - $started,
                (int) round(memory_get_peak_usage(true) / 1048576)
            ));
        }

        $exitCode = self::SUCCESS;
        $overall = $report->scores->overall;

        if ($failUnder !== null && $overall !== null && $overall < (int) $failUnder) {
            $this->stderr(sprintf('Overall score %d is below --fail-under=%d.', $overall, (int) $failUnder));
            $exitCode = self::FAILURE;
        }

        if ($failOn !== null) {
            $level = Severity::from(strtolower((string) $failOn));
            $new = $report->newIssueCount($level);

            if ($new > 0) {
                $this->stderr(sprintf(
                    '%d new %s at %s severity or higher%s.',
                    $new,
                    $new === 1 ? 'issue' : 'issues',
                    $level->value,
                    $report->baselineFile !== null ? sprintf(' (not in %s)', $report->baselineFile) : ''
                ));
                $exitCode = self::FAILURE;
            }
        }

        return $exitCode;
    }

    /**
     * Writes the report to --output or the terminal, and the badge.
     *
     * @return int|null an exit code when a file could not be written
     */
    private function writeReport(Report $report, string $format): ?int
    {
        $path = $this->option('output');
        $toFile = is_string($path) && $path !== '';

        if ($toFile) {
            if (! $this->writeFile($path, $this->renderToString($report, $format))) {
                return $this->invalid(sprintf('Could not write the report to %s.', $path));
            }

            $this->line(sprintf('Report written to %s (overall %s).', $path, $report->scores->overall ?? 'n/a'));
        } elseif ($format === 'console') {
            (new ConsoleRenderer(Terminal::supportsUnicode()))->render($report, $this->output);
        } else {
            $this->output->write($this->renderToString($report, $format), false, OutputInterface::OUTPUT_RAW);
        }

        $badge = $this->option('badge');

        if (is_string($badge) && $badge !== '') {
            if (! $this->writeFile($badge, SvgBadge::render($report->scores->overall, SvgBadge::labelFor($report->profile)))) {
                return $this->invalid(sprintf('Could not write the badge to %s.', $badge));
            }

            $this->fileWritten(sprintf(
                "Badge written to %s. Add it to your README:\n[![Laravel Scorecard](%s)](%s)",
                $badge,
                str_replace('\\', '/', $badge),
                Scorecard::REPOSITORY_URL
            ), $format, $toFile);
        }

        $endpoint = $this->option('badge-json');

        if (is_string($endpoint) && $endpoint !== '') {
            if (! $this->writeFile($endpoint, ShieldsBadge::render($report->scores->overall, SvgBadge::labelFor($report->profile)))) {
                return $this->invalid(sprintf('Could not write the badge data to %s.', $endpoint));
            }

            $this->fileWritten(sprintf(
                'Badge data written to %s. Publish it and show it with https://img.shields.io/endpoint?url=<URL of the file>.',
                $endpoint
            ), $format, $toFile);
        }

        return null;
    }

    /**
     * A message about a written file. Stdout stays clean when it carries a
     * JSON, SARIF or agent report.
     */
    private function fileWritten(string $message, string $format, bool $toFile): void
    {
        if ($format !== 'console' && ! $toFile) {
            $this->output->getErrorStyle()->writeln(OutputFormatter::escape($message));
        } else {
            $this->line(OutputFormatter::escape($message));
        }
    }

    private function renderToString(Report $report, string $format): string
    {
        if ($format === 'json') {
            return (new JsonRenderer)->render($report);
        }

        if ($format === 'agent') {
            return (new AgentRenderer)->render($report);
        }

        if ($format === 'sarif') {
            return (new SarifRenderer)->render($report);
        }

        if ($format === 'github') {
            return (new GithubRenderer)->render($report);
        }

        if ($format === 'html') {
            return (new HtmlRenderer)->render($report);
        }

        $buffer = new BufferedOutput(OutputInterface::VERBOSITY_NORMAL, false);
        (new ConsoleRenderer(true))->render($report, $buffer);

        return $buffer->fetch();
    }

    /**
     * @return list<string>|null null when the option was not given
     */
    private function ids(string $option): ?array
    {
        $value = $this->option($option);

        if ($value === null || $value === '') {
            return null;
        }

        $ids = array_filter(array_map('trim', explode(',', (string) $value)), static fn (string $id): bool => $id !== '');

        return array_values(array_unique($ids));
    }

    private function writeFile(string $path, string $contents): bool
    {
        $directory = dirname($path);

        if (! is_dir($directory) && ! @mkdir($directory, 0775, true) && ! is_dir($directory)) {
            return false;
        }

        return @file_put_contents($path, $contents) !== false;
    }

    private function invalid(string $message): int
    {
        $this->stderr($message);

        return self::INVALID;
    }

    /**
     * Errors go to stderr, so JSON or Markdown on stdout stays clean.
     */
    private function stderr(string $message): void
    {
        $this->output->getErrorStyle()->writeln('<error>'.OutputFormatter::escape($message).'</error>');
    }
}
