<?php

namespace Jtargosz\Scorecard\Code;

use Closure;

/**
 * Comments that silence one issue:
 *
 *     dd($user); // scorecard-ignore debug-calls-left: shown in the support demo
 *
 *     // scorecard-ignore debug-calls-left: shown in the support demo
 *     dd($user);
 *
 *     {{-- scorecard-ignore debug-calls-left: shown in the support demo --}}
 *
 * The reason after the colon is required. A comment without it does not
 * silence anything and is reported as a note.
 */
final class Suppressions
{
    private const PATTERN = '~(?://|#|/\*|\{\{--)\s*scorecard-ignore\s+([a-z0-9-]+(?:\s*,\s*[a-z0-9-]+)*)(.*)$~i';

    /** @var array<string, list<string>|null> */
    private array $files = [];

    /** @var array<string, true> */
    private array $reported = [];

    /**
     * @param  (Closure(string): void)|null  $note
     */
    public function __construct(
        private string $root,
        private ?Closure $note = null,
    ) {
        $this->root = rtrim(str_replace('\\', '/', $root), '/');
    }

    /**
     * The reason an issue at this line is silenced, or null.
     */
    public function reasonFor(string $checkId, string $file, int $line): ?string
    {
        $lines = $this->lines($file);

        if ($lines === null) {
            return null;
        }

        foreach ([$line, $line - 1] as $number) {
            $parsed = self::parse($lines[$number - 1] ?? '');

            if ($parsed === null || ! in_array($checkId, $parsed['ids'], true)) {
                continue;
            }

            if ($parsed['reason'] !== '') {
                return $parsed['reason'];
            }

            $this->noteOnce(sprintf(
                '%s:%d: scorecard-ignore %s has no reason, so it does not silence anything. Add one after a colon.',
                $file,
                $number,
                $checkId
            ));
        }

        return null;
    }

    /**
     * @return array{ids: list<string>, reason: string}|null
     */
    public static function parse(string $line): ?array
    {
        if (preg_match(self::PATTERN, $line, $match) !== 1) {
            return null;
        }

        $ids = array_map('trim', explode(',', strtolower($match[1])));
        $rest = (string) preg_replace('~\s*(\*/|--\}\})\s*$~', '', trim($match[2]));
        $reason = str_starts_with($rest, ':') ? trim(substr($rest, 1)) : '';

        return ['ids' => $ids, 'reason' => $reason];
    }

    /**
     * @return list<string>|null
     */
    private function lines(string $file): ?array
    {
        if (! array_key_exists($file, $this->files)) {
            $path = preg_match('~^([a-z]:)?/~i', $file) === 1 ? $file : $this->root.'/'.$file;
            $contents = is_file($path) ? @file_get_contents($path) : false;
            $this->files[$file] = $contents === false ? null : explode("\n", SourceFile::normalize($contents));
        }

        return $this->files[$file];
    }

    private function noteOnce(string $message): void
    {
        if ($this->note !== null && ! isset($this->reported[$message])) {
            $this->reported[$message] = true;
            ($this->note)($message);
        }
    }
}
