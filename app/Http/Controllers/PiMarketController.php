<?php

namespace App\Http\Controllers;

use App\Models\EveCharacter;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class PiMarketController extends Controller
{
    private const REQUIRED_SCOPES = [
        'esi-markets.read_character_orders.v1',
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
            $missing = array_values(array_diff(self::REQUIRED_SCOPES, is_array($scopes) ? $scopes : []));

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
            ->where('item_group.category_id', 43)
            ->where(function ($query) {
                $query->where('item_group.group_name', 'like', '%Basic Commodit%')
                    ->orWhere('item_group.group_name', 'like', '%Refined Commodit%')
                    ->orWhere('item_group.group_name', 'like', '%Specialized Commodit%')
                    ->orWhere('item_group.group_name', 'like', '%Advanced Commodit%');
            })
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
        $orderGroups = DB::table('pi_market_orders')
            ->whereIn('type_id', $allIds ?: [0])
            ->whereIn('system_id', $systemIds ?: [0])
            ->get()
            ->groupBy(fn ($order) => $order->system_id . ':' . $order->type_id);

        $market = [];
        foreach ($tiers as $tier => $tierItems) {
            foreach ($tierItems as $item) {
                foreach ($systems as $system) {
                    $orders = $orderGroups->get((int) $system->system_id . ':' . $item['type_id'], collect());
                    $buys = $orders->where('is_buy_order', true);
                    $sells = $orders->where('is_buy_order', false);
                    $bestBuy = $buys->sortByDesc('price')->first();
                    $hasOwnBuy = $buys->contains(fn ($order) => (bool) $order->is_own_order);
                    $buyOwnership = !$bestBuy
                        ? 'none'
                        : ((bool) $bestBuy->is_own_order ? 'own_best' : ($hasOwnBuy ? 'own_outbid' : 'market'));
                    $market[$tier][$item['type_id']][$system->system_name] = [
                        'buy' => $bestBuy ? (float) $bestBuy->price : null,
                        'buy_ownership' => $buyOwnership,
                        'buy_count' => $buys->count(),
                        'buy_volume' => (int) $buys->sum('volume_remain'),
                        'sell' => $sells->isNotEmpty() ? (float) $sells->min('price') : null,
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

    public function orders(int $systemId, int $typeId): JsonResponse
    {
        $system = DB::table('pi_market_system_scans')->where('system_id', $systemId)->first();
        abort_unless($system, 404, 'Monitored system not found.');
        $item = DB::table('eve_item_types')->where('type_id', $typeId)->first(['type_id', 'type_name']);
        abort_unless($item, 404, 'PI item not found.');

        $orders = DB::table('pi_market_orders')
            ->where('system_id', $systemId)
            ->where('type_id', $typeId)
            ->orderByDesc('is_buy_order')
            ->orderByRaw('CASE WHEN is_buy_order = 1 THEN price END DESC')
            ->orderByRaw('CASE WHEN is_buy_order = 0 THEN price END ASC')
            ->get([
                'order_id', 'location_id', 'location_name', 'location_type',
                'is_buy_order', 'price', 'volume_remain', 'issued_at',
                'duration', 'order_range', 'is_own_order', 'character_id',
            ]);

        return response()->json([
            'system' => $system->system_name,
            'item' => $item->type_name,
            'status' => $system->status,
            'structure_coverage_complete' => (bool) $system->structure_coverage_complete,
            'orders' => $orders,
        ]);
    }
}
