<?php

use App\Http\Middleware\EnsureActiveRequester;
use App\Http\Middleware\EnsureActiveStaff;
use App\Http\Middleware\EnsureTrueAdmin;
use App\Http\Middleware\RejectDuringSystemRestore;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware) {
        $middleware->append(RejectDuringSystemRestore::class);
        $middleware->alias([
            'staff.active' => EnsureActiveStaff::class,
            'staff.admin' => EnsureTrueAdmin::class,
            'requester.active' => EnsureActiveRequester::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions) {
        //
    })->create();
