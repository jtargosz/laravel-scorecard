<?php

return [

    'driver' => env('SESSION_DRIVER', 'file'),

    /*
    | The 'secure' => option below sends the cookie over HTTPS only.
    */
    'secure' => env('SESSION_SECURE_COOKIE'),

    'http_only' => true,

    'same_site' => env(
        'SESSION_SAME_SITE',
        'lax'
    ),

];
