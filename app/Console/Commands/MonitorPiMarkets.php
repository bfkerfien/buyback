<?php

namespace App\Console\Commands;

use App\Jobs\MonitorPiMarkets as MonitorPiMarketsJob;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;

class MonitorPiMarkets extends Command
{
    protected $signature = 'buyback:monitor-pi-markets';
    protected $description = 'Queue the dedicated PI market monitor for all configured systems and PI item tiers.';

    public function handle(): int
    {
        if (!Cache::add('pi-market-scan-dispatch-lock', true, now()->addMinutes(20))) {
            $this->line('A PI market scan is already queued or running; skipping this interval.');
            return self::SUCCESS;
        }

        try {
            MonitorPiMarketsJob::dispatch();
        } catch (\Throwable $exception) {
            Cache::forget('pi-market-scan-dispatch-lock');
            throw $exception;
        }
        $this->info('PI market scan queued on the dedicated pi_market worker.');

        return self::SUCCESS;
    }
}
