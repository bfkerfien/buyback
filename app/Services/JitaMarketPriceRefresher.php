<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Throwable;

final class JitaMarketPriceRefresher
{
    public function ensureCurrentPrices(array $typeIds, array $depthsByType = []): void
    {
        $typeIds = $this->normalizeTypeIds($typeIds);
        if (!$typeIds) {
            return;
        }

        $regionId = (string) config('buyback.region_id', '10000002');
        $now = now();
        DB::table('market_price_watchlist')->insertOrIgnore(array_map(fn (int $typeId) => [
            'region_id' => $regionId,
            'type_id' => $typeId,
            'added_at' => $now,
            'created_at' => $now,
            'updated_at' => $now,
        ], $typeIds));

        // Appraisals must never rely on a previously cached market price.
        // Fetch a fresh Jita IV - Moon 4 order book for every required type
        // before the calculator reads the current-price table.
        $result = $this->refreshTypes($typeIds, $depthsByType);
        if ($result['saved'] !== count($typeIds) || $result['failed'] > 0) {
            throw new \RuntimeException(
                'Could not refresh current Jita market prices for every appraisal item. '
                . $result['saved'] . ' of ' . count($typeIds) . ' item types refreshed; '
                . $result['failed'] . ' ESI requests failed. Please retry the appraisal.'
            );
        }
    }

    /** @return array{saved:int,failed:int} */
    public function refreshTypes(array $typeIds, array $depthsByType = []): array
    {
        $typeIds = $this->normalizeTypeIds($typeIds);
        $depthsByType = $this->resolveDepths($typeIds, $depthsByType);
        $saved = 0;
        $failed = 0;

        foreach ($typeIds as $typeId) {
            try {
                $orders = $this->fetchTypeOrders($typeId);
                if ($orders) {
                    $depth = max(1, (int) ($depthsByType[$typeId] ?? 1));
                    $buyOrders = array_values(array_filter($orders, fn (array $order) => $order['is_buy_order']));
                    $sell = null;
                    foreach ($orders as $order) {
                        if (!$order['is_buy_order']) {
                            $sell = $sell === null ? $order['price'] : min($sell, $order['price']);
                        }
                    }
                    // Protect the buyback from thin, inflated top-of-book bids:
                    // count actual remaining buy volume from highest price downward
                    // and use the price of the order containing the depth-th unit.
                    $buy = self::buyPriceAtDepth($buyOrders, $depth);

                    $now = now();
                    app(MarketPriceSnapshotWriter::class)->store([[
                        'type_id' => $typeId,
                        'region_id' => (string) config('buyback.region_id', '10000002'),
                        'source' => 'esi-jita-4-4-depth-' . $depth,
                        'buy_price' => $buy,
                        'sell_price' => $sell,
                        'observed_at' => $now,
                        'created_at' => $now,
                        'updated_at' => $now,
                    ]]);
                    // Do not fall back to a shallower price if the requested depth
                    // is not covered by live Jita buy orders.
                    if ($buy !== null && $buy > 0) {
                        $saved++;
                    }
                }
            } catch (Throwable) {
                $failed++;
            }

            DB::table('market_price_watchlist')
                ->where('region_id', (string) config('buyback.region_id', '10000002'))
                ->where('type_id', $typeId)
                ->update(['last_checked_at' => now(), 'updated_at' => now()]);
        }

        return ['saved' => $saved, 'failed' => $failed];
    }

    private function fetchTypeOrders(int $typeId): array
    {
        $http = Http::withHeaders([
            'User-Agent' => config('buyback.eve_user_agent'),
            'X-Compatibility-Date' => config('buyback.esi_compatibility_date'),
        ])->acceptJson()->timeout(10)->retry(2, 250);

        $regionId = (int) config('buyback.region_id', 10000002);
        $stationId = (int) config('buyback.jita_station_id', 60003760);
        $pages = 1;
        $orders = [];
        for ($page = 1; $page <= $pages; $page++) {
            $response = $http->get("https://esi.evetech.net/latest/markets/{$regionId}/orders/", [
                'order_type' => 'all',
                'type_id' => $typeId,
                'page' => $page,
            ])->throw();
            $pages = min(1000, max(1, (int) $response->header('X-Pages', 1)));
            foreach ($response->json() as $order) {
                if ((int) ($order['location_id'] ?? 0) !== $stationId) continue;
                $price = (float) ($order['price'] ?? 0);
                $volume = (int) ($order['volume_remain'] ?? 0);
                if ($price <= 0 || $volume < 1) continue;
                $orders[] = [
                    'is_buy_order' => (bool) ($order['is_buy_order'] ?? false),
                    'price' => $price,
                    'volume_remain' => $volume,
                ];
            }
            usleep(100000);
        }

        return $orders;
    }

    /**
     * Resolve per-type depth settings for background workers as well as appraisals.
     * Explicit caller values win; otherwise use persisted admin settings and the
     * same mineral/ice/gas defaults used by the appraisal calculator.
     *
     * @param array<int, int> $typeIds
     * @param array<int|string, int> $provided
     * @return array<int, int>
     */
    private function resolveDepths(array $typeIds, array $provided): array
    {
        $storedDepths = DB::table('market_order_depth')
            ->whereIn('type_id', $typeIds)
            ->pluck('buy_depth', 'type_id');

        $resolved = [];
        foreach ($typeIds as $typeId) {
            if (array_key_exists($typeId, $provided)) {
                $resolved[$typeId] = max(1, (int) $provided[$typeId]);
                continue;
            }

            $resolved[$typeId] = max(1, (int) $storedDepths->get($typeId, 2000));
        }

        return $resolved;
    }

    /**
     * Return the marginal buy-order price covering the requested unit depth.
     * Orders are consumed from highest price to lowest; no averaging is used.
     *
     * @param array<int, array{price:float, volume_remain:int}> $buyOrders
     */
    public static function buyPriceAtDepth(array $buyOrders, int $depth): ?float
    {
        $remaining = max(1, $depth);
        usort($buyOrders, fn (array $a, array $b) => $b['price'] <=> $a['price']);

        foreach ($buyOrders as $order) {
            $volume = max(0, (int) ($order['volume_remain'] ?? 0));
            $price = (float) ($order['price'] ?? 0);
            if ($volume < 1 || $price <= 0) {
                continue;
            }

            if ($volume >= $remaining) {
                return $price;
            }

            $remaining -= $volume;
        }

        return null;
    }

    /** @return array<int, int> */
    private function normalizeTypeIds(array $typeIds): array
    {
        return array_values(array_unique(array_filter(array_map('intval', $typeIds), fn (int $id) => $id > 0)));
    }
}
