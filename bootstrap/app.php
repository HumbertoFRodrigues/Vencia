<?php

use App\Http\Middleware\CabecalhosDeSeguranca;
use App\Http\Middleware\CorrerTarefasEmFalta;
use App\Http\Middleware\DominioDaConta;
use App\Http\Middleware\TerminarSessaoInactiva;
use App\Support\AlertaErro;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Exceptions\ThrottleRequestsException;
use Illuminate\Http\Request;

require __DIR__.'/versao.php';
require __DIR__.'/extensoes.php';

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->prepend(DominioDaConta::class);
        $middleware->append(CabecalhosDeSeguranca::class);
        // Runs the daily tasks after a visit when the server has no cron jobs (see the class).
        $middleware->web(append: [TerminarSessaoInactiva::class, CorrerTarefasEmFalta::class]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        // Unexpected errors (not 404s, validation, etc. — those are never "reported") are emailed to the empresa.
        $exceptions->report(fn (Throwable $e) => AlertaErro::notificar($e));

        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );

        // The `throttle:login` route middleware (routes/web.php) is a coarse
        // per-IP backstop behind the precise per-email+IP throttle already
        // handled inside LoginController/ForgotPasswordController/
        // ResetPasswordController. It should essentially never fire in
        // practice, but if it does, redirect back with the same friendly
        // pt-PT message instead of letting a raw 429 exception page render.
        $exceptions->render(function (ThrottleRequestsException $e, Request $request) {
            if ($request->expectsJson()) {
                return null;
            }

            $seconds = (int) ($e->getHeaders()['Retry-After'] ?? 60);

            return back()
                ->withErrors(['email' => trans('auth.throttle', ['seconds' => $seconds])])
                ->onlyInput('email');
        });
    })->create();
