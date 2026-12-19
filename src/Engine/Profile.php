<?php

namespace Jtargosz\Scorecard\Engine;

enum Profile: string
{
    case Production = 'production';
    case Development = 'development';

    /** The code of a Composer package, not a running app. */
    case Package = 'package';
}
