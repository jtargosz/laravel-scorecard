<?php

/*
 * End of security fixes for each Laravel and PHP version.
 *
 * Sources:
 *   https://laravel.com/docs/13.x/releases#support-policy
 *   https://www.php.net/supported-versions.php
 *
 * Update both lists when a new version comes out and bump verified_at.
 * Versions newer than the last entry count as supported.
 */

return [

    'verified_at' => '2026-11-30',

    'laravel' => [
        9 => ['released' => '2022-02-08', 'security_until' => '2024-02-06'],
        10 => ['released' => '2023-02-14', 'security_until' => '2025-02-04'],
        11 => ['released' => '2024-03-12', 'security_until' => '2026-03-12'],
        12 => ['released' => '2025-02-24', 'security_until' => '2027-02-24'],
        13 => ['released' => '2026-03-17', 'security_until' => '2028-03-17'],
    ],

    'php' => [
        '8.0' => ['released' => '2020-11-26', 'security_until' => '2023-11-26'],
        '8.1' => ['released' => '2021-11-25', 'security_until' => '2025-12-31'],
        '8.2' => ['released' => '2022-12-08', 'security_until' => '2026-12-31'],
        '8.3' => ['released' => '2023-11-23', 'security_until' => '2027-12-31'],
        '8.4' => ['released' => '2024-11-21', 'security_until' => '2028-12-31'],
        '8.5' => ['released' => '2025-11-20', 'security_until' => '2029-12-31'],
        '8.6' => ['released' => '2026-11-19', 'security_until' => '2030-12-31'],
    ],

];
