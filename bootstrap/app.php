<?php

use App\Http\Middleware\AdminMiddleware;
use App\Http\Middleware\EnsureAccountActive;
use App\Http\Middleware\RecordWebsiteAnalytics;
use App\Http\Middleware\SetLocale;
use App\Http\Middleware\SiteSettingsMiddleware;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->alias(['admin' => AdminMiddleware::class, 'account.active' => EnsureAccountActive::class]);
        $middleware->web(append: [SetLocale::class, SiteSettingsMiddleware::class, RecordWebsiteAnalytics::class]);
        $middleware->redirectGuestsTo(function (Request $request): string {
            return $request->is('admin') || $request->is('admin/*')
                ? route('admin.login')
                : route('login');
        });
    })
    ->withSchedule(function (Schedule $schedule): void {
        $schedule->command('downloads:cleanup')->everyFiveMinutes()->withoutOverlapping(10);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
    })->create();
