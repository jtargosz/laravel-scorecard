<?php

namespace Jtargosz\Scorecard\Baseline;

use Jtargosz\Scorecard\Checks\Issue;

/**
 * Stable id of one issue. It ignores line numbers, line endings and the
 * directory separator, so moving code around or switching between Windows
 * and Linux keeps the same fingerprint.
 */
final class Fingerprint
{
    /**
     * @param  list<Issue>  $issues
     * @return list<string> one fingerprint per issue, same order
     */
    public static function forIssues(string $checkId, array $issues): array
    {
        $seen = [];
        $fingerprints = [];

        foreach ($issues as $issue) {
            $subject = $checkId."\n".self::subject($issue);
            $seen[$subject] = ($seen[$subject] ?? 0) + 1;

            // The occurrence number tells identical issues in one file apart.
            $fingerprints[] = sha1($subject."\n".$seen[$subject]);
        }

        return $fingerprints;
    }

    private static function subject(Issue $issue): string
    {
        if ($issue->file !== null) {
            $file = str_replace('\\', '/', $issue->file);

            return 'file:'.$file."\n".self::normalize($issue->snippet ?? $issue->message);
        }

        if ($issue->configKey !== null) {
            return 'config:'.$issue->configKey;
        }

        return 'message:'.self::normalize($issue->message);
    }

    private static function normalize(string $text): string
    {
        return trim((string) preg_replace('/\s+/', ' ', $text));
    }
}
