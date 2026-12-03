<?php

namespace App\Jobs;

use App\Services\DiscordDefaultPayoutRuleNotifier;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

class SendDiscordDefaultPayoutRuleNotification implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 5;

    public array $backoff = [30, 60, 120, 300];

    public function __construct(public int $typeId, public string $typeName)
    {
    }

    public function handle(DiscordDefaultPayoutRuleNotifier $notifier): void
    {
        $notifier->send($this->typeId, $this->typeName);
    }
}
