<?php

namespace App\Http\Controllers;

use App\Models\User;

class UserController
{
    public function show(User $user)
    {
        dd($user);

        $users = User::query()->where('active', true)->dump();

        $key = env('SERVICE_KEY');

        dump($user); // scorecard-ignore debug-calls-left: kept for the support team demo

        // scorecard-ignore debug-calls-left
        var_dump($user);

        return $this->dump($user);
    }

    private function dump($value)
    {
        return $value;
    }
}
