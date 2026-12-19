<?php

namespace Jtargosz\Scorecard\Report;

use Jtargosz\Scorecard\Engine\Profile;

/**
 * A flat README badge with the overall score, drawn locally so it works in
 * private repositories. Text widths come from the advance widths of
 * Verdana at 11px, like badge generators use, so the same score always
 * gives the same file.
 */
final class SvgBadge
{
    public const LABEL = 'laravel scorecard';

    /** The label of a package: its score rates the code, not a running app. */
    public const PACKAGE_LABEL = 'laravel scorecard (package)';

    private const PADDING = 10;

    private const HEIGHT = 20;

    /** Lighthouse thresholds: red below 50, orange below 90, green from 90. */
    private const COLORS = [
        'na' => '#9f9f9f',
        'red' => '#e05d44',
        'orange' => '#fe7d37',
        'green' => '#4c1',
    ];

    /** Verdana advance widths in pixels at 11px. */
    private const WIDTHS = [
        ' ' => 3.87, '/' => 4.94, '-' => 4.62, '.' => 3.87, ':' => 4.62, '(' => 4.5, ')' => 4.5,
        '0' => 7.0, '1' => 7.0, '2' => 7.0, '3' => 7.0, '4' => 7.0,
        '5' => 7.0, '6' => 7.0, '7' => 7.0, '8' => 7.0, '9' => 7.0,
        'a' => 6.6, 'b' => 6.85, 'c' => 5.73, 'd' => 6.85, 'e' => 6.55,
        'f' => 3.87, 'g' => 6.85, 'h' => 6.96, 'i' => 3.02, 'j' => 3.84,
        'k' => 6.51, 'l' => 3.02, 'm' => 10.7, 'n' => 6.96, 'o' => 6.68,
        'p' => 6.85, 'q' => 6.85, 'r' => 4.69, 's' => 5.73, 't' => 4.33,
        'u' => 6.96, 'v' => 6.51, 'w' => 9.0, 'x' => 6.51, 'y' => 6.51, 'z' => 5.88,
    ];

    /** Uppercase and anything else not in the table. */
    private const DEFAULT_WIDTH = 7.5;

    public static function labelFor(Profile $profile): string
    {
        return $profile === Profile::Package ? self::PACKAGE_LABEL : self::LABEL;
    }

    public static function color(?int $score): string
    {
        return match (true) {
            $score === null => self::COLORS['na'],
            $score >= 90 => self::COLORS['green'],
            $score >= 50 => self::COLORS['orange'],
            default => self::COLORS['red'],
        };
    }

    public static function textWidth(string $text): float
    {
        $width = 0.0;

        foreach (mb_str_split($text) as $char) {
            $width += self::WIDTHS[$char] ?? self::DEFAULT_WIDTH;
        }

        return $width;
    }

    public static function render(?int $score, string $label = self::LABEL): string
    {
        $value = $score === null ? 'n/a' : (string) $score;

        $labelText = (int) round(self::textWidth($label));
        $valueText = (int) round(self::textWidth($value));
        $labelWidth = $labelText + self::PADDING;
        $valueWidth = $valueText + self::PADDING;
        $width = $labelWidth + $valueWidth;

        $labelX = self::number($labelWidth / 2);
        $valueX = self::number($labelWidth + $valueWidth / 2);
        $title = self::e($label.': '.$value);
        $color = self::color($score);
        $height = self::HEIGHT;
        $labelE = self::e($label);
        $valueE = self::e($value);

        return <<<SVG
<svg xmlns="http://www.w3.org/2000/svg" width="{$width}" height="{$height}" role="img" aria-label="{$title}">
  <title>{$title}</title>
  <linearGradient id="s" x2="0" y2="100%">
    <stop offset="0" stop-color="#bbb" stop-opacity=".1"/>
    <stop offset="1" stop-opacity=".1"/>
  </linearGradient>
  <clipPath id="r">
    <rect width="{$width}" height="{$height}" rx="3" fill="#fff"/>
  </clipPath>
  <g clip-path="url(#r)">
    <rect width="{$labelWidth}" height="{$height}" fill="#555"/>
    <rect x="{$labelWidth}" width="{$valueWidth}" height="{$height}" fill="{$color}"/>
    <rect width="{$width}" height="{$height}" fill="url(#s)"/>
  </g>
  <g fill="#fff" text-anchor="middle" font-family="Verdana,Geneva,DejaVu Sans,sans-serif" text-rendering="geometricPrecision" font-size="11">
    <text x="{$labelX}" y="15" fill="#010101" fill-opacity=".3" textLength="{$labelText}">{$labelE}</text>
    <text x="{$labelX}" y="14" textLength="{$labelText}">{$labelE}</text>
    <text x="{$valueX}" y="15" fill="#010101" fill-opacity=".3" textLength="{$valueText}">{$valueE}</text>
    <text x="{$valueX}" y="14" textLength="{$valueText}">{$valueE}</text>
  </g>
</svg>

SVG;
    }

    private static function number(float $value): string
    {
        return rtrim(rtrim(number_format($value, 1, '.', ''), '0'), '.');
    }

    private static function e(string $text): string
    {
        return htmlspecialchars($text, ENT_QUOTES | ENT_XML1, 'UTF-8');
    }
}
