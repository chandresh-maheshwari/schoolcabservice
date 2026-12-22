<?php

namespace App\Logging;

use App\Support\ActivityContext;
use Illuminate\Support\Facades\Auth;
use Monolog\Formatter\LineFormatter;
use Monolog\LogRecord;

class DailyFormatter extends LineFormatter
{
    public function format(LogRecord $record): string
    {
        $lines = [
            sprintf('[%s] %s.%s', $record->datetime->format('Y-m-d H:i:s'), $record->channel, $record->level->getName()),
            'Message: '.$this->stringify($record->message),
        ];

        $context = $record->context + $record->extra;
        $request = app()->bound('request') ? request() : null;
        if (!isset($context['source'])) {
            $source = match (true) {
                $request?->attributes->has('current_school'), $request?->route('schoolSlug') !== null => 'School Panel',
                in_array('authweb.jwt', $request?->route()?->middleware() ?? [], true) => 'Admin Panel',
                $request?->is('api/mobile/*', 'api/mobile-auth/*', 'api/subscriptions/*') => 'Mobile App',
                $request?->is('admin/*', 'cms/*', 'dashboard', 'login', 'signin'),
                $request?->routeIs('school.*') => 'Admin Panel',
                default => 'Laravel',
            };
            $context = ['source' => $source] + $context;
        }
        // Logging must still work when authentication or the database failed.
        try {
            if ($request && $context['source'] === 'Admin Panel' && Auth::hasUser()) {
                $actor = Auth::user();
                if ((int) $actor->role_id === 12 || ($actor->relationLoaded('role') && $actor->isSchool())) {
                    $context['source'] = 'School Panel';
                }
            }
            if ($request && in_array($context['source'], ['Mobile App', 'Flutter device report', 'Mobile API (Laravel)'], true)) {
                $role = ActivityContext::mobileActor($request)['actor_type'] ?? null;
                if (in_array($role, ['parent', 'driver'], true)) $context['actor_type'] = $role;
            }
        } catch (\Throwable) {
            // Retain the original source without making another log request.
        }
        $trace = $context['stack_trace'] ?? null;
        unset($context['stack_trace']);
        foreach ($context as $key => $value) {
            $label = ucwords(str_replace('_', ' ', (string) $key));
            $label = strtr($label, [' Id' => ' ID', ' Url' => ' URL']);
            if ($value instanceof \Throwable) {
                $trace = $value->getTrace();
                $value = $value::class.' at '.basename($value->getFile()).':'.$value->getLine();
            }
            $lines[] = $this->stringify($label).': '.$this->stringify($value ?? 'N/A');
        }

        if (is_array($trace)) {
            $lines[] = 'Stack Trace:';
            foreach ($trace as $index => $frame) {
                // Never include function arguments, request bodies or SQL bindings.
                $file = isset($frame['file']) ? str_replace(base_path().DIRECTORY_SEPARATOR, '', $frame['file']) : '[internal]';
                $call = ($frame['class'] ?? '').($frame['type'] ?? '').($frame['function'] ?? '');
                $lines[] = $this->stringify(sprintf('  #%d %s:%s  %s()', $index, $file, $frame['line'] ?? '?', $call));
            }
            if (!$trace) {
                $lines[] = '  No caller frames';
            }
        }

        return implode(PHP_EOL, $lines).PHP_EOL.PHP_EOL;
    }
}
