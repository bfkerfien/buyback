<?php

namespace App\Services\Appraisal;

use Illuminate\Support\Facades\Http;
use Illuminate\Validation\ValidationException;

final class MarketBaitersAppraisalClient
{
    public function appraise(string $inventory, string $pickup = 'BKG-Q2'): array
    {
        try {
            $response = Http::acceptJson()->timeout(35)->post('https://marketbaiters.com/api/v1/appraise', [
                'raw_input' => $inventory,
                'price_type' => 'buy',
                'pickup_system' => $pickup,
                'language' => 'en',
            ]);
        } catch (\Throwable) {
            throw ValidationException::withMessages([
                'inventory' => 'Could not reach MarketBaiters. Try again later.',
            ]);
        }

        if (!$response->successful() || !is_array($response->json('items'))) {
            $detail = $response->json('detail');
            $message = is_string($detail) ? $detail : 'MarketBaiters did not return a readable appraisal.';
            throw ValidationException::withMessages(['inventory' => $message]);
        }

        $items = collect($response->json('items'))
            ->map(function ($item): array {
                $quantity = max(0, (int) ($item['quantity'] ?? 0));
                $payout = isset($item['payout']) ? (float) $item['payout'] : 0.0;

                return [
                    'name' => (string) ($item['name'] ?? ''),
                    'type_id' => isset($item['type_id']) ? (int) $item['type_id'] : null,
                    'quantity' => $quantity,
                    'total_payout' => $payout,
                    'unit_payout' => $quantity > 0 ? $payout / $quantity : null,
                ];
            })
            ->filter(fn (array $item) => $item['name'] !== '' && $item['quantity'] > 0)
            ->groupBy(fn (array $item) => $this->key($item['name']))
            ->map(function ($group): array {
                $item = $group->first();
                $item['quantity'] = $group->sum('quantity');
                $item['total_payout'] = $group->sum('total_payout');
                $item['unit_payout'] = $item['quantity'] > 0
                    ? $item['total_payout'] / $item['quantity']
                    : null;

                return $item;
            })
            ->values()
            ->all();

        if (!$items) {
            throw ValidationException::withMessages([
                'inventory' => 'MarketBaiters returned no recognized appraisal items.',
            ]);
        }

        return $items;
    }

    private function key(string $name): string
    {
        return mb_strtolower(preg_replace('/\s+/', ' ', trim($name)));
    }
}
