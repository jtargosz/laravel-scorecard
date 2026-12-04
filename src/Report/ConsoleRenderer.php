<?php

namespace Jtargosz\Scorecard\Report;

use Jtargosz\Scorecard\Checks\Category;
use Jtargosz\Scorecard\Checks\Severity;
use Jtargosz\Scorecard\Checks\Status;
use Jtargosz\Scorecard\Engine\CheckRun;
use Jtargosz\Scorecard\Engine\Profile;
use Jtargosz\Scorecard\Engine\Runner;
use Symfony\Component\Console\Formatter\OutputFormatter;
use Symfony\Component\Console\Output\OutputInterface;

final class ConsoleRenderer
{
    private const BOX_WIDTH = 13;

    private const MAX_ISSUES_PER_CHECK = 5;

    public function __construct(private bool $unicode = true) {}

    public function render(Report $report, OutputInterface $output): void
    {
        $output->writeln('');
        $output->writeln('  <options=bold>Laravel Scorecard</> '.$this->e($report->toolVersion));
        $output->writeln(sprintf(
            '  <fg=gray>Laravel %s | PHP %s | env %s | profile %s</>',
            $this->e($report->laravelVersion),
            $this->e($report->phpVersion),
            $this->e($report->environment),
            $report->profile->value
        ));
        $output->writeln('');

        $this->renderScores($report, $output);
        $this->renderFailed($report, $output);
        $this->renderErrors($report, $output);
        $this->renderSummary($report, $output);
    }

    private function renderScores(Report $report, OutputInterface $output): void
    {
        [$tl, $tr, $bl, $br, $h, $v] = $this->unicode
            ? ['╭', '╮', '╰', '╯', '─', '│']
            : ['+', '+', '+', '+', '-', '|'];

        $rows = [[], [], [], []];

        foreach (Category::cases() as $category) {
            $score = $report->scores->category($category);
            $color = $this->scoreColor($score);
            $line = str_repeat($h, self::BOX_WIDTH);
            $value = str_pad($score === null ? 'n/a' : (string) $score, self::BOX_WIDTH, ' ', STR_PAD_BOTH);

            $rows[0][] = "<fg={$color}>{$tl}{$line}{$tr}</>";
            $rows[1][] = "<fg={$color}>{$v}</><fg={$color};options=bold>{$value}</><fg={$color}>{$v}</>";
            $rows[2][] = "<fg={$color}>{$bl}{$line}{$br}</>";
            $rows[3][] = str_pad($category->label(), self::BOX_WIDTH + 2, ' ', STR_PAD_BOTH);
        }

        foreach ($rows as $row) {
            $output->writeln('  '.implode(' ', $row));
        }

        $overall = $report->scores->overall;
        $output->writeln('');
        $output->writeln(sprintf(
            '  Overall  <fg=%s;options=bold>%s</>%s',
            $this->scoreColor($overall),
            $overall ?? 'n/a',
            $overall === null ? '' : ' / 100'
        ));
        $output->writeln('');
    }

    private function renderFailed(Report $report, OutputInterface $output): void
    {
        $failed = $report->withStatus(Status::Failed);

        if ($failed === []) {
            $output->writeln('  <fg=green>'.($this->unicode ? '✓' : 'OK').' No failed checks.</>');
            $output->writeln('');

            return;
        }

        usort($failed, static function (CheckRun $a, CheckRun $b): int {
            return [$a->check->severity()->rank(), self::categoryRank($a), $a->check->id()]
                <=> [$b->check->severity()->rank(), self::categoryRank($b), $b->check->id()];
        });

        $output->writeln(sprintf('  <options=bold>Failed checks (%d)</>', count($failed)));
        $output->writeln('');

        foreach ($failed as $run) {
            $check = $run->check;
            $severity = $check->severity();

            $output->writeln(sprintf(
                '  <fg=%s>%s %s</> <options=bold>%s</>  %s',
                $this->severityColor($severity),
                $this->unicode ? '✗' : 'x',
                str_pad($severity->value, 10),
                $this->e($check->id()),
                $this->e($check->title())
            ));

            $issues = $run->result->issues;

            foreach (array_slice($issues, 0, self::MAX_ISSUES_PER_CHECK) as $issue) {
                $location = $issue->location();
                $output->writeln('      '.$this->e($issue->message).($location !== null ? ' <fg=gray>('.$this->e($location).')</>' : ''));
            }

            if (count($issues) > self::MAX_ISSUES_PER_CHECK) {
                $output->writeln(sprintf('      <fg=gray>... and %d more</>', count($issues) - self::MAX_ISSUES_PER_CHECK));
            }

            $steps = $check->fixSteps();

            if ($steps !== []) {
                $output->writeln('      <fg=gray>Fix:</> '.$this->e($steps[0]));
            }

            $output->writeln('');
        }
    }

    private function renderErrors(Report $report, OutputInterface $output): void
    {
        $errors = $report->withStatus(Status::Error);

        if ($errors === []) {
            return;
        }

        $output->writeln(sprintf('  <fg=red;options=bold>Checks that crashed (%d)</> <fg=gray>not counted in the score, please report them</>', count($errors)));

        foreach ($errors as $run) {
            $output->writeln(sprintf('  <fg=red>!</> %s  %s', $this->e($run->check->id()), $this->e((string) $run->result->reason)));
        }

        $output->writeln('');
    }

    private function renderSummary(Report $report, OutputInterface $output): void
    {
        $skipped = $report->withStatus(Status::Skipped);
        $productionOnly = array_filter($skipped, static fn (CheckRun $run): bool => $run->result->reason === Runner::PRODUCTION_ONLY);
        $otherSkipped = array_filter($skipped, static fn (CheckRun $run): bool => $run->result->reason !== Runner::PRODUCTION_ONLY);

        $output->writeln(sprintf(
            '  <fg=gray>%d checks: %d passed, %d failed, %d skipped, %d disabled, %d errors</>',
            count($report->runs),
            count($report->withStatus(Status::Passed)),
            count($report->withStatus(Status::Failed)),
            count($skipped),
            count($report->withStatus(Status::Disabled)),
            count($report->withStatus(Status::Error))
        ));

        foreach ($otherSkipped as $run) {
            $output->writeln(sprintf('  <fg=gray>Skipped %s: %s</>', $this->e($run->check->id()), $this->e((string) $run->result->reason)));
        }

        if ($productionOnly !== [] && $report->profile !== Profile::Production) {
            $output->writeln(sprintf(
                '  <fg=gray>%d %s only in production. Add</> --production <fg=gray>to include %s.</>',
                count($productionOnly),
                count($productionOnly) === 1 ? 'check runs' : 'checks run',
                count($productionOnly) === 1 ? 'it' : 'them'
            ));
        }

        $output->writeln('');
    }

    private static function categoryRank(CheckRun $run): int
    {
        return (int) array_search($run->check->category(), Category::cases(), true);
    }

    private function scoreColor(?int $score): string
    {
        return match (true) {
            $score === null => 'gray',
            $score >= 90 => 'green',
            $score >= 50 => 'yellow',
            default => 'red',
        };
    }

    private function severityColor(Severity $severity): string
    {
        return match ($severity) {
            Severity::Critical, Severity::High => 'red',
            Severity::Medium => 'yellow',
            Severity::Low => 'cyan',
            Severity::Suggestion => 'gray',
        };
    }

    private function e(string $text): string
    {
        return OutputFormatter::escape($text);
    }
}
