<?php

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->web(append: [
            \App\Http\Middleware\BatasiUmurLogin::class,
            \App\Http\Middleware\CatatAktivitas::class,
            \App\Http\Middleware\HandleInertiaRequests::class,
            \Illuminate\Http\Middleware\AddLinkHeadersForPreloadedAssets::class,
        ]);
        $middleware->validateCsrfTokens(except: [
            'dinas-luar/claim/parse-excel',
        ]);
         $middleware->alias([
            'admin'=>\App\Http\Middleware\Admin::class,
            'hrd'=>\App\Http\Middleware\Hrd::class,
            'head'=>\App\Http\Middleware\Atasan::class,
            'pegawai'=>\App\Http\Middleware\Pegawai::class,
            'inventaris'=>\App\Http\Middleware\InventarisAccess::class,
        ]);

    })
    
    ->withExceptions(function (Exceptions $exceptions): void {
        //
    })->create();
