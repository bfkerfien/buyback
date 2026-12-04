<?php

namespace App\Console\Commands;

use App\Jobs\MonitorPiMarkets as MonitorPiMarketsJob;
use Illuminate\Console\Command;

class MonitorPiMarkets extends Command
{
    protected $signature = 'buyback:monitor-pi-markets';
    protected $description = 'Queue the dedicated PI market monitor for all configured systems and PI item tiers.';

    public function handle(): int
    {
        MonitorPiMarketsJob::dispatch();
        $this->info('PI market scan queued on the dedicated pi_market worker.');

        return self::SUCCESS;
    }
}
