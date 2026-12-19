<?php

namespace Jtargosz\Scorecard\Docs;

use Jtargosz\Scorecard\Checks\Category;
use Jtargosz\Scorecard\Checks\Check;
use Jtargosz\Scorecard\Checks\Severity;

/**
 * Markdown docs built from the check metadata, so the docs, the reports and
 * the MCP explain_check tool always say the same thing.
 *
 * `composer docs` writes them to docs/checks; a test fails when they are stale.
 */
final class CheckDocs
{
    public const DIRECTORY = 'docs/checks';

    /**
     * Every docs file, keyed by file name.
     *
     * @param  list<Check>  $checks
     * @return array<string, string>
     */
    public function files(array $checks): array
    {
        $files = ['README.md' => $this->index($checks)];

        foreach ($checks as $check) {
            $files[$check->id().'.md'] = $this->page($check);
        }

        return $files;
    }

    public function page(Check $check): string
    {
        $id = $check->id();

        $lines = [
            '# '.$id,
            '',
            '**'.$check->title().'**',
            '',
            '| Category | Severity | Runs | Precision |',
            '|---|---|---|---|',
            sprintf('| %s | %s | %s | %s |', $check->category()->label(), $this->severity($check), $this->runs($check), $check->precision()),
            '',
            '## Why it matters',
            '',
            $check->why(),
            '',
            '## How to fix it',
            '',
        ];

        foreach ($check->fixSteps() as $number => $step) {
            $lines[] = sprintf('%d. %s', $number + 1, $step);
        }

        array_push($lines, '', '## Check the fix', '', '```bash', $check->verify(), '```', '');

        $falsePositives = $check->falsePositives();

        if ($falsePositives !== []) {
            $lines[] = '## Known false positives';
            $lines[] = '';

            foreach ($falsePositives as $text) {
                $lines[] = '- '.$text;
            }

            $lines[] = '';
        }

        array_push(
            $lines,
            '## Silence it',
            '',
            'Fix the cause when you can. When the team accepts the issue:',
            '',
            sprintf('- One line of code: add `// scorecard-ignore %s: <reason>` on the line or the line above. In Blade use `{{-- scorecard-ignore %s: <reason> --}}`.', $id, $id),
            sprintf("- Whole files: add `['check' => '%s', 'path' => 'app/Legacy/**', 'reason' => '...']` to `ignore` in `config/scorecard.php`.", $id),
            sprintf("- The whole check: add `'%s'` to `disabled` in `config/scorecard.php`.", $id),
            '- Existing issues in CI: record them with `php artisan scorecard:baseline`. They still count in the score.',
            '',
            '[All checks](README.md)',
        );

        return implode("\n", $lines)."\n";
    }

    /**
     * @param  list<Check>  $checks
     */
    public function index(array $checks): string
    {
        $lines = [
            '# Checks',
            '',
            'Generated from the check metadata with `composer docs`. Do not edit by hand.',
            '',
        ];

        foreach (Category::cases() as $category) {
            $inCategory = array_values(array_filter($checks, static fn (Check $check): bool => $check->category() === $category));

            if ($inCategory === []) {
                continue;
            }

            usort($inCategory, static fn (Check $a, Check $b): int => [$a->severity()->rank(), $a->id()] <=> [$b->severity()->rank(), $b->id()]);

            array_push($lines, '## '.$category->label(), '', '| Check | Severity | Runs | What passes |', '|---|---|---|---|');

            foreach ($inCategory as $check) {
                $lines[] = sprintf('| [%s](%s.md) | %s | %s | %s |', $check->id(), $check->id(), $this->severity($check), $this->runs($check), $check->title());
            }

            $lines[] = '';
        }

        return implode("\n", $lines);
    }

    private function severity(Check $check): string
    {
        $severity = $check->severity()->value;

        // Only vulnerable-dependencies turns critical, when an advisory is critical.
        return $check->id() === 'vulnerable-dependencies' && $check->severity() === Severity::High
            ? $severity.', critical with a critical advisory'
            : $severity;
    }

    private function runs(Check $check): string
    {
        $parts = [$check->productionOnly() ? 'production profile' : 'always'];

        if ($check->appliesToPackages()) {
            $parts[] = 'also in package mode';
        }

        if ($check->needsNetwork()) {
            $parts[] = 'needs the network (skipped with --offline)';
        }

        if ($check->needsDatabase()) {
            $parts[] = 'needs a database (skipped with --ci)';
        }

        return implode(', ', $parts);
    }
}
