<?php

namespace Jtargosz\Scorecard\Report;

final class Terminal
{
    /**
     * Box-drawing characters turn into garbage in Windows consoles that are
     * not set to the UTF-8 code page (65001), so fall back to ASCII there.
     */
    public static function supportsUnicode(): bool
    {
        if (PHP_OS_FAMILY !== 'Windows') {
            return true;
        }

        return function_exists('sapi_windows_cp_get') && sapi_windows_cp_get() === 65001;
    }
}
