<?php

use Illuminate\Support\Facades\Log;

if (! function_exists('errorLog')) {
    /**
     * Custom error logger
     *
     * @param \Throwable|string $error
     * @return void
     */
    function errorLog($error)
    {
        if ($error instanceof \Throwable) {
            report($error);
        } else {
            Log::error($error);
        }
    }
}
