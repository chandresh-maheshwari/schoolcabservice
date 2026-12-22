<?php

namespace App\Logging;

use Illuminate\Foundation\Http\Events\RequestHandled;
use Illuminate\Http\Request;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Support\ViewErrorBag;
use Symfony\Component\HttpFoundation\JsonResponse;

class RequestFailures
{
    public function recorded(MessageLogged $event): void
    {
        if (app()->bound('request') && in_array($event->level, ['error', 'critical', 'alert', 'emergency'], true)) {
            request()->attributes->set('_failure_logged', true);
        }
    }

    public static function context(Request $request): array
    {
        $route = $request->route();
        $controller = class_basename($route?->getControllerClass() ?: 'App');
        return [
            'module' => Str::replaceEnd('Controller', '', $controller),
            'method' => $route?->getActionMethod() ?: $request->method(),
            'request_url' => '/'.ltrim($route?->uri() ?? '', '/'),
        ];
    }

    public function inspect(RequestHandled $event): void
    {
        $request = $event->request;
        $response = $event->response;
        if (!$request->route() || $request->routeIs('browser.failure')) {
            return;
        }
        if ($request->attributes->get('_failure_logged')) {
            $response->headers->set('Server-Timing', 'scb-failure', false);
            return;
        }
        $status = $response->getStatusCode();
        $issues = [];
        $failed = $status >= 400;
        if ($response instanceof JsonResponse) {
            $data = $response->original ?? null;
            if (!is_array($data)) {
                $data = json_decode($response->getContent(), true);
            }
            if (is_array($data)) {
                $failed = $failed || in_array($data['success'] ?? null, [false, 0, '0', 'false'], true)
                    || (!isset($data['success']) && in_array($data['status'] ?? null, [false, 'error', 'failed', 'fail', 'false'], true))
                    || !empty($data['error']) || !empty($data['errors']);
                if ($failed) {
                    $issues = [$data['errors'] ?? [], $data['message'] ?? '', $data['error'] ?? ''];
                }
            }
        } elseif ($response->isRedirection() && $request->hasSession()) {
            $errors = $request->session()->get('errors');
            if ($errors instanceof ViewErrorBag) {
                foreach ($errors->getBags() as $bag) {
                    $issues[] = $bag->all();
                }
            }
            foreach (['error', 'danger', 'failure'] as $key) {
                if ($request->session()->has($key)) $issues[] = $request->session()->get($key);
            }
            $failed = $failed || !empty($issues);
        }
        if (!$failed) return;
        $response->headers->set('Server-Timing', 'scb-failure', false);

        // Classify messages locally. Values, SQL, file names and raw messages can contain private data.
        $reasons = [];
        array_walk_recursive($issues, static function ($value, $key) use (&$reasons) {
            $text = strtolower($key.' '.(is_string($value) ? $value : ''));
            foreach ([
                'required|mandatory|cannot be blank' => 'Required field missing',
                'already|duplicate|unique' => 'Duplicate value',
                'e-?mail' => 'Email',
                'mobile|phone' => 'Mobile number',
                'aa?dhaa?r' => 'Aadhaar',
                'licen[cs]e' => 'Driving licence',
                'pixels|dimensions|kilobytes|file size|image size|\b[mk]b\b' => 'File size or dimensions',
                'image|upload|file type' => 'File validation',
            ] as $pattern => $label) {
                if (preg_match('/'.$pattern.'/', $text)) $reasons[$label] = true;
            }
        });
        $context = self::context($request);
        $reason = $reasons ? implode(', ', array_keys($reasons)) : match ($status) {
            413 => 'Upload too large', 422 => 'Validation failed',
            default => $status >= 400 ? 'HTTP '.$status : 'Operation rejected',
        };
        Log::log($status >= 500 || ($status < 400 && !$reasons) ? 'error' : 'warning',
            Str::headline($context['module'].' '.$context['method']).' failed - '.$reason,
            $context + ['http_status' => $status, 'exception' => $reason]);
    }
}
