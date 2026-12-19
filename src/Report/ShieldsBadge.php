<?php

namespace Jtargosz\Scorecard\Report;

/**
 * The overall score as a shields.io endpoint badge
 * (https://shields.io/badges/endpoint-badge). CI publishes the file, for
 * example on a branch of its own, and the README shows
 * https://img.shields.io/endpoint?url=<raw URL of the file>, so the badge
 * never needs a commit on the main branch. Same label and colors as SvgBadge.
 */
final class ShieldsBadge
{
    /** Shields keeps the badge at most this long; it does not allow less than 300. */
    private const CACHE_SECONDS = 300;

    public static function render(?int $score, string $label = SvgBadge::LABEL): string
    {
        $data = [
            'schemaVersion' => 1,
            'label' => $label,
            'message' => $score === null ? 'n/a' : (string) $score,
            // Shields takes hex colors without the #.
            'color' => ltrim(SvgBadge::color($score), '#'),
            'cacheSeconds' => self::CACHE_SECONDS,
        ];

        return json_encode($data, JsonRenderer::JSON_FLAGS | JSON_THROW_ON_ERROR)."\n";
    }
}
