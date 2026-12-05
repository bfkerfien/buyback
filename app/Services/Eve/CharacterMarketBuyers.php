<?php

namespace App\Services\Eve;

use App\Models\EveCharacter;
use Illuminate\Support\Facades\Http;
use RuntimeException;

final class CharacterMarketBuyers
{
    public const WALLET_SCOPE = 'esi-wallet.read_character_wallet.v1';

    public function namesFromLast24Hours(EveCharacter $character): string
    {
        $scopes = $character->scopes ?? [];
        if (is_string($scopes)) $scopes = preg_split('/\\s+/', $scopes, -1, PREG_SPLIT_NO_EMPTY);
        if (!is_array($scopes) || !in_array(self::WALLET_SCOPE, $scopes, true)) {
            throw new RuntimeException('Wallet transaction access has not been authorized for My Eve Online.');
        }

        $token = $this->accessToken($character);
        $cutoff = now()->subHours(24);
        $buyerIds = [];
        $fromId = null;

        // ESI uses from_id pagination for wallet transactions, not page numbers.
        for ($page = 0; $page < 50; $page++) {
            $request = Http::withHeaders([
                'User-Agent' => config('buyback.eve_user_agent'),
                'X-Compatibility-Date' => config('buyback.esi_compatibility_date'),
            ])->withToken($token)->acceptJson()->timeout(25)->retry(2, 400);

            $url = 'https://esi.evetech.net/latest/characters/' . (int) $character->eve_character_id . '/wallet/transactions/';
            $response = $request->get($url, $fromId ? ['from_id' => $fromId] : [])->throw();
            $transactions = $response->json() ?? [];
            if (!$transactions) break;

            $oldestId = null;
            $reachedCutoff = false;
            foreach ($transactions as $transaction) {
                $transactionId = (int) ($transaction['transaction_id'] ?? 0);
                if ($transactionId > 0) $oldestId = $oldestId === null ? $transactionId : min($oldestId, $transactionId);

                $date = isset($transaction['date']) ? \Illuminate\Support\Carbon::parse($transaction['date']) : null;
                if ($date && $date->lt($cutoff)) {
                    $reachedCutoff = true;
                    continue;
                }

                // is_buy=false means this character sold the item; client_id is
                // the counterparty who bought it.
                if (($transaction['is_buy'] ?? true) === false) {
                    $buyerId = (int) ($transaction['client_id'] ?? 0);
                    if ($buyerId > 0) $buyerIds[$buyerId] = true;
                }
            }

            if ($reachedCutoff || $oldestId === null || count($transactions) < 1000) break;
            $fromId = $oldestId;
        }

        if (!$buyerIds) return '';

        $names = [];
        foreach (array_chunk(array_keys($buyerIds), 1000) as $chunk) {
            $resolved = Http::withHeaders([
                'User-Agent' => config('buyback.eve_user_agent'),
                'X-Compatibility-Date' => config('buyback.esi_compatibility_date'),
            ])->acceptJson()->timeout(20)->retry(2, 400)
                ->post('https://esi.evetech.net/latest/universe/names/', $chunk)
                ->throw()->json();

            foreach ($resolved ?? [] as $entry) {
                if (($entry['category'] ?? '') === 'character' && !empty($entry['name'])) {
                    $names[$entry['name']] = true;
                }
            }
        }

        $characterNames = array_keys($names);
        natcasesort($characterNames);
        return implode(', ', $characterNames);
    }

    private function accessToken(EveCharacter $character): string
    {
        if ($character->access_token && $character->token_expires_at && $character->token_expires_at->isFuture()) {
            return $character->access_token;
        }
        if (!$character->refresh_token) {
            throw new RuntimeException('My Eve Online needs to authorize wallet transaction access again.');
        }

        $tokens = Http::asForm()->withBasicAuth(
            (string) config('services.eve.client_id'),
            (string) config('services.eve.client_secret')
        )->post('https://login.eveonline.com/v2/oauth/token', [
            'grant_type' => 'refresh_token',
            'refresh_token' => $character->refresh_token,
        ])->throw()->json();

        $character->forceFill([
            'access_token' => $tokens['access_token'],
            'refresh_token' => $tokens['refresh_token'] ?? $character->refresh_token,
            'token_expires_at' => now()->addSeconds((int) ($tokens['expires_in'] ?? 1200)),
        ])->save();

        return (string) $tokens['access_token'];
    }
}
