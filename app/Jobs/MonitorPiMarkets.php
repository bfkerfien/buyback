<?php

namespace App\Jobs;

use App\Services\PiMarketMonitor;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\Middleware\WithoutOverlapping;
use Illuminate\Support\Facades\Cache;
use Illuminate\Queue\SerializesModels;
use Throwable;

class MonitorPiMarkets implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 1;
    public int $timeout = 900;

    public function __construct()
    {
        $this->onConnection('redis_pi_market')->onQueue('pi_market');
    }

    public function middleware(): array
    {
        return [(new WithoutOverlapping('pi-market-scan'))->expireAfter(960)];
    }

    public function handle(PiMarketMonitor $monitor): void
    {
        try {
            $monitor->scan();
        } finally {
            Cache::forget('pi-market-scan-dispatch-lock');
        }
    }

    public function failed(Throwable $exception): void
    {
        Cache::forget('pi-market-scan-dispatch-lock');
        report($exception);
    }
}
