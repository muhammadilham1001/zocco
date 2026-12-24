<?php

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\Request;
use App\Http\Middleware\EnsureActiveUser;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware) {
        $middleware->appendToGroup('web', EnsureActiveUser::class);
        $middleware->alias([
            'role' => \App\Http\Middleware\RoleManager::class,
        ]);
        $middleware->validateCsrfTokens(except: ['midtrans/notification']);
    })
    ->withExceptions(function (Exceptions $exceptions) {
        $exceptions->render(function (Throwable $exception, Request $request) {
            if (
                $exception instanceof AuthenticationException
                || $exception instanceof ValidationException
                || $exception instanceof HttpResponseException
            ) {
                return null;
            }

            $status = $exception instanceof HttpExceptionInterface
                ? $exception->getStatusCode()
                : 500;

            if ($status < 400 || $status >= 600) {
                return null;
            }

            if ($request->expectsJson()) {
                return response()->json([
                    'message' => 'Permintaan tidak dapat diproses. Silakan coba kembali.',
                ], $status);
            }

            $view = view()->exists("errors.{$status}")
                ? "errors.{$status}"
                : 'errors.generic';

            return response()->view($view, ['status' => $status], $status);
        });
    })->create();