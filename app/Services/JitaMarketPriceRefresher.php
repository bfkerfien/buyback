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

        // Appraisals must never rely on a previously cached market price.
        // Fetch a fresh Jita IV - Moon 4 order book for every required type
        // before the calculator reads the current-price table.
        $result = $this->refreshTypes($typeIds, $depthsByType);
        if ($result['saved'] !== count($typeIds) || $result['failed'] > 0) {
            throw new \RuntimeException(
                'Could not refresh current market prices for every requested item. '
                . $result['saved'] . ' of ' . count($typeIds) . ' item types refreshed; '
                . $result['failed'] . ' ESI requests failed. Please retry the refresh.'
            );
        }
    }

    /** @return array{saved:int,failed:int} */
    public function refreshTypes(array $typeIds, array $depthsByType = []): array
    {
        return $this->refreshTypesAtLocation(
            $typeIds,
            (int) config('buyback.region_id', 10000002),
            (int) config('buyback.jita_station_id', 60003760),
            'esi-jita-4-4',
            $depthsByType
        );
    }

    /** Refresh buy/sell prices from one specific NPC station in its market region. */
    public function refreshTypesAtLocation(
        array $typeIds,
        int $regionId,
        int $stationId,
        string $sourcePrefix,
        array $depthsByType = [],
        bool $npcBuyOrdersOnly = false
    ): array {
        $typeIds = $this->normalizeTypeIds($typeIds);
        $depthsByType = $this->resolveDepths($typeIds, $depthsByType);
        $saved = 0;
        $failed = 0;

        foreach ($typeIds as $typeId) {
            try {
                // An empty but successful order-book response is also a null
                // depth result and must be counted by MarketPriceCurrentWriter.
                $orders = $this->fetchTypeOrders($typeId, $regionId, $stationId);
                $depth = max(1, (int) ($depthsByType[$typeId] ?? 1));
                $buyOrders = array_values(array_filter($orders, fn (array $order) =>
                    $order['is_buy_order'] && (!$npcBuyOrdersOnly || self::isNpcMarketOrder((int) ($order['duration'] ?? 0)))
                ));
                $sell = null;
                foreach ($orders as $order) {
                    if (!$order['is_buy_order']) {
                        $sell = $sell === null ? $order['price'] : min($sell, $order['price']);
                    }
                }

                // Count actual remaining buy volume from highest price downward
                // and use the price of the order containing the depth-th unit.
                $buy = self::buyPriceAtDepth($buyOrders, $depth);

                $now = now();
                app(MarketPriceCurrentWriter::class)->store([[
                    'type_id' => $typeId,
                    'region_id' => (string) $regionId,
                    'source' => $sourcePrefix . '-depth-' . $depth,
                    'buy_price' => $buy,
                    'sell_price' => $sell,
                    'observed_at' => $now,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]]);

                if ($buy !== null && $buy > 0) {
                    $saved++;
                }
            } catch (Throwable) {
                // ESI/network failures are not null depth reports and do not
                // increment the depth counter.
                $failed++;
            }

        }

        return ['saved' => $saved, 'failed' => $failed];
    }

    private function fetchTypeOrders(int $typeId, ?int $regionId = null, ?int $stationId = null): array
    {
        $http = Http::withHeaders([
            'User-Agent' => config('buyback.eve_user_agent'),
            'X-Compatibility-Date' => config('buyback.esi_compatibility_date'),
        ])->acceptJson()->timeout(10)->retry(2, 250);

        $regionId = $regionId ?? (int) config('buyback.region_id', 10000002);
        $stationId = $stationId ?? (int) config('buyback.jita_station_id', 60003760);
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
                    'duration' => (int) ($order['duration'] ?? 0),
                ];
            }
            usleep(100000);
        }

        return $orders;
    }

    /**
     * Resolve per-type depth settings for background workers as well as appraisals.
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

    /** NPC-issued market orders have a duration greater than the 90-day player maximum. */
    public static function isNpcMarketOrder(int $durationDays): bool
    {
        return $durationDays > 90;
    }

    /**
     * Return the marginal buy-order price covering the requested unit depth.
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
