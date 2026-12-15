<?php

namespace Jtargosz\Scorecard\Tests\Unit;

use Jtargosz\Scorecard\Report\SvgBadge;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class SvgBadgeTest extends TestCase
{
    private const SNAPSHOTS = __DIR__.'/../Fixtures/snapshots/';

    /**
     * @return array<string, array{0: int|null, 1: string, 2: string}>
     */
    public static function scores(): array
    {
        return [
            'green' => [100, '#4c1', 'badge-100.svg'],
            'green at 90' => [90, '#4c1', 'badge-90.svg'],
            'orange' => [89, '#fe7d37', 'badge-89.svg'],
            'orange at 50' => [50, '#fe7d37', 'badge-50.svg'],
            'red' => [49, '#e05d44', 'badge-49.svg'],
            'red at 0' => [0, '#e05d44', 'badge-0.svg'],
            'not applicable' => [null, '#9f9f9f', 'badge-na.svg'],
        ];
    }

    /**
     * @dataProvider scores
     */
    #[DataProvider('scores')]
    public function test_badge(?int $score, string $color, string $snapshot): void
    {
        $svg = SvgBadge::render($score);
        $xml = simplexml_load_string($svg);

        $this->assertNotFalse($xml, 'valid XML');
        $this->assertSame($color, SvgBadge::color($score));
        $this->assertStringContainsString('fill="'.$color.'"', $svg);
        $this->assertStringContainsString('aria-label="laravel scorecard: '.($score ?? 'n/a').'"', $svg);

        $path = self::SNAPSHOTS.$snapshot;

        if (! is_file($path) || getenv('UPDATE_SNAPSHOTS')) {
            @mkdir(self::SNAPSHOTS, 0775, true);
            file_put_contents($path, $svg);
            $this->markTestIncomplete("Snapshot {$snapshot} written, review it and run the tests again.");
        }

        $this->assertSame(file_get_contents($path), $svg);
    }

    public function test_the_value_segment_grows_with_the_text(): void
    {
        $this->assertGreaterThan(SvgBadge::textWidth('9'), SvgBadge::textWidth('100'));
        $this->assertSame(21.0, SvgBadge::textWidth('100'));

        preg_match('/<svg[^>]* width="(\d+)"/', SvgBadge::render(100), $wide);
        preg_match('/<svg[^>]* width="(\d+)"/', SvgBadge::render(7), $narrow);

        $this->assertSame(14, (int) $wide[1] - (int) $narrow[1]);
    }
}
