<?php

use App\Http\Middleware\AuthenticateMobileToken;
use App\Http\Middleware\EnsureEmployeeIsActive;
use App\Http\Middleware\EnsureModuleIsActive;
use App\Http\Middleware\RecordActivity;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->trustProxies(at: '*');
        $middleware->redirectUsersTo(fn () => route('hris.index'));
        $middleware->appendToGroup('web', RecordActivity::class);
        $middleware->appendToGroup('api', RecordActivity::class);
        $middleware->appendToGroup('web', EnsureModuleIsActive::class);
        $middleware->alias([
            'mobile.token' => AuthenticateMobileToken::class,
            'employee.active' => EnsureEmployeeIsActive::class,
            'module' => EnsureModuleIsActive::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
    })->create();
