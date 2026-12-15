<?php

namespace App\Support;

use Illuminate\Support\Env;

use function App\Support\Debug\dump;

class Helpers
{
    public static function region(): ?string
    {
        // Env::get() reads .env just like env().
        return Env::get('AWS_REGION');
    }

    public static function show(array $data): void
    {
        // A namespaced dump() imported on purpose is not the debug helper.
        dump($data);
    }
}
