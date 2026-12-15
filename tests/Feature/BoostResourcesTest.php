<?php

namespace Jtargosz\Scorecard\Tests\Feature;

use Illuminate\Support\Facades\Artisan;
use Jtargosz\Scorecard\Engine\CheckRegistry;
use Jtargosz\Scorecard\Tests\TestCase;

/**
 * Boost reads resources/boost/guidelines/core.blade.php as a Blade view and
 * resources/boost/skills/<name>/SKILL.md as an Agent Skill.
 */
class BoostResourcesTest extends TestCase
{
    private const GUIDELINE = __DIR__.'/../../resources/boost/guidelines/core.blade.php';

    private const SKILLS = __DIR__.'/../../resources/boost/skills';

    public function test_the_guideline_renders_as_blade(): void
    {
        $html = $this->app->make('view')->file(realpath(self::GUIDELINE))->render();

        $this->assertStringStartsWith('## Laravel Scorecard', ltrim($html));
        $this->assertStringContainsString('php artisan scorecard --format=agent', $html);
        $this->assertStringNotContainsString('@verbatim', $html);
        $this->assertStringContainsString('`scorecard-ignore`', $html);
    }

    public function test_the_skill_has_valid_frontmatter(): void
    {
        $skills = glob(self::SKILLS.'/*/SKILL.md') ?: [];
        $this->assertNotEmpty($skills);

        foreach ($skills as $file) {
            [$frontmatter, $body] = $this->parse((string) file_get_contents($file));
            $directory = basename(dirname($file));

            $this->assertSame($directory, $frontmatter['name'] ?? null, 'the name matches the directory');
            $this->assertMatchesRegularExpression('/^[a-z0-9]+(-[a-z0-9]+)*$/', $frontmatter['name']);
            $this->assertLessThanOrEqual(64, strlen($frontmatter['name']));
            $this->assertNotEmpty($frontmatter['description'] ?? '');
            $this->assertLessThanOrEqual(1024, mb_strlen($frontmatter['description']));
            $this->assertStringContainsString('## The fix loop', $body);
        }
    }

    public function test_commands_and_check_ids_in_agent_texts_exist(): void
    {
        $texts = (string) file_get_contents(self::GUIDELINE);
        foreach (glob(self::SKILLS.'/*/SKILL.md') ?: [] as $file) {
            $texts .= file_get_contents($file);
        }

        $definition = Artisan::all()['scorecard']->getDefinition();
        preg_match_all('/php artisan scorecard ([^`\n]*)/', $texts, $commands);

        foreach ($commands[1] as $arguments) {
            preg_match_all('/--([a-z-]+)/', $arguments, $options);

            foreach ($options[1] as $option) {
                $this->assertTrue($definition->hasOption($option), "--{$option} is mentioned but does not exist");
            }
        }

        $ids = array_map(static fn (string $class): string => (new $class)->id(), CheckRegistry::BUILT_IN);
        preg_match_all('/--only=([a-z0-9-]+)/', $texts, $mentioned);

        foreach ($mentioned[1] as $id) {
            if ($id !== '') {
                $this->assertContains($id, $ids);
            }
        }

        foreach (['framework-eol', 'php-eol', 'vulnerable-dependencies'] as $id) {
            $this->assertContains($id, $ids, "{$id} is named in the skill");
        }
    }

    /**
     * @return array{0: array<string, string>, 1: string}
     */
    private function parse(string $contents): array
    {
        $contents = str_replace("\r\n", "\n", $contents);
        $this->assertSame(1, preg_match('/^---\n(.*?)\n---\n(.*)$/s', $contents, $match), 'SKILL.md starts with YAML frontmatter');

        $frontmatter = [];
        foreach (explode("\n", $match[1]) as $line) {
            if (preg_match('/^([a-z-]+):\s*(.+)$/', $line, $pair) === 1) {
                $frontmatter[$pair[1]] = trim($pair[2]);
            }
        }

        return [$frontmatter, $match[2]];
    }
}
