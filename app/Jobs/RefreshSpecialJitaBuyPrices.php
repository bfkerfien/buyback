<?php

namespace App\Jobs;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Artisan;
use RuntimeException;

final class RefreshSpecialJitaBuyPrices implements ShouldQueue, ShouldBeUnique
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 1;
    public int $timeout = 900;
    public int $uniqueFor = 275;

    public function uniqueId(): string
    {
        return 'jita-special-buy-five-minute';
    }

    public function handle(): void
    {
        $exitCode = Artisan::call('buyback:refresh-jita-prices', ['--special' => true]);

        if ($exitCode !== 0) {
            $output = trim(Artisan::output());
            throw new RuntimeException(
                'Five-minute special Jita buy-price refresh failed.'
                . ($output !== '' ? ' ' . mb_substr($output, -1000) : '')
            );
        }
    }
}
