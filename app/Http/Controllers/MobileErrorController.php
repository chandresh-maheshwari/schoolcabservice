<?php

namespace App\Http\Controllers;

use App\Support\LogModules;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

class MobileErrorController extends Controller
{
    public function store(Request $request)
    {
        try {
            // Device reports are untrusted. Never accept raw log text or client stack traces.
            $data = $request->validate([
                'module' => ['required', 'string', \Illuminate\Validation\Rule::in(LogModules::MOBILE)],
                'kind' => 'required|string|in:network,timeout,format,platform,state,rendering,database,service,unexpected',
                'line' => 'nullable|integer|between:1,999999',
            ]);
            $source = 'Flutter device report';
            $context = [];
            // Diagnostic hint only. DailyFormatter prefers the resolved session role.
            if (!$request->hasHeader('X-Mobile-Error-Key') && in_array($request->input('app_role'), ['driver', 'parent'], true)) {
                $context['actor_type'] = $request->input('app_role');
            }
            if ($request->hasHeader('X-Mobile-Error-Key')) {
                $key = (string) config('services.mobile_error_key');
                abort_if($key === '' || !hash_equals($key, (string) $request->header('X-Mobile-Error-Key')), 403);
                $source = 'Node.js API';
                $context = $request->validate([
                    'operation' => 'required|string|max:128|regex:/\A[a-zA-Z0-9_.-]+\z/',
                    'actor_type' => 'nullable|string|in:parent,driver',
                    'exception' => 'required|string|max:80|regex:/\A[a-zA-Z0-9_.-]+\z/',
                ]);
            }
            $module = Str::ucfirst($data['module']);
            Log::channel('daily')->error("[$source] $module - ".$data['kind'].' error', [
                'source' => $source,
                'module' => $module,
                'line' => isset($data['line']) ? (int) $data['line'] : null,
            ] + $context);

            return response()->noContent();
        } catch (\Throwable $error) {
            report($error);
            throw $error;
        }
    }
}
