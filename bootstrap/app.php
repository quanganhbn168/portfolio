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
        $middleware->redirectGuestsTo(fn (): string => url('/admin/login'));
        // GTranslate lưu ngôn ngữ đã chọn trong cookie googtrans, trình duyệt tự đọc nên không mã hoá.
        $middleware->encryptCookies(except: ['googtrans']);
    })
    ->withExceptions(function (Exceptions $exceptions) {
        //
    })->create();
