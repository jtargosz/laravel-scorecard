<?php

namespace Jtargosz\Scorecard\Console;

/**
 * The code checks keep the calls of every scanned file in memory, which
 * needs more than PHP's default 128 MB on bigger apps (436 MB on Coolify).
 * Like Composer and PHPStan, the commands raise a lower limit; a higher one
 * or -1 is kept.
 */
final class MemoryLimit
{
    public const TARGET = '1G';

    public static function raise(): void
    {
        $current = self::bytes((string) ini_get('memory_limit'));

        if ($current !== -1 && $current < self::bytes(self::TARGET)) {
            @ini_set('memory_limit', self::TARGET);
        }
    }

    public static function bytes(string $value): int
    {
        $value = trim($value);

        if ($value === '' || $value === '-1') {
            return -1;
        }

        $number = (int) $value;

        return match (strtolower(substr($value, -1))) {
            'g' => $number * 1024 ** 3,
            'm' => $number * 1024 ** 2,
            'k' => $number * 1024,
            default => $number,
        };
    }
}
