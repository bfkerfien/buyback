<?php

namespace App\Http\Controllers;

use App\Models\EveCharacter;
use App\Jobs\MonitorPiMarkets;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Cache;
use Illuminate\View\View;

class PiMarketController extends Controller
{
    private const STRUCTURE_REQUIRED_SCOPES = [
        'esi-markets.structure_markets.v1',
        'esi-universe.read_structures.v1',
    ];

    public function index(): View
    {
        $systems = DB::table('pi_market_system_scans')->orderBy('system_name')->get();
        $characters = collect(['My Eve Online', 'Turaneau'])->map(function (string $name) {
            $character = EveCharacter::where('name', $name)->first();
            $scopes = $character?->scopes ?? [];
            if (is_string($scopes)) $scopes = preg_split('/\s+/', $scopes, -1, PREG_SPLIT_NO_EMPTY);
            $missing = array_values(array_diff(self::STRUCTURE_REQUIRED_SCOPES, is_array($scopes) ? $scopes : []));

            return [
                'name' => $name,
                'linked' => (bool) $character,
                'missing_scopes' => $missing,
                'ready' => $character && !$missing,
                'character_id' => $character?->eve_character_id,
            ];
        });

        $items = DB::table('worker_pi as watch')
            ->join('eve_item_types as type', 'type.type_id', '=', 'watch.type_id')
            ->join('eve_item_groups as item_group', 'item_group.group_id', '=', 'type.group_id')
            ->where('watch.enabled', true)
            ->where('type.published', true)
            ->orderBy('type.type_name')
            ->get(['type.type_id', 'type.type_name', 'item_group.group_name']);

        $tiers = ['P1' => [], 'P2' => [], 'P3' => [], 'P4' => []];
        foreach ($items as $item) {
            $group = mb_strtolower($item->group_name);
            $tier = match (true) {
                str_contains($group, 'basic') => 'P1',
                str_contains($group, 'refined') => 'P2',
                str_contains($group, 'specialized') => 'P3',
                str_contains($group, 'advanced') => 'P4',
                default => null,
            };
            if ($tier) $tiers[$tier][] = ['type_id' => (int) $item->type_id, 'name' => $item->type_name];
        }

        $allIds = $items->pluck('type_id')->map(fn ($id) => (int) $id)->all();
        $systemIds = $systems->pluck('system_id')->filter()->map(fn ($id) => (int) $id)->all();
        $allOrders = DB::table('pi_market_orders')
            ->whereIn('type_id', $allIds ?: [0])
            ->whereIn('system_id', $systemIds ?: [0])
            ->get();
        $orderGroups = $allOrders->groupBy(fn ($order) => $order->system_id . ':' . $order->type_id);
        $ordersByType = $allOrders->groupBy('type_id');

        $market = [];
        foreach ($tiers as $tier => $tierItems) {
            foreach ($tierItems as $item) {
                foreach ($systems as $system) {
                    $orders = $orderGroups->get((int) $system->system_id . ':' . $item['type_id'], collect());
                    // Database drivers may hydrate BOOLEAN columns as 0/1 integers
                    // or strings. Normalize explicitly so sell orders are not lost
                    // by a strict boolean comparison in the collection filter.
                    // Buy orders can cover neighboring systems. Compare every
                    // monitored order against this target system using its EVE
                    // market range, rather than only the system where it is issued.
                    $buys = ($ordersByType->get($item['type_id'], collect()))
                        ->filter(fn ($order) => (int) $order->is_buy_order === 1
                            && $this->orderCoversSystem($order, $system));
                    $sells = $orders->filter(fn ($order) => (int) $order->is_buy_order === 0);
                    $bestBuy = $buys->sortByDesc('price')->first();
                    $hasOwnBuy = $buys->contains(fn ($order) => (bool) $order->is_own_order);
                    $buyOwnership = !$bestBuy
                        ? 'none'
                        : ((bool) $bestBuy->is_own_order ? 'own_best' : ($hasOwnBuy ? 'own_outbid' : 'market'));
                    $bestSell = $sells->sortBy('price')->first();
                    $market[$tier][$item['type_id']][$system->system_name] = [
                        'buy' => $bestBuy ? (float) $bestBuy->price : null,
                        'buy_ownership' => $buyOwnership,
                        'buy_count' => $buys->count(),
                        'buy_volume' => (int) $buys->sum('volume_remain'),
                        'sell' => $bestSell ? (float) $bestSell->price : null,
                        'sell_ownership' => $bestSell && (bool) $bestSell->is_own_order ? 'own_best' : 'market',
                        'sell_count' => $sells->count(),
                        'sell_volume' => (int) $sells->sum('volume_remain'),
                    ];
                }
            }
        }

        return view('admin.pi-market', [
            'systems' => $systems,
            'characters' => $characters,
            'tiers' => $tiers,
            'market' => $market,
            'orderUrl' => route('admin.pi-market.orders', ['systemId' => '__SYSTEM__', 'typeId' => '__TYPE__']),
        ]);
    }

    /**
     * Determine whether a market buy order can be used in the requested system.
     * EVE order ranges are measured in shortest-route jumps from the order's
     * system, except "region", which covers the entire region.
     */
    private function orderCoversSystem(object $order, object $targetSystem): bool
    {
        $originSystemId = (int) $order->system_id;
        $targetSystemId = (int) $targetSystem->system_id;
        if ($originSystemId === $targetSystemId) return true;

        $range = mb_strtolower(trim((string) ($order->order_range ?? 'station')));
        if ($range === 'region') {
            $origin = DB::table('pi_market_system_scans')->where('system_id', $originSystemId)->first(['region_id']);
            return $origin && (int) $origin->region_id === (int) $targetSystem->region_id;
        }

        if ($range === 'station' || $range === 'solarsystem' || !ctype_digit($range)) {
            return false;
        }

        $maxJumps = (int) $range;
        if ($maxJumps < 1) return false;

        $jumps = Cache::remember(
            'pi-market-route-jumps:' . $originSystemId . ':' . $targetSystemId,
            now()->addHours(6),
            function () use ($originSystemId, $targetSystemId): ?int {
                try {
                    $route = Http::withHeaders([
                        'User-Agent' => config('buyback.eve_user_agent'),
                        'X-Compatibility-Date' => config('buyback.esi_compatibility_date'),
                    ])->acceptJson()->timeout(15)->retry(1, 300)
                        ->get("https://esi.evetech.net/latest/route/{$originSystemId}/{$targetSystemId}/", [
                            'flag' => 'shortest',
                        ])->throw()->json();

                    return is_array($route) && count($route) > 0 ? count($route) - 1 : null;
                } catch (\\Throwable) {
                    return null;
                }
            }
        );

        return $jumps !== null && $jumps <= $maxJumps;
    }

    public function refresh(): JsonResponse
    {
        if (Cache::has('pi-market-scan-dispatch-lock')) {
            $activeScan = DB::table('pi_market_system_scans')
                ->where('status', 'running')
                ->where('scanned_at', '>=', now()->subMinutes(20))
                ->exists();

            if ($activeScan) {
                return response()->json(['message' => 'A PI market scan is actively running. Please wait for it to finish.'], 409);
            }

            // A dispatch lock without a recent running scan is stale (for example,
            // a queued job whose worker was unavailable). Allow a manual retry.
            Cache::forget('pi-market-scan-dispatch-lock');
        }

        if (!Cache::add('pi-market-scan-dispatch-lock', true, now()->addMinutes(20))) {
            return response()->json(['message' => 'A PI market scan is being queued. Try again in a few seconds.'], 409);
        }

        try {
            MonitorPiMarkets::dispatch();
        } catch (\Throwable $exception) {
            Cache::forget('pi-market-scan-dispatch-lock');
            throw $exception;
        }

        return response()->json(['message' => 'PI market scan queued on the dedicated PI worker.']);
    }

    public function orders(int $systemId, int $typeId): JsonResponse
    {
        $system = DB::table('pi_market_system_scans')->where('system_id', $systemId)->first();
        abort_unless($system, 404, 'Monitored system not found.');
        $item = DB::table('eve_item_types')->where('type_id', $typeId)->first(['type_id', 'type_name']);
        abort_unless($item, 404, 'PI item not found.');

        $regionId = (int) $system->region_id;
        abort_unless($regionId > 0, 503, 'The monitored system region has not been resolved yet.');

        $client = Http::withHeaders([
            'User-Agent' => config('buyback.eve_user_agent'),
            'X-Compatibility-Date' => config('buyback.esi_compatibility_date'),
        ])->acceptJson()->timeout(25)->retry(2, 400);

        $orders = [];
        $pages = 1;
        for ($page = 1; $page <= $pages; $page++) {
            $response = $client->get("https://esi.evetech.net/latest/markets/{$regionId}/orders/", [
                'order_type' => 'all',
                'type_id' => $typeId,
                'page' => $page,
            ])->throw();
            $pages = min(1000, max(1, (int) $response->header('X-Pages', 1)));
            foreach ($response->json() ?? [] as $order) $orders[] = $order;
        }

        $systemIds = array_values(array_unique(array_filter(array_map(fn ($order) => (int) ($order['system_id'] ?? 0), $orders))));
        $locationIds = array_values(array_unique(array_filter(array_map(fn ($order) => (int) ($order['location_id'] ?? 0), $orders), fn ($id) => $id > 0 && $id < 1000000000000)));
        $names = [];
        foreach ([$systemIds, $locationIds] as $ids) {
            foreach (array_chunk($ids, 1000) as $chunk) {
                try {
                    $named = $client->post('https://esi.evetech.net/latest/universe/names/', $chunk)->throw()->json();
                    foreach ($named ?? [] as $entry) {
                        if (isset($entry['id'], $entry['name'])) $names[(int) $entry['id']] = (string) $entry['name'];
                    }
                } catch (\Throwable) {
                    // Keep numeric fallbacks if ESI cannot resolve a location.
                }
            }
        }

        $ownOrderIds = DB::table('pi_market_orders')
            ->where('type_id', $typeId)->where('is_own_order', true)
            ->pluck('order_id')->map(fn ($id) => (int) $id)->all();
        $own = array_fill_keys($ownOrderIds, true);
        $regional = collect($orders)->map(function ($order) use ($names, $own) {
            $order['system_name'] = $names[(int) ($order['system_id'] ?? 0)] ?? 'Unknown system';
            $order['location_name'] = $names[(int) ($order['location_id'] ?? 0)] ?? ('Location #' . (int) ($order['location_id'] ?? 0));
            $order['is_own_order'] = isset($own[(int) ($order['order_id'] ?? 0)]);
            return $order;
        });

        // Supplement the public regional book with player-structure orders already
        // observed in the monitored Branch systems by the existing character access.
        $structureOrders = DB::table('pi_market_orders')
            ->where('type_id', $typeId)
            ->where('location_type', 'structure')
            ->whereIn('system_id', DB::table('pi_market_system_scans')->where('region_id', $regionId)->select('system_id'))
            ->get();
        $regionalIds = $regional->pluck('order_id')->map(fn ($id) => (int) $id)->all();
        $orders = $regional->concat($structureOrders->filter(fn ($order) => !in_array((int) $order->order_id, $regionalIds, true))->map(function ($order) {
            return [
                'order_id' => (int) $order->order_id,
                'system_id' => (int) $order->system_id,
                'system_name' => $order->system_name,
                'location_id' => (int) $order->location_id,
                'location_name' => $order->location_name ?: ('Structure #' . $order->location_id),
                'is_buy_order' => (bool) $order->is_buy_order,
                'price' => (float) $order->price,
                'volume_remain' => (int) $order->volume_remain,
                'issued' => $order->issued_at,
                'range' => $order->order_range,
                'is_own_order' => (bool) $order->is_own_order,
            ];
        }))->sort(function ($a, $b) {
            if ((bool) $a['is_buy_order'] !== (bool) $b['is_buy_order']) return $a['is_buy_order'] ? -1 : 1;
            return $a['is_buy_order'] ? ((float) $b['price'] <=> (float) $a['price']) : ((float) $a['price'] <=> (float) $b['price']);
        })->values();

        return response()->json([
            'system' => $system->system_name,
            'region' => 'Branch',
            'item' => $item->type_name,
            'status' => $system->status,
            'structure_coverage_complete' => (bool) $system->structure_coverage_complete,
            'orders' => $orders,
        ]);
    }
}
