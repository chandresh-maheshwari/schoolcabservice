<?php

namespace App\Logging;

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
        if (!isset($context['source'])) {
            $request = app()->bound('request') ? request() : null;
            $source = match (true) {
                $request?->is('api/mobile/*', 'api/mobile-auth/*', 'api/subscriptions/*') => 'Mobile App',
                $request?->is('admin/*', 'cms/*', 'dashboard', 'login', 'signin'),
                $request?->routeIs('school.*'),
                in_array('authweb.jwt', $request?->route()?->middleware() ?? [], true) => 'Admin Panel',
                default => 'Laravel',
            };
            $context = ['source' => $source] + $context;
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
