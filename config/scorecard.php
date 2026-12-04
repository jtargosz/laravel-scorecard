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

];
