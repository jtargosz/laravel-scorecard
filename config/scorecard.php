<?php

return [

    /*
    | Environments scored with the production profile. Checks that only make
    | sense on a live server (debug mode, caches, drivers) run only there.
    | You can also force the profile with `php artisan scorecard --production`.
    */
    'production_environments' => ['production'],

    /*
    | Check ids that never run, for example ['config-cached']. Disabled
    | checks do not count towards the score and are listed in the report.
    */
    'disabled' => [],

    /*
    | Directories with your own code, relative to the project root. Code
    | checks read the PHP files and Blade templates in them.
    */
    'paths' => ['app', 'bootstrap', 'config', 'database', 'resources/views', 'routes'],

    /*
    | Directories that are never scanned, relative to the project root, for
    | example 'app/Legacy'. 'vendor' is the root vendor/ directory, not
    | resources/views/vendor.
    */
    'exclude' => ['vendor', 'node_modules', 'storage', 'bootstrap/cache'],

    /*
    | Issues of one check in matching files that the team accepts. Every rule
    | needs a reason; rules without one do not apply. In paths, * matches
    | within a directory and ** across directories. Silenced issues do not
    | count in the score and are listed in the report with the reason.
    | To silence one line, use a "// scorecard-ignore <check>: <reason>" comment.
    */
    'ignore' => [
        // ['check' => 'debug-calls-left', 'path' => 'app/Support/Debug/**', 'reason' => 'debug helpers for the support team'],
    ],

    /*
    | Issues recorded with `php artisan scorecard:baseline`. With
    | `--fail-on=high`, CI fails only on issues that are not in it. The score
    | still counts every issue. Relative to the project root; null disables it.
    */
    'baseline' => 'scorecard-baseline.json',

    /*
    | More {!! !!} output that is HTML by design, on top of what the check
    | already accepts: escaping functions, Laravel's own HTML (pagination
    | links, the component attribute bag, Js::from) and more. A pattern
    | covers one variable, property, array value or call; concatenations and
    | other operators around it are still checked part by part. In patterns,
    | * matches any text without a comma, so markdown(*) matches
    | markdown($post->body).
    */
    'blade_safe_expressions' => [
        // 'markdown(*)',
        // '$page->html',
    ],

];
