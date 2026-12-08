<?php

namespace App\Console\Commands;

use App\Services\MarketPriceCurrentWriter;
use App\Services\JitaMarketPriceRefresher;
use App\Services\OreRefinedValueCalculator;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Throwable;

class RefreshJitaPrices extends Command
{
    protected $signature = 'buyback:refresh-jita-prices {type_ids?* : Optional EVE type IDs when refreshing selected items} {--all : Refresh every item with orders at Jita IV - Moon 4} {--worker-pi : Refresh enabled item types in worker_pi} {--worker-ore : Refresh ore/mineral/ice prices and calculate refined ore values} {--ships : Refresh all published ship hulls} {--worker-general : Refresh enabled item types in worker_general} {--worker-npc-price : Refresh Overseer Personal Effects at the configured NPC station}';
    protected $description = 'Fetch Jita market prices and dedicated NPC Price Worker prices from EVE ESI.';

    public function handle(JitaMarketPriceRefresher $refresher): int
    {
        if ((string) config('buyback.eve_user_agent') === '') {
            $this->error('Set EVE_USER_AGENT in the environment before calling ESI.');
            return self::FAILURE;
        }

        $typeIds = array_values(array_unique(array_filter(array_map('intval', $this->argument('type_ids')), fn (int $id) => $id > 0)));

        $modeCount = (int) $this->option('all') + (int) $this->option('worker-pi') + (int) $this->option('worker-ore') + (int) $this->option('ships') + (int) $this->option('worker-general') + (int) $this->option('worker-npc-price');
        if ($modeCount > 1 || ($typeIds && $modeCount > 0)) {
            $this->error('Choose one refresh mode or provide explicit type IDs.');
            return self::FAILURE;
        }

        if (!$this->option('worker-npc-price') && array_intersect($typeIds, range(19400, 19422))) {
            $this->error('Overseer Personal Effects are excluded from Jita pricing. Use --worker-npc-price to refresh their NPC buy prices.');
            return self::FAILURE;
        }

        if ($this->option('worker-npc-price')) {
            if ($typeIds) {
                $this->error('Use --worker-npc-price by itself, without explicit type IDs.');
                return self::FAILURE;
            }

            $npcSdeItems = DB::table('eve_item_types')
                ->where('published', true)
                ->whereIn('type_id', range(19400, 19422))
                ->orderBy('type_id')
                ->get(['type_id', 'type_name']);
            if ($npcSdeItems->isNotEmpty()) {
                $now = now();
                $npcRows = $npcSdeItems->map(fn ($item) => [
                    'type_id' => (int) $item->type_id,
                    'item_name' => $item->type_name,
                    'enabled' => true,
                    'created_at' => $now,
                    'updated_at' => $now,
                ])->all();
                DB::table('worker_npc_price')->upsert($npcRows, ['type_id'], ['item_name', 'updated_at']);
            }

            $npcTypeIds = DB::table('worker_npc_price')
                ->where('enabled', true)
                ->orderBy('type_id')
                ->pluck('type_id')
                ->map(fn ($id) => (int) $id)
                ->all();

            if (count($npcTypeIds) !== 23) {
                $this->error('worker_npc_price must contain all 23 Overseer Personal Effects type IDs. Run buyback:sync-worker-type-lists and verify the imported EVE SDE.');
                return self::FAILURE;
            }

            $lastSuccessfulRun = DB::table('buyback_system_status')
                ->where('status_key', 'npc_price_worker_last_success_at')
                ->value('status_value');
            if ($lastSuccessfulRun && strtotime((string) $lastSuccessfulRun) > now()->subDay()->timestamp) {
                $this->info('NPC Price Worker: daily refresh already completed within the last 24 hours; skipping.');
                return self::SUCCESS;
            }

            $regionId = (int) config('buyback.npc_price_region_id', 10000016);
            $stationId = (int) config('buyback.npc_price_station_id', 60012328);
            $source = (string) config('buyback.npc_price_source', 'esi-vellaine-5-2-concord-bureau');
            $result = $refresher->refreshTypesAtLocation($npcTypeIds, $regionId, $stationId, $source, array_fill_keys($npcTypeIds, 1), true);

            $this->info('NPC Price Worker: saved buy prices for ' . $result['saved'] . ' of ' . count($npcTypeIds)
                . ' Overseer effects at station ' . $stationId . '; ' . $result['failed'] . ' ESI requests failed.');

            if ($result['failed'] === 0 && $result['saved'] === count($npcTypeIds)) {
                $completedAt = now();
                DB::table('buyback_system_status')->updateOrInsert(
                    ['status_key' => 'npc_price_worker_last_success_at'],
                    [
                        'status_value' => $completedAt->toDateTimeString(),
                        'created_at' => $completedAt,
                        'updated_at' => $completedAt,
                    ]
                );
                return self::SUCCESS;
            }

            return self::FAILURE;
        }

        if ($this->option('worker-general')) {
            if ($typeIds) {
                $this->error('Use --worker-general by itself, without explicit type IDs.');
                return self::FAILURE;
            }

            return $this->refreshTypeIds(
                $this->workerGeneralRefreshTypeIds(),
                'worker_general 20-minute market watchlist',
                $refresher
            );
        }

        if ($this->option('worker-ore')) {
            if ($typeIds) {
                $this->error('Use --worker-ore by itself, without explicit type IDs.');
                return self::FAILURE;
            }

            $oreTypeIds = DB::table('worker_ore')
                ->where('enabled', true)
                ->orderBy('type_id')
                ->pluck('type_id')
                ->map(fn ($id) => (int) $id)
                ->all();

            if (!$oreTypeIds) {
                $this->error('No enabled item types are in worker_ore. Synchronize worker lists first.');
                return self::FAILURE;
            }

            // Ore prices are never used to value ore/ice appraisals. Refresh
            // only their refining outputs; the worker publishes each ore's
            // derived refined value separately below.
            $refiningInputTypeIds = DB::table('worker_ore as w')
                ->join('eve_item_types as t', 't.type_id', '=', 'w.type_id')
                ->join('eve_item_groups as g', 'g.group_id', '=', 't.group_id')
                ->where('w.enabled', true)
                ->whereIn('w.type_id', $oreTypeIds)
                ->where('t.published', true)
                ->where('g.category_id', '!=', 25)
                ->orderBy('w.type_id')
                ->pluck('w.type_id')
                ->map(fn ($id) => (int) $id)
                ->all();
            if (!$refiningInputTypeIds) {
                $this->error('No published refining input types are enabled in worker_ore.');
                return self::FAILURE;
            }

            $marketResult = $refresher->refreshTypes($refiningInputTypeIds);
            $valueResult = app(OreRefinedValueCalculator::class)->calculateAndStore($oreTypeIds);
            $this->info('worker_ore: refreshed ' . $marketResult['saved'] . ' of ' . count($refiningInputTypeIds)
                . ' market prices; calculated ' . $valueResult['calculated'] . ' refined ore/ice values; '
                . $valueResult['missing'] . ' ore/ice values missing required recipes or mineral prices; '
                . $marketResult['failed'] . ' ESI requests failed.');

            return $marketResult['failed'] === 0 && $valueResult['missing'] === 0
                ? self::SUCCESS
                : self::FAILURE;
        }

        if ($this->option('ships')) {
            $shipIds = DB::table('eve_item_types as t')
                ->join('eve_item_groups as g', 'g.group_id', '=', 't.group_id')
                ->where('t.published', true)
                ->where('g.category_name', 'Ship')
                ->orderBy('t.type_id')
                ->pluck('t.type_id')->map(fn ($id) => (int) $id)->all();
            return $this->refreshTypeIds($shipIds, '2-hour ship hull set', $refresher);
        }
        if ($this->option('worker-pi')) {
            if ($this->option('all') || $typeIds) {
                $this->error('Use --worker-pi by itself, without --all or explicit type IDs.');
                return self::FAILURE;
            }
            $typeIds = DB::table('worker_pi')
                ->where('enabled', true)
                ->orderBy('type_id')
                ->pluck('type_id')
                ->map(fn ($id) => (int) $id)
                ->all();
            if (!$typeIds) {
                $this->error('No enabled PI item types are in worker_pi. Import PI schematics and synchronize worker lists first.');
                return self::FAILURE;
            }
        }

        if ($this->option('all')) {
            if ($typeIds) {
                $this->error('Use either --all or explicit type IDs, not both.');
                return self::FAILURE;
            }
            return $this->refreshAll();
        }
        if (!$typeIds) {
            $this->error('Supply type IDs or use --all to refresh every item traded at Jita 4-4.');
            return self::FAILURE;
        }

        return $this->refreshTypeIds($typeIds, 'explicit type list', $refresher);
    }

    /**
     * worker_general reads only its dedicated table. Newly appraised items
     * are copied into that list unless they belong to the PI or ore workers.
     *
     * @return array<int, int>
     */
    private function workerGeneralRefreshTypeIds(): array
    {
        $oreTypeIds = DB::table('worker_ore')->pluck('type_id')->map(fn ($id) => (int) $id)->all();
        $piTypeIds = DB::table('worker_pi')->pluck('type_id')->map(fn ($id) => (int) $id)->all();
        $excludedIds = array_fill_keys(array_merge($oreTypeIds, $piTypeIds, range(19400, 19422)), true);
        $now = now();

        $generalRows = DB::table('appraisal_quote_items')
            ->select('type_id', 'type_name')
            ->distinct()
            ->get()
            ->filter(fn ($item) => !isset($excludedIds[(int) $item->type_id]))
            ->map(fn ($item) => [
                'type_id' => (int) $item->type_id,
                'item_name' => $item->type_name,
                'enabled' => true,
                'created_at' => $now,
                'updated_at' => $now,
            ])
            ->values()
            ->all();

        if ($generalRows) {
            DB::table('worker_general')->upsert($generalRows, ['type_id'], ['item_name', 'updated_at']);
        }

        if ($excludedIds) {
            DB::table('worker_general')->whereIn('type_id', array_keys($excludedIds))->delete();
        }

        // Never monitor or refresh Overseer's Personal Effects in worker_general.
        DB::table('worker_general')
            ->whereRaw('LOWER(item_name) LIKE ?', ['%overseer%personal effect%'])
            ->delete();

        return DB::table('worker_general')
            ->where('enabled', true)
            ->whereRaw('LOWER(item_name) NOT LIKE ?', ['%overseer%personal effect%'])
            ->orderBy('type_id')
            ->pluck('type_id')
            ->map(fn ($id) => (int) $id)
            ->all();
    }

    private function refreshTypeIds(array $typeIds, string $label, JitaMarketPriceRefresher $refresher): int
    {
        $typeIds = array_values(array_unique(array_filter(array_map('intval', $typeIds), fn (int $id) => $id > 0)));
        if (!$typeIds) {
            $this->error('No item types found for ' . $label . '. Check the imported EVE SDE and PI schematics.');
            return self::FAILURE;
        }
        $result = $refresher->refreshTypes($typeIds);
        $this->info($label . ': saved prices for ' . $result['saved'] . ' of ' . count($typeIds) . ' types; ' . $result['failed'] . ' failed. Only current prices are retained; historical snapshots are disabled.');
        return $result['failed'] === 0 ? self::SUCCESS : self::FAILURE;
    }

    private function refreshAll(): int
    {
        $this->info('Fetching The Forge market orders and retaining all orders located at Jita IV - Moon 4...');
        $http = Http::withHeaders([
            'User-Agent' => config('buyback.eve_user_agent'),
            'X-Compatibility-Date' => config('buyback.esi_compatibility_date'),
        ])->acceptJson()->timeout(45)->retry(3, 750);

        $regionId = (int) config('buyback.region_id', 10000002);
        $stationId = (int) config('buyback.jita_station_id', 60003760);
        $pages = 1;
        $prices = [];

        try {
            for ($page = 1; $page <= $pages; $page++) {
                $response = $http->get("https://esi.evetech.net/latest/markets/{$regionId}/orders/", [
                    'order_type' => 'all',
                    'page' => $page,
                ])->throw();

                $pages = min(1000, max(1, (int) $response->header('X-Pages', 1)));
                foreach ($response->json() as $order) {
                    if ((int) ($order['location_id'] ?? 0) !== $stationId) continue;
                    $typeId = (int) ($order['type_id'] ?? 0);
                    $price = (float) ($order['price'] ?? 0);
                    $volume = (int) ($order['volume_remain'] ?? 0);
                    if ($typeId < 1 || $price <= 0 || $volume < 1) continue;

                    $isBuy = (bool) ($order['is_buy_order'] ?? false);
                    $prices[$typeId] ??= ['buy_orders' => [], 'sell' => null];
                    if ($isBuy) {
                        $prices[$typeId]['buy_orders'][] = [
                            'price' => $price,
                            'volume_remain' => $volume,
                        ];
                    } else {
                        $prices[$typeId]['sell'] = $prices[$typeId]['sell'] === null ? $price : min($prices[$typeId]['sell'], $price);
                    }
                }
                $this->output->write('.');
                usleep(100000);
            }
        } catch (Throwable $exception) {
            $this->newLine();
            $this->error('ESI market refresh failed: '.$exception->getMessage());
            return self::FAILURE;
        }

        if (!$prices) {
            $this->newLine();
            $this->error('No Jita IV - Moon 4 orders found; refresh was not recorded as successful.');
            return self::FAILURE;
        }

        $priceRows = [];
        $depths = DB::table('market_order_depth')->pluck('buy_depth', 'type_id');
        $oreTypeIds = DB::table('eve_item_types as t')
            ->join('eve_item_groups as g', 'g.group_id', '=', 't.group_id')
            ->where('g.category_id', 25)
            ->whereIn('t.type_id', array_keys($prices))
            ->pluck('t.type_id')->map(fn ($id) => (int) $id)->flip();
        foreach ($prices as $typeId => $price) {
            // Overseer's Personal Effects are priced exclusively by worker_npc_price.
            if ((int) $typeId >= 19400 && (int) $typeId <= 19422) {
                continue;
            }
            if ($oreTypeIds->has((int) $typeId)) {
                continue;
            }
            $depth = max(1, (int) $depths->get($typeId, 2000));
            $priceRows[] = [
                'type_id' => $typeId,
                'source' => 'esi-jita-4-4-depth-' . $depth,
                'buy_price' => JitaMarketPriceRefresher::buyPriceAtDepth($price['buy_orders'], $depth),
                'sell_price' => $price['sell'],
            ];
        }
        foreach (array_chunk($priceRows, 500) as $chunk) $this->storeCurrentPrices($chunk);

        $refreshedAt = now();
        foreach ([
            'jita_full_refresh_at' => $refreshedAt->toDateTimeString(),
            'jita_full_refresh_items' => (string) count($priceRows),
        ] as $key => $value) {
            DB::table('buyback_system_status')->updateOrInsert(
                ['status_key' => $key],
                ['status_value' => $value, 'created_at' => $refreshedAt, 'updated_at' => $refreshedAt]
            );
        }

        $this->newLine();
        $this->info('Saved current Jita IV - Moon 4 prices for '.count($priceRows).' item types across '.$pages.' market pages.');
        return self::SUCCESS;
    }

    private function storeCurrentPrices(array $rows): void
    {
        $now = now();
        $records = array_map(fn (array $row) => [
            'type_id' => $row['type_id'],
            'region_id' => (string) config('buyback.region_id', '10000002'),
            'source' => $row['source'],
            'buy_price' => $row['buy_price'],
            'sell_price' => $row['sell_price'],
            'observed_at' => $now,
            'created_at' => $now,
            'updated_at' => $now,
        ], $rows);
        if ($records) app(MarketPriceCurrentWriter::class)->store($records);
    }
}
