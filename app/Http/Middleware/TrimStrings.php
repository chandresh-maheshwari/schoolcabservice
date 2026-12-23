<?php

namespace App\Http\Middleware;

use Illuminate\Foundation\Http\Middleware\TrimStrings as Middleware;

class TrimStrings extends Middleware
{
    protected function shouldSkip($key, $except)
    {
        return preg_match('/^settings\.[^.]+\.(title|message)_template$/', $key)
            || parent::shouldSkip($key, $except);
    }

    /**
     * The names of the attributes that should not be trimmed.
     *
     * @var array<int, string>
     */
    protected $except = [
        'current_password',
        'password',
        'password_confirmation',
    ];
}
