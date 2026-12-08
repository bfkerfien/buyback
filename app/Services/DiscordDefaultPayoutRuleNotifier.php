<?php

namespace App\Services;

use Illuminate\Support\Facades\Http;
use RuntimeException;

final class DiscordDefaultPayoutRuleNotifier
{
    public function send(int $typeId, string $typeName): void
    {
        $webhook = (string) app(DiscordWebhookSettings::class)->url('appraisals');
        if ($webhook === '') {
            return;
        }

        $response = Http::asJson()
            ->withoutRedirecting()
            ->timeout(10)
            ->post($webhook, [
                'content' => 'The server automatically created an 80% appraisal payout rule for '
                    . mb_substr($typeName, 0, 256) . ' (type ID ' . $typeId . ').',
                'allowed_mentions' => ['parse' => []],
            ]);

        if (!$response->successful()) {
            throw new RuntimeException('Discord rejected a default payout rule notification with HTTP ' . $response->status() . '.');
        }
    }
}
