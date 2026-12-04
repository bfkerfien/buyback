<?php

namespace App\Http\Controllers;

use App\Jobs\RefreshPiLucrativity;
use App\Services\LatestMarketPrices;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class PiLucrativityController extends Controller
{
    private const PLANET_TYPES = [
        'barren' => ['key' => 'barren', 'name' => 'Barren', 'letter' => 'B'],
        'gas' => ['key' => 'gas', 'name' => 'Gas', 'letter' => 'G'],
        'ice' => ['key' => 'ice', 'name' => 'Ice', 'letter' => 'I'],
        'lava' => ['key' => 'lava', 'name' => 'Lava', 'letter' => 'L'],
        'oceanic' => ['key' => 'oceanic', 'name' => 'Oceanic', 'letter' => 'O'],
        'plasma' => ['key' => 'plasma', 'name' => 'Plasma', 'letter' => 'P'],
        'storm' => ['key' => 'storm', 'name' => 'Storm', 'letter' => 'S'],
        'temperate' => ['key' => 'temperate', 'name' => 'Temperate', 'letter' => 'T'],
    ];

    private const P1_PLANET_TYPES = [
        'Bacteria' => ['barren', 'ice', 'oceanic', 'temperate'],
        'Biofuels' => ['barren', 'oceanic', 'temperate'],
        'Biomass' => ['ice', 'oceanic'],
        'Chiral Structures' => ['lava', 'plasma'],
        'Electrolytes' => ['gas', 'storm'],
        'Industrial Fibers' => ['temperate'],
        'Oxidizing Compound' => ['gas'],
        'Oxygen' => ['gas', 'ice', 'storm'],
        'Plasmoids' => ['lava', 'plasma', 'storm'],
        'Precious Metals' => ['barren', 'plasma'],
        'Proteins' => ['oceanic', 'temperate'],
        'Reactive Metals' => ['barren', 'gas', 'lava', 'plasma', 'storm'],
        'Silicon' => ['lava'],
        'Toxic Metals' => ['ice', 'lava', 'plasma'],
        'Water' => ['barren', 'gas', 'ice', 'oceanic', 'storm', 'temperate'],
    ];

    public function index(): View
    {
        $latestRun = DB::table('pi_lucrativity_runs')->orderByDesc('id')->first();
        $latestCompletedRunId = DB::table('pi_lucrativity_runs')
            ->whereIn('status', ['completed', 'completed_with_errors'])
            ->orderByDesc('id')
            ->value('id');

        return view('admin.pi-lucrativity', [
            'rows' => $this->rows($latestCompletedRunId ? (int) $latestCompletedRunId : null),
            'latestRun' => $latestRun,
            'latestCompletedRun' => $latestCompletedRunId
                ? DB::table('pi_lucrativity_runs')->where('id', $latestCompletedRunId)->first()
                : null,
            'planetLegend' => array_values(self::PLANET_TYPES),
        ]);
    }

    public function refresh(Request $request): JsonResponse
    {
        $productCount = $this->p1Types()->count();
        if ($productCount === 0) {
            return response()->json([
                'ok' => false,
                'message' => 'No published P1 commodities are available. Import the EVE item catalog first.',
            ], 422);
        }

        $now = now();
        $runId = (int) DB::table('pi_lucrativity_runs')->insertGetId([
            'requested_by' => $request->user()->id,
            'status' => 'queued',
            'product_count' => $productCount,
            'requested_at' => $now,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        try {
            RefreshPiLucrativity::dispatch($runId)->onQueue('worker_4');
        } catch (\Throwable $exception) {
            DB::table('pi_lucrativity_runs')->where('id', $runId)->update([
                'status' => 'failed',
                'error_message' => mb_substr($exception->getMessage(), 0, 4000),
                'finished_at' => now(),
                'updated_at' => now(),
            ]);

            return response()->json([
                'ok' => false,
                'message' => 'Worker 4 could not accept the refresh. Check that the worker is running, then retry.',
            ], 503);
        }

        return response()->json([
            'ok' => true,
            'run_id' => $runId,
            'status' => 'queued',
            'message' => "Worker 4 queued market lookups for {$productCount} P1 commodities.",
        ], 202);
    }

    public function status(int $runId): JsonResponse
    {
        $run = DB::table('pi_lucrativity_runs')->where('id', $runId)->first();
        abort_unless($run, 404);

        return response()->json([
            'ok' => true,
            'run' => [
                'id' => (int) $run->id,
                'status' => $run->status,
                'product_count' => (int) $run->product_count,
                'processed_count' => (int) $run->processed_count,
                'error_count' => (int) $run->error_count,
                'error_message' => $run->error_message,
                'requested_at' => $run->requested_at,
                'started_at' => $run->started_at,
                'finished_at' => $run->finished_at,
            ],
            'rows' => $this->rows($runId),
        ]);
    }

    public function recipes(int $typeId, LatestMarketPrices $latestMarketPrices): JsonResponse
    {
        $selected = DB::table('eve_item_types as type')
            ->join('eve_item_groups as item_group', 'item_group.group_id', '=', 'type.group_id')
            ->where('type.type_id', $typeId)
            ->where('type.published', true)
            ->where('item_group.category_id', 43)
            ->where('item_group.group_id', 1042)
            ->first(['type.type_id', 'type.type_name']);
        abort_unless($selected, 404);

        $recipes = DB::table('eve_planet_schematics as schematic')
            ->join('eve_item_types as product', 'product.type_id', '=', 'schematic.product_type_id')
            ->join('eve_item_groups as product_group', 'product_group.group_id', '=', 'product.group_id')
            ->join('eve_planet_schematic_inputs as selected_input', function ($join) use ($typeId) {
                $join->on('selected_input.schematic_id', '=', 'schematic.schematic_id')
                    ->where('selected_input.type_id', '=', $typeId);
            })
            ->where('product.published', true)
            ->where('product_group.category_id', 43)
            ->where('product_group.group_id', 1034)
            ->orderBy('product.type_name')
            ->get([
                'schematic.schematic_id',
                'schematic.name as schematic_name',
                'schematic.cycle_time',
                'schematic.product_quantity',
                'product.type_id as product_type_id',
                'product.type_name as product_name',
            ]);

        $inputsBySchematic = $recipes->isEmpty()
            ? collect()
            : DB::table('eve_planet_schematic_inputs as input')
                ->join('eve_item_types as type', 'type.type_id', '=', 'input.type_id')
                ->join('eve_item_groups as item_group', 'item_group.group_id', '=', 'type.group_id')
                ->whereIn('input.schematic_id', $recipes->pluck('schematic_id'))
                ->where('type.published', true)
                ->where('item_group.category_id', 43)
                ->where('item_group.group_id', 1042)
                ->orderBy('type.type_name')
                ->get([
                    'input.schematic_id',
                    'type.type_id',
                    'type.type_name',
                    'input.quantity',
                ])
                ->groupBy('schematic_id');

        $priceTypeIds = $recipes->pluck('product_type_id')
            ->merge($inputsBySchematic->flatten(1)->pluck('type_id'))
            ->unique()
            ->values()
            ->all();
        $marketPrices = $latestMarketPrices->forTypes($priceTypeIds, (string) config('buyback.region_id', '10000002'));
        $latestCompletedRunId = DB::table('pi_lucrativity_runs')
            ->whereIn('status', ['completed', 'completed_with_errors'])
            ->orderByDesc('id')
            ->value('id');
        $p1Snapshots = $latestCompletedRunId && $priceTypeIds
            ? DB::table('pi_lucrativity_snapshots')
                ->where('run_id', $latestCompletedRunId)
                ->whereIn('type_id', $priceTypeIds)
                ->get(['type_id', 'buy_price', 'sell_price'])
                ->keyBy('type_id')
            : collect();

        $recipeDetails = $recipes->map(function ($recipe) use ($inputsBySchematic, $p1Snapshots, $marketPrices, $typeId) {
            $inputs = collect($inputsBySchematic->get($recipe->schematic_id, []))
                ->map(function ($input) use ($p1Snapshots, $marketPrices, $typeId) {
                    $snapshot = $p1Snapshots->get($input->type_id);
                    $marketPrice = $marketPrices->get((int) $input->type_id);
                    $buyPrice = $snapshot?->buy_price !== null
                        ? (float) $snapshot->buy_price
                        : ($marketPrice?->buy_price !== null ? (float) $marketPrice->buy_price : null);
                    $sellPrice = $snapshot?->sell_price !== null
                        ? (float) $snapshot->sell_price
                        : ($marketPrice?->sell_price !== null ? (float) $marketPrice->sell_price : null);

                    return [
                        'type_id' => (int) $input->type_id,
                        'name' => $input->type_name,
                        'quantity' => (int) $input->quantity,
                        'selected' => (int) $input->type_id === (int) $typeId,
                        'planet_types' => $this->planetBadges($input->type_name),
                        'buy_price' => $buyPrice,
                        'sell_price' => $sellPrice,
                    ];
                })
                ->values();

            $selectedInput = $inputs->first(fn ($input) => $input['selected']);
            $selectedP1SaleValue = $selectedInput && $selectedInput['buy_price'] !== null
                ? $selectedInput['buy_price'] * $selectedInput['quantity']
                : null;
            $otherP1Cost = 0.0;
            $otherInputPricesComplete = true;
            foreach ($inputs->reject(fn ($input) => $input['selected']) as $input) {
                if ($input['sell_price'] === null) {
                    $otherInputPricesComplete = false;
                    break;
                }
                $otherP1Cost += $input['sell_price'] * $input['quantity'];
            }

            $p2MarketPrice = $marketPrices->get((int) $recipe->product_type_id);
            $p2BuyPrice = $p2MarketPrice?->buy_price !== null ? (float) $p2MarketPrice->buy_price : null;
            $p2SaleValue = $p2BuyPrice !== null ? $p2BuyPrice * (int) $recipe->product_quantity : null;
            $comparisonComplete = $selectedP1SaleValue !== null && $otherInputPricesComplete && $p2SaleValue !== null;

            return [
                'schematic_name' => $recipe->schematic_name,
                'cycle_time' => (int) $recipe->cycle_time,
                'p2' => [
                    'type_id' => (int) $recipe->product_type_id,
                    'name' => $recipe->product_name,
                    'quantity' => (int) $recipe->product_quantity,
                ],
                'p1_inputs' => $inputs,
                'comparison' => [
                    'selected_p1_sale_value' => $selectedP1SaleValue !== null ? round($selectedP1SaleValue, 2) : null,
                    'other_p1_cost' => $otherInputPricesComplete ? round($otherP1Cost, 2) : null,
                    'p2_sale_value' => $p2SaleValue !== null ? round($p2SaleValue, 2) : null,
                    'extra_vs_selling_selected_p1' => $comparisonComplete
                        ? round($p2SaleValue - $otherP1Cost - $selectedP1SaleValue, 2)
                        : null,
                ],
            ];
        })->values();

        return response()->json([
            'ok' => true,
            'selected_p1' => ['type_id' => (int) $selected->type_id, 'name' => $selected->type_name],
            'recipes' => $recipeDetails,
        ]);
    }

    private function p1Types()
    {
        return DB::table('eve_item_types as type')
            ->join('eve_item_groups as item_group', 'item_group.group_id', '=', 'type.group_id')
            ->where('type.published', true)
            ->where('item_group.category_id', 43)
            ->where('item_group.group_id', 1042)
            ->orderBy('type.type_name')
            ->get(['type.type_id', 'type.type_name']);
    }

    private function rows(?int $runId): array
    {
        $rows = DB::table('eve_item_types as type')
            ->join('eve_item_groups as item_group', 'item_group.group_id', '=', 'type.group_id')
            ->leftJoin('pi_lucrativity_snapshots as snapshot', function ($join) use ($runId) {
                $join->on('snapshot.type_id', '=', 'type.type_id');
                if ($runId !== null) {
                    $join->where('snapshot.run_id', '=', $runId);
                } else {
                    $join->whereRaw('1 = 0');
                }
            })
            ->where('type.published', true)
            ->where('item_group.category_id', 43)
            ->where('item_group.group_id', 1042)
            ->orderByRaw('CASE WHEN snapshot.buy_price IS NULL THEN 1 ELSE 0 END')
            ->orderByDesc('snapshot.buy_price')
            ->orderBy('type.type_name')
            ->get([
                'type.type_id',
                'type.type_name',
                'snapshot.buy_price',
                'snapshot.buy_volume',
                'snapshot.sell_price',
                'snapshot.sell_volume',
                'snapshot.daily_volume',
                'snapshot.daily_volume_date',
                'snapshot.observed_at',
            ]);

        return $rows->map(fn ($row) => [
            'type_id' => (int) $row->type_id,
            'name' => $row->type_name,
            'planet_types' => $this->planetBadges($row->type_name),
            'buy_price' => $row->buy_price !== null ? (float) $row->buy_price : null,
            'buy_volume' => $row->buy_volume !== null ? (int) $row->buy_volume : null,
            'sell_price' => $row->sell_price !== null ? (float) $row->sell_price : null,
            'sell_volume' => $row->sell_volume !== null ? (int) $row->sell_volume : null,
            'daily_volume' => $row->daily_volume !== null ? (int) $row->daily_volume : null,
            'daily_volume_date' => $row->daily_volume_date,
            'observed_at' => $row->observed_at,
        ])->all();
    }

    private function planetBadges(string $p1Name): array
    {
        return array_map(
            fn (string $key) => self::PLANET_TYPES[$key],
            self::P1_PLANET_TYPES[$p1Name] ?? []
        );
    }
}
