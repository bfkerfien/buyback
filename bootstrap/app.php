<?php

use App\Http\Middleware\RequireActiveUser;
use App\Http\Middleware\RequireAdmin;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up'
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->trustProxies(at: '*');
        // This app authenticates through EVE SSO and has no generic "login" route.
        // Send unauthenticated browser requests to the public EVE login endpoint.
        $middleware->redirectGuestsTo(fn () => route('login.eve'));
        $middleware->alias([
            'active' => RequireActiveUser::class,
            'admin' => RequireAdmin::class,
        ]);
    })
    ->withSchedule(function (Schedule $schedule): void {
        // Worker 1 and the PI checker run in their dedicated containers.
        // The ore worker will be wired to worker_ore separately after its behavior is finalized.

        // Ship Buyback has its own slower refresh and never joins the 15-minute set.
        $schedule->command('buyback:refresh-jita-prices --ships')
            ->everyTwoHours()
            ->withoutOverlapping(110);

        // Scan PI markets on a separate queue/worker every five minutes.
        $schedule->command('buyback:monitor-pi-markets')
            ->everyFiveMinutes()
            ->withoutOverlapping(10);

        // Send the daily PI no-buy-order report at 09:00 UTC.
        $schedule->command('buyback:send-pi-market-daily-report')
            ->dailyAt('09:00')
            ->timezone('UTC')
            ->withoutOverlapping(60);

        // Check only the linked personal character named My Eve Online for
        // newly received personal contracts. This never queries corporation contracts.
        $schedule->command('buyback:notify-incoming-contracts')
            ->everyTwoMinutes()
            ->withoutOverlapping(3);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
    })
    ->create();
