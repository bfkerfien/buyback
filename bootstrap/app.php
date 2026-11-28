<?php

use App\Jobs\RefreshJitaBuyPrices;
use App\Jobs\RefreshPlanetaryInteractionPrices;
use App\Jobs\RefreshSpecialJitaBuyPrices;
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
    ->withCommands([__DIR__.'/../app/Console/Commands'])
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
        // Full Jita buy-order depth is refreshed hourly by its dedicated queue worker.
        $schedule->job(new RefreshJitaBuyPrices(), 'market-prices')
            ->hourlyAt(5)
            ->onOneServer();

        $schedule->job(new RefreshPlanetaryInteractionPrices(), 'planetary-prices')
            ->cron('*/20 * * * *')
            ->onOneServer();

        $schedule->job(new RefreshSpecialJitaBuyPrices(), 'special-prices')
            ->everyFiveMinutes()
            ->onOneServer();

        // Check only the linked personal character named My Eve Online for
        // newly received personal contracts. This never queries corporation contracts.
        $schedule->command('buyback:notify-incoming-contracts')
            ->everyTwoMinutes()
            ->withoutOverlapping(3);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
    })
    ->create();
