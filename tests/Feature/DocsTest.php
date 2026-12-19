<?php

namespace Jtargosz\Scorecard\Tests\Feature;

use Jtargosz\Scorecard\Checks\Check;
use Jtargosz\Scorecard\Docs\CheckDocs;
use Jtargosz\Scorecard\Engine\CheckRegistry;
use Jtargosz\Scorecard\Tests\TestCase;

class DocsTest extends TestCase
{
    private const DOCS = __DIR__.'/../../'.CheckDocs::DIRECTORY;

    public function test_the_docs_are_up_to_date(): void
    {
        $expected = (new CheckDocs)->files($this->checks());
        $actual = [];

        foreach (glob(self::DOCS.'/*.md') ?: [] as $file) {
            $actual[basename($file)] = str_replace("\r\n", "\n", (string) file_get_contents($file));
        }

        ksort($expected);
        ksort($actual);

        $this->assertSame(array_keys($expected), array_keys($actual), 'Run `composer docs` to update docs/checks.');

        foreach ($expected as $name => $contents) {
            $this->assertSame($contents, $actual[$name], "docs/checks/{$name} is stale. Run `composer docs`.");
        }
    }

    public function test_every_check_has_complete_metadata(): void
    {
        $ids = [];

        foreach ($this->checks() as $check) {
            $id = $check->id();
            $ids[] = $id;

            $this->assertMatchesRegularExpression('/^[a-z0-9]+(-[a-z0-9]+)*$/', $id);
            $this->assertNotSame('', $check->title(), $id);
            $this->assertStringEndsNotWith('.', $check->title(), $id.': titles read like a passing state, without a full stop');
            $this->assertNotSame('', $check->why(), $id);
            $this->assertLessThanOrEqual(1024, mb_strlen($check->why()), $id.': SARIF limit');
            $this->assertNotEmpty($check->fixSteps(), $id);
            $this->assertStringStartsWith('php artisan scorecard --only='.$id, $check->verify());
            $this->assertContains($check->precision(), ['very-high', 'high', 'medium', 'low'], $id);
        }

        $this->assertSame(array_unique($ids), $ids, 'check ids are unique');
        $this->assertSame(count(CheckRegistry::BUILT_IN), count($ids));
    }

    public function test_a_page_has_every_section(): void
    {
        $check = $this->find('sql-injection-raw');
        $page = (new CheckDocs)->page($check);

        foreach (['# sql-injection-raw', '## Why it matters', '## How to fix it', '## Check the fix', '## Known false positives', '## Silence it'] as $heading) {
            $this->assertStringContainsString($heading, $page);
        }

        $this->assertStringContainsString('| Security | high | always, also in package mode | medium |', $page);
        $this->assertStringContainsString('php artisan scorecard --only=sql-injection-raw', $page);
    }

    public function test_runs_column_names_the_requirements(): void
    {
        $this->assertStringContainsString('| production profile |', (new CheckDocs)->page($this->find('debug-mode-off')));
        $this->assertStringNotContainsString('package mode', (new CheckDocs)->page($this->find('debug-mode-off')), 'it checks the config of a running app');
        $this->assertStringContainsString('always, also in package mode, needs the network (skipped with --offline)', (new CheckDocs)->page($this->find('vulnerable-dependencies')));
        $this->assertStringContainsString('always, needs a database (skipped with --ci)', (new CheckDocs)->page($this->find('pending-migrations')));
    }

    /**
     * @return list<Check>
     */
    private function checks(): array
    {
        return array_map(static fn (string $class): Check => new $class, CheckRegistry::BUILT_IN);
    }

    private function find(string $id): Check
    {
        foreach ($this->checks() as $check) {
            if ($check->id() === $id) {
                return $check;
            }
        }

        $this->fail("No check {$id}.");
    }
}
