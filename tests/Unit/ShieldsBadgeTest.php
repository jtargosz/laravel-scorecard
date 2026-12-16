<?php

namespace Jtargosz\Scorecard\Tests\Unit;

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
}
