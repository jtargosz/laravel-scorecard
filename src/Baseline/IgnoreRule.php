<?php

namespace Jtargosz\Scorecard\Baseline;

/**
 * A rule from the ignore list in config/scorecard.php: issues of one check
 * in files matching a glob are silenced, with a reason.
 *
 * Globs: * matches within one directory, ** across directories, ? one
 * character. Paths are relative to the project root, with forward slashes.
 */
final class IgnoreRule
{
    private string $regex;

    public function __construct(
        public readonly string $check,
        public readonly string $path,
        public readonly string $reason,
    ) {
        $this->regex = self::regex($path);
    }

    public function matches(string $checkId, string $file): bool
    {
        $file = ltrim(str_replace('\\', '/', $file), '/');

        return $checkId === $this->check && preg_match($this->regex, $file) === 1;
    }

    public static function regex(string $glob): string
    {
        $glob = (string) preg_replace('~^\./~', '', ltrim(str_replace('\\', '/', trim($glob)), '/'));
        $regex = '';
        $length = strlen($glob);

        for ($i = 0; $i < $length; $i++) {
            $char = $glob[$i];

            if ($char === '*' && ($glob[$i + 1] ?? '') === '*') {
                if (($glob[$i + 2] ?? '') === '/') {
                    // "**/" also matches no directory at all.
                    $regex .= '(?:.*/)?';
                    $i += 2;
                } else {
                    $regex .= '.*';
                    $i++;
                }
            } elseif ($char === '*') {
                $regex .= '[^/]*';
            } elseif ($char === '?') {
                $regex .= '[^/]';
            } else {
                $regex .= preg_quote($char, '~');
            }
        }

        return '~^'.$regex.'$~';
    }

    /**
     * Valid rules and messages about the invalid ones, which do not apply.
     *
     * @return array{0: list<self>, 1: list<string>}
     */
    public static function fromConfig(mixed $config): array
    {
        if ($config === null || $config === []) {
            return [[], []];
        }

        if (! is_array($config)) {
            return [[], ['The ignore setting in config/scorecard.php must be a list of rules, so it does not apply.']];
        }

        $rules = [];
        $problems = [];

        foreach (array_values($config) as $index => $rule) {
            $number = $index + 1;
            $check = is_array($rule) && is_string($rule['check'] ?? null) ? strtolower(trim($rule['check'])) : '';
            $path = is_array($rule) && is_string($rule['path'] ?? null) ? trim($rule['path']) : '';

            if ($check === '' || $path === '') {
                $problems[] = sprintf("Ignore rule %d in config/scorecard.php needs a 'check' and a 'path', so it does not apply.", $number);

                continue;
            }

            $reason = is_string($rule['reason'] ?? null) ? trim($rule['reason']) : '';

            if ($reason === '') {
                $problems[] = sprintf("Ignore rule %d in config/scorecard.php (%s, %s) has no 'reason', so it does not apply.", $number, $check, $path);

                continue;
            }

            $rules[] = new self($check, $path, $reason);
        }

        return [$rules, $problems];
    }
}
