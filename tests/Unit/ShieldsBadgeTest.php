<?php

namespace Jtargosz\Scorecard\Tests\Unit;

use Jtargosz\Scorecard\Engine\Profile;
use Jtargosz\Scorecard\Report\ShieldsBadge;
use Jtargosz\Scorecard\Report\SvgBadge;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class ShieldsBadgeTest extends TestCase
{
    /**
     * @return array<string, array{0: int|null, 1: string, 2: string}>
     */
    public static function scores(): array
    {
        return [
            'green' => [100, '100', '4c1'],
            'orange' => [89, '89', 'fe7d37'],
            'red' => [49, '49', 'e05d44'],
            'red at 0' => [0, '0', 'e05d44'],
            'not applicable' => [null, 'n/a', '9f9f9f'],
        ];
    }

    /**
     * @dataProvider scores
     */
    #[DataProvider('scores')]
    public function test_the_endpoint_matches_the_svg_badge(?int $score, string $message, string $color): void
    {
        $json = ShieldsBadge::render($score);
        $data = json_decode($json, true);

        // The fields of https://shields.io/badges/endpoint-badge.
        $this->assertSame(['schemaVersion', 'label', 'message', 'color', 'cacheSeconds'], array_keys($data));
        $this->assertSame(1, $data['schemaVersion']);
        $this->assertSame(SvgBadge::LABEL, $data['label']);
        $this->assertSame($message, $data['message']);
        $this->assertSame($color, $data['color']);
        $this->assertSame('#'.$color, SvgBadge::color($score));
        $this->assertGreaterThanOrEqual(300, $data['cacheSeconds'], 'shields ignores less');
        $this->assertStringEndsWith("}\n", $json);
    }

    public function test_a_package_has_its_own_label(): void
    {
        $this->assertSame('laravel scorecard', SvgBadge::labelFor(Profile::Development));
        $this->assertSame('laravel scorecard', SvgBadge::labelFor(Profile::Production));
        $this->assertSame('laravel scorecard (package)', SvgBadge::labelFor(Profile::Package));

        $data = json_decode(ShieldsBadge::render(92, SvgBadge::PACKAGE_LABEL), true);
        $this->assertSame('laravel scorecard (package)', $data['label']);
        $this->assertSame('92', $data['message']);

        $svg = SvgBadge::render(92, SvgBadge::PACKAGE_LABEL);
        $this->assertNotFalse(simplexml_load_string($svg));
        $this->assertStringContainsString('aria-label="laravel scorecard (package): 92"', $svg);

        preg_match('/width="(\d+)"/', SvgBadge::render(92), $plain);
        preg_match('/width="(\d+)"/', $svg, $wide);
        $this->assertGreaterThan((int) $plain[1], (int) $wide[1], 'the longer label makes the badge wider');
    }
}
