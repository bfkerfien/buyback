<?php

namespace App\\Services;

use Illuminate\\Support\\Facades\\DB;

final class MarketPriceCurrentWriter
{
    /**
     * Write current Jita prices without retaining historical price or order-book
     * snapshots. A successful response without enough buy volume increments the
     * consecutive null counter while preserving the last usable buy price.
     *
     * @param array<int, array<string, mixed>> $records
     */
    public function store(array $records): void
    {
        foreach (array_chunk($records, 500) as $chunk) {
            DB::transaction(function () use ($chunk): void {
                $latestRecords = collect($chunk)
                    ->groupBy(fn (array $row) => $row['region_id'] . "\\0" . $row['type_id'] . "\\0" . $row['source'])
                    ->map(fn ($group) => $group->last())
                    ->values();

                $now = now();

                foreach ($latestRecords as $row) {
                    $key = [
                        'region_id' => (string) $row['region_id'],
                        'type_id' => (int) $row['type_id'],
                        'source' => (string) $row['source'],
                    ];

                    $buyPrice = $row['buy_price'] ?? null;
                    if ($buyPrice === null || (float) $buyPrice <= 0) {
                        DB::table('market_price_current')->insertOrIgnore($key + [
                            'created_at' => $now,
                            'updated_at' => $now,
                        ]);

                        DB::table('market_price_current')
                            ->where($key)
                            ->increment('buy_depth_null_count', 1, ['updated_at' => $now]);
                    } else {
                        DB::table('market_price_current')->upsert([[
                            ...$key,
                            'buy_price' => $buyPrice,
                            'buy_observed_at' => $row['observed_at'] ?? $now,
                            'buy_depth_null_count' => 0,
                            'created_at' => $now,
                            'updated_at' => $now,
                        ]], ['region_id', 'type_id', 'source'], [
                            'buy_price',
                            'buy_observed_at',
                            'buy_depth_null_count',
                            'updated_at',
                        ]);
                    }

                    $sellPrice = $row['sell_price'] ?? null;
                    if ($sellPrice !== null && (float) $sellPrice > 0) {
                        DB::table('market_price_current')->upsert([[
                            ...$key,
                            'sell_price' => $sellPrice,
                            'sell_observed_at' => $row['observed_at'] ?? $now,
                            'created_at' => $now,
                            'updated_at' => $now,
                        ]], ['region_id', 'type_id', 'source'], [
                            'sell_price',
                            'sell_observed_at',
                            'updated_at',
                        ]);
                    }
                }
            });
        }
    }
}
