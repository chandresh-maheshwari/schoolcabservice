<?php

namespace App\Exceptions;

use Illuminate\Foundation\Exceptions\Handler as ExceptionHandler;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Throwable;

class Handler extends ExceptionHandler
{
    /**
     * A list of the exception types that are not reported.
     *
     * @var array<int, class-string<Throwable>>
     */
    protected $dontReport = [
        //
    ];

    /**
     * A list of the inputs that are never flashed for validation exceptions.
     *
     * @var array<int, string>
     */
    protected $dontFlash = [
        'current_password',
        'password',
        'password_confirmation',
    ];

    /**
     * Register the exception handling callbacks for the application.
     *
     * @return void
     */
    public function register()
    {
        $this->dontReportDuplicates();

        $this->reportable(function (Throwable $e) {
            $route = app()->bound('request') ? request()->route() : null;
            $controller = $route?->getControllerClass();
            $controller = $controller ? class_basename($controller) : null;
            $method = $controller ? $route->getActionMethod() : null;
            $source = $controller
                ? Str::headline(Str::beforeLast($controller, 'Controller')).' '.Str::lower(Str::headline($method))
                : basename($e->getFile());
            $message = $source.' failed';
            $description = match (true) {
                $e instanceof \PDOException && in_array($e->errorInfo[1] ?? $e->getCode(), [1045, 1049, 2002, 2003, 2006], true) => 'Database connection failed',
                $e instanceof \Illuminate\Database\QueryException => 'Database query failed',
                $e instanceof \PDOException => 'Database operation failed',
                $e instanceof \Illuminate\Http\Client\ConnectionException => 'External service connection failed',
                $e::class === \Exception::class && str_starts_with($e->getFile(), app_path().DIRECTORY_SEPARATOR) => $e->getMessage(),
                default => Str::headline(class_basename($e)),
            };

            // Only substitute numeric identifiers. Leave tokens and other path values masked.
            $url = $route ? '/'.ltrim($route->uri(), '/') : null;
            $parameters = $route?->hasParameters() ? $route->originalParameters() : [];
            foreach ($parameters as $key => $value) {
                if (preg_match('/^(?:id|\w+_id)$/i', $key) && ctype_digit((string) $value)) {
                    $url = str_replace(['{'.$key.'}', '{'.$key.'?}'], $value, $url);
                }
            }

            // Do not trigger a new authentication lookup while reporting a failure.
            $userId = $route ? rescue(fn () => Auth::hasUser() ? Auth::id() : null, null, false) : null;
            $context = [
                'module' => $controller ? Str::beforeLast($controller, 'Controller') : pathinfo($e->getFile(), PATHINFO_FILENAME),
                'controller' => $controller,
                'method' => $method,
                'file' => basename($e->getFile()),
                'line' => $e->getLine(),
                'user_id' => $userId,
                'request_url' => $url,
                'exception' => $description,
                'exception_class' => $e::class,
                'code' => $e->getCode(),
                'stack_trace' => array_map(static fn ($frame) => array_intersect_key(
                    $frame, array_flip(['file', 'line', 'class', 'type', 'function'])
                ), $e->getTrace()),
            ];

            Log::log($this->mapLogLevel($e), $message, $context);

            return false;
        });
    }
}
