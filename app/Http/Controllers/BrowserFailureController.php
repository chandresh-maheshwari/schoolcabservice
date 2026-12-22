<?php

namespace App\Http\Controllers;

use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

class BrowserFailureController
{
    public function __invoke(Request $request)
    {
        $kind = $request->input('kind');
        $token = $request->input('page');
        if (!is_string($token) || strlen($token) > 4096 || !in_array($kind, [
            'JavaScript error', 'Unhandled promise rejection', 'Required field missing',
            'Invalid Aadhaar', 'Invalid driving licence', 'File size or dimensions',
            'Invalid file', 'Duplicate email', 'Duplicate mobile', 'Duplicate value',
            'Form validation failed', 'Client operation failed',
        ], true)) return response()->noContent(400);

        try {
            $page = json_decode(Crypt::decryptString($token), true);
        } catch (DecryptException) {
            return response()->noContent(400);
        }
        if (!isset($page['browser_context']['module'], $page['browser_context']['method'])) {
            return response()->noContent(400);
        }
        $context = $page['browser_context'];
        $script = in_array($kind, ['JavaScript error', 'Unhandled promise rejection'], true);
        if ($script) $context['line'] = max(0, $request->integer('line'));
        Log::log($script ? 'error' : 'warning',
            Str::headline($context['module'].' '.$context['method']).' - '.$kind,
            $context + ['exception' => $kind]);
        return response()->noContent();
    }
}
