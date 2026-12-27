<?php

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Session\TokenMismatchException;
use Symfony\Component\HttpKernel\Exception\HttpException;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware) {
        $middleware->web(append: [
            \App\Http\Middleware\SetLocale::class,
            \App\Http\Middleware\CheckProfileComplete::class,
            \App\Http\Middleware\RestrictAccountantAccess::class,
        ]);

        $middleware->validateCsrfTokens(except: [
            'pesapal/ipn',
            'harakapay/callback',
            'jiunge',
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions) {
        // Gracefully handle 419 / CSRF token mismatches (e.g. Back button or idle tab)
        // by refreshing the token and redirecting back with the user's input intact.
        $handleTokenMismatch = function (Request $request) {
            if ($request->expectsJson()) {
                return response()->json([
                    'message' => 'Session refreshed. Please retry your request.',
                    'csrf_token' => csrf_token(),
                ], 419);
            }

            if ($request->hasSession()) {
                $request->session()->regenerateToken();
            }

            $input = $request->except(['_token', 'password', 'password_confirmation']);
            $fallback = $request->is('jiunge*') ? route('public.register') : route('login');
            $previous = url()->previous();
            $target = ($previous && $previous !== $request->fullUrl()) ? $previous : $fallback;

            return redirect()->to($target)
                ->withInput($input)
                ->with('warning', 'Ukurasa umesasishwa. Tafadhali bonyeza tena kutuma — taarifa zako bado zipo.');
        };

        $exceptions->render(function (TokenMismatchException $e, Request $request) use ($handleTokenMismatch) {
            return $handleTokenMismatch($request);
        });

        $exceptions->render(function (HttpException $e, Request $request) use ($handleTokenMismatch) {
            if ($e->getStatusCode() === 419) {
                return $handleTokenMismatch($request);
            }
            return null;
        });
    })->create();
